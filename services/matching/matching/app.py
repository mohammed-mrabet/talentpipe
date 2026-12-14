"""HTTP surface: health and Prometheus metrics; the consumer runs alongside."""

from __future__ import annotations

import asyncio
import logging
from contextlib import asynccontextmanager

import httpx
from fastapi import FastAPI, Response
from prometheus_client import CONTENT_TYPE_LATEST, generate_latest

from . import MODEL_VERSION
from .config import Settings
from .consumer import consume
from .core_client import CoreClient, TokenProvider
from .worker import Worker

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(name)s %(message)s")


@asynccontextmanager
async def lifespan(app: FastAPI):
    settings = Settings.from_env()
    stop = asyncio.Event()
    async with httpx.AsyncClient(timeout=10) as http:
        worker = Worker(CoreClient(settings, http, TokenProvider(settings, http)))
        task = asyncio.create_task(consume(settings, worker, stop)) if settings.amqp_url else None
        yield
        stop.set()
        if task:
            task.cancel()


app = FastAPI(title="TalentPipe matching", docs_url=None, redoc_url=None, openapi_url=None, lifespan=lifespan)


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok", "model": MODEL_VERSION}


@app.get("/metrics")
def metrics() -> Response:
    return Response(generate_latest(), media_type=CONTENT_TYPE_LATEST)
