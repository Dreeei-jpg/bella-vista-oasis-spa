"""Request-level PHP CGI tests without network access or a live database.

Runs an isolated copy of the deployment bundle. Never changes workspace config
or production records. This does not replace live database/authentication tests.
"""
from pathlib import Path
import http.cookies
import json
import os
import re
import secrets
import shutil
import subprocess
import sys
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
RELEASE = Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / "var/bella-vista-infinityfree-auth"
QA = ROOT / "var/infinityfree-auth-release-cgi"
SITE = QA / "htdocs"
SESSIONS = QA / "sessions"
shutil.copytree(RELEASE / "htdocs", SITE, dirs_exist_ok=True)
SESSIONS.mkdir(parents=True, exist_ok=True)
installation_key = secrets.token_hex(32)
(SITE / "config/local.php").write_text(
    (SITE / "config/local.example.php").read_text(encoding="utf-8").replace(
        "'installation_key' => ''", f"'installation_key' => '{installation_key}'"
    ), encoding="utf-8",
)
CGI = "C:/xampp/php/php-cgi.exe"
cookie = http.cookies.SimpleCookie()
checks = 0

def check(ok, label):
    global checks
    if not ok:
        raise AssertionError(label)
    checks += 1
    print("PASS:", label)

def request(path, data=None):
    page, _, query = path.partition("?")
    body = urllib.parse.urlencode(data).encode() if data is not None else b""
    env = os.environ.copy()
    env.pop("BELLA_VISTA_IGNORE_LOCAL_CONFIG", None)
    env.update({
        "REDIRECT_STATUS": "200", "GATEWAY_INTERFACE": "CGI/1.1",
        "SCRIPT_FILENAME": str(SITE / page.lstrip("/")),
        "SCRIPT_NAME": page, "REQUEST_URI": path, "QUERY_STRING": query,
        "REQUEST_METHOD": "POST" if data is not None else "GET",
        "SERVER_PROTOCOL": "HTTP/1.1", "SERVER_NAME": "localhost",
        "SERVER_PORT": "443", "REMOTE_ADDR": "127.0.0.1", "HTTPS": "on",
        "CONTENT_TYPE": "application/x-www-form-urlencoded", "CONTENT_LENGTH": str(len(body)),
        "HTTP_COOKIE": "; ".join(f"{k}={v.value}" for k, v in cookie.items()),
    })
    start = time.monotonic()
    result = subprocess.run([CGI, "-d", f"session.save_path={SESSIONS}", "-d", "display_errors=0"],
                            input=body, capture_output=True, env=env, timeout=12)
    raw = result.stdout.decode("utf-8", errors="replace")
    headers, _, html = raw.partition("\r\n\r\n")
    if not html:
        headers, _, html = raw.partition("\n\n")
    status = re.search(r"^Status: (\d+)", headers, re.M)
    status = int(status.group(1)) if status else 200
    for match in re.finditer(r"^Set-Cookie:\s*([^\r\n]+)", headers, re.M):
        cookie.load(match.group(1))
    return {"status": status, "headers": headers, "body": html, "time": time.monotonic()-start}

def token(response):
    return re.search(r'name="csrf" value="([a-f0-9]{64})"', response["body"])[1]

for page in ["/public/about.php", "/public/gallery.php", "/public/terms.php", "/public/auth/login.php", "/public/auth/register.php"]:
    response = request(page)
    check(response["status"] == 200 and "Fatal error" not in response["body"], page + " renders without a database connection")
    check('href="/public/assets/css/base.css"' in response["body"], page + " retains nested public asset URLs")

check(request("/public/customer/dashboard.php")["status"] == 303, "Guest customer dashboard redirects to login")
check(request("/public/admin/index.php")["status"] == 303, "Guest administrator page redirects to login")
check(request("/public/auth/login.php", {"csrf": "invalid"})["status"] == 403, "Login CSRF protection remains enforced")
check(request("/public/auth/register.php", {"csrf": "invalid"})["status"] == 403, "Registration CSRF protection remains enforced")
check(request("/public/auth/logout.php")["status"] == 405, "Logout remains POST only")

response=request("/public/auth/login.php")
failed=request("/public/auth/login.php", {"csrf": token(response), "email": "hosting-qa@example.test", "password": "Valid-QA-Password-123"})
check(failed["status"] == 503 and "BV-DB-CONFIG" in failed["body"], "Incomplete hosted credentials show a safe login diagnostic")
check(failed["time"] < 3, "Incomplete configuration fails promptly instead of trying the database")
response=request("/public/auth/register.php")
failed=request("/public/auth/register.php", {"csrf": token(response), "full_name": "Hosting QA", "email": "hosting-qa@example.test", "phone": "", "password": "Valid-QA-Password-123", "password_confirmation": "Valid-QA-Password-123", "terms": "1"})
check(failed["status"] == 503 and "BV-DB-CONFIG" in failed["body"], "Incomplete hosted credentials show a safe registration diagnostic")
check("REPLACE_WITH" not in failed["body"] and str(ROOT) not in failed["body"] and "SQLSTATE" not in failed["body"], "Public registration does not expose settings, exception text or filesystem paths")

check(request("/public/installation.php")["status"] == 200, "Private checker initially shows only its key form")
bad=request("/public/installation.php", {"installation_key": "wrong"})
check(bad["status"] == 403 and "Uploaded files" not in bad["body"], "Wrong installation key reveals no diagnostics")
key=installation_key
report=request("/public/installation.php", {"installation_key": key})
check("All packaged files are present and match." in report["body"], "Uploaded file inventory passes for the complete package")
check("BV-DB-CONFIG" in report["body"] and "Installation needs attention" in report["body"], "Checker identifies unfilled configuration before account testing")
check(key not in report["body"], "Checker never echoes its access key")

missing=SITE/"app/modules/staffing.php"
original=missing.read_bytes(); missing.unlink()
report=request("/public/installation.php", {"installation_key": key})
check("app/modules/staffing.php" in report["body"] and "Missing:" in report["body"], "Checker identifies a missing staffing upload")
missing.write_bytes(original)
asset=SITE/"public/assets/css/base.css"; original=asset.read_bytes(); asset.write_bytes(original+b"\n/* QA */")
report=request("/public/installation.php", {"installation_key": key})
check("Changed since packaging" in report["body"] and "public/assets/css/base.css" in report["body"], "Checker detects a changed or incomplete asset")
asset.write_bytes(original)

module=SITE/"app/modules/catalog.php"; original=module.read_bytes(); module.unlink()
response=request("/public/index.php")
check(response["status"] == 503 and "Temporarily unavailable" in response["body"] and str(ROOT) not in response["body"], "Incomplete application dependency has a safe fallback without requiring header/footer")
module.write_bytes(original)

local=SITE/"config/local.php"; original=local.read_text()
local.write_text(original.replace(key,""))
check(request("/public/installation.php")["status"] == 404, "Clearing the installation key disables the checker")
local.write_text(original)
print(f"\n{checks} isolated PHP CGI request checks passed; no database success is claimed.")
