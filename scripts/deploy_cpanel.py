"""Deploy out/ to the client's cPanel (wmpratama.co.id) over the cPanel API. No SSH needed.

    npm run build:static                       # builds out/ (from a path without an apostrophe)
    CPANEL_PASS=... python scripts/deploy_cpanel.py
    CPANEL_PASS=... WMP_ADMIN_PASSWORD=... python scripts/deploy_cpanel.py --admin-email info@wmpratama.co.id

What it does:
  1. zips out/ (incl. .htaccess, admin/, cms/)
  2. signs in, creates a temporary API token (cPanel binds sessions to the client IP, which
     changes between requests on some connections; the token does not care)
  3. uploads the zip to the home folder, removes the previous build from public_html (a stale
     file left at a public path would be served as is: the host's nginx front serves static
     files without reading .htaccess), extracts the zip there, deletes the zip.
     Untouched: uploads/ (admin photos), dot folders (.well-known/), cgi-bin/, the Search
     Console file (google*.html), and ~/wmp-cms (admin accounts and edits, outside the web root)
  4. --admin-email: creates ~/wmp-cms/users.json with that admin if it does not exist yet
     (password from WMP_ADMIN_PASSWORD, hashed with the local PHP's password_hash)
  5. revokes the token and checks the home page and /admin

Env: CPANEL_HOST (default wmpratama.co.id), CPANEL_USER (default wmpratam), CPANEL_PASS,
     PHP (php binary for hashing, default "php").
"""
import argparse
import json
import os
import secrets
import ssl
import subprocess
import sys
import tempfile
import time
import urllib.parse
import urllib.request
import zipfile
from http.cookiejar import CookieJar

HOST = os.environ.get("CPANEL_HOST", "wmpratama.co.id")
USER = os.environ.get("CPANEL_USER", "wmpratam")
BASE = f"https://{HOST}:2083"
HOME = f"/home/{USER}"


def retry(fn, tries=6, wait=4):
    for i in range(tries):
        try:
            return fn()
        except Exception as e:  # network resets and expired sessions are common here
            if i == tries - 1:
                raise
            print(f"  retry {i + 1}: {e}")
            time.sleep(wait)


def login_token():
    jar = CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
    data = urllib.parse.urlencode({"user": USER, "pass": os.environ["CPANEL_PASS"]}).encode()
    res = json.loads(opener.open(f"{BASE}/login/?login_only=1", data, timeout=60).read())
    if res.get("status") != 1:
        raise RuntimeError(f"cPanel login failed: {res.get('message')}")
    sec = res["security_token"]
    name = "deploy-" + secrets.token_hex(4)
    out = json.loads(opener.open(f"{BASE}{sec}/execute/Tokens/create_full_access?name={name}", timeout=60).read())
    if not out.get("status"):
        raise RuntimeError(f"token: {out.get('errors')}")
    return name, out["data"]["token"]


class Api:
    def __init__(self, token):
        self.auth = f"cpanel {USER}:{token}"

    def call(self, path, params=None, body=None, headers=None, timeout=120):
        url = f"{BASE}/{path}" + ("?" + urllib.parse.urlencode(params, doseq=True) if params else "")
        req = urllib.request.Request(url, data=body, headers={"Authorization": self.auth, **(headers or {})})
        return json.loads(urllib.request.urlopen(req, timeout=timeout).read())

    def uapi(self, module, fn, **params):
        out = self.call(f"execute/{module}/{fn}", params)
        if not out.get("status"):
            raise RuntimeError(f"{module}/{fn}: {out.get('errors')}")
        return out.get("data")

    def api2(self, module, fn, **params):
        p = {"cpanel_jsonapi_user": USER, "cpanel_jsonapi_apiversion": 2, "cpanel_jsonapi_module": module, "cpanel_jsonapi_func": fn, **params}
        out = self.call("json-api/cpanel", p)
        data = out.get("cpanelresult", {})
        if data.get("error"):
            raise RuntimeError(f"{module}::{fn}: {data['error']}")
        return data.get("data")

    def upload(self, local, remote_dir):
        boundary = "----wmp" + secrets.token_hex(8)
        name = os.path.basename(local)
        with open(local, "rb") as f:
            payload = f.read()
        body = (
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"dir\"\r\n\r\n{remote_dir}\r\n"
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"overwrite\"\r\n\r\n1\r\n"
            f"--{boundary}\r\nContent-Disposition: form-data; name=\"file-1\"; filename=\"{name}\"\r\n"
            f"Content-Type: application/zip\r\n\r\n"
        ).encode() + payload + f"\r\n--{boundary}--\r\n".encode()
        out = self.call("execute/Fileman/upload_files", body=body, headers={"Content-Type": f"multipart/form-data; boundary={boundary}"}, timeout=900)
        if not out.get("status") or out["data"].get("failed"):
            raise RuntimeError(f"upload: {out.get('errors') or out['data']}")


def build_zip():
    if not os.path.isfile("out/index.html") or not os.path.isfile("out/cms/manifest.json"):
        sys.exit("out/ is missing or incomplete: run npm run build:static first")
    path = os.path.join(tempfile.gettempdir(), "wmp-deploy.zip")
    with zipfile.ZipFile(path, "w", zipfile.ZIP_DEFLATED) as z:
        for root, dirs, files in os.walk("out"):
            if root == "out" and "uploads" in dirs:
                dirs.remove("uploads")  # local test uploads; the server's own uploads/ stays as it is
            for f in files:
                full = os.path.join(root, f)
                z.write(full, os.path.relpath(full, "out").replace(os.sep, "/"))
    print(f"zip: {os.path.getsize(path) / 1e6:.1f} MB")
    return path


def is_kept(name):
    return (name.startswith(".") and name != ".htaccess") or name in ("cgi-bin", "uploads") or (name.startswith("google") and name.endswith(".html"))


def clear_build(api, docroot):
    for f in retry(lambda: api.uapi("Fileman", "list_files", dir=docroot, show_hidden=1)):
        if not is_kept(f["file"]):
            retry(lambda: api.api2("Fileman", "fileop", op="unlink", sourcefiles=f"{docroot}/{f['file']}", doubledecode=0))


def users_json(email, name, password):
    php = os.environ.get("PHP", "php")
    code = "echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);"
    h = subprocess.run([php, "-r", code], input=password, capture_output=True, text=True, check=True).stdout.strip()
    if not h.startswith("$2y$"):
        raise RuntimeError("could not hash the password with the local PHP")
    return json.dumps({"users": [{"email": email.lower(), "name": name, "hash": h, "created": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime())}]}, indent=2)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--admin-email")
    ap.add_argument("--admin-name", default="WM Pratama")
    args = ap.parse_args()
    if args.admin_email and len(os.environ.get("WMP_ADMIN_PASSWORD", "")) < 10:
        sys.exit("set WMP_ADMIN_PASSWORD (at least 10 characters)")

    zpath = build_zip()
    token_name, token = retry(login_token)
    api = Api(token)
    try:
        print("upload ...")
        retry(lambda: api.upload(zpath, HOME))
        print("remove the previous build ...")
        clear_build(api, f"{HOME}/public_html")
        print("extract into public_html ...")
        retry(lambda: api.api2("Fileman", "fileop", op="extract", sourcefiles=f"{HOME}/wmp-deploy.zip", destfiles=f"{HOME}/public_html", doubledecode=0))
        retry(lambda: api.api2("Fileman", "fileop", op="unlink", sourcefiles=f"{HOME}/wmp-deploy.zip", doubledecode=0))
        if args.admin_email:
            listing = retry(lambda: api.uapi("Fileman", "list_files", dir=HOME))
            if not any(f.get("file") == "wmp-cms" for f in listing):
                retry(lambda: api.api2("Fileman", "mkdir", path=HOME, name="wmp-cms", permissions="0750"))
            existing = retry(lambda: api.uapi("Fileman", "list_files", dir=f"{HOME}/wmp-cms"))
            if any(f.get("file") == "users.json" for f in existing):
                print("~/wmp-cms/users.json exists: admin accounts left as they are")
            else:
                content = users_json(args.admin_email, args.admin_name, os.environ["WMP_ADMIN_PASSWORD"])
                retry(lambda: api.uapi("Fileman", "save_file_content", dir=f"{HOME}/wmp-cms", file="users.json", content=content))
                print(f"admin created: {args.admin_email}")
    finally:
        try:
            api.uapi("Tokens", "revoke", name=token_name)
        except Exception as e:
            print(f"warning: revoke the API token {token_name} in cPanel ({e})")
        os.remove(zpath)

    ctx = ssl.create_default_context()
    for path, marker in [("/?v=" + secrets.token_hex(3), "Winarto Mitra Pratama"), ("/admin/?p=login", "Website admin")]:
        body = urllib.request.urlopen(f"https://{HOST}{path}", timeout=60, context=ctx).read().decode("utf8", "replace")
        print(("ok  " if marker in body else "FAIL"), path)


if __name__ == "__main__":
    main()
