"""HTTP client for the core API, authenticated as a machine account."""

from __future__ import annotations

import time
from dataclasses import dataclass

import httpx

from .config import Settings

MAX_CV_BYTES = 6 * 1024 * 1024


class NotFound(Exception):
    """The application no longer exists or was erased (GDPR): nothing to do."""


@dataclass
class Job:
    title: str
    description: str
    requirements: str


class TokenProvider:
    """OAuth2 client credentials, cached until shortly before expiry."""

    def __init__(self, settings: Settings, http: httpx.AsyncClient, clock=time.monotonic) -> None:
        self._s, self._http, self._clock = settings, http, clock
        self._token: str | None = None
        self._expires_at = 0.0

    async def get(self) -> str:
        if self._token is None or self._clock() >= self._expires_at:
            res = await self._http.post(
                f"{self._s.gateway_url}/auth/token",
                json={"clientId": self._s.client_id, "clientSecret": self._s.client_secret},
            )
            res.raise_for_status()
            body = res.json()
            self._token = body["accessToken"]
            self._expires_at = self._clock() + max(30, int(body.get("expiresIn", 300)) - 30)
        return self._token

    def invalidate(self) -> None:
        self._token = None


class CoreClient:
    def __init__(self, settings: Settings, http: httpx.AsyncClient, tokens: TokenProvider) -> None:
        self._s, self._http, self._tokens = settings, http, tokens

    async def _request(self, method: str, path: str, **kwargs) -> httpx.Response:
        for attempt in (1, 2):
            headers = {"Authorization": f"Bearer {await self._tokens.get()}"}
            res = await self._http.request(method, f"{self._s.core_api_url}{path}", headers=headers, **kwargs)
            if res.status_code == 401 and attempt == 1:
                self._tokens.invalidate()  # token rotated or expired early: get a new one once
                continue
            if res.status_code == 404:
                raise NotFound(path)
            res.raise_for_status()
            return res
        raise RuntimeError("unreachable")

    async def job(self, application_id: str) -> Job:
        data = (await self._request("GET", f"/api/internal/applications/{application_id}/job")).json()
        return Job(title=data["title"], description=data["description"], requirements=data["requirements"])

    async def cv(self, application_id: str) -> bytes:
        res = await self._request("GET", f"/api/internal/applications/{application_id}/cv")
        if len(res.content) > MAX_CV_BYTES:
            raise ValueError("CV larger than expected")
        return res.content

    async def save_match(self, application_id: str, payload: dict) -> None:
        await self._request("PUT", f"/api/internal/applications/{application_id}/match", json=payload)
