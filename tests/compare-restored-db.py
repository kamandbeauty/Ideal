#!/usr/bin/env python3
"""Compare all base tables of two QUIESCED, isolated MySQL fixture databases.
Read-only; no credentials on command line, no row contents printed.
"""
import argparse
import hashlib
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
        # Compare logical metadata, not SHOW CREATE TABLE formatting or
        # storage-engine-dependent physical checksum values.
        predicate="TABLE_SCHEMA=DATABASE() AND TABLE_NAME='"+t+"'"
        meta=run(db,"SELECT ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE "+predicate)
        columns=run(db,"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE "+predicate+" ORDER BY ORDINAL_POSITION").splitlines()
        if not columns or len(columns)>256 or any(not re.fullmatch(r"[A-Za-z0-9_]{1,64}",c) for c in columns):
            raise RuntimeError("Unexpected column inventory")
        colmeta=run(db,"SELECT ORDINAL_POSITION,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,IF(COLUMN_DEFAULT IS NULL,'N',CONCAT('V',HEX(CAST(COLUMN_DEFAULT AS BINARY)))),EXTRA,IFNULL(CHARACTER_SET_NAME,''),IFNULL(COLLATION_NAME,''),IFNULL(GENERATION_EXPRESSION,'') FROM information_schema.COLUMNS WHERE "+predicate+" ORDER BY ORDINAL_POSITION")
        idxmeta=run(db,"SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,IFNULL(COLUMN_NAME,''),IFNULL(SUB_PART,''),IFNULL(COLLATION,''),INDEX_TYPE,IS_VISIBLE,IFNULL(EXPRESSION,'') FROM information_schema.STATISTICS WHERE "+predicate+" ORDER BY INDEX_NAME,SEQ_IN_INDEX")
        ident=chr(96)+t+chr(96)
        count=run(db,"SELECT COUNT(*) FROM "+ident)
        if not count.isdigit() or int(count)>100000:
            raise RuntimeError("Fixture table exceeds row budget")
        # Each field has an explicit NULL/value marker; hex gives an
        # unambiguous representation even for NULs, tabs and multiline SQL.
        parts=[]
        for c in columns:
            quoted=chr(96)+c+chr(96)
            parts.append("IF("+quoted+" IS NULL,'N',CONCAT('V',HEX(CAST("+quoted+" AS BINARY))))")
        expr="CONCAT_WS(':',"+",".join(parts)+")"
        rows=run(db,"SELECT SHA2("+expr+",256) FROM "+ident).splitlines()
        if len(rows)!=int(count) or any(not re.fullmatch(r"[0-9a-f]{64}",r) for r in rows):
            raise RuntimeError("Fixture row digest unavailable")
        # Stable multiset comparison, independent of physical row order and
        # preserving duplicate rows. Only hashes leave the SQL server.
        digest=hashlib.sha256(("\n".join(sorted(rows))).encode("ascii")).hexdigest()
        out[t]=(meta,colmeta,idxmeta,count,digest)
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
        labels=("engine/collation","columns","indexes","count","row digest")
        for t in changed:
            print("Mismatch in "+t+": "+", ".join(label for i,label in enumerate(labels) if source[t][i]!=restored[t][i]),file=sys.stderr)
        return 1
    print("OK: all "+str(len(source))+" base tables match logical schema, row count and SHA256 row multiset")
    return 0

if __name__=="__main__":
    try:
        sys.exit(main())
    except (ValueError,RuntimeError,subprocess.TimeoutExpired):
        print("Database comparison failed; inspect isolated fixture",file=sys.stderr)
        sys.exit(1)
