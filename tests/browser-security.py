#!/usr/bin/env python3
"""Actual Chromium/browser login, XSS and same-site cross-origin CSRF."""
import json
import pathlib
import subprocess
import sys
import threading
import http.server
from playwright.sync_api import sync_playwright

root = sys.argv[1]
fixture = json.loads(pathlib.Path(sys.argv[2]).read_text())
origin = "http://127.0.0.1:8080"
proposal = fixture["proposal_id"]
def wp(*args):
    return subprocess.check_output(["wp", *args, "--path="+root], text=True, timeout=30).strip()
def state():
    return wp("option", "get", "wp_mcp_operation_"+proposal, "--format=json")
class Attack(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        html = (f'<html><body><form method="post" action="{origin}/wp-admin/admin-post.php">'
                f'<input name="action" value="wp_mcp_operation_review">'
                f'<input name="id" value="{proposal}"><input name="decision" value="approve">'
                '<input name="_wpnonce" value="invalid"><button id="submit">submit</button>'
                '</form></body></html>').encode()
        self.send_response(200)
        self.send_header("Content-Type","text/html")
        self.send_header("Content-Length",str(len(html)))
        self.end_headers()
        self.wfile.write(html)
    def log_message(self, *_):
        pass
attack = http.server.ThreadingHTTPServer(("127.0.0.1", 8081), Attack)
threading.Thread(target=attack.serve_forever, daemon=True).start()
try:
    with sync_playwright() as p:
        browser = p.chromium.launch(headless=True)
        page = browser.new_page()
        page.goto(origin+"/wp-login.php")
        page.locator("#user_login").fill("mcp-test-admin")
        page.locator("#user_pass").fill("test-only-password-123")
        page.locator("#wp-submit").click()
        page.wait_for_url("**/wp-admin/**")
        page.goto(origin+"/?p="+str(fixture["post_id"]))
        page.locator("#mcp-safe").wait_for()
        assert page.evaluate("window.__mcp_xss === undefined")
        assert page.locator("[onerror]").count()==0
        assert not (page.locator("#mcp-link").get_attribute("href") or "").lower().startswith("javascript:")
        print("OK: actual browser renders native sanitized content without script execution")
        page.goto(fixture["review_url"])
        assert page.locator("pre").count()>=1
        assert page.locator("#mcp-review-injection").count()==0
        assert page.evaluate("window.__mcp_xss === undefined")
        print("OK: browser review arguments rendered as escaped text")
        page.goto("http://127.0.0.1:8081/")
        page.locator("#submit").click()
        page.wait_for_url("**/wp-admin/admin-post.php")
        assert wp("option","get","blogname")==fixture["old_title"]
        assert json.loads(state())["state"]=="pending"
        print("OK: authenticated same-site cross-origin form with invalid nonce cannot approve")
        page.goto(fixture["review_url"])
        page.locator('button[name="decision"][value="approve"]').click()
        page.wait_for_url("**/options-general.php?**proposal_id=*")
        assert wp("option","get","blogname")=="Browser approval fixture"
        assert json.loads(state())["state"]=="applied"
        print("OK: legitimate administrator form with nonce still works")
        browser.close()
finally:
    attack.shutdown()
