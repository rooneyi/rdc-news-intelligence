from __future__ import annotations

import json
import logging
from pathlib import Path
from typing import Optional

import httpx

from app.services.crawler.config import CrawlerSettings
from app.services.crawler.models import Article

logger = logging.getLogger(__name__)


class JsonlPersistor:
    """Persist articles locally as JSONL, one per line."""

    def __init__(self, data_dir: str, source_id: str):
        self.path = Path(data_dir)
        self.path.mkdir(parents=True, exist_ok=True)
        self.file = self.path / f"{source_id}.jsonl"
        self.file.touch(exist_ok=True)

    def persist(self, article: Article) -> None:
        with self.file.open("a", encoding="utf-8") as f:
            f.write(json.dumps(article.to_backend_payload(), ensure_ascii=False) + "\n")


class BackendForwarder:
    """Forward crawled articles to an HTTP backend if configured (batch)."""

    def __init__(self, settings: CrawlerSettings):
        self.endpoint = settings.backend_endpoint
        self.enabled = bool(self.endpoint)
        self.batch_size = max(1, int(settings.batch_size or 20))
        self._client = httpx.Client(timeout=60) if self.enabled else None
        self._buffer: list[dict] = []
        if not self.enabled:
            logger.info("Backend forwarding disabled: set CRAWLER_BACKEND_ENDPOINT to push to API")

    def forward(self, article: Article) -> Optional[httpx.Response]:
        if not self.enabled:
            return None
        self._buffer.append(article.to_backend_payload())
        if len(self._buffer) >= self.batch_size:
            return self.flush()
        return None

    def flush(self) -> Optional[httpx.Response]:
        if not self.enabled or not self._buffer or not self._client:
            self._buffer = []
            return None
        payload = list(self._buffer)
        self._buffer = []
        headers = {"Content-Type": "application/json"}
        url = f"{self.endpoint.rstrip('/')}/crawler/articles/batch"
        try:
            resp = self._client.post(url, json=payload, headers=headers, timeout=60)
        except Exception as exc:  # noqa: BLE001
            logger.warning("Batch ingest échoué (%s articles): %s", len(payload), exc)
            return None
        if resp.status_code >= 400:
            logger.warning(
                "Batch ingest HTTP %s — %s articles corps=%.200s",
                resp.status_code,
                len(payload),
                (resp.text or "").replace("\n", " "),
            )
        else:
            try:
                data = resp.json()
            except ValueError:
                data = {}
            logger.info(
                "Batch ingest OK — %s articles (saved=%s skipped=%s)",
                len(payload),
                data.get("saved"),
                data.get("skipped"),
            )
        return resp

    def close(self):
        self.flush()
        if self._client:
            self._client.close()
