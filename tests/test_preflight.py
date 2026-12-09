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

if __name__ == "__main__":
    unittest.main()
