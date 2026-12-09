#!/usr/bin/env python3
"""Host-only signed audit export and optional immutable S3 archival.
No WordPress remote API, no credential prompts, no automatic deletion.
"""
import argparse
import base64
import datetime as dt
import hashlib
import json
import os
import pathlib
import re
import stat
import subprocess
import tempfile

UTC = dt.timezone.utc
MAX_EVENTS = 100000
HEX = re.compile(r"[0-9a-f]{64}")
EVENT = re.compile(r"[0-9a-f]{32}")

def run_json(args):
    p = subprocess.run(args, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
                       text=True, timeout=90, check=False)
    if p.returncode:
        # CLI output may contain environment details; do not dump it by default.
        raise RuntimeError("Host command failed: " + args[0])
    result = json.loads(p.stdout)
    if not isinstance(result, dict):
        raise RuntimeError("Expected object from host command")
    return result

def gather(root, day, runner=run_json):
    start = int(dt.datetime.combine(day, dt.time.min, UTC).timestamp())
    if start + 90000 > int(dt.datetime.now(UTC).timestamp()):
        raise RuntimeError("Use a completed UTC day ending at least one hour ago")
    after = 0
    events, event_ids = [], set()
    expected = fingerprint = None
    while True:
        page = runner(["wp", "mcp-audit", "export-day", day.isoformat(),
                       "--after-id="+str(after), "--limit=500", "--path="+str(root)])
        rows = page.get("events")
        if (page.get("schema") != 1 or page.get("day") != day.isoformat()
                or not isinstance(rows, list) or len(rows) > 500
                or type(page.get("expected_count")) is not int
                or not isinstance(page.get("site_fingerprint"), str)
                or not HEX.fullmatch(page["site_fingerprint"])):
            raise RuntimeError("Invalid export page")
        if expected is None:
            expected, fingerprint = page["expected_count"], page["site_fingerprint"]
        if (expected != page["expected_count"] or fingerprint != page["site_fingerprint"]
                or not 0 <= expected <= MAX_EVENTS):
            raise RuntimeError("Audit snapshot changed or exceeds budget")
        for r in rows:
            if (not isinstance(r, dict)
                    or set(r) != {"id","event_id","occurred_at","user_id","tool","success","signature"}
                    or type(r["id"]) is not int or r["id"] <= after
                    or type(r["occurred_at"]) is not int or not start <= r["occurred_at"] < start+86400
                    or type(r["user_id"]) is not int or r["user_id"] < 0
                    or type(r["success"]) is not int or r["success"] not in (0,1)
                    or not isinstance(r["tool"], str) or not re.fullmatch(r"[A-Za-z0-9_]{1,96}",r["tool"])
                    or not isinstance(r["event_id"],str) or not EVENT.fullmatch(r["event_id"])
                    or r["event_id"] in event_ids or not isinstance(r["signature"],str)
                    or not HEX.fullmatch(r["signature"])):
                raise RuntimeError("Invalid or duplicate audit record")
            after = r["id"]
            event_ids.add(r["event_id"])
            events.append(r)
            if len(events)>expected:
                raise RuntimeError("Audit snapshot count changed")
        if not rows:
            break
    if len(events) != expected:
        raise RuntimeError("Audit snapshot incomplete; rerun and investigate")
    return {"schema":1,"site_fingerprint":fingerprint,"day":day.isoformat(),
            "event_count":expected,"events":events}

def private_dir(path, root):
    d = pathlib.Path(path).resolve(strict=True)
    s = d.stat()
    if not stat.S_ISDIR(s.st_mode) or s.st_uid != os.getuid() or stat.S_IMODE(s.st_mode)!=0o700:
        raise RuntimeError("Archive directory must be owned by this user with mode 0700")
    if d == root or root in d.parents or d in root.parents:
        raise RuntimeError("Archive directory must be separate from WordPress root")
    return d

def save_archive(directory, archive):
    data = (json.dumps(archive, sort_keys=True, separators=(",",":"), ensure_ascii=True)+"\n").encode()
    digest = hashlib.sha256(data).hexdigest()
    filename = archive["site_fingerprint"]+"-"+archive["day"]+"-"+digest+".json"
    path = directory/filename
    fd, tmp = tempfile.mkstemp(prefix=".audit-", dir=directory)
    try:
        with os.fdopen(fd,"wb") as f:
            f.write(data); f.flush(); os.fsync(f.fileno())
        try:
            os.link(tmp,path)
        except FileExistsError:
            if path.is_symlink() or not path.is_file() or path.read_bytes()!=data:
                raise RuntimeError("Existing archive differs")
        dirfd=os.open(directory,os.O_RDONLY)
        try:
            os.fsync(dirfd)
        finally:
            os.close(dirfd)
    finally:
        os.unlink(tmp)
    return path, digest, data

def verify_head(head, checksum, minimum, size):
    try:
        date=dt.datetime.fromisoformat(head["ObjectLockRetainUntilDate"].replace("Z","+00:00"))
        return (head["ObjectLockMode"]=="COMPLIANCE" and date>=minimum
                and head["ChecksumSHA256"]==checksum and head["ContentLength"]==size
                and bool(head["VersionId"]) and head["VersionId"]!="null")
    except (KeyError,TypeError,ValueError):
        return False

def upload_locked(path, archive, data, digest, bucket, owner, days, runner=run_json):
    checksum=base64.b64encode(hashlib.sha256(data).digest()).decode()
    retention=(dt.datetime.now(UTC)+dt.timedelta(days=days)).replace(microsecond=0)
    common=["--bucket",bucket,"--expected-bucket-owner",owner,"--output","json","--no-cli-pager"]
    lock=runner(["aws","s3api","get-object-lock-configuration",*common])
    if lock.get("ObjectLockConfiguration",{}).get("ObjectLockEnabled")!="Enabled":
        raise RuntimeError("Bucket Object Lock not enabled")
    key="mcp-audit/"+archive["site_fingerprint"]+"/"+archive["day"]+"/"+digest+".json"
    version=None
    try:
        put=runner(["aws","s3api","put-object",*common,"--key",key,"--body",str(path),
                    "--content-type","application/json","--server-side-encryption","AES256",
                    "--if-none-match","*","--checksum-algorithm","SHA256","--checksum-sha256",checksum,
                    "--object-lock-mode","COMPLIANCE","--object-lock-retain-until-date",retention.isoformat()])
        version=put.get("VersionId")
        if not isinstance(version,str) or not version or version=="null":
            raise RuntimeError("Upload did not return a protected version")
    except (RuntimeError,subprocess.TimeoutExpired):
        # Never overwrite: an uncertain upload or pre-existing content-addressed
        # key is acceptable only if independently confirmed by the protected head.
        version=None
    args=["aws","s3api","head-object",*common,"--key",key,"--checksum-mode","ENABLED"]
    if version: args+=["--version-id",version]
    head=runner(args)
    if not verify_head(head,checksum,retention,len(data)) or (version and head["VersionId"]!=version):
        raise RuntimeError("Remote retention, checksum or version verification failed; local archive retained")
    return {"bucket":bucket,"key":key,"version":head["VersionId"],"retained_until":head["ObjectLockRetainUntilDate"]}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--root",required=True)
    p.add_argument("--day",required=True,type=dt.date.fromisoformat)
    p.add_argument("--output-dir",required=True)
    p.add_argument("--bucket")
    p.add_argument("--bucket-owner")
    p.add_argument("--retention-days",type=int)
    p.add_argument("--confirm-compliance-retention",action="store_true")
    args=p.parse_args()
    root=pathlib.Path(args.root).resolve(strict=True)
    directory=private_dir(args.output_dir,root)
    if args.bucket:
        if (not args.confirm_compliance_retention or not args.bucket_owner
                or not re.fullmatch(r"[0-9]{12}",args.bucket_owner)
                or args.retention_days is None or not 30<=args.retention_days<=3650):
            p.error("External compliance upload requires explicit confirmation, owner ID and retention 30–3650 days")
    elif args.bucket_owner or args.retention_days or args.confirm_compliance_retention:
        p.error("Supply bucket for external archival options")
    archive=gather(root,args.day)
    path,digest,data=save_archive(directory,archive)
    out={"local_file":str(path),"sha256":digest,"events":archive["event_count"],"external_verified":False}
    if args.bucket:
        out["remote"]=upload_locked(path,archive,data,digest,args.bucket,args.bucket_owner,args.retention_days)
        out["external_verified"]=True
    print(json.dumps(out))

if __name__=="__main__":
    main()
