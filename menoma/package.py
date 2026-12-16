#!/usr/bin/env python3
"""Build a reproducible Menuma WordPress ZIP without tests or local files."""
import argparse
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parent / "restaurant-menu"
RUNTIME_FILES = {"restaurant-menu.php", "README.txt"}
ASSET_TYPES = {".css", ".js", ".txt", ".webp", ".png", ".jpg", ".jpeg", ".svg", ".mp4"}


def payload():
    for path in sorted(ROOT.rglob("*")):
        relative = path.relative_to(ROOT)
        if any(part.startswith(".") for part in relative.parts):
            continue
        if not (
            relative.as_posix() in RUNTIME_FILES
            or (relative.parts[0] == "includes" and path.suffix == ".php")
            or (relative.parts[0] == "assets" and path.suffix.lower() in ASSET_TYPES)
        ):
            continue
        if path.is_symlink() or any(parent.is_symlink() for parent in path.parents if parent.is_relative_to(ROOT)):
            raise ValueError(f"Refusing a symbolic link: {relative}")
        if path.is_file():
            yield relative


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("zip", type=Path, help="Path to a new ZIP archive")
    args = parser.parse_args()
    files = list(payload())
    if not RUNTIME_FILES.issubset({name.as_posix() for name in files}):
        raise SystemExit("Required plugin entry files are missing.")
    # Exclusive creation prevents accidental replacement of an existing package.
    with ZipFile(args.zip, "x", compression=ZIP_DEFLATED) as archive:
        for relative in files:
            meta = ZipInfo(f"restaurant-menu/{relative.as_posix()}", (1980, 1, 1, 0, 0, 0))
            meta.create_system = 3
            meta.external_attr = 0o100644 << 16
            archive.writestr(meta, (ROOT / relative).read_bytes(), ZIP_DEFLATED, compresslevel=9)
    with ZipFile(args.zip) as archive:
        if archive.testzip() is not None:
            raise SystemExit("The generated archive failed its checksum.")
    print(f"{len(files)} plugin files packaged.")


if __name__ == "__main__":
    main()
