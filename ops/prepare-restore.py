#!/usr/bin/env python3
"""Prepare a trusted encrypted MCP backup in a NEW private staging directory.
Never executes archived PHP, imports SQL, or overwrites an existing installation.
The owner must isolate networking and database credentials before booting staging.
"""
import argparse
import hashlib
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import stat
import subprocess
import sys
import tarfile
import tempfile

MEMBERS = {"database.sql", "wp-config.php", "wordpress-files.tar", "manifest.txt", "SHA256SUMS"}
MAX_ENTRIES = 200000
BLOCK = 1024 * 1024

class RestoreError(Exception):
    pass

def digest(path):
    h = hashlib.sha256()
    with path.open("rb") as f:
        for chunk in iter(lambda: f.read(BLOCK), b""):
            h.update(chunk)
    return h.hexdigest()

def private_parent(path):
    if path.is_symlink() or not path.is_dir() or stat.S_IMODE(path.stat().st_mode) & 0o077:
        raise RestoreError("Destination parent must be an existing private 0700 directory.")

def relative(name):
    if not isinstance(name, str) or "\\" in name or "\x00" in name:
        raise RestoreError("Invalid archive path.")
    if name.startswith("./"):
        name = name[2:]
    if name in ("", "."):
        return None
    raw = name.rstrip("/").split("/")
    if name.startswith("/") or any(p in ("", ".", "..") or ":" in p or any(ord(c) < 32 or ord(c) == 127 for c in p) for p in raw):
        raise RestoreError("Unsafe archive path.")
    return PurePosixPath(*raw)

def write_member(archive, member, path):
    if not member.isfile() or member.size < 0:
        raise RestoreError("Only regular archive files accepted.")
    source = archive.extractfile(member)
    if source is None:
        raise RestoreError("Cannot read archive member.")
    path.parent.mkdir(parents=True, exist_ok=True, mode=0o700)
    remaining = member.size
    with source, path.open("xb") as out:
        while remaining:
            chunk = source.read(min(BLOCK, remaining))
            if not chunk:
                raise RestoreError("Truncated archive member.")
            out.write(chunk)
            remaining -= len(chunk)
        if source.read(1):
            raise RestoreError("Archive member exceeds stated size.")
    path.chmod(0o600)

def unpack_payload(tar_path, dest):
    seen = set()
    with tarfile.open(tar_path, "r:") as archive:
        for member in archive:
            if member.name not in MEMBERS or member.name in seen or not member.isfile():
                raise RestoreError("Unexpected or duplicate backup member.")
            seen.add(member.name)
            write_member(archive, member, dest / member.name)
    if seen != MEMBERS:
        raise RestoreError("Backup payload is incomplete.")
    if (dest / "manifest.txt").stat().st_size > 65536 or (dest / "SHA256SUMS").stat().st_size > 65536:
        raise RestoreError("Unexpected metadata size.")
    manifest = (dest / "manifest.txt").read_text(encoding="utf-8").splitlines()
    if "format=mcp-wordpress-backup-v1" not in manifest:
        raise RestoreError("Unknown backup format.")
    checks = {}
    for line in (dest / "SHA256SUMS").read_text(encoding="ascii").splitlines():
        match = re.fullmatch(r"([0-9a-f]{64})  ([a-zA-Z0-9_.-]+)", line)
        if not match or match[2] in checks:
            raise RestoreError("Invalid checksum manifest.")
        checks[match[2]] = match[1]
    if set(checks) != MEMBERS - {"SHA256SUMS"}:
        raise RestoreError("Checksum manifest incomplete.")
    for name, expected in checks.items():
        if digest(dest / name) != expected:
            raise RestoreError("Payload checksum mismatch.")
    if not (dest / "database.sql").stat().st_size:
        raise RestoreError("Empty database dump.")

def unpack_wordpress(tar_path, dest):
    dest.mkdir(mode=0o700)
    seen = set()
    skipped_config = False
    count = 0
    with tarfile.open(tar_path, "r:") as archive:
        for member in archive:
            count += 1
            if count > MAX_ENTRIES:
                raise RestoreError("Backup exceeds restore entry limit.")
            rel = relative(member.name)
            if rel is None:
                if not member.isdir():
                    raise RestoreError("Invalid root archive entry.")
                continue
            if rel in seen:
                raise RestoreError("Duplicate filesystem archive entry.")
            seen.add(rel)
            # Refuse symlinks, hardlinks, sockets, devices and FIFOs rather than
            # follow links out of the private restore destination.
            if not (member.isdir() or member.isfile()):
                raise RestoreError("Archive includes non-regular files; manual isolated restoration required.")
            # Original production config stays separate; never boot with it.
            if rel == PurePosixPath("wp-config.php"):
                if not member.isfile():
                    raise RestoreError("Invalid WordPress configuration entry.")
                skipped_config = True
                continue
            target = dest.joinpath(*rel.parts)
            if member.isdir():
                target.mkdir(parents=True, exist_ok=True, mode=0o700)
            else:
                write_member(archive, member, target)
    if not (dest / "wp-load.php").is_file() or not (dest / "wp-admin").is_dir():
        raise RestoreError("Extracted files do not appear to be a WordPress root.")
    return skipped_config

def prepare(archive, identity, destination):
    if not archive.is_file() or not identity.is_file() or not shutil.which("age"):
        raise RestoreError("A local encrypted archive, owner identity and age are required.")
    parent = destination.parent.resolve(strict=True)
    private_parent(parent)
    dest = parent / destination.name
    if dest.exists() or dest.is_symlink() or dest.name in ("", ".", ".."):
        raise RestoreError("Choose a new, non-existing destination.")
    if dest == archive or dest == identity:
        raise RestoreError("Invalid destination.")
    # Use an exclusive directory and delete only our own generated work on failure.
    dest.mkdir(mode=0o700)
    try:
        private = dest / "private"
        private.mkdir(mode=0o700)
        with tempfile.TemporaryDirectory(prefix=".prepare-", dir=private) as temp:
            payload = Path(temp)
            tar_path = payload / "payload.tar"
            result = subprocess.run(["age", "-d", "-i", str(identity), "-o", str(tar_path), str(archive)], capture_output=True, check=False)
            if result.returncode:
                raise RestoreError("Archive decryption failed.")
            unpack_payload(tar_path, payload)
            unpack_wordpress(payload / "wordpress-files.tar", dest / "wordpress")
            for name in ("database.sql", "wp-config.php", "manifest.txt", "SHA256SUMS"):
                shutil.move(str(payload / name), str(private / name))
            # Make the original config name explicitly non-bootable.
            (private / "wp-config.php").rename(private / "original-wp-config.php.txt")
        (dest / "RESTORE-NOTES.txt").write_text(
            "Verified, private staging files only. No PHP was run and no database was imported.\n"
            "Keep this directory private. Before booting: use an isolated host, a new empty database and a restricted staging database user; create a NEW wp-config.php; review mu-plugins, drop-ins and external links; block outgoing email, webhooks, payment and cron; import the trusted SQL into staging only; verify settings and content; rotate credentials and plan a separate production recovery.\n"
            "Original production configuration is private/original-wp-config.php.txt and must never be copied into the staging WordPress root.\n",
            encoding="utf-8"
        )
        return dest
    except BaseException:
        shutil.rmtree(dest)
        raise

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    parser.add_argument("identity", type=Path)
    parser.add_argument("new_private_destination", type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    try:
        dest = prepare(args.archive.resolve(strict=True), args.identity.resolve(strict=True), args.new_private_destination.absolute())
        print("Verified restore preparation:", dest)
        print("No live files or database modified; configure isolated staging before import.")
        return 0
    except (RestoreError, OSError, tarfile.TarError, ValueError, UnicodeError) as exc:
        print("Restore preparation failed:", exc, file=sys.stderr)
        return 1

if __name__ == "__main__":
    sys.exit(main())
