"""HTTP checks for the local growing HLS fixture; no final REST paths are implied."""

import json
import os
import sys
import threading
import time
import unittest
from http.server import ThreadingHTTPServer
from pathlib import Path
from urllib.error import HTTPError
from urllib.request import urlopen

sys.path.insert(0, str(Path(__file__).parent))
from media_engine_http_fixture import make_handler


class MediaEngineHttpFixtureTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        root = Path(os.environ.get("MEDIA_ENGINE_LONG_FIXTURE", Path(__file__).resolve().parents[1] / "storage" / "app" / "media-engine-validation-004"))
        if not (root / "fixture.json").is_file():
            raise unittest.SkipTest("Generate the long Media Engine fixture first")
        cls.server = ThreadingHTTPServer(("127.0.0.1", 0), make_handler(root))
        cls.thread = threading.Thread(target=cls.server.serve_forever, daemon=True)
        cls.thread.start()
        cls.base = f"http://127.0.0.1:{cls.server.server_port}"

    @classmethod
    def tearDownClass(cls):
        cls.server.shutdown()
        cls.server.server_close()

    def get(self, path):
        with urlopen(self.base + path, timeout=5) as response:
            return response.read(), response.headers["Content-Type"]

    def test_active_proxy_and_original_manifests_are_distinct_and_growing(self):
        proxy, proxy_type = self.get("/fixture/proxy/dvr.m3u8")
        original, original_type = self.get("/fixture/original/dvr.m3u8")
        self.assertEqual("application/vnd.apple.mpegurl", proxy_type)
        self.assertEqual(proxy_type, original_type)
        self.assertIn(b"#EXT-X-PROGRAM-DATE-TIME", proxy)
        self.assertNotIn(b"#EXT-X-ENDLIST", proxy)
        self.assertNotIn(b"#EXT-X-ENDLIST", original)
        self.assertNotEqual(proxy, original)
        first = json.loads(self.get("/fixture/state.json")[0])["available_seconds"]
        time.sleep(1.1)
        second = json.loads(self.get("/fixture/state.json")[0])["available_seconds"]
        self.assertGreater(second, first)

    def test_remote_segment_is_available_and_traversal_is_rejected(self):
        segment, content_type = self.get("/fixture/original/segment_000000.ts")
        self.assertEqual("video/mp2t", content_type)
        self.assertGreater(len(segment), 188)
        self.assertEqual(0x47, segment[0])
        with self.assertRaises(HTTPError) as context:
            self.get("/fixture/original/../../fixture.json")
        self.assertEqual(404, context.exception.code)


if __name__ == "__main__":
    unittest.main()
