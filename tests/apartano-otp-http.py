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
                    headers = {"X-Ideal-App": "1", "Content-Type": "application/json"}
                    if request_origin is not None:
                        headers["Origin"] = request_origin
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
                        if route == "profile" and response.status == 200:
                            require("no-store" in response.headers.get("Cache-Control", ""), "profile is not cacheable")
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
                request("profile", expected=401)
                profile = request("profile", token=token, request_origin=None)[0]
                require(profile == {"name": "QA manager", "phone": manager}, "profile reads only authenticated account")
                request("profile", token=token, expected=(401, 403), request_origin="https://invalid.example")
                request("profile", {"name": "blocked change"}, token, expected=(401, 403), request_origin=None)
                request("profile", {"name": "blocked change"}, token, expected=(401, 403), request_origin="https://invalid.example")
                for invalid in [{"name": "   "}, {"name": "ا" * 81}, {"name": 9}, {"name": "fake", "phone": member}, {"name": "fake", "role": "manager"}]:
                    request("profile", invalid, token, expected=400)
                require(request("profile", token=token)[0] == profile, "invalid and foreign requests do not change the account")
                updated_manager_name = "مدیر آزمون"
                require(request("profile", {"name": updated_manager_name}, token)[0] == {"name": updated_manager_name, "phone": manager}, "owner can update only display name")
                require(request("profile", {"name": updated_manager_name}, token)[0]["name"] == updated_manager_name, "repeated same-name save is idempotent")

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
                require(request("profile", token=member_token)[0] == {"name": "QA resident", "phone": member}, "resident sees their own profile")
                request("profile", {"name": "ساکن آزمون"}, member_token)
                require(request("profile", token=token)[0] == {"name": updated_manager_name, "phone": manager}, "resident edit leaves manager account untouched")
                require(workspace(member_token) == member_workspace, "profile edit does not alter building permissions or financial projection")
                print("Profile owner-only read/edit, cross-origin rejection and stable building/role identity passed.")
                request("verify_code", {"phone": member, "invite": invite, "code": member_code}, expected=401)
                allow_resend(member)
                reused = send(member, invite=invite)
                request("verify_code", {"phone": member, "invite": invite, "code": reused}, expected=403)
                mutate(token, "membership", building, member=member, unit=unit, role="resident", grant=False)
                require(workspace(member_token) == [], "revocation removes visibility from an existing session")
                print("Invitation issuance, wrong phone, acceptance, replay, reuse and revocation passed.")

                # An invite may expire or be revoked after a valid code has
                # already been delivered. Neither operation may provision an
                # account, restore a revoked role or issue a session cookie.
                invite_expired = "09000001006"
                invite_revoked = "09000001007"
                invite_rotated = "09000001008"

                def issue_invite(phone, role="resident"):
                    result = mutate(token, "membership", building, member=phone, unit=unit, role=role, grant=True)
                    link = result.get("invite", "").split("#invite=")[-1]
                    require(link.startswith(f"{building}.{unit}.{role}."), "new pending invitation is scoped")
                    return link

                def no_delivery(phone, link):
                    captured.write_text("")
                    request("request_code", {"phone": phone, "invite": link})
                    require(not captured.read_text(), "invalid invitation for an unregistered phone delivers no OTP")

                def no_account(phone):
                    cli(f"if (false !== get_option('ideal_account_{phone}')) exit(1);")

                def reject_invite(phone, link, code):
                    _, cookies = request("verify_code", {"phone": phone, "invite": link, "code": code,
                                                         "name": "Rejected invitation"}, expected=403)
                    require(not cookies, "rejected invitation does not set a session cookie")
                    no_account(phone)
                    request("verify_code", {"phone": phone, "invite": link, "code": code}, expected=401)

                expired_link = issue_invite(invite_expired, "owner")
                expiry_code = send(invite_expired, invite=expired_link)
                # Change only the selected invitation timestamp in the isolated
                # fixture, not the OTP timeout or membership assignment.
                cli(f"global $wpdb; [$table]=ideal_tables(); "
                    f"$s=json_decode($wpdb->get_var($wpdb->prepare('SELECT snapshot FROM %i WHERE id=%s',$table,'{building}')),true); "
                    f"if (empty($s['invites']['app:{invite_expired}']['{unit}']['owner'])) exit(1); "
                    f"$s['invites']['app:{invite_expired}']['{unit}']['owner']['expires']=time()-1; "
                    f"if (1 !== $wpdb->update($table,array('snapshot'=>wp_json_encode($s)),array('id'=>'{building}'))) exit(1);")
                reject_invite(invite_expired, expired_link, expiry_code)
                allow_resend(invite_expired)
                no_delivery(invite_expired, expired_link)
                # Registering separately must not turn a pending/expired
                # invitation into an accepted membership.
                allow_resend(invite_expired)
                separate_signup = {"signup": True, "name": "QA independent account"}
                separate_token = verify(invite_expired, send(invite_expired, **separate_signup), **separate_signup)
                require(workspace(separate_token) == [], "expired pending owner grant is not activated by ordinary signup")

                revoked_link = issue_invite(invite_revoked)
                revoked_code = send(invite_revoked, invite=revoked_link)
                mutate(token, "membership", building, member=invite_revoked, unit=unit, role="resident", grant=False)
                reject_invite(invite_revoked, revoked_link, revoked_code)
                allow_resend(invite_revoked)
                no_delivery(invite_revoked, revoked_link)
                allow_resend(invite_revoked)
                revoked_token = verify(invite_revoked, send(invite_revoked, **separate_signup), **separate_signup)
                require(workspace(revoked_token) == [], "revoked pending grant is not restored by ordinary signup")

                previous_link = issue_invite(invite_rotated)
                previous_code = send(invite_rotated, invite=previous_link)
                fresh_link = issue_invite(invite_rotated)
                require(previous_link != fresh_link, "reissuing invitation rotates its token")
                reject_invite(invite_rotated, previous_link, previous_code)
                allow_resend(invite_rotated)
                no_delivery(invite_rotated, previous_link)
                allow_resend(invite_rotated)
                fresh_code = send(invite_rotated, invite=fresh_link)
                fresh_token = verify(invite_rotated, fresh_code, invite=fresh_link, name="QA reissued resident")
                fresh_workspace = workspace(fresh_token)
                require(len(fresh_workspace) == 1 and fresh_workspace[0]["id"] == building
                        and not fresh_workspace[0].get("canManage") and
                        [u["id"] for u in fresh_workspace[0]["units"]] == [unit],
                        "only the newly issued invitation activates its scoped role")
                require(workspace(separate_token) == [] and workspace(revoked_token) == [],
                        "accepting a new invitation cannot activate others")
                print("Pending invitation expiry, revocation before acceptance, independent signup isolation and token reissue passed.")

                # The same signed-in account may manage one building and be a
                # resident of another. Switching the navigation context must
                # never turn the resident assignment into manager authority.
                own_building = uid()
                own_floor = uid()
                request("workspace", {"type": "building_create", "id": own_building,
                                      "title": "QA own building"}, fresh_token)
                request("workspace", {"type": "floor_save", "building": own_building, "id": own_floor,
                                      "title": "QA own floor"}, fresh_token)
                mixed = {b["id"]: b for b in workspace(fresh_token)}
                require(set(mixed) == {building, own_building}
                        and mixed[own_building].get("canManage") is True
                        and not mixed[building].get("canManage")
                        and mixed[building]["units"][0]["roles"] == ["resident"],
                        "one identity has distinct authorized roles in distinct buildings")
                request("workspace", {"type": "floor_save", "building": building, "id": uid(),
                                      "title": "Unauthorized floor"}, fresh_token, expected=403)
                require({b["id"]: b for b in workspace(fresh_token)} == mixed,
                        "resident role cannot borrow manager authority from own building")
                print("Mixed manager and resident account retains building-specific authority.")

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
                request("profile", token=token, expected=401)
                require(request("profile", token=new_token)[0] == {"name": updated_manager_name, "phone": manager}, "name change persists across login")
                require([b["id"] for b in workspace(new_token)] == [building], "rotated session works")
                _, cleared = request("signout", {}, new_token)
                require(any("ideal_session=" in header and ("Max-Age=0" in header or "max-age=0" in header.lower()) for header in cleared),
                        "logout expires the session cookie")
                workspace(new_token, expected=401)
                request("profile", {"name": "expired"}, new_token, expected=401)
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
