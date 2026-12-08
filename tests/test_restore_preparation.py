import importlib.util
import io
from pathlib import Path
import tarfile
import tempfile
import unittest

spec = importlib.util.spec_from_file_location("prepare_restore", Path(__file__).resolve().parents[1] / "ops" / "prepare-restore.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class RestorePreparationTests(unittest.TestCase):
    def make_tar(self, path, extra=None):
        with tarfile.open(path, "w") as archive:
            for name, data in [("./wp-load.php", b"<?php /* fixture */"), ("./wp-config.php", b"secret")]:
                info = tarfile.TarInfo(name)
                info.size = len(data)
                archive.addfile(info, io.BytesIO(data))
            info = tarfile.TarInfo("./wp-admin")
            info.type = tarfile.DIRTYPE
            archive.addfile(info)
            if extra:
                archive.addfile(extra, io.BytesIO(b"x") if extra.isfile() else None)

    def test_extract_never_copies_live_config(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            self.make_tar(root / "files.tar")
            m.unpack_wordpress(root / "files.tar", root / "new")
            self.assertTrue((root / "new/wp-load.php").exists())
            self.assertFalse((root / "new/wp-config.php").exists())

    def test_traversal_and_links_fail(self):
        for name, kind in [("../escape.php", tarfile.REGTYPE), ("/absolute.php", tarfile.REGTYPE), ("./wp-content/evil", tarfile.SYMTYPE), ("./wp-content/hard", tarfile.LNKTYPE)]:
            with self.subTest(name=name), tempfile.TemporaryDirectory() as tmp:
                root = Path(tmp)
                entry = tarfile.TarInfo(name)
                entry.type = kind
                if entry.isfile():
                    entry.size = 1
                else:
                    entry.linkname = "/outside"
                self.make_tar(root / "files.tar", entry)
                with self.assertRaises(m.RestoreError):
                    m.unpack_wordpress(root / "files.tar", root / "new")
                self.assertFalse((root / "escape.php").exists())

if __name__ == "__main__":
    unittest.main()
