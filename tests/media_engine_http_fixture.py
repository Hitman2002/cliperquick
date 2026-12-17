"""Local, unauthenticated HTTP fixture for growing Media Engine HLS tests.

The /fixture paths are test-only and do not represent the final REST contract.
"""

import argparse
import json
import re
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit


def parse_segments(path: Path) -> list[dict]:
    result = []
    duration = None
    date = None
    discontinuity = False
    for line in path.read_text(encoding="utf-8").splitlines():
        if line == "#EXT-X-DISCONTINUITY":
            discontinuity = True
        elif line.startswith("#EXTINF:"):
            duration = float(line.split(":", 1)[1].split(",", 1)[0])
        elif line.startswith("#EXT-X-PROGRAM-DATE-TIME:"):
            date = line.split(":", 1)[1]
        elif re.fullmatch(r"segment_\d{6}\.ts", line):
            result.append({"duration": duration, "date": date, "file": line, "discontinuity": discontinuity})
            duration = None
            date = None
            discontinuity = False
    return result


def make_handler(root: Path):
    started = time.monotonic()
    repo = Path(__file__).resolve().parents[1]
    segments = {source: parse_segments(root / source / "index.m3u8") for source in ("proxy", "original")}

    class Handler(BaseHTTPRequestHandler):
        def do_GET(self):
            path = urlsplit(self.path).path
            if path == "/demo":
                return self.send_file(repo / "tests" / "Js" / "media-engine-player-demo.html", "text/html")
            if path in ("/resources/js/media-engine-proxy-player.js", "/resources/js/hls-video.js"):
                return self.send_file(repo / path.lstrip("/"), "text/javascript")
            if path == "/fixture/state.json":
                available = min(140, 65 + (time.monotonic() - started) * 1.5)
                body = json.dumps({"available_seconds": round(available, 2), "growing": available < 140}).encode()
                return self.send_bytes(body, "application/json")

            match = re.fullmatch(r"/fixture/(proxy|original)/(live|dvr)\.m3u8", path)
            if match:
                source, mode = match.groups()
                available = min(140, 65 + (time.monotonic() - started) * 1.5)
                accumulated = 0.0
                count = 0
                for item in segments[source]:
                    if accumulated + item["duration"] > available:
                        break
                    accumulated += item["duration"]
                    count += 1
                count = max(3, count)
                first = max(0, count - 5) if mode == "live" else 0
                lines = ["#EXTM3U", "#EXT-X-VERSION:3", "#EXT-X-TARGETDURATION:3", f"#EXT-X-MEDIA-SEQUENCE:{first}"]
                if mode == "dvr":
                    lines.append("#EXT-X-PLAYLIST-TYPE:EVENT")
                for item in segments[source][first:count]:
                    if item["discontinuity"]:
                        lines.append("#EXT-X-DISCONTINUITY")
                    lines.extend([f"#EXTINF:{item['duration']:.6f},", f"#EXT-X-PROGRAM-DATE-TIME:{item['date']}", item["file"]])
                return self.send_bytes(("\n".join(lines) + "\n").encode(), "application/vnd.apple.mpegurl")

            match = re.fullmatch(r"/fixture/(proxy|original)/(segment_\d{6}\.ts)", path)
            if match:
                source, name = match.groups()
                if any(item["file"] == name for item in segments[source]):
                    return self.send_file(root / source / name, "video/mp2t")
            self.send_error(404)

        def send_file(self, path: Path, content_type: str):
            if not path.is_file():
                return self.send_error(404)
            return self.send_bytes(path.read_bytes(), content_type)

        def send_bytes(self, body: bytes, content_type: str):
            self.send_response(200)
            self.send_header("Content-Type", content_type)
            self.send_header("Content-Length", str(len(body)))
            self.send_header("Cache-Control", "no-store")
            self.end_headers()
            self.wfile.write(body)

        def log_message(self, format, *args):
            if args and str(args[1]).startswith("4"):
                print(format % args, flush=True)

    return Handler


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("fixture", type=Path)
    parser.add_argument("--port", type=int, default=8765)
    arguments = parser.parse_args()
    root = arguments.fixture.resolve()
    if not (root / "fixture.json").is_file():
        raise SystemExit("Expected a generated Media Engine fixture")
    server = ThreadingHTTPServer(("127.0.0.1", arguments.port), make_handler(root))
    print(f"Serving test-only fixture on http://127.0.0.1:{arguments.port}/demo", flush=True)
    server.serve_forever()


if __name__ == "__main__":
    main()
