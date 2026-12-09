#!/usr/bin/env python3
"""Summarize actual tool outputs; malformed/missing reports never count as clean."""
import argparse
import collections
import json
from pathlib import Path

def read(path):
    v=json.loads(path.read_text())
    if not isinstance(v,dict):
        raise ValueError("Invalid report: "+path.name)
    return v

def summarize(root):
    status=read(root/"status.json")
    stan=read(root/"phpstan.json")
    cs=read(root/"phpcs.json")
    audit=read(root/"composer-audit.json")
    if not all(type(status.get(k)) is int for k in ("phpstan","phpcs","composer_audit")):
        raise ValueError("Missing exit statuses")
    totals=stan["totals"]
    counts=collections.Counter()
    for file in stan["files"].values():
        for item in file["messages"]:
            counts[item.get("identifier") or "unclassified"]+=1
    sniff=collections.Counter()
    for file in cs["files"].values():
        for item in file["messages"]:
            sniff[item.get("source") or "unclassified"]+=1
    return {"tool_exit_status":status,"phpstan_file_errors":totals["file_errors"],
            "phpstan_general_errors":totals["errors"],"phpstan_top_identifiers":counts.most_common(20),
            "phpcs_totals":cs["totals"],"phpcs_top_sources":sniff.most_common(20),
            "composer_advisory_packages":len(audit.get("advisories",{})),
            "composer_abandoned":audit.get("abandoned",{}),
            "clean":all(status[k]==0 for k in ("phpstan","phpcs","composer_audit"))
            and totals["file_errors"]==0 and totals["errors"]==0
            and cs["totals"]["errors"]==0 and cs["totals"]["warnings"]==0
            and not audit.get("advisories") and not audit.get("abandoned")}

if __name__=="__main__":
    p=argparse.ArgumentParser()
    p.add_argument("reports",type=Path)
    p.add_argument("--require-clean",action="store_true")
    a=p.parse_args()
    result=summarize(a.reports)
    print(json.dumps(result,ensure_ascii=True))
    if a.require_clean and not result["clean"]:
        raise SystemExit(1)
