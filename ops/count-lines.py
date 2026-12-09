#!/usr/bin/env python3
"""Count physical and nonblank lines in tracked project files, without guessing."""
import collections
import json
import pathlib
import subprocess
root=pathlib.Path(__file__).resolve().parents[1]
paths=subprocess.check_output(["git","-C",str(root),"ls-files","-z"]).decode().split("\0")
totals=collections.defaultdict(lambda:{"files":0,"lines":0,"nonblank":0})
for name in paths:
    if not name:
        continue
    p=root/name
    ext=p.suffix.lower()
    if ext not in (".php",".py",".sh",".js",".css",".yml",".yaml",".json",".md"):
        continue
    lines=p.read_text(encoding="utf-8").splitlines()
    category=("docs_skills" if name.startswith("skills/") or ext==".md" else
              "tests" if name.startswith("tests/") else
              "ops_ci" if name.startswith(("ops/",".github/")) else "plugin")
    for group in (category,"total"):
        totals[group]["files"]+=1
        totals[group]["lines"]+=len(lines)
        totals[group]["nonblank"]+=sum(bool(s.strip()) for s in lines)
print("MCP_CODE_COUNT "+json.dumps(dict(totals),sort_keys=True))
