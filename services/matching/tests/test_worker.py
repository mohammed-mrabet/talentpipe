import json

import httpx
import pytest

from matching.config import Settings
from matching.core_client import CoreClient, Job, NotFound, TokenProvider
from matching.worker import Outcome, Worker
from tests.conftest import make_pdf

APP = "0193b6c2-6a1e-7c4e-9a51-3f0d0e8a5b21"


def event(event_id="e-1", app=APP, type_="application.submitted"):
    return json.dumps({"eventId": event_id, "type": type_, "version": 1, "payload": {"applicationId": app}}).encode()


class FakeCore:
    def __init__(self, cv=b"", fail=0, gone=False):
        self.cv_bytes = cv or make_pdf("Developpeur PHP Symfony PostgreSQL Docker")
        self.fail, self.gone, self.saved, self.calls = fail, gone, [], 0

    async def job(self, app):
        self.calls += 1
        if self.gone:
            raise NotFound(app)
        if self.fail:
            self.fail -= 1
            raise httpx.ConnectError("down")
        return Job("Développeur Symfony", "Docker", "PHP, Symfony, PostgreSQL")

    async def cv(self, app):
        return self.cv_bytes

    async def save_match(self, app, payload):
        self.saved.append((app, payload))


async def test_scores_and_saves():
    core = FakeCore()
    assert await Worker(core).handle(event(), 0, 3) is Outcome.ACK
    app, payload = core.saved[0]
    assert app == APP and payload["score"] >= 75 and payload["matchedSkills"][:3] == ["PHP", "PostgreSQL", "Symfony"]


@pytest.mark.parametrize(
    "body",
    [b"{bad", event(app="../../etc"), event(type_="application.stage_changed"), json.dumps({"eventId": "x"}).encode()],
)
async def test_malformed_events_go_to_the_dead_letter_queue(body):
    core = FakeCore()
    assert await Worker(core).handle(body, 0, 3) is Outcome.DEAD_LETTER
    assert core.calls == 0


async def test_duplicates_are_not_rescored():
    core = FakeCore()
    worker = Worker(core)
    await worker.handle(event(), 0, 3)
    assert await worker.handle(event(), 0, 3) is Outcome.ACK
    assert len(core.saved) == 1


async def test_transient_errors_are_retried_then_dead_lettered():
    core = FakeCore(fail=10)
    worker = Worker(core)
    assert await worker.handle(event(), 0, 2) is Outcome.RETRY
    assert await worker.handle(event(), 2, 2) is Outcome.DEAD_LETTER


async def test_a_failed_attempt_is_not_remembered_as_done():
    core = FakeCore(fail=1)
    worker = Worker(core)
    assert await worker.handle(event(), 0, 3) is Outcome.RETRY
    assert await worker.handle(event(), 1, 3) is Outcome.ACK
    assert len(core.saved) == 1


async def test_erased_applications_and_scanned_cvs_are_acknowledged_without_score():
    assert await Worker(FakeCore(gone=True)).handle(event(), 0, 3) is Outcome.ACK
    scanned = FakeCore(cv=make_pdf(""))
    assert await Worker(scanned).handle(event(), 0, 3) is Outcome.ACK
    assert scanned.saved == []


async def test_client_credentials_are_cached_and_renewed_on_401():
    calls = {"token": 0, "job": 0}

    def handler(request: httpx.Request) -> httpx.Response:
        if request.url.path == "/auth/token":
            calls["token"] += 1
            assert json.loads(request.content) == {"clientId": "matching", "clientSecret": "s" * 32}
            return httpx.Response(200, json={"accessToken": f"T{calls['token']}", "expiresIn": 300})
        calls["job"] += 1
        if request.headers["Authorization"] == "Bearer T1" and calls["job"] == 2:
            return httpx.Response(401)  # rotated key: the client must fetch a new token once
        if request.url.path.endswith("/missing/job"):
            return httpx.Response(404)
        return httpx.Response(200, json={"title": "t", "description": "d", "requirements": "r"})

    settings = Settings.from_env({"MATCHING_CLIENT_SECRET": "s" * 32})
    async with httpx.AsyncClient(transport=httpx.MockTransport(handler)) as http:
        core = CoreClient(settings, http, TokenProvider(settings, http))
        await core.job(APP)
        await core.job(APP)
        assert calls["token"] == 2  # cached once, renewed after the 401
        with pytest.raises(NotFound):
            await core.job("missing")


def test_production_requires_a_strong_secret():
    with pytest.raises(RuntimeError):
        Settings.from_env({"APP_ENV": "production", "MATCHING_CLIENT_SECRET": "short"})
