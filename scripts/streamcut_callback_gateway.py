"""Forward Streamcut event callbacks through ngrok to local Laravel."""

from http.client import HTTPConnection
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import re


CALLBACK_PATH = re.compile(r"/api/events/[1-9][0-9]*/streamcut")
UPSTREAM_HOST = "127.0.0.1"
UPSTREAM_PORT = 8000
LISTEN_PORT = 8765
MAX_BODY_BYTES = 2_000_000
FORWARDED_HEADERS = (
    "Content-Type",
    "X-Streamcut-Event",
    "X-Streamcut-Delivery",
    "X-Streamcut-Timestamp",
    "X-Streamcut-Signature",
)


class CallbackGateway(BaseHTTPRequestHandler):
    def do_POST(self):
        if CALLBACK_PATH.fullmatch(self.path) is None:
            self.send_error(404)
            return

        try:
            length = int(self.headers.get("Content-Length", ""))
        except ValueError:
            self.send_error(411)
            return
        if length < 0 or length > MAX_BODY_BYTES:
            self.send_error(413)
            return

        body = self.rfile.read(length)
        if len(body) != length:
            self.send_error(400)
            return

        headers = {name: self.headers[name] for name in FORWARDED_HEADERS if self.headers.get(name)}
        headers["Content-Length"] = str(length)
        connection = HTTPConnection(UPSTREAM_HOST, UPSTREAM_PORT, timeout=300)
        try:
            connection.request("POST", self.path, body=body, headers=headers)
            response = connection.getresponse()
            response_body = response.read()
            self.send_response(response.status)
            self.send_header("Content-Type", response.getheader("Content-Type", "application/json"))
            self.send_header("Content-Length", str(len(response_body)))
            self.end_headers()
            self.wfile.write(response_body)
        except OSError:
            self.send_error(502)
        finally:
            connection.close()

    def do_GET(self):
        self.send_error(404)


if __name__ == "__main__":
    ThreadingHTTPServer(("127.0.0.1", LISTEN_PORT), CallbackGateway).serve_forever()
