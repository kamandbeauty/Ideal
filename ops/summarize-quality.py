#!/usr/bin/env python3
"""Summarize actual independent tool outputs; missing reports never count as clean."""
import argparse
import collections
import json
from pathlib import Path

def read(path):
    v=json.loads(path.read_text())
    if not isinstance(v,dict):
        raise ValueError("Invalid report: "+path.name)
    return v

def summarize(root,tool):
    status=read(root/"status.json")
    audit=read(root/"composer-audit.json")
    if not all(type(status.get(k)) is int for k in (tool,"composer_audit")):
        raise ValueError("Missing exit statuses")
    result={"tool_exit_status":status,"composer_advisory_packages":len(audit.get("advisories",{})),
            "composer_abandoned":audit.get("abandoned",{})}
    clean=all(status[k]==0 for k in (tool,"composer_audit")) and not audit.get("advisories") and not audit.get("abandoned")
    report=read(root/(tool+".json"))
    counts=collections.Counter()
    if tool=="phpstan":
        totals=report["totals"]
        findings=[]
        for file,data in report["files"].items():
            for item in data["messages"]:
                counts[item.get("identifier") or "unclassified"]+=1
                if len(findings)<150:
                    findings.append({"file":Path(file).name,"line":item.get("line"),"message":item.get("message","")[:500]})
        result.update(phpstan_file_errors=totals["file_errors"],phpstan_general_errors=totals["errors"],
                      phpstan_top_identifiers=counts.most_common(20),first_findings=findings)
        clean=clean and totals["file_errors"]==0 and totals["errors"]==0
    else:
        for data in report["files"].values():
            for item in data["messages"]:
                counts[item.get("source") or "unclassified"]+=1
        result.update(phpcs_totals=report["totals"],phpcs_top_sources=counts.most_common(20))
        clean=clean and report["totals"]["errors"]==0 and report["totals"]["warnings"]==0
    result["clean"]=clean
    return result

if __name__=="__main__":
    p=argparse.ArgumentParser()
    p.add_argument("reports",type=Path)
    p.add_argument("--tool",choices=("phpstan","phpcs"),required=True)
    p.add_argument("--require-clean",action="store_true")
    a=p.parse_args()
    result=summarize(a.reports,a.tool)
    print(json.dumps(result,ensure_ascii=True))
    if a.require_clean and not result["clean"]:
        raise SystemExit(1)
