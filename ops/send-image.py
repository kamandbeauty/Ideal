#!/usr/bin/env python3
"""Owner/client-side image transfer to MCP; no third-party dependencies.
Supply the token via an interactive prompt or MCP_IMAGE_TOKEN environment variable.
This is a file-capable client example, not a native ChatGPT integration.
"""
import argparse
import datetime
import re
import getpass
import json
import os
import pathlib
import secrets
import urllib.parse
import urllib.request
import urllib.error

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("endpoint", help="Exact HTTPS /wp-json/wp-mcp/v1/images URL")
    parser.add_argument("image", type=pathlib.Path)
    parser.add_argument("--alt", required=True)
    parser.add_argument("--title", default="")
    parser.add_argument("--caption", default="")
    parser.add_argument("--description", default="")
    parser.add_argument("--idempotency-key", help="Reuse exact key after uncertain network outcome; format YYYYMMDD-32 lowercase hex")
    a = parser.parse_args()
    url = urllib.parse.urlsplit(a.endpoint)
    if (url.scheme != "https" or not url.hostname or url.username or url.password or
        url.query or url.fragment or not url.path.rstrip("/").endswith("/wp-json/wp-mcp/v1/images")):
        parser.error("Use the site's exact HTTPS image endpoint.")
    if not a.alt.strip():
        parser.error("A descriptive ALT is required.")
    data = a.image.read_bytes()
    if not 0 < len(data) <= 5 * 1024 * 1024:
        parser.error("Image must be at most 5 MiB.")
    mime = {".jpg":"image/jpeg", ".jpeg":"image/jpeg", ".png":"image/png", ".webp":"image/webp"}.get(a.image.suffix.lower())
    if not mime:
        parser.error("JPEG, PNG or WebP required.")
    token = os.environ.get("MCP_IMAGE_TOKEN") or getpass.getpass("OAuth write token: ")
    if not token or any(c in token for c in "\r\n"):
        parser.error("Invalid token.")
    key = a.idempotency_key or datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%d")+"-"+secrets.token_hex(16)
    if not re.fullmatch(r"[0-9]{8}-[a-f0-9]{32}", key):
        parser.error("Invalid idempotency key format.")
    print("Request key (reuse for the exact same request): "+key, flush=True)
    boundary = "mcp-" + secrets.token_hex(24)
    parts = []
    for key in ("alt","title","caption","description"):
        value = getattr(a,key)
        if value:
            parts.extend([f"--{boundary}\r\nContent-Disposition: form-data; name=\"{key}\"\r\n\r\n".encode(), value.encode(), b"\r\n"])
    filename = "image" + a.image.suffix.lower()
    parts.extend([f"--{boundary}\r\nContent-Disposition: form-data; name=\"image\"; filename=\"{filename}\"\r\nContent-Type: {mime}\r\n\r\n".encode(), data, b"\r\n",f"--{boundary}--\r\n".encode()])
    request = urllib.request.Request(a.endpoint, data=b"".join(parts), headers={"Authorization":"Bearer "+token,"Content-Type":"multipart/form-data; boundary="+boundary,"Accept":"application/json","Idempotency-Key":key},method="POST")
    try:
        with urllib.request.build_opener(NoRedirect()).open(request, timeout=60) as response:
            result = json.loads(response.read(256 * 1024))
            if response.status != 201 or not isinstance(result.get("id"), int):
                raise SystemExit("Server did not confirm an attachment.")
            print(json.dumps(result,ensure_ascii=False,indent=2))
    except urllib.error.HTTPError as exc:
        raise SystemExit(f"Upload failed or already recorded: HTTP {exc.code}; inspect original outcome before any retry.") from None
    except urllib.error.URLError:
        raise SystemExit("HTTPS connection failed.") from None

if __name__ == "__main__":
    main()
