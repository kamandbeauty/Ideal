import datetime as dt
import hashlib
import importlib.util
import pathlib
import tempfile
import unittest

spec=importlib.util.spec_from_file_location("archive_audit",pathlib.Path(__file__).parents[1]/"ops/archive-audit.py")
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class ArchiveTests(unittest.TestCase):
    def setUp(self):
        self.day=dt.date(2020,1,1)
        self.row={"id":1,"event_id":"a"*32,"occurred_at":1577836800,"user_id":1,"tool":"wp_site_info","success":1,"signature":"b"*64}
    def page(self,rows,count=1):
        return {"schema":1,"site_fingerprint":"c"*64,"day":"2020-01-01","expected_count":count,"events":rows}
    def test_paginated_export_and_atomic_file(self):
        pages=iter([self.page([self.row]),self.page([])])
        a=m.gather("/tmp",self.day,lambda _:next(pages))
        with tempfile.TemporaryDirectory() as d:
            p,digest,data=m.save_archive(pathlib.Path(d),a)
            self.assertEqual(p.read_bytes(),data)
            self.assertEqual(digest,hashlib.sha256(data).hexdigest())
            self.assertEqual(m.save_archive(pathlib.Path(d),a)[0],p)
    def test_changed_or_missing_page(self):
        pages=iter([self.page([self.row],2),self.page([],1)])
        with self.assertRaises(RuntimeError):m.gather("/tmp",self.day,lambda _:next(pages))
    def test_duplicate_event(self):
        rows=[self.row,dict(self.row,id=2)]
        with self.assertRaises(RuntimeError):m.gather("/tmp",self.day,lambda _:self.page(rows,2))
    def test_compliance_verification(self):
        min_date=dt.datetime(2030,1,1,tzinfo=m.UTC)
        head={"ObjectLockMode":"COMPLIANCE","ObjectLockRetainUntilDate":"2030-01-02T00:00:00Z","ChecksumSHA256":"ok","ContentLength":10,"VersionId":"v1"}
        self.assertTrue(m.verify_head(head,"ok",min_date,10))
        self.assertFalse(m.verify_head(dict(head,ObjectLockMode="GOVERNANCE"),"ok",min_date,10))
        self.assertFalse(m.verify_head(dict(head,ChecksumSHA256="bad"),"ok",min_date,10))
        self.assertFalse(m.verify_head(dict(head,ObjectLockRetainUntilDate="2029-01-01T00:00:00Z"),"ok",min_date,10))
        self.assertFalse(m.verify_head(dict(head,VersionId="null"),"ok",min_date,10))

if __name__=="__main__":
    unittest.main()
