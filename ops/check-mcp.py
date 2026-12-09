#!/usr/bin/env python3
"""Read-only deployment preflight. Does not authorize a real ChatGPT client."""
import argparse
import getpass
import json
import re
import sys
import urllib.error
import urllib.parse
import urllib.request

PROTOCOLS = ("2025-11-25", "2025-06-18", "2025-03-26")
LIMIT = 2 * 1024 * 1024

class CheckError(Exception):
    pass

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        raise CheckError("Unexpected HTTP redirect; check canonical HTTPS URL and proxy.")

def endpoint_parts(endpoint):
    p = urllib.parse.urlsplit(endpoint)
    if (p.scheme != "https" or not p.hostname or p.username or p.password
            or p.query or p.fragment or p.port not in (None, 443)
            or p.path != "/wp-json/wp-mcp/v1/mcp"):
        raise CheckError("Use the exact HTTPS root-domain MCP endpoint.")
    return p

def exchange(opener, url, method="GET", body=None, token=None, *, status=200, protocol=None):
    headers = {"Accept": "application/json, text/event-stream"}
    if protocol is not None:
        headers["MCP-Protocol-Version"] = protocol
    data = None
    if body is not None:
        data = json.dumps(body).encode("utf-8")
        headers["Content-Type"] = "application/json"
    if token:
        headers["Authorization"] = "Bearer " + token
    req = urllib.request.Request(url, data=data, headers=headers, method=method)
    try:
        with opener.open(req, timeout=15) as response:
            if response.status != status:
                raise CheckError("Unexpected HTTP status: " + str(response.status))
            if status == 202:
                if response.read(1):
                    raise CheckError("MCP notification response must have an empty body.")
                return None
            if response.headers.get_content_type() != "application/json":
                raise CheckError("Expected an application/json response.")
            raw = response.read(LIMIT + 1)
    except urllib.error.HTTPError as e:
        raise CheckError("HTTP status " + str(e.code) + "; check server routing and authorization.") from None
    except (urllib.error.URLError, TimeoutError):
        raise CheckError("HTTPS request failed; check DNS, TLS and server connectivity.") from None
    if len(raw) > LIMIT:
        raise CheckError("Response exceeds preflight safety limit.")
    try:
        result = json.loads(raw)
    except (ValueError, UnicodeError):
        raise CheckError("Response is not valid JSON.") from None
    if not isinstance(result, dict):
        raise CheckError("Expected a JSON object.")
    return result

def get_json(opener, url, method="GET", body=None, token=None, *, protocol=None):
    return exchange(opener, url, method, body, token, protocol=protocol)

def rpc(opener, endpoint, method, params, ident, token=None, *, protocol=None):
    request = {"jsonrpc": "2.0", "id": ident, "method": method, "params": params}
    result = get_json(opener, endpoint, "POST", request, token, protocol=protocol)
    if result.get("jsonrpc") != "2.0" or type(result.get("id")) is not type(ident) or result.get("id") != ident or "error" in result or "result" not in result:
        raise CheckError("MCP JSON-RPC response failed validation: " + method)
    if not isinstance(result["result"], dict):
        raise CheckError("Expected an MCP result object: " + method)
    return result["result"]

def check(endpoint, token=None):
    p = endpoint_parts(endpoint)
    origin = "https://" + p.netloc
    opener = urllib.request.build_opener(NoRedirect())
    resource = get_json(opener, origin + "/.well-known/oauth-protected-resource" + p.path)
    if resource.get("resource") != endpoint or resource.get("authorization_servers") != [origin]:
        raise CheckError("Protected resource metadata does not match endpoint/issuer.")
    auth = get_json(opener, origin + "/.well-known/oauth-authorization-server")
    if auth.get("issuer") != origin or "S256" not in auth.get("code_challenge_methods_supported", []):
        raise CheckError("OAuth issuer or PKCE metadata mismatch.")
    for key in ("authorization_endpoint", "token_endpoint"):
        value = urllib.parse.urlsplit(auth.get(key, ""))
        if value.scheme != "https" or value.netloc != p.netloc or value.username or value.password or value.fragment:
            raise CheckError("OAuth endpoint origin mismatch.")
    print("OK: HTTPS and protected-resource / authorization-server metadata")
    init = rpc(opener, endpoint, "initialize", {
        "protocolVersion": PROTOCOLS[0],
        "clientInfo": {"name": "wordpress-mcp-preflight", "version": "1.0"},
        "capabilities": {}
    }, 1)
    negotiated = init.get("protocolVersion")
    if negotiated not in PROTOCOLS or not isinstance(init.get("serverInfo"), dict):
        raise CheckError("MCP initialization failed.")
    exchange(opener, endpoint, "POST", {"jsonrpc": "2.0", "method": "notifications/initialized"},
             status=202, protocol=negotiated)
    listing = rpc(opener, endpoint, "tools/list", {}, 2, protocol=negotiated)
    tools = listing.get("tools", [])
    if not isinstance(tools, list):
        raise CheckError("Invalid tool listing.")
    names = {t["name"]: t for t in tools if isinstance(t, dict) and isinstance(t.get("name"), str)}
    if len(names) != len(tools) or "wp_site_info" not in names or any(n.startswith("wp_fleet_") for n in names):
        raise CheckError("Tool listing is invalid or not single-site.")
    file_tool = names.get("wp_import_chatgpt_image", {})
    metadata = file_tool.get("_meta")
    if not isinstance(metadata, dict) or metadata.get("openai/fileParams") != ["file"]:
        raise CheckError("Native ChatGPT file parameter metadata missing.")
    print("OK: MCP initialization, " + str(len(names)) + " unique tools and image file descriptor")
    if token:
        result = rpc(opener, endpoint, "tools/call", {"name": "wp_site_info", "arguments": {}}, 3, token, protocol=negotiated)
        if result.get("isError") is not False:
            raise CheckError("Authenticated read-only tool failed.")
        print("OK: authenticated read-only MCP tool call")
    else:
        print("SKIPPED: authenticated tool call (no token supplied)")
    print("This is an endpoint preflight, not a real ChatGPT browser consent or file transfer test.")

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("endpoint")
    parser.add_argument("--bearer", action="store_true", help="Prompt privately for an existing short-lived access token")
    args = parser.parse_args()
    try:
        endpoint_parts(args.endpoint)
        token = getpass.getpass("Existing OAuth access token: ") if args.bearer else None
        if args.bearer and not re.fullmatch(r"[A-Za-z0-9_-]{43}", token or ""):
            raise CheckError("Invalid access token format.")
        check(args.endpoint, token)
    except (CheckError, ValueError, TypeError) as e:
        print("FAILED:", str(e), file=sys.stderr)
        return 1
    return 0

if __name__ == "__main__":
    sys.exit(main())
