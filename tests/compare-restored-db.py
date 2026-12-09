#!/usr/bin/env python3
"""Compare all base tables of two QUIESCED, isolated MySQL fixture databases.
Read-only; no credentials on command line, no row contents printed.
"""
import argparse
import os
import re
import subprocess
import sys

def dbname(s):
    if not re.fullmatch(r"[A-Za-z0-9_]{1,64}",s):
        raise ValueError("Invalid database identifier")
    return s

def run(db, sql):
    result=subprocess.run(["mysql","--protocol=TCP","-h127.0.0.1","-P3306","-uroot","--batch","--raw","--skip-column-names",db,"-e",sql],stdout=subprocess.PIPE,stderr=subprocess.PIPE,check=False,text=True,timeout=120)
    if result.returncode:
        raise RuntimeError("Read-only verification query failed")
    return result.stdout.strip("\n")

def snapshot(db):
    db=dbname(db)
    tables=run(db,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME").splitlines()
    if not tables or len(tables)>500 or any(not re.fullmatch(r"[A-Za-z0-9_]{1,64}",t) for t in tables):
        raise RuntimeError("Unexpected table inventory")
    out={}
    for t in tables:
        # Exact native schema plus row count and engine's extended checksum.
        # A NULL checksum is never accepted as equivalent evidence.
        schema=run(db,"SHOW CREATE TABLE "+chr(96)+t+chr(96))
        count=run(db,"SELECT COUNT(*) FROM "+chr(96)+t+chr(96))
        checksum=run(db,"CHECKSUM TABLE "+chr(96)+t+chr(96)+" EXTENDED").split("\t")[-1]
        if not count.isdigit() or not checksum.isdigit():
            raise RuntimeError("Unsupported table verification")
        # InnoDB can choose a different next auto-increment counter on import;
        # logical schema and actual rows are the comparison scope.
        schema=re.sub(r" AUTO_INCREMENT=[0-9]+","",schema)
        out[t]=(schema,count,checksum)
    return out

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--confirm-disposable",action="store_true",required=True)
    p.add_argument("--source",required=True,choices=["wordpress"])
    p.add_argument("--restored",required=True,choices=["mcp_restore_ci"])
    a=p.parse_args()
    if not os.environ.get("MYSQL_PWD"):
        raise RuntimeError("Use trusted CI database credential environment")
    source=snapshot(a.source)
    restored=snapshot(a.restored)
    if set(source)!=set(restored):
        raise RuntimeError("Restored table inventory differs")
    changed=[t for t in source if source[t]!=restored[t]]
    if changed:
        print("Mismatch in table(s): "+", ".join(changed),file=sys.stderr)
        return 1
    print("OK: all "+str(len(source))+" base tables match schema, row count and extended checksum")
    return 0

if __name__=="__main__":
    try:
        sys.exit(main())
    except (ValueError,RuntimeError,subprocess.TimeoutExpired):
        print("Database comparison failed; inspect isolated fixture",file=sys.stderr)
        sys.exit(1)
