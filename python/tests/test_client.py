"""No key and no network: a small made-up API answers on this machine."""

import inspect
import json
import re
import threading
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

import pytest

from apihorseracing import ApiError, HorseRacingAPI


class Fake:
    def __init__(self):
        fake = self
        self.answers, self.calls = [], []

        class Handler(BaseHTTPRequestHandler):
            def do_GET(self):
                fake.calls.append((self.path, {k.lower(): v for k, v in self.headers.items()}))
                status, body = fake.answers[min(len(fake.calls), len(fake.answers)) - 1]
                raw = body.encode() if isinstance(body, str) else json.dumps(body).encode()
                self.send_response(status)
                self.end_headers()
                self.wfile.write(raw)

            def log_message(self, *args):
                pass

        self.server = HTTPServer(("127.0.0.1", 0), Handler)
        self.url = f"http://127.0.0.1:{self.server.server_port}"
        threading.Thread(target=self.server.serve_forever, args=(0.01,), daemon=True).start()

    def say(self, *answers):
        self.answers, self.calls = list(answers), []


@pytest.fixture
def fake():
    f = Fake()
    yield f
    f.server.shutdown()
    f.server.server_close()


@pytest.fixture
def api(fake):
    return HorseRacingAPI("test-key", base_url=fake.url)


def test_the_address_the_key_and_the_filters(fake, api):
    fake.say((200, {"data": [], "meta": {"plan": "free"}}))
    assert api.results_yesterday(region="GB", course=None)["meta"]["plan"] == "free"
    path, headers = fake.calls[0]
    assert path == "/v1/results/yesterday?region=GB" and headers["x-api-key"] == "test-key"
    HorseRacingAPI("k", base_url=fake.url + "/v1/").countries()
    assert fake.calls[1][0] == "/v1/countries"
    # Every path has the version in it, so the usual address must not.
    assert HorseRacingAPI("k").base_url == "https://api.apihorseracing.com"


def test_every_method_calls_the_endpoint_the_readme_gives(fake, api):
    rows = re.findall(r"^\| `(\w+)\(([^)]*)\)` \| `([^`]+)`", (Path(__file__).parent.parent / "README.md").read_text(), re.M)
    fake.say((200, {"data": [], "meta": {}}))
    for name, args, path in rows:
        getattr(api, name)(*["id/1"] * args.count(","))
        assert fake.calls[-1][0] == re.sub(r"\{\w+\}", "id%2F1", path), name
    public = {n for n, _ in inspect.getmembers(HorseRacingAPI, inspect.isfunction) if not n.startswith("_")} - {"pages"}
    assert public == {name for name, _, _ in rows} and len(public) == 64


def test_pages(fake, api):
    fake.say((200, {"data": [1, 2], "meta": {"next_cursor": "abc"}}), (200, {"data": [3], "meta": {"next_cursor": None}}))
    assert list(api.pages(api.races_search, region="GB")) == [1, 2, 3] and "cursor=abc" in fake.calls[1][0]
    fake.say((200, {"data": [1], "meta": {"next_cursor": "same"}}))
    assert list(api.pages(api.races_search)) == [1, 1] and len(fake.calls) == 2


def test_refusals_say_why(fake, api):
    fake.say((403, {"error": {"code": "upgrade_required", "message": "Made-up reason.", "request_id": "req_1"}}))
    with pytest.raises(ApiError, match="Made-up reason") as e:
        api.market_movers()
    assert (e.value.status, e.value.code, e.value.request_id) == (403, "upgrade_required", "req_1")


def test_anything_else_is_an_api_error_too(fake, api):
    for answer in ((502, "<html>"), (500, "[]"), (200, "<html>"), (200, "[]")):
        fake.say(answer)
        with pytest.raises(ApiError):
            api.countries()
    with pytest.raises(ApiError, match="Could not reach"):
        HorseRacingAPI("k", base_url="http://127.0.0.1:1").countries()
    with pytest.raises(ValueError):
        HorseRacingAPI("")
