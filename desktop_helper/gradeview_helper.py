#!/usr/bin/env python3
"""
GradeView Online - Desktop Sync Helper (Windows)
================================================
Runs in the system tray. When GradeView's "Open" button is clicked, the browser
calls this helper's local endpoint (http://127.0.0.1:8765/open?...). The helper:

  1. Downloads the latest server workbook from Railway (sync_api.php).
  2. Opens it in Microsoft Excel (editable local working copy).
  3. Watches the file; when it stops changing after a save, uploads it back.
  4. Shows Synced / Syncing / Error in the tray tooltip.

Only the Python standard library is required. The tray icon is optional and
uses `pystray` + `Pillow` if installed; otherwise it runs headless (console).

CONFIG
------
Configuration is optional. GradeView automatically passes a fresh device token
and the server URL each time you click "Open", so the helper pairs itself with
no manual setup. A `gradeview_helper.json` next to this script can still be used
to pin a server/port:

    {
      "server": "https://your-app.up.railway.app",
      "token":  "",
      "port":   8765
    }
"""

import json
import os
import re
import sys
import time
import shutil
import hashlib
import threading
import webbrowser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib import request, parse
from urllib.error import URLError, HTTPError

APP_NAME = "GradeView Sync Helper"
CONFIG_PATH = os.path.join(os.path.dirname(os.path.abspath(__file__)), "gradeview_helper.json")
WORK_DIR = os.path.join(os.environ.get("LOCALAPPDATA", os.path.expanduser("~")), "GradeViewHelper", "working")
POLL_SECONDS = 2.0
STABLE_SECONDS = 3.0
MAX_RETRIES = 3

DEFAULT_CONFIG = {"server": "https://gradeview-online-production.up.railway.app", "token": "", "port": 8765}


def normalize_server(url):
    """Ensure the server URL has a scheme so urllib never raises 'unknown url type'."""
    url = (url or "").strip()
    if not url:
        return DEFAULT_CONFIG["server"]
    if not re.match(r'^https?://', url, re.IGNORECASE):
        url = "https://" + url
    # Public hosts must use HTTPS; keep localhost on HTTP for local testing.
    if re.match(r'^http://', url, re.IGNORECASE) and not re.search(r'@(localhost|127\.0\.0\.1)(:|\b|/)', url, re.IGNORECASE):
        url = re.sub(r'^http://', 'https://', url, flags=re.IGNORECASE)
    return url.rstrip("/")


def load_config():
    if not os.path.isfile(CONFIG_PATH):
        with open(CONFIG_PATH, "w", encoding="utf-8") as f:
            json.dump(DEFAULT_CONFIG, f, indent=2)
        print("Created config:", CONFIG_PATH)
    try:
        with open(CONFIG_PATH, "r", encoding="utf-8") as f:
            cfg = json.load(f)
    except Exception:
        cfg = dict(DEFAULT_CONFIG)
    cfg["server"] = normalize_server(cfg.get("server"))
    cfg.setdefault("token", "")
    cfg.setdefault("port", 8765)
    return cfg


CFG = load_config()
SERVER = CFG["server"]
TOKEN = CFG["token"]
PORT = int(CFG["port"])

# monitored files: stored -> dict(path, name, token, base_sha1, last_sig, stable_since, state)
MONITOR = {}
LOCK = threading.Lock()
TRAY = None  # pystray.Icon if available


def sha1_file(path):
    h = hashlib.sha1()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(65536), b""):
            h.update(chunk)
    return h.hexdigest()


def api_url(action, **params):
    q = {"action": action, "token": TOKEN}
    q.update({k: v for k, v in params.items() if v is not None})
    return normalize_server(SERVER) + "/sync_api.php?" + parse.urlencode(q)


def set_state(stored, state):
    with LOCK:
        if stored in MONITOR:
            MONITOR[stored]["state"] = state
    refresh_tray()


def download(stored, name):
    os.makedirs(WORK_DIR, exist_ok=True)
    dest = os.path.join(WORK_DIR, stored)
    tmp = dest + ".part"
    last = None
    for attempt in range(MAX_RETRIES):
        try:
            url = api_url("download", stored=stored)
            req = request.Request(url, headers={"X-GV-Token": TOKEN})
            with request.urlopen(req, timeout=60) as r, open(tmp, "wb") as out:
                shutil.copyfileobj(r, out)
            os.replace(tmp, dest)
            return dest
        except HTTPError as e:
            last = e
            if e.code in (401, 403, 404):
                raise
        except (URLError, Exception) as e:
            last = e
        time.sleep(1.5 * (attempt + 1))
    raise last


def upload(stored, path, base_sha1):
    url = api_url("upload")
    boundary = "----GVBoundary" + hashlib.sha1(str(time.time()).encode()).hexdigest()[:12]
    fname = os.path.basename(path)
    with open(path, "rb") as f:
        content = f.read()

    def field(name, value):
        return ("--%s\r\nContent-Disposition: form-data; name=\"%s\"\r\n\r\n%s\r\n" % (boundary, name, value)).encode()

    body = bytearray()
    body += field("stored", stored)
    body += field("base_sha1", base_sha1)
    body += ("--%s\r\nContent-Disposition: form-data; name=\"file\"; filename=\"%s\"\r\n"
             "Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n"
             % (boundary, fname)).encode()
    body += content
    body += ("\r\n--%s--\r\n" % boundary).encode()

    last = None
    for attempt in range(MAX_RETRIES):
        try:
            req = request.Request(url, data=bytes(body), method="POST", headers={
                "X-GV-Token": TOKEN,
                "Content-Type": "multipart/form-data; boundary=" + boundary,
            })
            with request.urlopen(req, timeout=90) as r:
                return json.loads(r.read().decode())
        except HTTPError as e:
            last = e
            if e.code == 409:
                # Preserve the local edited copy so a genuine conflict is recoverable.
                try:
                    shutil.copy2(path, path + ".conflict-" + time.strftime("%Y%m%d-%H%M%S"))
                except Exception:
                    pass
                raise
            if e.code in (401, 403, 404):
                raise
        except (URLError, Exception) as e:
            last = e
        time.sleep(1.5 * (attempt + 1))
    raise last


def open_workbook(stored, name):
    stored = os.path.basename(stored)
    if not stored or stored.startswith("~$"):
        return False, "Invalid workbook identifier."
    try:
        # Reuse the same local working file (never create a new copy per Open).
        with LOCK:
            existing = MONITOR.get(stored)
        if existing and os.path.isfile(existing["path"]):
            try:
                local_sig = sha1_file(existing["path"])
            except Exception:
                local_sig = ""
            if local_sig == existing.get("base_sha1"):
                # No unsynced local edits: fall through to fetch the latest server copy.
                pass
            elif existing.get("state") not in ("error",):
                os.startfile(existing["path"])
                set_state(stored, existing.get("state", "editing"))
                return True, "Opened existing working copy (unsynced edits preserved)"

        set_state(stored, "syncing")
        path = download(stored, name)
        base = sha1_file(path)
        with LOCK:
            MONITOR[stored] = {
                "path": path, "name": name, "token": TOKEN, "base_sha1": base,
                "last_sig": (base, os.path.getsize(path)), "stable_since": time.time(),
                "state": "editing",
            }
        os.startfile(path)  # opens in Excel (default app), editable local copy
        set_state(stored, "editing")
        return True, "Opened in Excel"
    except HTTPError as e:
        set_state(stored, "error")
        if e.code == 409:
            return False, "Conflict: the server copy changed. Re-open to get the latest."
        return False, "Server error %s: %s" % (e.code, e.read().decode(errors="ignore")[:200])
    except (URLError, Exception) as e:
        set_state(stored, "error")
        return False, str(e)


def monitor_loop():
    while True:
        time.sleep(POLL_SECONDS)
        with LOCK:
            items = list(MONITOR.items())
        for stored, info in items:
            path = info["path"]
            if not os.path.isfile(path):
                continue
            try:
                sig = (sha1_file(path), os.path.getsize(path))
            except Exception:
                continue
            if sig != info["last_sig"]:
                info["last_sig"] = sig
                info["stable_since"] = time.time()
                if info["state"] != "error":
                    set_state(stored, "syncing")
            else:
                # unchanged since last poll; upload once stable and different from base
                stable_for = time.time() - info["stable_since"]
                if stable_for >= STABLE_SECONDS and sig[0] != info["base_sha1"] and info["state"] != "error":
                    info["state"] = "uploading"
                    refresh_tray()
                    try:
                        res = upload(stored, path, info["base_sha1"])
                        if res.get("ok"):
                            info["base_sha1"] = res.get("sha1", sig[0])
                            info["stable_since"] = time.time()
                            set_state(stored, "synced")
                        else:
                            set_state(stored, "error")
                    except HTTPError as e:
                        if e.code == 409:
                            # conflict: keep base, surface error; user can re-open
                            set_state(stored, "error")
                        else:
                            set_state(stored, "error")
                    except Exception:
                        set_state(stored, "error")


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def _send(self, code, body, ctype="application/json"):
        data = body.encode() if isinstance(body, str) else body
        self.send_response(code)
        self.send_header("Content-Type", ctype)
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def _origin_ok(self):
        """Reject cross-site browser requests (CSRF) while allowing the GradeView site."""
        origin = self.headers.get("Origin")
        if not origin or origin == "null":
            return True
        try:
            o = parse.urlparse(origin).netloc.lower()
            s = parse.urlparse(normalize_server(SERVER)).netloc.lower()
            return bool(o) and o == s
        except Exception:
            return False

    def do_GET(self):
        global TOKEN, SERVER
        parsed = parse.urlparse(self.path)
        qs = parse.parse_qs(parsed.query)
        if parsed.path == "/ping":
            self._send(200, json.dumps({"ok": True, "app": APP_NAME}))
            return
        if parsed.path == "/open":
            # Auto-pairing: the server passes a fresh device token and its own
            # URL on every Open, so no manual config/token setup is required.
            t = (qs.get("token") or [""])[0]
            s = (qs.get("server") or [""])[0]
            if t:
                TOKEN = t
            if s:
                SERVER = normalize_server(s)
            if not self._origin_ok():
                self._send(403, json.dumps({"ok": False, "error": "Origin not allowed."}))
                return
            stored = (qs.get("stored") or [""])[0]
            name = (qs.get("name") or [stored] or ["grade.xlsx"])[0]
            if not stored:
                self._send(400, json.dumps({"ok": False, "error": "missing stored"}))
                return
            ok, msg = open_workbook(stored, name)
            self._send(200 if ok else 500, json.dumps({"ok": ok, "message": msg}))
            return
        self._send(404, json.dumps({"ok": False, "error": "not found"}))


def refresh_tray():
    if TRAY is None:
        return
    states = []
    with LOCK:
        for stored, info in MONITOR.items():
            states.append("%s: %s" % (info["name"], info["state"]))
    tip = APP_NAME + ("\n" + "\n".join(states) if states else "\nIdle")
    try:
        TRAY.title = tip
    except Exception:
        pass


def run_tray():
    global TRAY
    try:
        import pystray
        from PIL import Image, ImageDraw
    except Exception:
        return
    img = Image.new("RGB", (64, 64), (79, 70, 229))
    d = ImageDraw.Draw(img)
    d.ellipse((16, 16, 48, 48), fill=(255, 255, 255))
    menu = pystray.Menu(
        pystray.MenuItem("Open GradeView", lambda: webbrowser.open(SERVER)),
        pystray.MenuItem("Quit", lambda icon, item: (icon.stop(), os._exit(0))),
    )
    TRAY = pystray.Icon("gradeview_helper", img, APP_NAME, menu)
    threading.Thread(target=TRAY.run, daemon=True).start()


def main():
    os.makedirs(WORK_DIR, exist_ok=True)
    if not TOKEN:
        print("Waiting for GradeView (click Open in Manage Grade to auto-pair).")
    run_tray()
    threading.Thread(target=monitor_loop, daemon=True).start()
    httpd = ThreadingHTTPServer(("127.0.0.1", PORT), Handler)
    print("%s listening on http://127.0.0.1:%d  (server: %s)" % (APP_NAME, PORT, SERVER))
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        pass


if __name__ == "__main__":
    main()