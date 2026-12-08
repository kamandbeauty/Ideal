import importlib.util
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
        def fake(opener, url, method="GET", body=None, token=None):
            calls.append((url, method, body, token))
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
        with patch.object(m, "get_json", side_effect=fake):
            m.check(self.endpoint, "x"*43)
        self.assertEqual(len(calls), 5)
        self.assertEqual(sum(call[3] is not None for call in calls), 1)
        self.assertTrue(all(call[0].startswith("https://example.test/") for call in calls))

if __name__ == "__main__":
    unittest.main()
