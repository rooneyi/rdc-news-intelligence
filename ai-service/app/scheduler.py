"""Planification du crawler : fenêtre nocturne 23h → 8h."""
from __future__ import annotations

import asyncio
import logging
import os
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, time
from threading import Event
from zoneinfo import ZoneInfo

from app.services.crawler.admin_runner import execute_crawler_job

logger = logging.getLogger(__name__)

executor = ThreadPoolExecutor(max_workers=2)
stop_event = Event()


def _tz() -> ZoneInfo:
    name = os.getenv("CRON_TIMEZONE", "Africa/Lubumbashi").strip() or "Africa/Lubumbashi"
    try:
        return ZoneInfo(name)
    except Exception:  # noqa: BLE001
        logger.warning("[Cron] Timezone invalide %r — fallback Africa/Lubumbashi", name)
        return ZoneInfo("Africa/Lubumbashi")


def _window_hours() -> tuple[int, int]:
    """Heures locales (début inclusif, fin exclusive). Défaut 23 → 8."""
    start = int(os.getenv("CRON_WINDOW_START_HOUR", "23"))
    end = int(os.getenv("CRON_WINDOW_END_HOUR", "8"))
    return start % 24, end % 24


def _in_crawl_window(now: datetime) -> bool:
    start_h, end_h = _window_hours()
    h = now.hour
    if start_h == end_h:
        return True
    if start_h > end_h:
        # Ex. 23 → 8 : nuit qui traverse minuit
        return h >= start_h or h < end_h
    return start_h <= h < end_h


def _seconds_until_next_window(now: datetime) -> float:
    """Secondes jusqu'au prochain début de fenêtre (ex. prochain 23:00)."""
    start_h, _end_h = _window_hours()
    today_start = datetime.combine(now.date(), time(hour=start_h), tzinfo=now.tzinfo)
    if now < today_start and not _in_crawl_window(now):
        target = today_start
    elif _in_crawl_window(now):
        return 0.0
    else:
        # Après la fin de fenêtre (ex. après 8h) → prochain soir
        target = today_start + timedelta(days=1)
    return max(1.0, (target - now).total_seconds())


def _run_cron_cycle_sync() -> None:
    """Un cycle de crawl nocturne (priorité RDC, sans re-embed pour garder l'API réactive)."""
    limit = int(os.getenv("CRON_CRAWL_LIMIT", "500"))
    page_range = os.getenv("CRON_CRAWL_PAGE_RANGE", "1:20").strip() or None
    reembed = os.getenv("CRON_RUN_REEMBED", "false").lower() in {"1", "true", "yes"}
    execute_crawler_job(
        source_id="all",
        limit=limit,
        page_range=page_range,
        run_reembedding_after=reembed,
        trigger="cron-night",
    )


async def _sleep_interruptible(total_seconds: float) -> None:
    slept = 0.0
    step = 5.0
    while slept < total_seconds and not stop_event.is_set():
        await asyncio.sleep(min(step, total_seconds - slept))
        slept += step


async def start_cron_jobs() -> None:
    """
    Crawl automatique uniquement entre CRON_WINDOW_START_HOUR et CRON_WINDOW_END_HOUR
    (défaut 23h → 8h, timezone CRON_TIMEZONE).
    Pendant la fenêtre : un cycle toutes les CRON_INTERVAL_SECONDS (défaut 1h).
    """
    tz = _tz()
    start_h, end_h = _window_hours()
    interval = int(os.getenv("CRON_INTERVAL_SECONDS", "3600"))
    logger.info(
        "🚀 Cron nocturne actif — fenêtre %02dh→%02dh (%s), intervalle %ss",
        start_h,
        end_h,
        tz.key,
        interval,
    )

    await asyncio.sleep(10)

    while not stop_event.is_set():
        now = datetime.now(tz)
        if not _in_crawl_window(now):
            wait_s = _seconds_until_next_window(now)
            logger.info(
                "[Cron] Hors fenêtre (%s) — prochain crawl dans %.0f min",
                now.strftime("%Y-%m-%d %H:%M %Z"),
                wait_s / 60,
            )
            await _sleep_interruptible(wait_s)
            continue

        logger.info(
            ">>> Cycle crawl nocturne (%s) <<<",
            now.strftime("%Y-%m-%d %H:%M %Z"),
        )
        loop = asyncio.get_running_loop()
        try:
            await loop.run_in_executor(executor, _run_cron_cycle_sync)
        except Exception:  # noqa: BLE001
            logger.exception("[Cron] Échec du cycle nocturne")

        # Attendre l'intervalle, mais raccourcir si on sort de la fenêtre
        remaining = interval
        while remaining > 0 and not stop_event.is_set():
            chunk = min(30.0, remaining)
            await asyncio.sleep(chunk)
            remaining -= chunk
            if not _in_crawl_window(datetime.now(tz)):
                logger.info("[Cron] Fin de fenêtre nocturne — pause jusqu'au soir")
                break


def stop_cron_jobs() -> None:
    """Arrêt propre du scheduler."""
    logger.info("Arrêt du Cron...")
    stop_event.set()
    executor.shutdown(wait=False)
