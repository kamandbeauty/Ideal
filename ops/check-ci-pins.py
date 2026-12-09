#!/usr/bin/env python3
"""Fail CI on mutable third-party action/image references or broad workflow permissions."""
import pathlib
import re
root=pathlib.Path(__file__).resolve().parents[1]
issues=[]
for p in sorted((root/".github/workflows").glob("*.yml")):
    lines=p.read_text().splitlines()
    for i,line in enumerate(lines,1):
        m=re.match(r"^\s*(?:-\s+)?uses:\s*([^\s#]+)",line)
        if m and not m[1].startswith("./") and not re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_./-]+@[0-9a-f]{40}",m[1]):
            issues.append(f"{p.name}:{i} mutable action reference")
        m=re.match(r"^\s*image:\s*([^\s#]+)",line)
        if m and not re.search(r"@sha256:[0-9a-f]{64}$",m[1]):
            issues.append(f"{p.name}:{i} mutable service image")
        if re.match(r"^\s*(?:pull_request_target|write-all):",line) or re.match(r"^\s*permissions:\s*write-all",line):
            issues.append(f"{p.name}:{i} unsafe workflow trigger or permissions")
if issues:
    raise SystemExit("\n".join(issues))
print("OK: workflow actions and service images are pinned")
