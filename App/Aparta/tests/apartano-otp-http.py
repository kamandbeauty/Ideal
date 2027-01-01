#!/usr/bin/env python3
"""Exercise the actual WordPress OTP and invitation REST endpoints over HTTP.

Only a disposable local WP installation is supported. Provider traffic is
intercepted by the test-only MU plugin; no messages or credentials leave CI.
"""
import base64
from datetime import datetime, timedelta
import gzip
import hashlib
import http.client
from http.cookies import SimpleCookie
import json
import os
from pathlib import Path
import re
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
import time
import uuid
import zlib
from zoneinfo import ZoneInfo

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


def admin_browser_restore(clone, private, command):
    """Run only on the newly restored local clone, after database equality checks."""
    require(re.fullmatch(rb"apartano_archive_ci_[0-9a-f]{16}",
                         command(clone, "db", "query", "SELECT DATABASE()", "--skip-column-names", "--batch").strip()),
            "admin checks require disposable clone")
    deps = private / "browser-tools"
    subprocess.run([sys.executable, "-m", "pip", "install", "--quiet", "--target", str(deps),
                    "playwright==1.51.0"], check=True, timeout=120)
    sys.path.insert(0, str(deps))
    from playwright.sync_api import sync_playwright
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    local = f"http://127.0.0.1:{port}"
    for option in ("siteurl", "home"):
        command(clone, "option", "update", option, local)
    for constant in ("DISABLE_WP_CRON", "WP_HTTP_BLOCK_EXTERNAL"):
        command(clone, "config", "set", constant, "true", "--raw")
    password = uuid.uuid4().hex
    command(clone, "eval", """
        foreach (array('administrator','subscriber') as $role) {
            $id = wp_insert_user(array('user_login'=>'qa_'.$role, 'role'=>$role,
                'user_pass'=>getenv('LOCAL_QA_PASS'), 'user_email'=>$role.'@example.invalid'));
            if (is_wp_error($id)) {exit(1);}
        }
    """, extra={"LOCAL_QA_PASS": password})
    building = json.loads(Path(os.environ["APARTANO_QA_RECEIPT_FIXTURE"]).read_text())["building"]
    server = subprocess.Popen(["php", "-S", f"127.0.0.1:{port}", "-t", str(clone)],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        with sync_playwright() as runtime:
            browser = runtime.chromium.launch(executable_path=shutil.which("google-chrome") or shutil.which("chromium"))
            for role in ("administrator", "subscriber"):
                page = browser.new_page(viewport={"width": 1366, "height": 900})
                page.set_default_timeout(12000)
                page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(local + "/") else route.abort())
                page.goto(local + "/wp-login.php")
                page.fill("#user_login", "qa_" + role)
                page.fill("#user_pass", password)
                with page.expect_navigation(wait_until="load"):
                    page.click("#wp-submit")
                page.wait_for_selector("body.wp-admin")
                base = local + "/wp-admin/admin.php?page=ideal-"
                if role == "subscriber":
                    for suffix in ("backup", "plans", "directory", "directory&view=accounts",
                                   "directory&activity=" + building + "&archive=0"):
                        response = page.goto(base + suffix)
                        require(response.status == 403, "subscriber must be denied " + suffix.split("&")[0])
                    page.close()
                    print("Authenticated subscriber denied all five admin views.")
                    continue
                page.goto(base + "backup")
                page.select_option('select[name="frequency"]', "weekly")
                page.select_option('select[name="keep"]', "7")
                page.click("#ideal_backup_save")
                page.get_by_text("تنظیمات ذخیره شد.", exact=True).wait_for()
                page.reload()
                require(page.input_value('select[name="frequency"]') == "weekly" and
                        page.input_value('select[name="keep"]') == "7", "admin policy persisted")
                for width in (320, 390, 1366):
                    page.set_viewport_size({"width": width, "height": 850})
                    for suffix, label in (("backup", "پشتیبان‌گیری پایگاه داده"),
                                          ("plans", "گزارش عضویت و مبالغ ثبت‌شده"),
                                          ("directory&view=accounts", "حساب‌های ثبت‌شده آپارتانو"),
                                          ("directory", "کاربران و نقش‌های ساختمان"),
                                          ("directory&activity=" + building, "دفتر رویدادها"),
                                          ("directory&activity=" + building + "&archive=0", "بایگانی تأییدیه‌ها")):
                        response = page.goto(base + suffix)
                        require(response.status == 200 and label in page.locator("#wpbody-content").inner_text(),
                                "missing admin view " + label)
                        excess = page.evaluate("document.documentElement.scrollWidth - innerWidth")
                        require(excess <= 1, f"admin overflow {label} at {width}: {excess}")
                    older = page.get_by_text("تأییدیه‌های قدیمی‌تر", exact=True)
                    target = older.get_attribute("href")
                    require(target.startswith(base) and re.search(r"&archive=[1-9][0-9]*$", target),
                            "archive link must point to a positive cursor")
                    rows = page.locator('#wpbody-content [role="region"] tbody tr')
                    require(rows.count() == 50, "first archive page must be full")
                    boundary = rows.last.inner_text()
                    with page.expect_navigation(url=target, wait_until="load"):
                        older.click()
                    rows.first.wait_for()
                    require(rows.first.inner_text() != boundary and rows.count() > 0,
                            "archive next page navigation")
                    print("Authenticated WordPress admin views passed at", width, flush=True)
                page.close()
            browser.close()
    finally:
        server.terminate()
        server.wait(timeout=10)


def populated_archive_restore(private):
    """Round-trip the current synthetic database before starting the HTTP server."""
    def command(root, *args, extra=None):
        task = subprocess.run(
            ["wp", f"--path={root}", *args], env=dict(os.environ, **(extra or {})),
            stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=120,
        )
        # Never put database output, fixture data or connection details into logs.
        require(task.returncode == 0, "archive drill failed at " + " ".join(args[:2]))
        return task.stdout

    def query(root, sql):
        return command(root, "db", "query", sql, "--batch", "--skip-column-names")

    def snapshot(root):
        result = {}
        for table, order in (("buildings", "id"), ("events", "seq"),
                             ("private_images", "building,id"), ("receipt_archive", "building,seq")):
            rows = query(root, f"SELECT * FROM wp_ideal_{table} ORDER BY {order}")
            require(rows.strip(), "empty fixture table: " + table)
            result[table] = hashlib.sha256(rows).digest()
        bounds = query(root, "SELECT building, COUNT(*), MIN(seq), MAX(seq) "
                       "FROM wp_ideal_receipt_archive GROUP BY building ORDER BY building")
        require(any(int(line.split(b"\t")[1]) >= 51 for line in bounds.splitlines()),
                "archive must include a second page before backup")
        result["archive boundaries"] = bounds
        return result

    require(command(wp, "config", "get", "DB_NAME").strip() == b"apartano_restore_ci",
            "expected the disposable CI database")
    require(command(wp, "config", "get", "DB_HOST").strip() == b"127.0.0.1",
            "archive drill requires local MySQL")
    source = snapshot(wp)
    backup = private / "candidate.sql"
    runner = Path(__file__).resolve().parents[1] / "scripts" / "apartano-backup.py"
    vault = private / "vault"
    vault.mkdir(mode=0o700)

    def invoke(*args, environment=None, success=True):
        task = subprocess.run([sys.executable, str(runner), "--wp", str(wp),
                               "--private-dir", str(vault), *args], env=environment,
                              stderr=subprocess.PIPE, timeout=150)
        require((task.returncode == 0) == success, "unexpected worker status")

    def archives():
        return sorted(vault.glob("apartano-*.sql.gz"))

    cli("""require_once ABSPATH . 'wp-admin/includes/template.php';
        wp_set_current_user(0);
        ob_start(); ideal_backup_page();
        if (ob_get_clean() !== '') {exit(1);}
        wp_set_current_user(1);
        $_REQUEST['_wpnonce'] = wp_create_nonce('ideal_backup_policy');
        $_POST = ['ideal_backup_save'=>'1','frequency'=>'daily','keep'=>'3'];
        ob_start(); ideal_backup_page(); ob_end_clean();
        $_POST['keep'] = '1';
        ob_start(); ideal_backup_page(); ob_end_clean();
        if (get_option('ideal_backup_policy')['keep'] !== 3) {exit(1);}""")
    invoke()
    require(len(archives()) == 1, "initial scheduled archive")
    original = archives()[0]
    invoke()
    require(archives() == [original], "early tick must skip export")
    untouched = vault / "unmanaged.sql.gz"
    untouched.write_bytes(b"untouched")
    for _ in range(2):
        command(wp, "option", "update", "ideal_backup_status", '{"heartbeat":0}', "--format=json")
        invoke()
    mirror = private / "mirror"
    keyring = private / "qa-keyring"
    for folder in (mirror, keyring):
        folder.mkdir(mode=0o700)
    gpg_env = dict(os.environ, GNUPGHOME=str(keyring))
    gpg = ["gpg", "--batch", "--pinentry-mode", "loopback", "--passphrase", ""]
    try:
        subprocess.run(gpg + ["--quick-generate-key", "Apartano QA <qa@example.invalid>",
                              "default", "default", "1d"], env=gpg_env, check=True, capture_output=True)
        keys = subprocess.check_output(gpg + ["--with-colons", "--list-keys"],
                                       env=gpg_env, stderr=subprocess.DEVNULL, text=True)
        fingerprint = next(line.split(":")[9] for line in keys.splitlines() if line.startswith("fpr:"))
        command(wp, "option", "update", "ideal_backup_status", '{"heartbeat":0}', "--format=json")
        invoke("--mirror-dir", str(mirror), "--recipient", "0" * 40, environment=gpg_env, success=False)
        require(len(archives()) == 4 and original.exists() and not list(mirror.iterdir()),
                "failed mirror preserves previous backups without leaking SQL")
        command(wp, "option", "update", "ideal_backup_status", '{"heartbeat":0}', "--format=json")
        invoke("--mirror-dir", str(mirror), "--recipient", fingerprint, environment=gpg_env)
        copies = list(mirror.iterdir())
        require(len(copies) == 1 and copies[0].suffix == ".gpg", "only encrypted bytes reach mirror")
        recovered = subprocess.check_output(gpg + ["--decrypt", str(copies[0])],
                                            env=gpg_env, stderr=subprocess.DEVNULL)
        require(recovered == archives()[-1].read_bytes(), "encrypted copy decrypts byte-for-byte")
        print("Encrypted mirror passed: missing key, no premature pruning, exact recovery.")
    finally:
        subprocess.run(["gpgconf", "--kill", "gpg-agent"], env=gpg_env, check=False)
    require(len(archives()) == 3 and not original.exists() and untouched.read_bytes() == b"untouched",
            "rotation preserves unrelated files and retains three completed archives")
    command(wp, "option", "update", "ideal_backup_policy",
            '{"frequency":"off","keep":3}', "--format=json")
    previous = archives()
    invoke()
    require(archives() == previous, "off keeps all existing backups")
    backup.write_bytes(gzip.decompress(recovered))
    print("Scheduled backup passed: admin scope, invalid policy, early tick, off and rotation.")
    require(backup.stat().st_size > 0, "empty candidate backup")
    # Keep the original wp-config.php, including salts, intact in the source installation.
    clone = private / "restored-wordpress"
    shutil.copytree(wp, clone)
    name = "apartano_archive_ci_" + uuid.uuid4().hex[:16]
    command(clone, "config", "set", "DB_NAME", name)
    require(command(clone, "config", "get", "DB_NAME").strip() == name.encode(),
            "clone must target the isolated database")
    query(wp, f"CREATE DATABASE `{name}`")
    try:
        command(clone, "db", "import", str(backup))
        require(query(clone, "SELECT DATABASE()").strip() == name.encode(),
                "unexpected restore target")
        require(snapshot(clone) == source, "candidate table or archive boundary mismatch")
        smoke = Path(__file__).with_name("apartano-wp-local-smoke.php").resolve()
        evidence = command(clone, "eval-file", str(smoke), extra={
            "APARTANO_QA_VERIFY_RECEIPT": "1", "APARTANO_QA_POPULATED_RESTORE": "1",
        })
        require(b"Populated archive restore: exact replay" in evidence,
                "post-restore assertions did not run")
        require(snapshot(clone) == source, "post-restore replay changed building data")
        admin_browser_restore(clone, private, command)
        require(snapshot(wp) == source, "restore changed the source fixture")
    finally:
        query(wp, f"DROP DATABASE `{name}`")
        backup.unlink(missing_ok=True)
    print("Populated archive restore passed: four tables, per-building bounds, "
          "replay, conflict, private image access, pagination and source isolation.")


with tempfile.TemporaryDirectory(prefix="apartano-otp-private-") as work:
    private = Path(work)
    captured = private / "delivery.json"
    captured.touch(mode=0o600)
    env = dict(os.environ, APARTANO_QA_OTP_FILE=str(captured))
    # Refuse to install even the test fixture on anything but local WordPress.
    cli("if ('local' !== wp_get_environment_type() || 'localhost' !== wp_parse_url(home_url(), PHP_URL_HOST)) { exit(1); }")
    if os.environ.get("GITHUB_ACTIONS") == "true" and os.environ.get("APARTANO_QA_RECEIPT_FIXTURE"):
        populated_archive_restore(private)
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

                # A co-manager can act only for the assigned building. The
                # central administration route must remain unavailable to app users.
                def central_manager_access(phone, grant, nonce=True, expected=200, transfer=None):
                    body = json.dumps(transfer or {"type": "manager_access", "building": building, "id": uid(),
                                       "member": phone, "name": "QA additional manager", "grant": grant})
                    cli("$admins=get_users(array('role'=>'administrator','fields'=>'ID','number'=>1)); "
                        "if (!$admins) exit(1); wp_set_current_user((int)$admins[0]); "
                        "$req=new WP_REST_Request('POST','/ideal/v1/workspace'); "
                        "$req->set_header('Content-Type','application/json'); "
                        + ("$req->set_header('X-WP-Nonce',wp_create_nonce('wp_rest')); " if nonce else "")
                        + f"$req->set_body('{body}'); $res=rest_do_request($req); "
                        + f"if ({expected} !== $res->get_status()) exit(1);")

                request("workspace", {"type": "manager_access", "id": uid(), "building": building,
                                      "member": invite_expired, "grant": True, "name": "Denied"}, token, expected=403)
                central_manager_access(invite_expired, True, nonce=False, expected=403)
                require(workspace(separate_token) == [], "a denied manager assignment changes no access")
                grant_request = {"type": "manager_access", "building": building, "id": uid(),
                                 "member": invite_expired, "name": "QA additional manager", "grant": True}
                central_manager_access(None, None, transfer=grant_request)
                co_workspace = workspace(separate_token)
                require(len(co_workspace) == 1 and co_workspace[0]["id"] == building
                        and co_workspace[0].get("canManage") is True
                        and "additional_managers" not in co_workspace[0] and "app_manager" not in co_workspace[0],
                        "central grant authorizes only the assigned building and hides central control data")
                co_floor = uid()
                mutate(separate_token, "floor_save", building, id=co_floor, title="QA additional manager floor")
                require(any(f["id"] == co_floor for f in workspace(token)[0]["floors"]),
                        "co-manager has actual management write access")
                for denied in [
                    {"type": "floor_save", "building": own_building, "title": "Foreign floor"},
                    {"type": "manager_access", "building": building, "member": invite_revoked, "grant": True, "name": "Denied"},
                    {"type": "manager", "building": building, "member": invite_revoked, "name": "Denied"},
                ]:
                    request("workspace", {"id": uid(), **denied}, separate_token, expected=403)
                revoke_request = {**grant_request, "id": uid(), "grant": False}
                central_manager_access(None, None, transfer=revoke_request)
                require(workspace(separate_token) == [], "central revocation removes co-manager access immediately")
                central_manager_access(None, None, transfer=grant_request)
                central_manager_access(None, None, transfer={**grant_request, "grant": False}, expected=409)
                require(workspace(separate_token) == [], "delayed grant replay cannot restore revoked access")
                cli("wp_set_current_user(1); ob_start(); ideal_directory_activity('" + building + "', 0); "
                    "$page=ob_get_clean(); if (!str_contains($page, 'اعطای دسترسی مدیر همکار') "
                    "|| !str_contains($page, 'لغو دسترسی مدیر همکار')) exit(1);")
                print("Co-manager stale grant replay, conflicting ID and history labels passed.")
                request("workspace", {"type": "floor_save", "building": building, "id": uid(),
                                      "title": "Revoked manager"}, separate_token, expected=403)
                require(workspace(token)[0]["id"] == building and workspace(token)[0]["canManage"] is True,
                        "revocation does not remove primary manager authority")
                print("Central-only co-manager assignment, nonce, scoped writes, transfer denial and live revocation passed.")

                # Exercise all three workforce roles using real app sessions and
                # the same membership/OTP routes used by the app.
                staff_phones = {"accountant": "09000001009", "guard": "09000001010", "technician": "09000001011"}
                staff_tokens = {}
                for role, phone in staff_phones.items():
                    result = mutate(token, "membership", building, member=phone, unit=building,
                                    role=role, grant=True)
                    link = result.get("invite", "").split("#invite=")[-1]
                    require(link.startswith(f"{building}.{building}.{role}."), "staff invitation scopes building and role")
                    directory = workspace(token)[0]["staff"]["directory"]
                    require(any(row["member"] == phone and row["role"] == role and not row["active"]
                                for row in directory), "pending staff does not appear active")
                    staff_tokens[role] = verify(phone, send(phone, invite=link), invite=link, name=f"QA {role}")
                    staff = workspace(staff_tokens[role])
                    require(len(staff) == 1 and staff[0]["id"] == building and not staff[0].get("canManage")
                            and staff[0]["units"] == [] and staff[0]["staff"]["roles"] == [role]
                            and "directory" not in staff[0]["staff"], "accepted staff receives only assigned role and building")
                accountant_token = staff_tokens["accountant"]
                guard_token = staff_tokens["guard"]
                technician_token = staff_tokens["technician"]

                # Synthetic 4x4 RGB PNG, generated without any external data.
                def png_chunk(kind, data):
                    return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xffffffff)

                png = base64.b64encode(b"\x89PNG\r\n\x1a\n" +
                                      png_chunk(b"IHDR", struct.pack(">IIBBBBB", 4, 4, 8, 2, 0, 0, 0)) +
                                      png_chunk(b"IDAT", zlib.compress((b"\x00" + b"\x22\x88\x44" * 4) * 4)) +
                                      png_chunk(b"IEND", b"")).decode()
                invoice_id, payment_id, claim_id = uid(), uid(), uid()
                mutate(token, "invoice", building, id=invoice_id, unit=unit, role="resident",
                       title="QA staff invoice", amount=120000)
                mutate(token, "payment", building, id=payment_id, target=invoice_id, amount=30000,
                       method="bank", reference="QA-STAFF-PRIVATE-REFERENCE", title="QA receipt description")
                mutate(fresh_token, "receipt_submit", building, id=claim_id, target=invoice_id,
                       amount=15000, reference="QA-STAFF-PRIVATE-CLAIM", image=png)
                finance = workspace(accountant_token)[0]["staff"]["finance"]
                financial_rows = {e["id"]: e for e in finance["events"]}
                require(financial_rows[invoice_id]["amount"] == 120000
                        and financial_rows[payment_id]["amount"] == 30000
                        and "reference" not in financial_rows[payment_id] and "actor" not in financial_rows[payment_id]
                        and claim_id not in financial_rows
                        and next(f for f in finance["funds"] if f["id"] == "default")["balance"] == 30000,
                        "accountant sees correct read-only financial amounts without private receipt reference")
                for role, staff_token in staff_tokens.items():
                    view = workspace(staff_token)[0]
                    require("QA-STAFF-PRIVATE-REFERENCE" not in json.dumps(view)
                            and "QA-STAFF-PRIVATE-CLAIM" not in json.dumps(view),
                            "staff workspace omits private receipt references")
                    require(not view.get("payment_receipts"), "staff cannot see personal receipt claims")
                    if role != "accountant":
                        require(not view["staff"]["finance"], "non-financial staff receives no finance projection")
                    request("workspace", {"type": "payment", "id": uid(), "building": building,
                                          "target": invoice_id, "amount": 1, "method": "cash"}, staff_token, expected=403)
                    request("workspace", {"type": "attachment_read", "id": uid(), "building": building,
                                          "target": claim_id}, staff_token, expected=(403, 404))
                    request("workspace", {"type": "floor_save", "id": uid(), "building": own_building,
                                          "title": "Foreign staff write"}, staff_token, expected=403)
                print("Accountant read-only balances, manual receipt privacy and staff cross-building write denial passed.")

                repair_id, hidden_repair = uid(), uid()
                for repair, title in [(repair_id, "QA assigned repair"), (hidden_repair, "QA private unassigned repair")]:
                    mutate(fresh_token, "repair", building, id=repair, unit=unit, title=title,
                           body="Synthetic repair detail", image=png)
                require(workspace(technician_token)[0]["staff"]["repairs"] == [], "unassigned repairs are hidden")
                mutate(token, "repair_assign", building, target=repair_id, member=staff_phones["technician"])
                repairs = workspace(technician_token)[0]["staff"]["repairs"]
                require([row["id"] for row in repairs] == [repair_id] and repairs[0]["has_image"],
                        "technician receives assigned repair only")
                repair_image = request("workspace", {"type": "attachment_read", "id": uid(), "building": building,
                                                     "target": repair_id}, technician_token)[0]
                require(repair_image["mime"] == "image/webp" and base64.b64decode(repair_image["image"])[8:12] == b"WEBP",
                        "assigned technician can see only authorized private WebP")
                request("workspace", {"type": "attachment_read", "id": uid(), "building": building,
                                      "target": hidden_repair}, technician_token, expected=404)
                request("workspace", {"type": "staff_done", "id": uid(), "building": building,
                                      "target": hidden_repair}, technician_token, expected=403)
                request("workspace", {"type": "staff_done", "id": uid(), "building": building,
                                      "target": repair_id}, guard_token, expected=403)
                # Reassign to an already registered account, then prove the
                # first technician's previously authenticated session loses access.
                mutate(token, "membership", building, member=invite_revoked, unit=building, role="technician", grant=True)
                mutate(token, "repair_assign", building, target=repair_id, member=invite_revoked)
                require(workspace(technician_token)[0]["staff"]["repairs"] == []
                        and workspace(revoked_token)[0]["staff"]["repairs"][0]["id"] == repair_id,
                        "reassignment immediately changes visible tasks")
                request("workspace", {"type": "attachment_read", "id": uid(), "building": building,
                                      "target": repair_id}, technician_token, expected=404)
                request("workspace", {"type": "staff_done", "id": uid(), "building": building,
                                      "target": repair_id}, technician_token, expected=403)
                mutate(revoked_token, "staff_done", building, target=repair_id)
                request("workspace", {"type": "staff_done", "id": uid(), "building": building,
                                      "target": repair_id}, revoked_token, expected=409)
                require(workspace(revoked_token)[0]["staff"]["repairs"][0]["done"], "assigned repair completion persists once")
                print("Technician assignment, private attachment, reassignment, denied completion and single completion passed.")

                space_id, booking_id, pending_id = uid(), uid(), uid()
                tomorrow = (datetime.now(ZoneInfo("Asia/Tehran")) + timedelta(days=1)).date().isoformat()
                mutate(token, "space_save", building, id=space_id, title="QA common room", opens="08:00", closes="20:00",
                       days=list(range(7)), fee=0, capacity=8, limit=3, active=True)
                for booking, start, end in [(booking_id, "10:00", "11:00"), (pending_id, "12:00", "13:00")]:
                    mutate(fresh_token, "space_book", building, id=booking, target=space_id, unit=unit,
                           role="resident", on=tomorrow, start=start, end=end, guests=2)
                mutate(token, "space_approve", building, target=booking_id)
                guard_bookings = workspace(guard_token)[0]["staff"]["bookings"]
                require([row["id"] for row in guard_bookings] == [booking_id]
                        and "actor" not in guard_bookings[0] and "fee" not in guard_bookings[0],
                        "guard sees only approved reservation and minimal arrival details")
                request("workspace", {"type": "space_approve", "id": uid(), "building": building,
                                      "target": pending_id}, guard_token, expected=403)
                request("workspace", {"type": "guard_arrival", "id": uid(), "building": building,
                                      "target": pending_id}, guard_token, expected=409)
                request("workspace", {"type": "guard_arrival", "id": uid(), "building": building,
                                      "target": booking_id}, guard_token, expected=409)
                # Simulate the day of the approved booking by changing only
                # this synthetic reservation's date in the disposable database.
                cli(f"global $wpdb; [, $table]=ideal_tables(); "
                    f"$entry=json_decode($wpdb->get_var($wpdb->prepare('SELECT payload FROM %i WHERE building=%s AND request_id=%s',"
                    f"$table,'{building}','{booking_id}')),true); if (!$entry) exit(1); "
                    "$entry['on']=(new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran')))->format('Y-m-d'); "
                    f"if (1 !== $wpdb->update($table,array('payload'=>wp_json_encode($entry)),"
                    f"array('building'=>'{building}','request_id'=>'{booking_id}'))) exit(1);")
                request("workspace", {"type": "guard_arrival", "id": uid(), "building": building,
                                      "target": booking_id}, accountant_token, expected=403)
                mutate(guard_token, "guard_arrival", building, target=booking_id)
                request("workspace", {"type": "guard_arrival", "id": uid(), "building": building,
                                      "target": booking_id}, guard_token, expected=409)
                require(workspace(guard_token)[0]["staff"]["bookings"][0]["arrived"], "guard arrival persists once")
                for role, phone in staff_phones.items():
                    mutate(token, "membership", building, member=phone, unit=building, role=role, grant=False)
                    require(workspace(staff_tokens[role]) == [], "revocation removes role visibility from existing staff session")
                mutate(token, "membership", building, member=invite_revoked, unit=building, role="technician", grant=False)
                require(workspace(revoked_token) == [], "reassigned technician's role can be revoked")
                request("workspace", {"type": "guard_arrival", "id": uid(), "building": building,
                                      "target": booking_id}, guard_token, expected=403)
                require(workspace(token)[0]["canManage"] is True, "staff revocations leave manager authority intact")
                print("Guard approved booking visibility, date gate, single arrival and live staff role revocations passed.")

                # One account now has several independent roles in the same
                # building. Explicit views must narrow reads AND writes while
                # preserving every underlying membership assignment.
                for role in ["owner", "accountant", "guard", "technician"]:
                    mutate(token, "membership", building, member=invite_rotated,
                           unit=unit if role == "owner" else building, role=role, grant=True)
                owner_invoice = uid()
                mutate(token, "invoice", building, id=owner_invoice, unit=unit, role="owner",
                       title="QA owner-only invoice", amount=90500)
                mutate(token, "repair_assign", building, target=hidden_repair, member=invite_rotated)

                def role_workspace(session, selected_building, role, expected=200):
                    result = request(f"workspace&view_building={selected_building}&view_role={role}",
                                     token=session, expected=expected)[0]
                    if expected != 200:
                        return result
                    require(len(result) == 1 and result[0]["id"] == selected_building
                            and result[0]["view_role"] == role, "scoped read returns only the selected building and role")
                    return result[0]

                expected_roles = ["owner", "resident", "accountant", "guard", "technician"]
                owner_view = role_workspace(fresh_token, building, "owner")
                resident_view = role_workspace(fresh_token, building, "resident")
                require(owner_view["view_roles"] == resident_view["view_roles"] == expected_roles
                        and owner_view["units"][0]["roles"] == ["owner"]
                        and resident_view["units"][0]["roles"] == ["resident"],
                        "each role retains the list of genuinely accepted roles but projects only its own units")
                owner_events = {e["id"]: e for e in owner_view["events"]}
                resident_events = {e["id"]: e for e in resident_view["events"]}
                require(owner_invoice in owner_events and invoice_id not in owner_events and payment_id not in owner_events
                        and invoice_id in resident_events and payment_id in resident_events and owner_invoice not in resident_events
                        and resident_events[payment_id]["title"] == "QA receipt description",
                        "same-building owner and resident invoices and receipts are distinct")
                require(not owner_view["payment_receipts"] and resident_view["payment_receipts"][0]["id"] == claim_id
                        and not owner_view["staff"]["roles"] and not resident_view["staff"]["roles"],
                        "private receipt and staff data stay in their own role view")
                owner_thread = next(t for t in owner_view["messages"] if t["role"] == "owner")["id"]
                resident_thread = next(t for t in resident_view["messages"] if t["role"] == "resident")["id"]
                require(all(t["role"] == "owner" for t in owner_view["messages"])
                        and all(t["role"] == "resident" for t in resident_view["messages"])
                        and owner_thread != resident_thread, "private threads are scoped by exact account role")
                request("workspace", {"type": "message_send", "id": uid(), "building": building, "view_role": "owner",
                                      "target": resident_thread, "body": "Denied cross-role message"}, fresh_token, expected=403)
                mutate(fresh_token, "message_send", building, view_role="owner", target=owner_thread, body="QA owner message")
                require(any(m["body"] == "QA owner message" for t in role_workspace(fresh_token, building, "owner")["messages"]
                            for m in t["messages"])
                        and "QA owner message" not in json.dumps(role_workspace(fresh_token, building, "resident")),
                        "allowed owner message persists without appearing in resident view")
                request("workspace", {"type": "receipt_submit", "id": uid(), "building": building, "view_role": "owner",
                                      "target": invoice_id, "amount": 1, "reference": "QA wrong role", "image": png}, fresh_token, expected=403)
                request("workspace", {"type": "attachment_read", "id": uid(), "building": building, "view_role": "owner",
                                      "target": claim_id}, fresh_token, expected=404)
                require(request("workspace", {"type": "attachment_read", "id": uid(), "building": building, "view_role": "resident",
                                              "target": claim_id}, fresh_token)[0]["mime"] == "image/webp",
                        "only matching scoped charge role can preview a private receipt")
                poll_id = uid()
                mutate(token, "poll_create", building, id=poll_id, title="QA role vote", body="A\nB")
                mutate(fresh_token, "poll_vote", building, view_role="owner", unit=unit, target=poll_id, choice=0)
                request("workspace", {"type": "poll_vote", "id": uid(), "building": building, "view_role": "resident",
                                      "unit": unit, "target": poll_id, "choice": 1}, fresh_token, expected=409)
                require(role_workspace(fresh_token, building, "resident")["view_roles"] == expected_roles,
                        "persisting a scoped poll vote never saves the narrowed authorization copy")
                print("Scoped owner/resident ledger, message, receipt, vote and membership preservation passed.")

                accountant = role_workspace(fresh_token, building, "accountant")
                guard = role_workspace(fresh_token, building, "guard")
                technician = role_workspace(fresh_token, building, "technician")
                require(all(v["units"] == [] and v["events"] == [] and not v["messages"]
                            and v["staff"]["roles"] == [role] for v, role in
                            [(accountant, "accountant"), (guard, "guard"), (technician, "technician")]),
                        "staff view does not include unrelated member ledger or conversations")
                require(accountant["staff"]["finance"]["events"] and not accountant["staff"]["bookings"]
                        and not accountant["staff"]["repairs"] and not guard["staff"]["finance"]
                        and not guard["staff"]["repairs"] and guard["staff"]["bookings"][0]["id"] == booking_id
                        and not technician["staff"]["finance"] and not technician["staff"]["bookings"]
                        and technician["staff"]["repairs"][0]["id"] == hidden_repair,
                        "each staff projection contains only its authorized operational data")
                request("workspace", {"type": "staff_done", "id": uid(), "building": building, "view_role": "guard",
                                      "target": hidden_repair}, fresh_token, expected=403)
                mutate(fresh_token, "staff_done", building, view_role="technician", target=hidden_repair)
                require(role_workspace(fresh_token, building, "technician")["staff"]["repairs"][0]["done"],
                        "selected technician can complete assigned repair")
                require(role_workspace(fresh_token, building, "manager", expected=403)["code"] == "ideal_view_scope",
                        "unassigned manager role cannot be selected")
                request(f"workspace&view_building={building}&view_role=block_manager", token=fresh_token, expected=403)
                request("workspace&view_role=owner", token=fresh_token, expected=400)
                request("workspace", {"type": "floor_save", "id": uid(), "building": building, "view_role": "manager",
                                      "title": "Unassigned manager"}, fresh_token, expected=403)

                # A manager can also legitimately occupy their own building.
                # Explicit member view cannot borrow management privileges.
                own_unit = uid()
                mutate(fresh_token, "unit_save", own_building, id=own_unit, floor=own_floor, title="2", area=75)
                mutate(fresh_token, "membership", own_building, member=invite_rotated, unit=own_unit, role="resident", grant=True)
                scoped_manager = role_workspace(fresh_token, own_building, "manager")
                scoped_member = role_workspace(fresh_token, own_building, "resident")
                require(scoped_manager["canManage"] is True and not scoped_member["canManage"]
                        and scoped_manager["view_roles"] == scoped_member["view_roles"] == ["manager", "resident"],
                        "manager and occupant roles are explicit, not inferred")
                request("workspace", {"type": "floor_save", "id": uid(), "building": own_building, "view_role": "resident",
                                      "title": "Denied in resident view"}, fresh_token, expected=403)
                mutate(fresh_token, "floor_save", own_building, view_role="manager", title="Allowed in manager view")
                mutate(token, "membership", building, member=invite_rotated, unit=unit, role="owner", grant=False)
                require(role_workspace(fresh_token, building, "owner", expected=403)["code"] == "ideal_view_scope",
                        "revoked selected role fails closed even when other roles remain")
                request("workspace", {"type": "poll_vote", "id": uid(), "building": building, "view_role": "owner",
                                      "unit": unit, "target": poll_id, "choice": 0}, fresh_token, expected=403)
                require(role_workspace(fresh_token, building, "resident")["units"][0]["roles"] == ["resident"],
                        "revoking owner does not alter accepted resident role")
                print("Scoped staff, same-building manager/member isolation, invalid role and revoked view passed.")

                # Independent manual receipts are advance credit, not an invoice payment.
                before = role_workspace(token, building, "manager")
                before_finance = role_workspace(fresh_token, building, "accountant")["staff"]["finance"]
                balance = next(f for f in before_finance["funds"] if f["id"] == "default")["balance"]
                direct_id = uid()
                direct = {"type": "advance_deposit", "id": direct_id, "building": building, "view_role": "manager",
                          "unit": unit, "role": "resident", "fund": "default", "amount": 25000,
                          "method": "pos", "reference": "", "title": "<b>QA direct receipt</b>", "image": png}
                request("workspace", direct, token)
                request("workspace", direct, token, expected=409)
                request("workspace", {**direct, "id": uid(), "view_role": "resident"}, fresh_token, expected=403)
                request("workspace", {**direct, "id": uid(), "unit": own_unit}, token, expected=400)
                request("workspace", {**direct, "id": uid(), "target": invoice_id}, token, expected=400)
                request("workspace", {**direct, "id": uid(), "method": "invalid"}, token, expected=400)
                read_image = {"type": "attachment_read", "id": uid(), "building": building,
                              "view_role": "manager", "target": direct_id}
                image = request("workspace", read_image, token)[0]
                require(image["mime"] == "image/webp" and base64.b64decode(image["image"])[8:12] == b"WEBP",
                        "manager can read private direct receipt image")
                request("workspace", {**read_image, "view_role": "resident"}, fresh_token, expected=404)
                request("workspace", {**read_image, "view_role": "accountant"}, fresh_token, expected=403)
                request("workspace", read_image, fresh_token, expected=403)
                after = role_workspace(token, building, "manager")
                prior = {e["id"]: e for e in before["events"]}
                entries = {e["id"]: e for e in after["events"]}
                posted = entries[direct_id]
                require(posted["type"] == "advance_deposit" and posted["amount"] == 25000
                        and posted["title"] == "QA direct receipt" and posted["method"] == "pos"
                        and posted["has_image"] and not posted.get("target")
                        and entries[invoice_id] == prior[invoice_id] and entries[payment_id] == prior[payment_id]
                        and len(after["events"]) == len(before["events"]) + 1,
                        "one new credit event without modifying invoice or existing payment")
                resident_entries = role_workspace(fresh_token, building, "resident")["events"]
                require(any(e["id"] == direct_id for e in resident_entries), "resident sees their own credit")
                finance = role_workspace(fresh_token, building, "accountant")["staff"]["finance"]
                require(next(f for f in finance["funds"] if f["id"] == "default")["balance"] == balance + 25000,
                        "exactly one receipt enters the selected building fund")
                print("Independent receipt, accounting, duplicate ID, role scope and private image passed.")

                # The batch uses the ordinary, invoice-linked payment pipeline.
                batch_first, batch_second, foreign_invoice = uid(), uid(), uid()
                mutate(token, "invoice", building, id=batch_first, unit=unit, role="resident",
                       title="QA batch resident", amount=80000)
                mutate(token, "invoice", building, id=batch_second, unit=unit, role="owner",
                       title="QA batch owner", amount=50000)
                mutate(fresh_token, "invoice", own_building, id=foreign_invoice, unit=own_unit,
                       role="resident", title="QA foreign invoice", amount=100000)
                batch = {"type": "receipt_batch_preview", "id": uid(), "building": building,
                         "view_role": "manager", "fund": "default", "rows": [
                             {"target": batch_first, "amount": 20000, "method": "cash", "reference": "QA-۰۰۱", "title": "<b>QA cash</b>"},
                             {"target": batch_second, "amount": 25000, "method": "bank", "reference": "QA-BANK-002", "title": "QA bank"}]}
                initial = role_workspace(token, building, "manager")["events"]
                request("workspace", {**batch, "view_role": "resident"}, fresh_token, expected=403)
                request("workspace", {**batch, "view_role": "accountant"}, fresh_token, expected=403)
                request("workspace", batch, fresh_token, expected=403)
                request("workspace", {**batch, "rows": [batch["rows"][0], {**batch["rows"][1], "target": foreign_invoice}]}, token, expected=400)
                request("workspace", {**batch, "rows": [batch["rows"][0], {**batch["rows"][1], "reference": "QA-001"}]}, token, expected=409)
                request("workspace", {**batch, "rows": [batch["rows"][0], {**batch["rows"][1], "target": batch_first}]}, token, expected=409)
                request("workspace", {**batch, "rows": [batch["rows"][0], {**batch["rows"][1], "amount": 50001}]}, token, expected=409)
                quote = request("workspace", batch, token)[0]
                require(quote["count"] == 2 and quote["total"] == 45000
                        and [r["due_after"] for r in quote["rows"]] == [60000, 25000]
                        and quote["rows"][0]["reference"] == "QA-001" and quote["rows"][0]["title"] == "QA cash",
                        "preview normalizes references and computes exact invoice balances")
                require(role_workspace(token, building, "manager")["events"] == initial,
                        "preview and invalid rows never create events")
                mutate(token, "payment", building, target=batch_first, amount=1000, method="cash")
                current_rows = role_workspace(token, building, "manager")["events"]
                request("workspace", {**batch, "type": "receipt_batch_issue", "receipt_token": quote["token"]}, token, expected=409)
                require(role_workspace(token, building, "manager")["events"] == current_rows,
                        "stale confirmation does not create any rows")
                quote = request("workspace", batch, token)[0]
                require(quote["rows"][0]["due_before"] == 79000, "preview recomputes current due")
                issue = {**batch, "type": "receipt_batch_issue", "receipt_token": quote["token"]}
                cash_before = next(f for f in role_workspace(fresh_token, building, "accountant")["staff"]["finance"]["funds"]
                                   if f["id"] == "default")["balance"]
                saved = request("workspace", issue, token)[0]
                require(saved["saved"] and saved["count"] == 2 and saved["total"] == 45000, "two payments committed together")
                request("workspace", issue, token)  # idempotent replay after a lost response
                request("workspace", {**issue, "rows": [{**batch["rows"][0], "amount": 21000}, batch["rows"][1]]}, token, expected=409)
                request("workspace", {**batch, "id": uid()}, token, expected=409)
                final_rows = role_workspace(token, building, "manager")["events"]
                posted_batch = [e for e in final_rows if e.get("receipt_batch_id") == batch["id"]]
                require(len(final_rows) == len(current_rows) + 2 and len(posted_batch) == 2
                        and [e["target"] for e in posted_batch] == [batch_first, batch_second]
                        and [e["reference"] for e in posted_batch] == ["QA-001", "QA-BANK-002"]
                        and sum(e["amount"] for e in posted_batch) == 45000, "retries do not repeat the batch")
                cash_after = next(f for f in role_workspace(fresh_token, building, "accountant")["staff"]["finance"]["funds"]
                                  if f["id"] == "default")["balance"]
                require(cash_after == cash_before + 45000, "fund increases by the confirmed total only")
                resident_payments = role_workspace(fresh_token, building, "resident")["events"]
                require(any(e.get("target") == batch_first and e.get("reference") == "QA-001" for e in resident_payments)
                        and not any(e.get("target") == batch_second for e in resident_payments)
                        and not any("receipt_batch_id" in e for e in resident_payments),
                        "resident sees own receipt without other account or internal batch metadata")

                # A temporary trigger on the disposable database makes the second INSERT fail.
                # This proves real DB rollback rather than only prevalidation of invalid input.
                failing = {**batch, "id": uid(), "rows": [
                    {**batch["rows"][0], "amount": 1000, "reference": "QA-ROLLBACK-FIRST"},
                    {**batch["rows"][1], "amount": 1000, "reference": "QA-BATCH-ROLLBACK"}]}
                quote = request("workspace", failing, token)[0]
                cli("""global $wpdb; [, $table]=ideal_tables();
                    $sql="CREATE TRIGGER apartano_batch_qa_fail BEFORE INSERT ON `{$table}` FOR EACH ROW BEGIN IF NEW.payload LIKE '%QA-BATCH-ROLLBACK%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'QA rollback'; END IF; END";
                    if (false === $wpdb->query($sql)) exit(1);""")
                try:
                    request("workspace", {**failing, "type": "receipt_batch_issue", "receipt_token": quote["token"]}, token, expected=409)
                    require(role_workspace(token, building, "manager")["events"] == final_rows,
                            "failure on second INSERT rolls back the first INSERT")
                finally:
                    cli("global $wpdb; $wpdb->query('DROP TRIGGER IF EXISTS apartano_batch_qa_fail');")
                print("Batch receipts: preview, stale confirmation, normalized duplicates, scope, idempotent retry, exact fund total and real rollback passed.")

                # Record a completed, independent disbursement, not a charge payment.
                payout = {"type": "unit_payout", "id": uid(), "building": building, "view_role": "manager",
                          "unit": unit, "role": "resident", "tenancy": "", "fund": "default",
                          "amount": 10000, "payout_kind": "reimbursement", "category": "maintenance",
                          "method": "bank", "on": datetime.now(ZoneInfo("Asia/Tehran")).date().isoformat(),
                          "party": "QA resident", "title": "QA reimbursement", "reference": "QA-PAYOUT-۰۰۱",
                          "confirmed": True, "image": png}
                before_payout = role_workspace(token, building, "manager")["events"]
                request("workspace", {**payout, "view_role": "resident"}, fresh_token, expected=403)
                request("workspace", {**payout, "view_role": "accountant"}, fresh_token, expected=403)
                request("workspace", {**payout, "unit": own_unit}, token, expected=400)
                request("workspace", {**payout, "tenancy": uid()}, token, expected=409)
                request("workspace", {**payout, "on": tomorrow}, token, expected=409)
                request("workspace", {**payout, "confirmed": False}, token, expected=400)
                request("workspace", {**payout, "amount": max(cash_after, 0) + 1}, token, expected=409)
                require(role_workspace(token, building, "manager")["events"] == before_payout,
                        "unauthorized, invalid, stale and insufficient fund payouts never write")
                require(cash_after >= payout["amount"], "payout fixture has sufficient funds")
                request("workspace", payout, token)
                request("workspace", payout, token, expected=409)
                request("workspace", {**payout, "id": uid(), "reference": "QA-PAYOUT-001"}, token, expected=409)
                paid = role_workspace(token, building, "manager")["events"]
                doc = next(e for e in paid if e["id"] == payout["id"])
                require(len(paid) == len(before_payout) + 1 and paid[:-1] == before_payout and doc["type"] == "expense"
                        and doc["payout_kind"] == "reimbursement" and doc["unit"] == unit and doc["role"] == "resident"
                        and doc["reference"] == "QA-PAYOUT-001" and doc["has_image"] and "target" not in doc,
                        "payout posts once as a scoped expense without altering invoices")
                fund_paid = next(f for f in role_workspace(fresh_token, building, "accountant")["staff"]["finance"]["funds"]
                                 if f["id"] == "default")["balance"]
                require(fund_paid == cash_after - payout["amount"], "fund decreases exactly once")
                require(any(e["id"] == payout["id"] for e in role_workspace(fresh_token, building, "resident")["events"])
                        and not any(e["id"] == payout["id"] for e in role_workspace(fresh_token, own_building, "resident")["events"]),
                        "payout is confined to its own building and resident account")
                image_read = {"type": "attachment_read", "id": uid(), "building": building,
                              "view_role": "manager", "target": payout["id"]}
                require(request("workspace", image_read, token)[0]["mime"] == "image/webp", "private payout attachment")
                request("workspace", {**image_read, "view_role": "resident"}, fresh_token, expected=404)
                owner_payout = {**payout, "id": uid(), "role": "owner", "amount": 1000, "reference": "QA-OWNER-PAYOUT"}
                request("workspace", owner_payout, token)
                require(not any(e["id"] == owner_payout["id"] for e in role_workspace(fresh_token, building, "resident")["events"]),
                        "resident cannot see payout to owner of same unit")
                mutate(token, "financial_reverse", building, target=owner_payout["id"],
                       reason="QA owner payment returned", reference="QA-OWNER-PAYOUT-REVERSE")
                reversed_id = uid()
                mutate(token, "financial_reverse", building, id=reversed_id, target=payout["id"],
                       reason="QA payout returned", reference="QA-PAYOUT-REVERSE")
                request("workspace", {"type": "financial_reverse", "id": uid(), "building": building,
                                     "target": payout["id"], "reason": "repeat", "reference": "QA-PAYOUT-REVERSE-2"}, token, expected=409)
                after_reverse = role_workspace(token, building, "manager")["events"]
                rr = next(e for e in after_reverse if e["id"] == reversed_id)
                require(rr["cash_delta"] == payout["amount"] and rr["unit"] == unit and rr["role"] == "resident"
                        and rr["payout_kind"] == "reimbursement" and rr["reverses"] == payout["id"],
                        "reverse preserves scope and compensates the original payout")
                require(next(f for f in role_workspace(fresh_token, building, "accountant")["staff"]["finance"]["funds"]
                             if f["id"] == "default")["balance"] == cash_after,
                        "reversal restores fund exactly")
                print("Independent payout: confirmed expense, scope, stale tenancy, exact fund balance, duplicates and reversal passed.")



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
                transfer = {"type": "manager", "id": uid(), "building": building, "member": invite_expired,
                            "name": "QA successor", "expected_manager": manager, "confirmed": True}
                for invalid in [{"confirmed": False}, {"expected_manager": invite_expired}, {"manager_revision": "stale"}]:
                    central_manager_access(None, None, transfer={**transfer, **invalid}, expected=409)
                central_manager_access(None, None, transfer=transfer)
                central_manager_access(None, None, transfer=transfer, expected=409)
                allow_resend(manager)
                old_session = verify(manager, send(manager))
                require(not any(b["id"] == building and b.get("canManage") for b in workspace(old_session)),
                        "former primary no longer manages the building")
                allow_resend(invite_expired)
                successor = verify(invite_expired, send(invite_expired))
                moved = role_workspace(successor, building, "manager")
                require(moved["canManage"] and "manager_history" not in moved and "manager_revision" not in moved,
                        "successor gets management access without central audit records")
                sample, level, occupied, empty = uid(), uid(), uid(), uid()
                mutate(successor, "building_create", id=sample, title="QA billing")
                mutate(successor, "floor_save", sample, id=level, title="QA floor")
                for number, key, people in [("1", occupied, 2), ("2", empty, 0)]:
                    mutate(successor, "unit_save", sample, id=key, floor=level, title=number, area=70, occupants=people)
                for method, rates, amount in [
                    ("fixed", {"fixed": 500}, 500), ("area", {"area": 10}, 700),
                    ("people", {"people": 100}, 200), ("people_area", {"people": 100, "area": 10}, 900),
                    ("fixed_people", {"fixed": 500, "people": 100}, 700),
                    ("fixed_area", {"fixed": 500, "area": 10}, 1200),
                    ("fixed_people_area", {"fixed": 500, "people": 100, "area": 10}, 1400),
                    ("people_times_area", {"product": 3}, 420),
                ]:
                    params = {"charge_method": method, "rates": rates, "vacancy": "exclude",
                              "title": "QA billing", "role": "resident", "view_role": "manager"}
                    if method == "fixed":
                        request("workspace", dict(params, type="charge_preview", building=sample, id=uid()), successor, expected=409)
                    mutate(successor, "charge_settings_save", sample, **params)
                    quote = mutate(successor, "charge_preview", sample, **params)
                    require({r["unit"]: r["amount"] for r in quote["rows"]} == {occupied: amount, empty: 0},
                            "server charge quote and vacancy: " + method)
                require(not role_workspace(successor, sample, "manager")["events"], "preview leaves ledger empty")
                for row in quote["rows"]:
                    if row["unit"] == occupied:
                        row["amount"] = 400
                issue = dict(params, type="charge_issue", id=uid(), building=sample, rows=quote["rows"])
                require(request("workspace", issue, successor)[0]["count"] == 1, "zero charge omitted")
                request("workspace", issue, successor, expected=409)
                ledger = role_workspace(successor, sample, "manager")["events"]
                require(len(ledger) == 1 and ledger[0]["amount"] == 400 and ledger[0]["unit"] == occupied
                        and ledger[0]["charge_snapshot"]["calculated"] == 420, "edited charge and original retained once")
                print("All eight WordPress charge methods, vacancy, edited issue and duplicate prevention passed.")
                bill = ledger[0]["id"]
                def reconcile(gross, paid, used, due, unused, cash):
                    cli("global $wpdb; [, $events]=ideal_tables(); "
                        f"$h=ideal_decode_history($wpdb->get_col($wpdb->prepare('SELECT payload FROM %i WHERE building=%s ORDER BY seq',$events,'{sample}'))); "
                        f"$b=ideal_invoice_balance($h,array_column($h,null,'id')['{bill}']); "
                        f"if (array_values($b)!==array({gross},{paid},{used},{due})) exit(1); "
                        f"if (ideal_advance_balance($h,'{occupied}','resident')!=={unused}) exit(2); "
                        f"if (ideal_fund_state($h)['default']['balance']!=={cash}) exit(3);")
                discount, partial, deposit, allocation = uid(), uid(), uid(), uid()
                mutate(successor, "invoice_adjust", sample, id=discount, target=bill, amount=40, kind="discount", reason="QA")
                mutate(successor, "payment", sample, id=partial, target=bill, amount=100, method="cash", fund="default")
                mutate(successor, "advance_deposit", sample, id=deposit, unit=occupied, role="resident",
                       amount=90, method="cash", fund="default", title="QA credit")
                mutate(successor, "advance_apply", sample, id=allocation, target=bill, amount=60)
                reconcile(360, 100, 60, 200, 30, 190)
                def reject_reversal(target):
                    request("workspace", {"type":"financial_reverse", "id":uid(), "building":sample,
                                          "target":target, "reason":"QA denied"}, successor, expected=409)
                reject_reversal(deposit)
                for source, balances in [(allocation, (360,100,0,260,90,190)), (deposit, (360,100,0,260,0,100)),
                                         (partial, (360,0,0,360,0,0)), (discount, (400,0,0,400,0,0))]:
                    mutate(successor, "financial_reverse", sample, target=source, reason="QA reversal", reference=uid())
                    reject_reversal(source)
                    reconcile(*balances)
                print("Partial payment, discount, credit allocation and four reversals reconciled to the cash ledger.")
                for role, first, second in [("resident","09000002101","09000002102"),("owner","09000002103","09000002104")]:
                    def start_period(phone):
                        change = mutate(successor, "tenancy_change", sample, unit=occupied, role=role, member=phone)
                        link = change["invite"].split("#invite=")[1]
                        return verify(phone, send(phone, invite=link), invite=link, name="QA occupant")
                    outgoing = start_period(first)
                    old_doc = uid()
                    mutate(successor, "invoice", sample, id=old_doc, unit=occupied, role=role, title="QA old", amount=700)
                    require([e["id"] for e in role_workspace(outgoing, sample, role)["events"]] == [old_doc],
                            "only current period documents are visible")
                    request("workspace", {"type":"tenancy_change","id":uid(),"building":sample,"role":role,
                                          "unit":occupied,"member":second}, successor, expected=409)
                    # Backdate only the synthetic period to exercise a later handover.
                    cli("global $wpdb; [$table]=ideal_tables(); "
                        f"$s=json_decode($wpdb->get_var($wpdb->prepare('SELECT snapshot FROM %i WHERE id=%s',$table,'{sample}')),true); "
                        f"$s['tenancies']['{occupied}']['{role}'][0]['start']='2020-01-01'; "
                        f"if (1 !== $wpdb->update($table,array('snapshot'=>wp_json_encode($s)),array('id'=>'{sample}'))) exit(1);")
                    incoming = start_period(second)
                    require(workspace(outgoing) == [], "former occupant loses existing session access")
                    require(not role_workspace(incoming, sample, role)["events"], "predecessor invoices stay private")
                    new_doc = uid()
                    mutate(successor, "invoice", sample, id=new_doc, unit=occupied, role=role, title="QA new", amount=800)
                    require([e["id"] for e in role_workspace(incoming, sample, role)["events"]] == [new_doc],
                            "new occupant sees only their own invoice")
                    ids = {e["id"] for e in role_workspace(successor, sample, "manager")["events"]}
                    require({old_doc, new_doc, bill} <= ids, "manager retains both periods and historic invoice")
                print("Owner and resident replacement, same-day rejection and ledger isolation passed.")
                # Block manager scope: real authenticated HTTP and a single ledger.
                complex_id, block_floor, unit_a, unit_b = uid(), uid(), uid(), uid()
                mutate(successor, "building_create", id=complex_id, title="QA blocks")
                mutate(successor, "floor_save", complex_id, id=block_floor, title="QA floor")
                for unit_id, label in [(unit_a, "A"), (unit_b, "B")]:
                    mutate(successor, "unit_save", complex_id, id=unit_id, floor=block_floor,
                           title="1", area=70, block=label)
                block_a, block_b, invoice_a, invoice_b = uid(), uid(), uid(), uid()
                mutate(successor, "block_register", complex_id, id=block_a, title="A")
                mutate(successor, "block_register", complex_id, id=block_b, title="B")
                block_phone = "09000002201"
                block_signup = {"signup": True, "name": "QA block manager"}
                block_token = verify(block_phone, send(block_phone, **block_signup), **block_signup)
                mutate(successor, "block_assign", complex_id, block_id=block_a, member=block_phone)
                for invoice, unit_id in [(invoice_a, unit_a), (invoice_b, unit_b)]:
                    mutate(successor, "invoice", complex_id, id=invoice, unit=unit_id,
                           role="resident", title="QA charge", amount=500)
                view = role_workspace(block_token, complex_id, "block_manager")
                require([u["id"] for u in view["units"]] == [unit_a], "block unit isolation")
                require([e["id"] for e in view["block_invoices"]] == [invoice_a], "block invoice isolation")
                require(view["block_scope"]["balance"] == 0 and "blocks" not in view and "staff" not in view,
                        "block manager gets only scoped records")
                def block_write(op, expected=200, **fields):
                    payload = {"type":op, "id":uid(), "building":complex_id, "block_id":block_a,
                               "view_role":"block_manager", **fields}
                    return request("workspace", payload, block_token, expected=expected)[0]
                block_write("block_payment", 403, target=invoice_b, amount=100, method="cash")
                block_write("block_topup", 403, amount=100)
                block_write("block_expense", 403, fund="default", amount=100, title="wrong fund")
                block_write("invoice", 403, unit=unit_a, amount=100, title="unauthorized", role="resident")
                block_write("block_payment", 403, block_id=block_b, target=invoice_a, amount=100, method="cash")
                block_write("block_payment", target=invoice_a, amount=100, method="cash")
                expense_id = uid()
                block_write("block_expense", id=expense_id, title="QA expense", amount=120, image=png)
                attachment = block_write("block_attachment_read", target=expense_id)
                require(attachment["mime"] == "image/webp" and bool(attachment["image"]), "block private expense attachment")
                block_write("block_attachment_read", 404, target=invoice_b)
                block_write("block_expense", 409, id=expense_id, title="QA expense", amount=120)
                view = role_workspace(block_token, complex_id, "block_manager")
                require(view["block_scope"]["balance"] == -120, "petty cash permits negative balance")
                require(view["block_invoices"][0]["due"] == 400, "receipt settles own invoice")
                block_write("block_topup_request", amount=70, title="QA request")
                require(role_workspace(block_token, complex_id, "block_manager")["block_scope"]["balance"] == -120,
                        "request does not create money")
                central_manager_access(invite_revoked, True, transfer={"type":"manager_access", "building":complex_id, "id":uid(), "member":invite_revoked, "name":"QA co-manager", "grant":True})
                request("workspace", {"type":"block_assign", "id":uid(), "building":complex_id, "block_id":block_a, "member":""}, revoked_token, expected=403)
                mutate(revoked_token, "block_topup", complex_id, block_id=block_a, amount=70)
                require(role_workspace(block_token, complex_id, "block_manager")["block_scope"]["balance"] == -50,
                        "manager topup reduces negative balance")
                cli("global $wpdb; [, $events]=ideal_tables(); "
                    f"$h=ideal_decode_history($wpdb->get_col($wpdb->prepare('SELECT payload FROM %i WHERE building=%s ORDER BY seq',$events,'{complex_id}'))); "
                    f"$f=ideal_fund_state($h); if ($f['default']['balance']!==30 || $f['{block_a}']['balance']!==-50 || $f['{block_b}']['balance']!==0) exit(1);")
                audit = role_workspace(successor, complex_id, "manager")["events"]
                require({"block_register", "block_assign", "block_payment", "block_expense",
                         "block_topup_request", "block_topup"} <= {e.get("block_action") for e in audit},
                        "manager can audit all block operations")
                mutate(successor, "block_assign", complex_id, block_id=block_a, member="")
                role_workspace(block_token, complex_id, "block_manager", expected=403)
                block_write("block_expense", 403, title="revoked", amount=1)
                print("Block manager scope, negative petty cash, central collection, topup and revocation passed.")
                print("Apartano real WordPress HTTP OTP lifecycle passed; provider simulated.")
            finally:
                server.terminate()
                server.wait(timeout=10)
    finally:
        plugin.unlink(missing_ok=True)
