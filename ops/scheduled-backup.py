#!/usr/bin/env python3
"""Trusted-host periodic encrypted backups. No HTTP, no private age identity."""
import argparse
import datetime as dt
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import subprocess
import tempfile
import time

NAME = re.compile(r"wordpress-[0-9]{8}T[0-9]{6}Z-\.mcp-backup\.[A-Za-z0-9]+\.tar\.age")
STATE = ".mcp-backup-status.json"

def private_dir(p):
    p = Path(p).resolve(strict=True)
    s = p.stat()
    if not stat.S_ISDIR(s.st_mode) or stat.S_IMODE(s.st_mode) != 0o700 or s.st_uid != os.getuid():
        raise ValueError("Private directory must be owned by scheduler and mode 0700")
    return p

def read_state(out):
    p = out / STATE
    if not p.exists() and not p.is_symlink():
        return {}
    if p.is_symlink() or not p.is_file() or p.stat().st_size > 8192:
        raise ValueError("Unsafe scheduler state")
    v = json.loads(p.read_text())
    if not isinstance(v, dict) or v.get("schema") != 1:
        raise ValueError("Invalid scheduler state")
    return v

def publish(out, state):
    fd, tmp = tempfile.mkstemp(prefix=".mcp-status-", dir=out)
    try:
        with os.fdopen(fd, "w") as f:
            json.dump(state, f, sort_keys=True, separators=(",",":"))
            f.flush()
            os.fsync(f.fileno())
        os.replace(tmp, out / STATE)
        d = os.open(out, os.O_RDONLY | os.O_DIRECTORY)
        try:
            os.fsync(d)
        finally:
            os.close(d)
    finally:
        if os.path.exists(tmp):
            os.unlink(tmp)

def fingerprint(p):
    h = hashlib.sha256()
    with p.open("rb") as f:
        for b in iter(lambda: f.read(1024*1024), b""):
            h.update(b)
    return h.hexdigest()

def run(root, out, recipient, hours, force=False):
    root = Path(root).resolve(strict=True)
    out = private_dir(out)
    if root == out or root in out.parents or out in root.parents or not (root/"wp-load.php").is_file():
        raise ValueError("Separate WordPress root and private backup directory required")
    if not re.fullmatch(r"age1[0-9a-z]+", recipient) or not 1 <= hours <= 168:
        raise ValueError("Invalid public age recipient or interval")
    fd = os.open(out/".mcp-schedule.lock", os.O_CREAT|os.O_RDWR|os.O_NOFOLLOW, 0o600)
    with os.fdopen(fd,"r+") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX|fcntl.LOCK_NB)
        except BlockingIOError:
            print("Backup scheduler already running")
            return 0
        old = read_state(out)
        now = int(time.time())
        previous = old.get("last_success")
        if previous is not None and not isinstance(previous, dict):
            raise ValueError("Invalid previous success")
        last = previous.get("finished_at",0) if previous else 0
        if type(last) is not int or last < 0 or last > now:
            raise ValueError("Invalid backup timestamp")
        if not force and last and now-last < hours*3600:
            print("Backup not due")
            return 0
        state = {"schema":1,"state":"running","started_at":now,"interval_hours":hours,"last_success":previous}
        publish(out,state)
        try:
            # Script output is used only to identify its generated archive.
            result = subprocess.run(["bash",str(Path(__file__).with_name("backup.sh")),str(root),str(out),recipient],
                                    stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, check=False)
            if result.returncode:
                raise RuntimeError("Backup command failed")
            names = [x[len("Encrypted archive: "):] for x in result.stdout.splitlines() if x.startswith("Encrypted archive: ")]
            if len(names)!=1:
                raise RuntimeError("Missing archive result")
            p = Path(names[0])
            if p.parent!=out or not NAME.fullmatch(p.name) or p.is_symlink() or not p.is_file() or not p.stat().st_size:
                raise RuntimeError("Invalid archive result")
            state["last_success"]={"archive":p.name,"bytes":p.stat().st_size,"sha256":fingerprint(p),"finished_at":int(time.time())}
            state["state"]="created"
            publish(out,state)
            print("Encrypted backup created; independent restore verification required.")
            return 0
        except BaseException:
            state["state"]="failed"
            publish(out,state)
            raise

if __name__=="__main__":
    os.umask(0o077)
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--root",required=True)
    p.add_argument("--output-dir",required=True)
    p.add_argument("--recipient",required=True)
    p.add_argument("--interval-hours",type=int,default=24)
    p.add_argument("--force",action="store_true")
    a=p.parse_args()
    try:
        raise SystemExit(run(a.root,a.output_dir,a.recipient,a.interval_hours,a.force))
    except (OSError,ValueError,RuntimeError) as e:
        print("Backup scheduler failed; inspect trusted host logs.",file=__import__("sys").stderr)
        raise SystemExit(1)
