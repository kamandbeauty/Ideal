import importlib.util
from email.message import Message
from io import BytesIO
from unittest.mock import Mock
from pathlib import Path
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location("check_mcp", Path(__file__).resolve().parents[1] / "ops" / "check-mcp.py")
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)

class PreflightTests(unittest.TestCase):
    endpoint = "https://example.test/wp-json/wp-mcp/v1/mcp"

    def test_bad_endpoints(self):
        for url in [
            "http://example.test/wp-json/wp-mcp/v1/mcp",
            "https://u:p@example.test/wp-json/wp-mcp/v1/mcp",
            self.endpoint + "?token=123",
            self.endpoint + "#fragment",
            "https://example.test:444/wp-json/wp-mcp/v1/mcp",
            "https://example.test/other",
        ]:
            with self.subTest(url=url), self.assertRaises(m.CheckError):
                m.endpoint_parts(url)

    def test_no_redirect(self):
        with self.assertRaises(m.CheckError):
            m.NoRedirect().redirect_request(None, None, 302, "", {}, "https://other.test")

    def test_read_only(self):
        calls = []
        def fake(opener, url, method="GET", body=None, token=None, *, protocol=None):
            calls.append((url, method, body, token, protocol))
            if url.endswith("/.well-known/oauth-authorization-server"):
                return {"issuer":"https://example.test","code_challenge_methods_supported":["S256"],"authorization_endpoint":"https://example.test/wp-admin/admin-post.php?action=wp_mcp_authorize","token_endpoint":"https://example.test/wp-json/wp-mcp/v1/oauth-token"}
            if "/.well-known/oauth-protected-resource" in url:
                return {"resource":self.endpoint,"authorization_servers":["https://example.test"]}
            if body["method"] == "initialize":
                result = {"protocolVersion":"2025-11-25","serverInfo":{"name":"fixture"}}
            elif body["method"] == "tools/list":
                result = {"tools":[{"name":"wp_site_info"},{"name":"wp_import_chatgpt_image","_meta":{"openai/fileParams":["file"]}}]}
            else:
                self.assertEqual(body["params"]["name"], "wp_site_info")
                result = {"isError":False}
            return {"jsonrpc":"2.0","id":body["id"],"result":result}
        with patch.object(m, "get_json", side_effect=fake), patch.object(m, "exchange") as notify:
            m.check(self.endpoint, "x"*43)
        self.assertEqual(notify.call_args.args[1:], (self.endpoint, "POST", {
            "jsonrpc": "2.0", "method": "notifications/initialized",
        }))
        self.assertEqual(notify.call_args.kwargs, {"status": 202, "protocol": "2025-11-25"})
        self.assertEqual(len(calls), 5)
        self.assertEqual([call[4] for call in calls], [None, None, None, "2025-11-25", "2025-11-25"])
        self.assertEqual(sum(call[3] is not None for call in calls), 1)
        self.assertTrue(all(call[0].startswith("https://example.test/") for call in calls))

    def test_strict_rpc_response(self):
        for response in [
            {"jsonrpc": "2.0", "id": True, "result": {}},
            {"jsonrpc": "2.0", "id": 1, "result": []},
        ]:
            with patch.object(m, "get_json", return_value=response), self.assertRaises(m.CheckError):
                m.rpc(None, self.endpoint, "ping", {}, 1)

    def test_wire_status_type_and_empty_notification_body(self):
        for status, media, payload, expected, accepted in [
            (202, "application/json", b"", 202, True),
            (202, "application/json", b"null", 202, False),
            (200, "application/json", b"{}", 202, False),
            (200, "application/json; charset=UTF-8", b"{}", 200, True),
            (200, "text/html", b"{}", 200, False),
        ]:
            headers = Message()
            headers["Content-Type"] = media
            class Reply(BytesIO):
                pass
            response = Reply(payload)
            response.status, response.headers = status, headers
            opener = Mock()
            opener.open.return_value = response
            with self.subTest(status=status, media=media, payload=payload):
                kwargs = {"status": expected, "protocol": "2025-11-25"}
                if accepted:
                    m.exchange(opener, self.endpoint, "POST", {"jsonrpc": "2.0"}, **kwargs)
                    self.assertEqual(opener.open.call_args.args[0].get_header("Mcp-protocol-version"), "2025-11-25")
                else:
                    with self.assertRaises(m.CheckError):
                        m.exchange(opener, self.endpoint, "POST", {"jsonrpc": "2.0"}, **kwargs)

    def test_modern_read_only_and_negative_routing(self):
        def fake(opener, url, method, body, token, **kwargs):
            self.assertEqual(url, self.endpoint)
            self.assertEqual(method, "POST")
            self.assertEqual(kwargs["protocol"], m.MODERN)
            self.assertEqual(body["params"]["_meta"], {
                m.META_PREFIX + "protocolVersion": m.MODERN,
                m.META_PREFIX + "clientCapabilities": {},
            })
            if body["id"] == "wrong-header":
                self.assertEqual(kwargs["mcp_method"], "tools/list")
                self.assertEqual(kwargs["status"], 400)
                return {"jsonrpc": "2.0", "id": body["id"], "error": {"code": -32020}}
            self.assertEqual(kwargs["mcp_method"], body["method"])
            result = {"resultType": "complete", "_meta": {
                m.META_PREFIX + "serverInfo": {"name": "fixture", "version": "1"},
            }}
            if body["method"] == "server/discover":
                result.update(supportedVersions=[m.MODERN], capabilities={})
            elif body["method"] == "tools/list":
                result["tools"] = [{"name": "wp_site_info"}]
            elif body["method"] == "prompts/list":
                result["prompts"] = []
            elif body["method"] == "resources/list":
                result["resources"] = []
            elif body["method"] == "tools/call":
                self.assertEqual(kwargs["mcp_name"], "wp_site_info")
                self.assertEqual(token, "x" * 43)
                result["isError"] = False
            if body["method"] != "tools/call":
                self.assertIsNone(token)
                self.assertIsNone(kwargs["mcp_name"])
            return {"jsonrpc": "2.0", "id": body["id"], "result": result}
        with patch.object(m, "exchange", side_effect=fake) as exchange:
            m.check_modern(None, self.endpoint, "x" * 43)
        self.assertEqual(exchange.call_count, 7)

    def test_modern_rejects_bad_envelopes(self):
        identity = {m.META_PREFIX + "serverInfo": {"name": "fixture", "version": "1"}}
        for payload in [
            {"jsonrpc": "2.0", "id": True, "result": {"resultType": "complete", "_meta": identity}},
            {"jsonrpc": "2.0", "id": 1, "result": {"resultType": "pending", "_meta": identity}},
            {"jsonrpc": "2.0", "id": 1, "result": {"resultType": "complete", "_meta": {}}},
            {"jsonrpc": "2.0", "id": 1, "result": {}, "error": {"code": -32020}},
        ]:
            with self.subTest(payload=payload), patch.object(m, "exchange", return_value=payload):
                with self.assertRaises(m.CheckError):
                    m.modern_rpc(None, self.endpoint, "ping", {}, 1)
        with patch.object(m, "exchange", return_value={"jsonrpc": "2.0", "id": 1, "error": {"code": -32602}}):
            with self.assertRaises(m.CheckError):
                m.modern_rpc(None, self.endpoint, "ping", {}, 1, status=400, error_code=-32020)

    def test_expected_http_error_is_bounded_json(self):
        for status, media, payload, expected, accepted in [
            (400, "application/json", b'{"error":{"code":-32020}}', 400, True),
            (400, "text/html", b"<html>", 400, False),
            (401, "application/json", b"{}", 400, False),
            (400, "application/json", b"{}", 200, False),
            (400, "application/json", b"x" * (m.LIMIT + 1), 400, False),
        ]:
            headers = Message()
            headers["Content-Type"] = media
            opener = Mock()
            opener.open.side_effect = m.urllib.error.HTTPError(
                self.endpoint, status, "fixture", headers, BytesIO(payload))
            with self.subTest(status=status, media=media, expected=expected):
                kwargs = {"status": expected, "protocol": m.MODERN,
                          "mcp_method": "ping", "mcp_name": "example"}
                if accepted:
                    result = m.exchange(opener, self.endpoint, "POST", {"jsonrpc": "2.0"}, **kwargs)
                    self.assertEqual(result["error"]["code"], -32020)
                    request = opener.open.call_args.args[0]
                    self.assertEqual(request.get_header("Mcp-method"), "ping")
                    self.assertEqual(request.get_header("Mcp-name"), "example")
                else:
                    with self.assertRaises(m.CheckError):
                        m.exchange(opener, self.endpoint, "POST", {"jsonrpc": "2.0"}, **kwargs)

if __name__ == "__main__":
    unittest.main()
