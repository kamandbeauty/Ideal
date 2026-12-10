"""Report actual diagnostic totals without converting tool failures into zero."""
import collections
import json
import pathlib
import sys

stage = sys.argv[1]
folder = pathlib.Path("audit-results")
try:
    cs = json.loads((folder / f"{stage}-phpcs.json").read_text())
    stan = json.loads((folder / f"{stage}-phpstan.json").read_text())
    errors = cs["totals"]["errors"]
    warnings = cs["totals"]["warnings"]
    fixable = cs["totals"]["fixable"]
    file_errors = stan["totals"]["file_errors"]
    global_errors = stan["totals"]["errors"]
    counts = collections.Counter()
    for file in cs["files"].values():
        counts.update(message["source"] for message in file["messages"])
except (OSError, ValueError, KeyError, TypeError) as exc:
    sys.exit(f"Audit incomplete: {exc}")
if len(sys.argv) > 3:
    cs_exit, stan_exit = map(int, sys.argv[2:4])
    if cs_exit not in (0, 1, 2, 3) or stan_exit not in (0, 1):
        sys.exit(f"Audit tool execution failed: PHPCS={cs_exit}, PHPStan={stan_exit}")
    if (cs_exit != 0 and errors + warnings == 0) or (stan_exit != 0 and file_errors + global_errors == 0):
        sys.exit("Audit failed without reported diagnostics")
    if global_errors:
        print("PHPStan global errors (analysis may be incomplete):", stan.get("errors", []))
print(f"PHPCS/WPCS: errors={errors}, warnings={warnings}, fixable={fixable}")
print(f"PHPStan: file_errors={file_errors}, global_errors={global_errors}")
print("WPCS diagnostic details:")
for name, info in cs["files"].items():
    for message in info["messages"]:
        print(f"{name}:{message['line']}:{message['column']} {message['source']} {message['message']}")
print("WPCS diagnostic counts by rule:")
for rule, count in counts.most_common():
    print(f"{count} {rule}")
print("PHPStan findings by file:")
for name, info in stan["files"].items():
    print(f"{name}: {info['errors']}")
    for message in info["messages"]:
        print(f"  {message.get('line', '?')}: {message.get('message', '')}")
if "--gate" in sys.argv and (errors or warnings or file_errors or global_errors):
    sys.exit(1)
