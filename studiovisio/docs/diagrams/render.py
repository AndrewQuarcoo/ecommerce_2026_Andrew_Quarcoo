#!/usr/bin/env python3
"""render.py - re-render every .puml in this folder to .png and .svg.

Uses the public PlantUML server (no local Java/Graphviz needed):
the source is deflated and encoded in PlantUML's base64 alphabet and
fetched from https://www.plantuml.com/plantuml/{png,svg}/<encoded>.
Long sources fall back to POSTing the text.

    python3 docs/diagrams/render.py            # all diagrams
    python3 docs/diagrams/render.py erd class  # just these

Exit status is non-zero if any diagram fails (the server reports a
syntax error with an X-PlantUML-Diagram-Error header).
"""
import pathlib
import sys
import time
import urllib.request
import urllib.error
import zlib

SERVER = "https://www.plantuml.com/plantuml"
HERE = pathlib.Path(__file__).resolve().parent
ALPHABET = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz-_"


def encode(text: str) -> str:
    data = zlib.compress(text.encode("utf-8"), 9)[2:-4]  # raw deflate
    out = []
    for i in range(0, len(data), 3):
        chunk = data[i:i + 3] + b"\0" * (3 - len(data[i:i + 3]))
        b1, b2, b3 = chunk
        for c in (b1 >> 2, ((b1 & 0x3) << 4) | (b2 >> 4), ((b2 & 0xF) << 2) | (b3 >> 6), b3 & 0x3F):
            out.append(ALPHABET[c])
    return "".join(out)


def fetch(fmt: str, text: str):
    enc = encode(text)
    headers = {"User-Agent": "studiovisio-diagrams/1.0"}
    if len(enc) < 7000:
        req = urllib.request.Request(f"{SERVER}/{fmt}/{enc}", headers=headers)
    else:
        req = urllib.request.Request(f"{SERVER}/{fmt}", data=text.encode("utf-8"),
                                     headers={**headers, "Content-Type": "text/plain"})
    for attempt in range(4):
        try:
            with urllib.request.urlopen(req, timeout=90) as r:
                return r.read(), r.headers.get("X-PlantUML-Diagram-Error"), r.headers.get("X-PlantUML-Diagram-Error-Line")
        except urllib.error.HTTPError as e:
            # The server answers 400 with an error image for bad syntax.
            if e.code == 400:
                return e.read(), e.headers.get("X-PlantUML-Diagram-Error") or "HTTP 400", e.headers.get("X-PlantUML-Diagram-Error-Line")
            if attempt == 3:
                raise
        except urllib.error.URLError:
            if attempt == 3:
                raise
        time.sleep(2 * (attempt + 1))


def main(names):
    files = sorted(HERE.glob("*.puml"))
    if names:
        files = [f for f in files if f.stem in names]
    failed = 0
    for f in files:
        text = f.read_text(encoding="utf-8")
        for fmt in ("png", "svg"):
            body, err, line = fetch(fmt, text)
            if err:
                failed += 1
                print(f"FAIL {f.name} ({fmt}): {err} at line {line}")
                break
            (HERE / f"{f.stem}.{fmt}").write_bytes(body)
        else:
            print(f"ok   {f.stem}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
