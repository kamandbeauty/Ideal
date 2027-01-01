"""Verify a WordPress release ZIP against the source checkout used to build it."""

import argparse
import re
from pathlib import Path
from zipfile import BadZipFile, ZipFile


ROOT = Path(__file__).resolve().parents[1] / "wordpress"
PLUGIN = ROOT / "ideal-core"


def verify(archive_path):
    source = {
        file.relative_to(ROOT).as_posix(): file
        for file in PLUGIN.rglob("*")
        if file.is_file() and not file.name.startswith(".")
    }
    with ZipFile(archive_path) as archive:
        names = archive.namelist()
        if len(names) != len(set(names)):
            raise ValueError("Duplicate ZIP entries")
        allowed_dirs = {
            parent.as_posix() + "/"
            for name in source
            for parent in Path(name).parents
            if parent != Path(".")
        }
        files = set(names) - allowed_dirs
        missing = source.keys() - files
        unexpected = files - source.keys() - {"ideal-core/.gitignore"}
        if missing or unexpected:
            raise ValueError(f"Missing files: {sorted(missing)}; unexpected entries: {sorted(unexpected)}")
        for name, file in sorted(source.items()):
            if archive.read(name) != file.read_bytes():
                raise ValueError(f"ZIP entry differs from checkout: {name}")
        if "ideal-core/.gitignore" in files:
            if archive.read("ideal-core/.gitignore") != (PLUGIN / ".gitignore").read_bytes():
                raise ValueError("ZIP entry differs from checkout: ideal-core/.gitignore")

    bootstrap = (PLUGIN / "ideal-core.php").read_text(encoding="utf-8")
    version = re.search(r"^\s*\* Version:\s*(\S+)", bootstrap, re.MULTILINE)
    for handle in ("ideal-core", "ideal-app-public"):
        for function, asset in (("style", "ideal.css"), ("script", "ideal.js")):
            pattern = rf"wp_enqueue_{function}\(\s*'{handle}',\s*plugins_url\(\s*'{re.escape(asset)}',\s*__FILE__\s*\),\s*array\(\),\s*'([^']+)'"
            enqueue = re.search(pattern, bootstrap)
            if not version or not enqueue or enqueue[1] != version[1]:
                raise ValueError(f"Asset version does not match plugin header: {handle}/{asset}")
    print(f"Apartano {version[1]}: verified {len(files)} packaged files and four asset versions.")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path)
    try:
        verify(parser.parse_args().archive)
    except (BadZipFile, OSError, ValueError) as error:
        parser.exit(1, f"{error}\n")
