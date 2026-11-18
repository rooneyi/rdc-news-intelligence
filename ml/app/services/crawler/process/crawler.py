from __future__ import annotations

import logging
from concurrent.futures import ThreadPoolExecutor, as_completed
from typing import Iterable, List

from bs4 import BeautifulSoup

from app.services.crawler.config import CrawlerSettings, load_crawler_settings
from app.services.crawler.existing_urls import filter_new_urls
from app.services.crawler.http.http_client import HttpError, SyncHttpClient
from app.services.crawler.http.open_graph import OpenGraphParser
from app.services.crawler.models import Article
from app.services.crawler.process.persistence import BackendForwarder, JsonlPersistor
from app.services.crawler.source_catalog import get_source_config
from app.services.crawler.utils import make_hash, sanitize_text, resolve_article_categories

logger = logging.getLogger(__name__)


class SyncCrawler:
    """Synchronous crawler with persistence, optional backend forwarding, and light parallelism."""

    def __init__(
        self,
        settings: CrawlerSettings | None = None,
        http_client: SyncHttpClient | None = None,
        og_parser: OpenGraphParser | None = None,
    ):
        self.settings = settings or load_crawler_settings()
        self.http_client = http_client or SyncHttpClient(self.settings.http)
        self.og_parser = og_parser or OpenGraphParser()

    def crawl_urls(
        self,
        urls: Iterable[str],
        source_id: str,
        *,
        url_listing_categories: dict[str, str] | None = None,
    ) -> List[Article]:
        persist = JsonlPersistor(self.settings.data_dir, source_id)
        forwarder = BackendForwarder(self.settings)
        hints = url_listing_categories or {}
        url_list = list(urls)

        if self.settings.dedupe_against_db:
            url_list = filter_new_urls(url_list)
        if not url_list:
            logger.info("[%s] Aucune nouvelle URL à fetcher", source_id)
            forwarder.close()
            return []

        workers = max(1, min(int(self.settings.fetch_workers or 1), 8))
        collected: List[Article] = []

        def _one(url: str) -> Article | None:
            return self._process_single(
                url,
                source_id,
                listing_category=hints.get(url),
            )

        if workers == 1:
            for url in url_list:
                try:
                    article = _one(url)
                    if not article:
                        continue
                    persist.persist(article)
                    forwarder.forward(article)
                    collected.append(article)
                    logger.info("Crawled %s", url)
                except HttpError as http_err:
                    logger.warning("HTTP error on %s: %s", url, http_err)
                    if getattr(http_err, "status", None) == 429:
                        logger.warning("[%s] 429 — arrêt anticipé de cette source", source_id)
                        break
                except Exception as exc:  # noqa: BLE001
                    logger.exception("Unexpected error while crawling %s: %s", url, exc)
        else:
            with ThreadPoolExecutor(max_workers=workers) as pool:
                futures = {pool.submit(_one, url): url for url in url_list}
                stop = False
                for fut in as_completed(futures):
                    url = futures[fut]
                    if stop:
                        continue
                    try:
                        article = fut.result()
                        if not article:
                            continue
                        persist.persist(article)
                        forwarder.forward(article)
                        collected.append(article)
                        logger.info("Crawled %s", url)
                    except HttpError as http_err:
                        logger.warning("HTTP error on %s: %s", url, http_err)
                        if getattr(http_err, "status", None) == 429:
                            logger.warning("[%s] 429 — arrêt anticipé de cette source", source_id)
                            stop = True
                    except Exception as exc:  # noqa: BLE001
                        logger.exception("Unexpected error while crawling %s: %s", url, exc)

        forwarder.close()
        return collected

    def _process_single(
        self,
        url: str,
        source_id: str,
        *,
        listing_category: str | None = None,
    ) -> Article | None:
        # Thread-local-ish: SyncHttpClient is not fully thread-safe for shared Client;
        # create a short-lived client per call when multi-threaded.
        workers = max(1, int(self.settings.fetch_workers or 1))
        http = self.http_client if workers == 1 else SyncHttpClient(self.settings.http)
        try:
            response = http.get(url)
            html = response.text
            soup = BeautifulSoup(html, "lxml")
            metadata = self.og_parser.parse(url, html)

            body = self._extract_body(soup)
            title = metadata.title or soup.title.string if soup.title else url

            if not body:
                logger.debug("Skipping %s because no body was extracted", url)
                return None

            src_cfg = get_source_config(source_id)
            cat_selector = src_cfg.article_categories_selector if src_cfg else None

            return Article(
                source_id=source_id,
                link=url,
                title=sanitize_text(title) or url,
                body=body,
                categories=resolve_article_categories(
                    url,
                    soup,
                    css_selector=cat_selector,
                    listing_category=listing_category,
                ),
                hash=make_hash(url),
                metadata=metadata,
            )
        finally:
            if workers > 1:
                http.close()

    def _extract_body(self, soup: BeautifulSoup) -> str:
        article_tag = soup.find("article")
        if article_tag:
            text = "\n".join([p.get_text(" ", strip=True) for p in article_tag.find_all("p")])
            return sanitize_text(text)

        paragraphs = soup.find_all("p")
        text = "\n".join([p.get_text(" ", strip=True) for p in paragraphs])
        return sanitize_text(text)
