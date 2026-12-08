#!/usr/bin/env python3
"""Offline catalog audit. Optional URL reachability checks are advisory, not content reviews."""
import argparse
import datetime as dt
import json
from pathlib import Path
import re
import urllib.request
from urllib.parse import urlparse

ROOT = Path(__file__).resolve().parents[1]
SECTIONS = (
    "محدوده و سازگاری", "پیش‌نیاز و ورودی", "مراحل عملیاتی",
    "نمونه فراخوانی ابزار", "خطاها و مسیر جایگزین", "معیار پذیرش و کنترل کیفیت",
    "امنیت و گزارش نهایی", "منابع رسمی برای بازبینی دوره‌ای",
)
ALLOWED_HOSTS = {
    "developer.wordpress.org", "developers.elementor.com",
    "developer.woocommerce.com", "developers.google.com",
    "developer.yoast.com", "developer.mozilla.org", "developers.openai.com",
    "mohsentavoosi.com",
}
def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--check-links", action="store_true")
    args = parser.parse_args()
    today = dt.datetime.now(dt.timezone.utc).date()
    urls = set()
    due = []
    directories = sorted(p for p in (ROOT / "skills").iterdir() if p.is_dir())
    assert len(directories) >= 45, "Incomplete bundled library"
    for folder in directories:
        manifest = json.loads((folder / "skill.json").read_text(encoding="utf-8"))
        guide = (folder / "SKILL.md").read_text(encoding="utf-8")
        assert manifest["id"] == folder.name
        assert re.fullmatch(r"\d+\.\d+\.\d+", manifest["version"])
        assert manifest["mode"] in ("workflow", "advisory")
        assert set(manifest["requires"]) <= {"woocommerce", "elementor", "yoast"}
        assert manifest["required_tools"] and len(set(manifest["required_tools"])) == len(manifest["required_tools"])
        assert all(re.fullmatch(r"[a-z][a-z0-9_]{0,63}", name) for name in manifest["required_tools"])
        assert all("## " + section in guide for section in SECTIONS), folder.name
        example = json.loads(re.search(r"\x60\x60\x60json\s*(.*?)\s*\x60\x60\x60", guide, re.S).group(1))
        assert example["name"] in manifest["required_tools"]
        assert isinstance(example["arguments"], dict)
        reviewed = dt.date.fromisoformat(manifest["reviewed_on"])
        assert 30 <= manifest["review_interval_days"] <= 365
        if today >= reviewed + dt.timedelta(days=manifest["review_interval_days"]):
            due.append(folder.name)
        assert manifest["references"]
        for url in manifest["references"]:
            u = urlparse(url)
            assert u.scheme == "https" and u.hostname in ALLOWED_HOSTS and not u.username and not u.password
            assert url in guide
            urls.add(url)
    print(f"Validated {len(directories)} skill guides; {len(urls)} unique reference URLs.")
    print("Review due:", ", ".join(due) if due else "none")
    if args.check_links:
        for url in sorted(urls):
            try:
                request = urllib.request.Request(url, headers={"User-Agent": "MCP-Skill-Review/1.0"})
                with urllib.request.urlopen(request, timeout=10) as response:
                    print("Reachable:", response.status, url)
            except Exception as exc:
                print("Manual reference review required:", type(exc).__name__, url)
    print("Link reachability is not a review of documentation content or compatibility.")
    if due:
        raise SystemExit(2)

if __name__ == "__main__":
    main()
