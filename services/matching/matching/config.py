from __future__ import annotations

import os
from dataclasses import dataclass


@dataclass(frozen=True)
class Settings:
    amqp_url: str | None
    gateway_url: str
    core_api_url: str
    client_id: str
    client_secret: str
    max_retries: int = 5
    prefetch: int = 4

    @staticmethod
    def from_env(env: dict[str, str] | None = None) -> "Settings":
        e = dict(os.environ) if env is None else env
        secret = e.get("MATCHING_CLIENT_SECRET", "")
        if e.get("APP_ENV") == "production" and len(secret) < 32:
            raise RuntimeError("MATCHING_CLIENT_SECRET (32+ characters) is required in production")
        return Settings(
            amqp_url=e.get("AMQP_URL"),
            gateway_url=e.get("GATEWAY_URL", "http://localhost:3000").rstrip("/"),
            core_api_url=e.get("CORE_API_URL", "http://localhost:8000").rstrip("/"),
            client_id=e.get("MATCHING_CLIENT_ID", "matching"),
            client_secret=secret,
            max_retries=int(e.get("MAX_RETRIES", "5")),
            prefetch=int(e.get("AMQP_PREFETCH", "4")),
        )
