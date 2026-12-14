"""Event handling: one 'application.submitted' event -> one score stored in the core API."""

from __future__ import annotations

import json
import logging
import re
from collections import OrderedDict
from enum import Enum

from prometheus_client import Counter, Histogram

from .core_client import CoreClient, NotFound
from .scorer import score
from .text import UnreadableCv, extract_pdf_text

log = logging.getLogger("matching")

PROCESSED = Counter("matching_events_total", "Events handled", ["outcome"])
SCORES = Histogram("matching_score", "Distribution of match scores", buckets=(10, 20, 30, 40, 50, 60, 70, 80, 90, 100))
DURATION = Histogram("matching_duration_seconds", "Time to score one application")

UUID = re.compile(r"^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$", re.I)


class Outcome(str, Enum):
    ACK = "ack"
    RETRY = "retry"
    DEAD_LETTER = "dead-letter"


class RecentIds:
    """Bounded memory of processed event ids (RabbitMQ delivers at least once)."""

    def __init__(self, capacity: int = 10_000) -> None:
        self._ids: OrderedDict[str, None] = OrderedDict()
        self._capacity = capacity

    def __contains__(self, key: str) -> bool:
        return key in self._ids

    def add(self, key: str) -> None:
        self._ids[key] = None
        if len(self._ids) > self._capacity:
            self._ids.popitem(last=False)


class Worker:
    def __init__(self, core: CoreClient) -> None:
        self._core = core
        self._seen = RecentIds()

    async def handle(self, body: bytes, retries: int, max_retries: int) -> Outcome:
        try:
            event = json.loads(body)
            event_id = event["eventId"]
            application_id = event["payload"]["applicationId"]
            if event.get("type") != "application.submitted" or event.get("version") != 1:
                raise ValueError("unexpected event")
            if not UUID.match(str(application_id)):
                raise ValueError("bad application id")
        except (ValueError, KeyError, TypeError):
            PROCESSED.labels("malformed").inc()
            return Outcome.DEAD_LETTER

        if event_id in self._seen:
            PROCESSED.labels("duplicate").inc()
            return Outcome.ACK

        try:
            with DURATION.time():
                job = await self._core.job(application_id)
                text = extract_pdf_text(await self._core.cv(application_id))
                result = score(text, job.title, job.description, job.requirements)
                await self._core.save_match(application_id, result.to_payload())
        except NotFound:
            PROCESSED.labels("gone").inc()  # erased in the meantime (GDPR): nothing to score
            self._seen.add(event_id)
            return Outcome.ACK
        except UnreadableCv as exc:
            # A scanned CV is not an error to retry: the recruiter simply gets no score.
            log.info("No score for %s: %s", application_id, exc)
            PROCESSED.labels("unreadable").inc()
            self._seen.add(event_id)
            return Outcome.ACK
        except Exception as exc:  # network, 5xx...: transient
            log.warning("Scoring %s failed (%s), retry %d/%d", application_id, type(exc).__name__, retries, max_retries)
            PROCESSED.labels("error").inc()
            return Outcome.RETRY if retries < max_retries else Outcome.DEAD_LETTER

        self._seen.add(event_id)
        SCORES.observe(result.score)
        PROCESSED.labels("scored").inc()
        log.info("Application %s scored %d", application_id, result.score)
        return Outcome.ACK
