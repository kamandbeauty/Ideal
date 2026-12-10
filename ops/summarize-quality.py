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
        general=report.get("errors", [])
        if not isinstance(general,list) or not all(isinstance(item,str) for item in general):
            raise ValueError("Invalid PHPStan general error report")
        result.update(phpstan_file_errors=totals["file_errors"],phpstan_general_errors=totals["errors"],
                      phpstan_general_messages=[item[:1200] for item in general[:20]],
                      phpstan_top_identifiers=counts.most_common(20),first_findings=findings)
        clean=clean and totals["file_errors"]==0 and totals["errors"]==0
    else:
        security_findings=[]
        database_findings=[]
        for file,data in sorted(report["files"].items()):
            # Report only repository-relative production paths, never runner paths.
            parts=Path(file).parts
            relative="/".join(parts[parts.index("includes"):]) if "includes" in parts else Path(file).name
            for item in data["messages"]:
                source=item.get("source") or "unclassified"
                counts[source]+=1
                finding={"file":relative,"line":item.get("line"),"column":item.get("column"),
                         "source":source,"type":item.get("type"),"fixable":item.get("fixable")}
                if source.startswith("WordPress.Security."):
                    security_findings.append(finding)
                elif source.startswith("WordPress.DB."):
                    database_findings.append(finding)
        result.update(phpcs_totals=report["totals"],phpcs_top_sources=counts.most_common(20),
                      phpcs_security_count=len(security_findings),phpcs_database_count=len(database_findings),
                      phpcs_security_findings=security_findings,phpcs_database_findings=database_findings)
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
