"""Filtre les URLs déjà présentes en base avant le fetch HTML."""
from __future__ import annotations

import logging
from typing import Iterable

logger = logging.getLogger(__name__)


def filter_new_urls(urls: Iterable[str]) -> list[str]:
    """
    Retourne les URLs absentes de la table articles (colonne link).
    En cas d'erreur DB, retourne la liste d'origine (fail-open).
    """
    url_list = [u for u in urls if u]
    if not url_list:
        return []
    try:
        from app.db.session import get_db_connection
    except Exception as exc:  # noqa: BLE001
        logger.warning("[Crawler] Dédup DB indisponible (%s) — fetch de toutes les URLs", exc)
        return url_list

    existing: set[str] = set()
    # Chunks pour éviter des requêtes trop larges
    chunk_size = 400
    try:
        conn = get_db_connection()
        try:
            cur = conn.cursor()
            for i in range(0, len(url_list), chunk_size):
                chunk = url_list[i : i + chunk_size]
                cur.execute(
                    "SELECT link FROM articles WHERE link = ANY(%s)",
                    (chunk,),
                )
                for (link,) in cur.fetchall():
                    if link:
                        existing.add(link)
            cur.close()
        finally:
            conn.close()
    except Exception as exc:  # noqa: BLE001
        logger.warning("[Crawler] Échec dédup DB (%s) — fetch de toutes les URLs", exc)
        return url_list

    fresh = [u for u in url_list if u not in existing]
    logger.info(
        "[Crawler] Dédup DB: %s nouvelles / %s listées (%s déjà en BDD)",
        len(fresh),
        len(url_list),
        len(url_list) - len(fresh),
    )
    return fresh
