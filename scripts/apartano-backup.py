#!/usr/bin/env python3
"""Run hourly via system cron as the WP-CLI user. See docs/apartano-backup.md."""
import argparse
import fcntl
import gzip
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
import time


def digest(stream):
    result = hashlib.sha256()
    for block in iter(lambda: stream.read(1024 * 1024), b""):
        result.update(block)
    return result.hexdigest()


def run(root, folder):
    root, folder = root.resolve(strict=True), folder.resolve(strict=True)
    info = folder.stat()
    if (folder == root or root in folder.parents or not stat.S_ISDIR(info.st_mode)
            or info.st_uid != os.getuid() or stat.S_IMODE(info.st_mode) != 0o700):
        raise ValueError("use an owner-only directory outside WordPress")

    def wp(*args):
        return subprocess.run(["wp", f"--path={root}", *args], check=True,
                              stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=1800).stdout

    def option(key):
        return json.loads(wp("option", "get", key, "--format=json"))

    def report(state):
        wp("option", "update", "ideal_backup_status", json.dumps(state), "--format=json")

    with (folder / ".apartano.lock").open("a") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            return
        site = wp("option", "get", "siteurl").strip()
        db = wp("config", "get", "DB_NAME").strip()
        if not site or not db:
            raise ValueError("missing site identity")
        prefix = "apartano-" + hashlib.sha256(site + b"\0" + db).hexdigest()[:20] + "-"
        wp("option", "get", "ideal_receipt_archive_schema")
        config = option("ideal_backup_policy")
        period = {"off": 0, "daily": 86400, "weekly": 604800}[config["frequency"]]
        keep = int(config["keep"])
        if keep not in (3, 7, 14, 30):
            raise ValueError("invalid retention")
        state = option("ideal_backup_status")
        now = int(time.time())
        last = int(state.get("success", 0))
        state["heartbeat"] = now
        if not period or (last and now < last + period):
            report(state)
            return
        state.update(attempt=now, result="running")
        report(state)
        try:
            table = wp("db", "prefix").strip()
            if not re.fullmatch(rb"[A-Za-z0-9_]+", table):
                raise ValueError("invalid prefix")
            required = {b"CREATE TABLE `" + table + b"ideal_" + key + b"`"
                        for key in (b"buildings", b"events", b"private_images", b"receipt_archive")}
            with tempfile.TemporaryDirectory(dir=folder, prefix=".pending-") as work:
                sql = Path(work) / "database.sql"
                compressed = Path(work) / "database.sql.gz"
                wp("db", "export", str(sql), "--single-transaction", "--skip-lock-tables")
                with sql.open("rb") as source:
                    for line in source:
                        if line.startswith(b"CREATE TABLE "):
                            required.discard(line.split(b" (", 1)[0].strip())
                    if required:
                        raise ValueError("missing application tables")
                    source.seek(0)
                    checksum = digest(source)
                    source.seek(0)
                    with gzip.open(compressed, "wb", compresslevel=5) as target:
                        shutil.copyfileobj(source, target, 1024 * 1024)
                with gzip.open(compressed, "rb") as check:
                    if digest(check) != checksum:
                        raise ValueError("archive verification failed")
                filename = f"{prefix}{time.time_ns():020d}-{checksum}.sql.gz"
                with compressed.open("rb") as handle:
                    os.fsync(handle.fileno())
                published = folder / filename
                os.link(compressed, published)
            directory = os.open(folder, os.O_DIRECTORY)
            try:
                os.fsync(directory)
            finally:
                os.close(directory)
            state.update(success=int(time.time()), size=published.stat().st_size, result="ok")
            report(state)
            current = option("ideal_backup_policy")
            if current != config:
                return
            pattern = re.compile(re.escape(prefix) + r"([0-9]{20})-([a-f0-9]{64})\.sql\.gz")
            managed = sorted((p for p in folder.iterdir() if pattern.fullmatch(p.name)
                              and not p.is_symlink() and p.is_file()), reverse=True)
            if not managed or managed[0] != published:
                raise ValueError("unexpected archive ordering")
            for old in managed[keep:]:
                with gzip.open(old, "rb") as previous:
                    if digest(previous) != pattern.fullmatch(old.name).group(2):
                        raise ValueError("unrecognized previous archive")
                old.unlink()
        except Exception:
            state["result"] = "warning" if state.get("success", 0) > last else "error"
            report(state)
            raise


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--wp", required=True, type=Path)
    parser.add_argument("--private-dir", required=True, type=Path)
    args = parser.parse_args()
    os.umask(0o077)
    try:
        run(args.wp, args.private_dir)
    except Exception as exc:
        sys.exit("Apartano backup failed: " + type(exc).__name__)
