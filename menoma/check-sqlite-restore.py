#!/usr/bin/env python3
"""Exercise MenuMa database recovery on two disposable local WordPress copies."""
import argparse
from contextlib import closing
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import tempfile
from zipfile import ZipFile

HERE = Path(__file__).resolve().parent
DB = Path("isolated-db/menoma.sqlite")
PLUGIN = Path("wp-content/plugins/restaurant-menu")


def restore_sqlite(source, target):
    if not source.is_file() or target.exists():
        raise ValueError("Restore requires a database source and a new destination")
    # Open the source read-only; the backup API incorporates committed WAL pages.
    with closing(sqlite3.connect(source.as_uri() + "?mode=ro", uri=True)) as src, closing(sqlite3.connect(target)) as dst:
        src.backup(dst)
        if dst.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
            raise RuntimeError("SQLite integrity check failed")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("fixture", type=Path, help="Local Menuma 0.13.0 fixture with an isolated SQLite database")
    parser.add_argument("work_parent", type=Path, help="Writable parent for temporary test copies")
    args = parser.parse_args()
    if os.environ.get("MENOMA_DISPOSABLE_WP") != "1":
        parser.error("Set MENOMA_DISPOSABLE_WP=1 only for a disposable fixture")
    fixture = args.fixture.resolve()
    if not (fixture / DB).is_file() or not (fixture / PLUGIN).is_dir():
        parser.error("Fixture must have the expected SQLite and MenuMa layout")
    # Reject symlinks so neither WordPress copy can resolve outside the fixture.
    if any(p.is_symlink() for p in fixture.rglob("*")):
        parser.error("Fixture must not contain symlinks")
    php = os.environ.get("PHP_BINARY", "php")
    with tempfile.TemporaryDirectory(prefix="menoma-restore-", dir=args.work_parent) as scratch:
        temp = Path(scratch)
        seed = temp / "seed"
        recovered = temp / "recovered"
        manifest = temp / "expected.json"
        snapshot = temp / "snapshot.sqlite"
        shutil.copytree(fixture, seed)

        def verify(wp, mode):
            subprocess.run([php, str(HERE / "check-upgrade.php"), str(wp), mode, str(manifest)], check=True)

        verify(seed, "seed")
        restore_sqlite(seed / DB, snapshot)

        # Build a fresh WordPress directory with no database from either fixture.
        shutil.copytree(fixture, recovered, ignore=shutil.ignore_patterns("menoma.sqlite*"))
        restore_sqlite(snapshot, recovered / DB)
        package = temp / "menoma.zip"
        subprocess.run([os.environ.get("PYTHON", "python3"), str(HERE / "package.py"), str(package)], check=True)
        shutil.rmtree(recovered / PLUGIN)
        with ZipFile(package) as archive:
            archive.extractall(recovered / "wp-content/plugins")
        verify(recovered, "after")
        verify(seed, "before")
        print("Recovered database preserved synthetic menus, orders and ownership in a separate WordPress copy.")


if __name__ == "__main__":
    main()
