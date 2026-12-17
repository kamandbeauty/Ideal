#!/usr/bin/env python3
"""Exercise the actual WordPress OTP and invitation REST endpoints over HTTP.

Only a disposable local WP installation is supported. Provider traffic is
intercepted by the test-only MU plugin; no messages or credentials leave CI.
"""
import hashlib
import http.client
from http.cookies import SimpleCookie
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import uuid

wp = Path(sys.argv[1]).resolve()
fixture = Path(__file__).with_name("apartano-wp-otp-provider.php")
origin = "http://localhost"


def require(condition, label):
    if not condition:
        raise AssertionError(label)


def cli(code):
    subprocess.run(["wp", f"--path={wp}", "eval", code], check=True,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def uid():
    return str(uuid.uuid4())


with tempfile.TemporaryDirectory(prefix="apartano-otp-private-") as work:
    private = Path(work)
    captured = private / "delivery.json"
    captured.touch(mode=0o600)
    env = dict(os.environ, APARTANO_QA_OTP_FILE=str(captured))
    # Refuse to install even the test fixture on anything but local WordPress.
    cli("if ('local' !== wp_get_environment_type() || 'localhost' !== wp_parse_url(home_url(), PHP_URL_HOST)) { exit(1); }")
    mu = wp / "wp-content" / "mu-plugins"
    mu.mkdir(exist_ok=True)
    plugin = mu / "apartano-qa-otp-provider.php"
    require(not plugin.exists(), "test transport must not overwrite an existing plugin")
    shutil.copyfile(fixture, plugin)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    try:
        with (private / "server.log").open("w") as log:
            server = subprocess.Popen(["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}", "-t", str(wp)],
                                      env=env, stdout=log, stderr=log)
            try:
                def request(route, data=None, token=None, expected=200, request_origin=origin):
                    headers = {"X-Ideal-App": "1", "Origin": request_origin, "Content-Type": "application/json"}
                    if token:
                        # Secure cookies are normally transmitted only over TLS.
                        # This isolated HTTP fixture explicitly sends the cookie
                        # after independently verifying all its security flags.
                        headers["Cookie"] = "ideal_session=" + token
                    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=15)
                    try:
                        conn.request("GET" if data is None else "POST",
                                     "/?rest_route=/ideal/v1/" + route,
                                     body=None if data is None else json.dumps(data), headers=headers)
                        response = conn.getresponse()
                        body = response.read()
                        statuses = (expected,) if isinstance(expected, int) else expected
                        require(response.status in statuses, f"{route}: expected {statuses}, received HTTP {response.status}")
                        cookies = response.headers.get_all("Set-Cookie", [])
                        return json.loads(body), cookies
                    finally:
                        conn.close()

                for _ in range(100):
                    try:
                        request("workspace", expected=401)
                        break
                    except (ConnectionError, OSError):
                        time.sleep(0.1)
                else:
                    raise RuntimeError("local WordPress HTTP server failed to start")

                def send(phone, **fields):
                    captured.write_text("")
                    request("request_code", {"phone": phone, **fields})
                    delivery = json.loads(captured.read_text())
                    require(delivery["phone"] == phone and re.fullmatch(r"[0-9]{6}", delivery["code"]),
                            "provider receives a six-digit code for the requested phone")
                    return delivery["code"]

                def verify(phone, code, **fields):
                    _, cookies = request("verify_code", {"phone": phone, "code": code, **fields})
                    session = None
                    for header in cookies:
                        jar = SimpleCookie()
                        jar.load(header)
                        if "ideal_session" in jar and re.fullmatch(r"[a-f0-9]{64}", jar["ideal_session"].value):
                            session = jar["ideal_session"]
                    require(session is not None, "successful verification emits a new session cookie")
                    require(session["secure"] and session["httponly"] and session["samesite"].lower() == "strict"
                            and session["path"] == "/" and session["expires"], "session cookie security attributes")
                    return session.value

                def workspace(token, expected=200):
                    return request("workspace", token=token, expected=expected)[0]

                def mutate(token, operation, building=None, **data):
                    payload = {"type": operation, "id": uid(), **data}
                    if building:
                        payload["building"] = building
                    return request("workspace", payload, token)[0]

                def allow_resend(phone):
                    cli(f"delete_transient('ideal_send_{phone}');")  # simulate elapsed one-minute window

                def wrong(code):
                    return "000000" if code != "000000" else "111111"

                manager = "09000001001"
                member = "09000001002"
                expired = "09000001003"
                blocked = "09000001004"
                outsider = "09000001005"
                signup = {"signup": True, "name": "QA manager"}
                captured.write_text("")
                request("request_code", {"phone": manager, **signup}, expected=(401, 403), request_origin="https://invalid.example")
                require(not captured.read_text(), "cross-origin OTP request cannot send")
                code = send(manager, **signup)
                request("request_code", {"phone": manager, **signup}, expected=429)
                request("verify_code", {"phone": manager, "code": wrong(code), **signup}, expected=401)
                token = verify(manager, code, **signup)
                request("verify_code", {"phone": manager, "code": code, **signup}, expected=401)
                require(workspace(token) == [], "new manager cannot see unrelated buildings")
                print("OTP signup, origin check, resend limit, wrong code, replay and secure cookie passed.")

                building = uid()
                floor = uid()
                unit = uid()
                request("workspace", {"type": "building_create", "id": building, "title": "QA OTP building"}, token)
                request("workspace", {"type": "floor_save", "building": building, "id": floor, "title": "QA floor"}, token)
                request("workspace", {"type": "unit_save", "building": building, "id": unit, "floor": floor,
                                      "title": "1", "area": 70}, token)
                require([b["id"] for b in workspace(token)] == [building], "new manager sees only own building")
                grant = mutate(token, "membership", building, member=member, unit=unit, role="resident", grant=True)
                invite = grant.get("invite", "").split("#invite=")[-1]
                require(invite.startswith(building + "." + unit + ".resident."), "new member receives scoped invitation")
                captured.write_text("")
                request("request_code", {"phone": outsider, "invite": invite})
                require(not captured.read_text(), "invitation does not authorize another mobile number")
                request("verify_code", {"phone": outsider, "invite": invite, "code": "123456"}, expected=401)
                member_code = send(member, invite=invite, name="QA resident")
                member_token = verify(member, member_code, invite=invite, name="QA resident")
                member_workspace = workspace(member_token)
                require(len(member_workspace) == 1 and member_workspace[0]["id"] == building
                        and not member_workspace[0].get("canManage") and
                        [u["id"] for u in member_workspace[0]["units"]] == [unit],
                        "accepted invite scopes resident to only assigned building/unit")
                request("verify_code", {"phone": member, "invite": invite, "code": member_code}, expected=401)
                allow_resend(member)
                reused = send(member, invite=invite)
                request("verify_code", {"phone": member, "invite": invite, "code": reused}, expected=403)
                mutate(token, "membership", building, member=member, unit=unit, role="resident", grant=False)
                require(workspace(member_token) == [], "revocation removes visibility from an existing session")
                print("Invitation issuance, wrong phone, acceptance, replay, reuse and revocation passed.")

                expired_code = send(expired, **signup)
                cli(f"$k='ideal_otp_{expired}'; $v=get_transient($k); if (!is_array($v)) exit(1); $v['expires']=time()-1; set_transient($k,$v,300);")
                request("verify_code", {"phone": expired, "code": expired_code, **signup}, expected=401)
                blocked_code = send(blocked, **signup)
                for attempt in range(5):
                    request("verify_code", {"phone": blocked, "code": wrong(blocked_code), **signup},
                            expected=401 if attempt < 4 else 429)
                allow_resend(blocked)
                request("request_code", {"phone": blocked, **signup}, expected=429)
                request("verify_code", {"phone": blocked, "code": blocked_code, **signup}, expected=429)
                print("Expired challenge and five-attempt daily lock on both endpoints passed.")

                allow_resend(manager)
                login_code = send(manager)
                # Send the previous cookie to emulate login on the same device.
                _, rotated_headers = request("verify_code", {"phone": manager, "code": login_code}, token)
                new_token = None
                for header in rotated_headers:
                    jar = SimpleCookie()
                    jar.load(header)
                    if "ideal_session" in jar and re.fullmatch(r"[a-f0-9]{64}", jar["ideal_session"].value):
                        new_token = jar["ideal_session"].value
                require(new_token and new_token != token, "login rotates the old session token")
                workspace(token, expected=401)
                require([b["id"] for b in workspace(new_token)] == [building], "rotated session works")
                _, cleared = request("signout", {}, new_token)
                require(any("ideal_session=" in header and ("Max-Age=0" in header or "max-age=0" in header.lower()) for header in cleared),
                        "logout expires the session cookie")
                workspace(new_token, expected=401)
                allow_resend(manager)
                last = verify(manager, send(manager))
                key = "ideal_s_" + hashlib.sha256(last.encode()).hexdigest()
                cli(f"update_option('_transient_timeout_{key}',time()-1);")
                workspace(last, expected=401)
                print("Existing login, session rotation, logout and server-side session expiry passed.")
                print("Apartano real WordPress HTTP OTP lifecycle passed; provider simulated.")
            finally:
                server.terminate()
                server.wait(timeout=10)
    finally:
        plugin.unlink(missing_ok=True)
