#!/usr/bin/env python3
"""CI-only local TLS servers; no internet endpoints."""
import http.server
import ssl
import sys
import threading
import time

class Handler(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        side = self.server.server_address[0]
        print(side + " " + self.path, flush=True)
        if self.path == "/redirect":
            self.send_response(302)
            self.send_header("Location", "https://127.0.0.1/private")
            self.end_headers()
            return
        body = (b"x" * (5 * 1024 * 1024 + 1) if self.path == "/large"
                else (b"PUBLIC-PIN" if side == "93.184.216.34" else b"PRIVATE"))
        self.send_response(200)
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        try:
            self.wfile.write(body)
        except (BrokenPipeError, ConnectionResetError, ssl.SSLError):
            pass
    def log_message(self, *_):
        pass

ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
ctx.load_cert_chain(sys.argv[1], sys.argv[2])
for ip in ("93.184.216.34", "127.0.0.1"):
    server = http.server.ThreadingHTTPServer((ip, 443), Handler)
    server.socket = ctx.wrap_socket(server.socket, server_side=True)
    threading.Thread(target=server.serve_forever, daemon=True).start()
print("READY", flush=True)
while True:
    time.sleep(1)
