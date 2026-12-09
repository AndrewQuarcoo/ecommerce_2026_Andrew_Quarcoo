"""Serve the prototypes folder on 127.0.0.1:8765 and accept
POST /save?name=<file>.png (a PNG data URL as the body) into
prototypes/results/, so test runs in the browser can write their
comparison images to disk."""
import base64
import http.server
import os
import re
import sys
import urllib.parse

ROOT = sys.argv[1]
RESULTS = os.path.join(ROOT, "results")
os.makedirs(RESULTS, exist_ok=True)


ISOLATE = os.environ.get("ISOLATE", "1") == "1"


class Handler(http.server.SimpleHTTPRequestHandler):
    def __init__(self, *a, **kw):
        super().__init__(*a, directory=ROOT, **kw)

    def end_headers(self):
        # Cross-origin isolation lets ONNX Runtime use several CPU threads
        # (SharedArrayBuffer). "credentialless" keeps CDN scripts, model
        # downloads and Google Fonts loading without extra headers.
        if ISOLATE:
            self.send_header("Cross-Origin-Opener-Policy", "same-origin")
            self.send_header("Cross-Origin-Embedder-Policy", "credentialless")
        self.send_header("Cache-Control", "no-store")
        super().end_headers()

    def do_POST(self):
        url = urllib.parse.urlparse(self.path)
        q = urllib.parse.parse_qs(url.query)
        name = q.get("name", [""])[0]
        # Only these folders under the prototypes root can be written.
        dirs = {"results": RESULTS, "gt": os.path.join(ROOT, "paint-visualizer", "tests", "ground-truth"),
                "grid": os.path.join(RESULTS, "grid"), "eval": os.path.join(RESULTS, "eval")}
        target = dirs.get(q.get("dir", ["results"])[0])
        if url.path != "/save" or not target or not re.fullmatch(r"[\w.-]+\.(png|jpg|md|json|html)", name):
            self.send_error(400)
            return
        os.makedirs(target, exist_ok=True)
        body = self.rfile.read(int(self.headers.get("Content-Length", 0))).decode()
        if name.endswith((".md", ".json", ".html")):
            data = body.encode()
        else:
            data = base64.b64decode(body.split(",", 1)[1])
        with open(os.path.join(target, name), "wb") as f:
            f.write(data)
        self.send_response(204)
        self.end_headers()


http.server.ThreadingHTTPServer(("127.0.0.1", 8765), Handler).serve_forever()
