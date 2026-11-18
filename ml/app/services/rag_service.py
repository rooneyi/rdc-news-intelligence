import logging
import os
from typing import AsyncGenerator
from app.services.embedding_service import EmbeddingService
from app.services.retrieval_service import RetrievalService
from app.services.llm_service import LLMService
from app.services.response_cache import get_cached, set_cached

logger = logging.getLogger(__name__)


def _is_postgres_connection_error(text: str) -> bool:
    low = text.lower()
    return (
        "database connection failed" in low
        or "password authentication failed" in low
        or "authentification par mot de passe" in low
        or "authentication failed" in low
        or "could not connect to server" in low
        or ("fatal" in low and "postgres" in low)
        or ("connexion" in low and "postgresql" in low)
    )


def _format_rag_error(exc: BaseException) -> str:
    """Même préfixe utilisateur qu’avant ; précision PostgreSQL si l’exception le permet."""
    raw = str(exc)
    if _is_postgres_connection_error(raw):
        return (
            "Désolé, Mistral est trop sollicité : "
            "[PostgreSQL — connexion / mot de passe / DB_* dans ai-service/.env_file] "
            f"{raw}"
        )
    return f"Désolé, Mistral est trop sollicité : {raw}"


PROVINCE_BOOST = float(os.getenv("RDC_PROVINCE_BOOST", "0.06"))


def boost_by_province(articles: list, provinces: list[str]) -> list:
    """Remonte les articles qui concernent la province de la question (sans exclure les autres)."""
    wanted = set(provinces)
    for a in articles:
        mine = set((getattr(a, "provinces", None) or "").split(",")) - {""}
        if a.similarity is not None and mine & wanted:
            a.similarity = min(1.0, a.similarity + PROVINCE_BOOST)
    return sorted(articles, key=lambda a: -(a.similarity or 0.0))


def source_payload(a) -> dict:
    return {
        "id": a.id,
        "title": a.title,
        "url": a.link,
        "published_at": a.published_at,
        "source_id": a.source_id,
        "lang": getattr(a, "lang", None),
        "provinces": [p for p in (getattr(a, "provinces", None) or "").split(",") if p],
        "themes": [t for t in (getattr(a, "themes", None) or "").split(",") if t],
        "similarity": round(a.similarity, 3) if a.similarity is not None else None,
        "excerpt": (a.content or "")[:220],
    }


class RAGService:
    def __init__(self):
        self.embedding_service = EmbeddingService()
        self.retrieval_service = RetrievalService()
        self.llm_service = LLMService()
        self.min_similarity_default = float(os.getenv("RAG_MIN_SIMILARITY", "0.36"))
        # Seuil aligné bas : 1 article pertinent suffit (pas besoin de multi-confirmation).
        self.min_similarity_messaging = float(os.getenv("RAG_MIN_SIMILARITY_MSG", "0.36"))
        self.enable_rerank = os.getenv("RAG_ENABLE_RERANK", "true").lower() in (
            "1",
            "true",
            "yes",
        )
        self.default_top_k = int(os.getenv("RAG_WEB_TOP_K", os.getenv("WHATSAPP_TOP_K", "3")))

    def _filter_relevant_articles(self, articles: list, channel: str) -> list:
        # Web : même seuil que messagerie pour des sources aussi pertinentes que WhatsApp/Telegram.
        min_similarity = (
            self.min_similarity_messaging
            if channel in {"whatsapp", "telegram", "web"}
            else self.min_similarity_default
        )
        filtered = [
            a for a in articles
            if (a.similarity is not None and a.similarity >= min_similarity)
        ]
        logger.info(
            "[RAGService] Filtrage pertinence: %s/%s conservés (seuil=%.2f, canal=%s)",
            len(filtered),
            len(articles),
            min_similarity,
            channel,
        )
        return filtered

    def _select_top_articles(self, articles: list, top_k: int) -> list:
        """
        Garde jusqu'à top_k articles en priorisant des médias distincts.
        Un seul article pertinent est suffisant — on ne demande pas de confirmation croisée.
        """
        if not articles or top_k <= 0:
            return []
        selected: list = []
        seen_sources: set[str] = set()
        for a in articles:
            sid = (getattr(a, "source_id", None) or "").strip().lower() or f"id:{a.id}"
            if sid in seen_sources:
                continue
            seen_sources.add(sid)
            selected.append(a)
            if len(selected) >= top_k:
                return selected
        selected_ids = {a.id for a in selected}
        for a in articles:
            if a.id in selected_ids:
                continue
            selected.append(a)
            if len(selected) >= top_k:
                break
        return selected

    def _effective_top_k(self, top_k: int | None, channel: str) -> int:
        requested = int(top_k) if top_k is not None else self.default_top_k
        cap = self.default_top_k
        if channel in {"telegram", "whatsapp", "web"}:
            return max(1, min(requested, cap, 3))
        return max(1, min(requested, cap))

    async def generate_viral_answer_stream(
        self,
        query: str,
        old_query: str,
        old_verdict: str,
        group_count: int,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
    ) -> AsyncGenerator[dict, None]:
        """Génère une synthèse d'intelligence pour un sujet viral transverse."""
        try:
            effective_top_k = self._effective_top_k(top_k, channel)
            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            articles = self.retrieval_service.search(query_embedding, limit=effective_top_k * 2)

            if self.enable_rerank and len(articles) > 1:
                articles = await self.llm_service.rerank(query, articles)

            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, effective_top_k)

            sources = [{"id": a.id, "title": a.title, "url": a.link, "published_at": a.published_at} for a in articles]
            if sources:
                yield {"type": "sources", "sources": sources}

            full_text_parts: list[str] = []
            async for chunk in self.llm_service.summarize_viral_stream(query, old_query, old_verdict, articles, group_count, channel=channel):
                full_text_parts.append(chunk)
                yield {"type": "summary_chunk", "text": chunk}

            await set_cached(query, channel, "".join(full_text_parts), sources)
            yield {"type": "done"}
        except Exception as e:
            logger.error(f"Erreur generate_viral_answer_stream: {e}")
            yield {"type": "error", "message": _format_rag_error(e)}

    async def generate_refined_answer_stream(
        self,
        query: str,
        old_query: str,
        old_verdict: str,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
    ) -> AsyncGenerator[dict, None]:
        """Génère une réponse améliorée en streaming quand une question similaire existe."""
        try:
            effective_top_k = self._effective_top_k(top_k, channel)

            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            articles = self.retrieval_service.search(query_embedding, limit=effective_top_k * 2)
            
            if self.enable_rerank and len(articles) > 1:
                articles = await self.llm_service.rerank(query, articles)
            
            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, effective_top_k)

            sources = [{"id": a.id, "title": a.title, "url": a.link, "published_at": a.published_at} for a in articles]
            if sources:
                yield {"type": "sources", "sources": sources}

            async for chunk in self.llm_service.summarize_refined_stream(query, old_query, old_verdict, articles, channel=channel):
                yield {"type": "summary_chunk", "text": chunk}

            yield {"type": "done"}
        except Exception as e:
            logger.error(f"Erreur generate_refined_answer_stream: {e}")
            yield {"type": "error", "message": _format_rag_error(e)}

    async def generate_refined_full_answer(
        self,
        query: str,
        old_query: str,
        old_verdict: str,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
    ) -> dict:
        """Génère une réponse améliorée complète pour une question similaire."""
        try:
            effective_top_k = self._effective_top_k(top_k, channel)

            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            articles = self.retrieval_service.search(query_embedding, limit=effective_top_k * 2)

            if self.enable_rerank and len(articles) > 1:
                articles = await self.llm_service.rerank(query, articles)

            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, effective_top_k)

            sources = [{"id": a.id, "title": a.title, "url": a.link, "published_at": a.published_at} for a in articles]

            verdict = await self.llm_service.summarize_refined_full(query, old_query, old_verdict, articles, channel=channel)
            result = {"verdict": verdict, "sources": sources}
            await set_cached(query, channel, verdict, sources)
            return result
        except Exception as e:
            logger.error(f"Erreur generate_refined_full_answer: {e}")
            return {
                "verdict": f"⚠️ Une erreur est survenue lors de l'amélioration de la réponse ({str(e)})",
                "sources": []
            }

    async def generate_viral_full_answer(
        self,
        query: str,
        old_query: str,
        old_verdict: str,
        group_count: int,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
    ) -> dict:
        """Génère une synthèse d'intelligence complète pour un sujet viral transverse."""
        try:
            effective_top_k = self._effective_top_k(top_k, channel)
            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            articles = self.retrieval_service.search(query_embedding, limit=effective_top_k * 2)
            
            if self.enable_rerank and len(articles) > 1:
                articles = await self.llm_service.rerank(query, articles)
            
            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, effective_top_k)
            
            sources = [{"id": a.id, "title": a.title, "url": a.link, "published_at": a.published_at} for a in articles]
            
            verdict = ""
            async for chunk in self.llm_service.summarize_viral_stream(query, old_query, old_verdict, articles, group_count, channel=channel):
                verdict += chunk

            result = {"verdict": verdict, "sources": sources}
            await set_cached(query, channel, verdict, sources)
            return result
        except Exception as e:
            logger.error(f"Erreur generate_viral_full_answer: {e}")
            return {
                "verdict": f"⚠️ Erreur lors de la synthèse virale: {str(e)}",
                "sources": []
            }

    async def generate_answer_stream(
        self,
        query: str,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
        extra_instructions: str = "",
        where: dict | None = None,
        boost_provinces: list[str] | None = None,
        cache_suffix: str = "",
    ) -> AsyncGenerator[dict, None]:
        """
        Génère une réponse RAG en streaming réel.
        `query_embedding` peut être passé pour éviter de le recalculer si déjà disponible.
        """
        try:
            effective_top_k = self._effective_top_k(top_k, channel)

            cache_key = f"{query}{cache_suffix}"
            # 1. Vérifier le cache avant tout calcul coûteux
            cached = await get_cached(cache_key, channel)
            if cached:
                if cached.get("sources"):
                    yield {"type": "sources", "sources": cached["sources"]}
                yield {"type": "summary_chunk", "text": cached["verdict"]}
                yield {"type": "done"}
                return

            # 2. Recherche vectorielle (embedding pré-calculé si fourni)
            search_limit = effective_top_k * 2 if not self.enable_rerank else effective_top_k * 3
            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            articles = self.retrieval_service.search(query_embedding, limit=search_limit, where=where)
            if boost_provinces:
                articles = boost_by_province(articles, boost_provinces)
            
            # 2. Re-ranking sémantique via l'LLM (désactivable : RAG_ENABLE_RERANK=false)
            if self.enable_rerank and len(articles) > 1:
                logger.info(
                    "[RAGService] Re-ranking sémantique pour %s candidats",
                    len(articles),
                )
                articles = await self.llm_service.rerank(query, articles)
            
            # 3. Filtrage par pertinence — 1 article suffit
            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, effective_top_k)

            if not articles:
                logger.info("[RAGService] Aucun article suffisamment pertinent pour la requête.")
                yield {
                    "type": "summary_chunk",
                    "text": (
                        "Je n’ai pas trouvé d’article suffisamment lié à cette question dans le corpus consulté. "
                        "Cela ne permet pas de conclure si l’information est vraie ou fausse."
                    ),
                }
                yield {"type": "done"}
                return

            # 4. Envoyer les sources tout de suite pour montrer que le RAG travaille
            sources = [source_payload(a) for a in articles]
            logger.info(f"[RAGService] Envoi des sources ({len(sources)}): {sources}")
            yield {"type": "sources", "sources": sources}

            # 5. Streamer Mistral mot par mot en collectant pour le cache
            full_text_parts: list[str] = []
            async for chunk in self.llm_service.summarize_stream(
                query, articles, channel=channel, extra_instructions=extra_instructions
            ):
                full_text_parts.append(chunk)
                yield {"type": "summary_chunk", "text": chunk}

            # 6. Sauvegarder en cache pour les prochaines requêtes identiques
            await set_cached(cache_key, channel, "".join(full_text_parts), sources)

            logger.info("[RAGService] Fin du flux RAG (done)")
            yield {"type": "done"}

        except Exception as e:
            logger.error(f"Erreur critique dans le flux RAG: {e}")
            yield {"type": "error", "message": _format_rag_error(e)}

    async def generate_full_answer(
        self,
        query: str,
        top_k: int = 3,
        channel: str = "web",
        query_embedding: list | None = None,
    ) -> dict:
        """Génère une réponse RAG complète et retourne le texte + les sources.
        `query_embedding` peut être passé pour éviter de le recalculer si déjà disponible."""
        try:
            # Vérifier le cache d’abord
            cached = await get_cached(query, channel)
            if cached:
                return cached

            top_k = self._effective_top_k(top_k, channel)

            if query_embedding is None:
                query_embedding = self.embedding_service.generate(query)
            search_limit = top_k * 2 if not self.enable_rerank else top_k * 3
            articles = self.retrieval_service.search(query_embedding, limit=search_limit)
            
            if self.enable_rerank and len(articles) > 1:
                logger.info("[RAGService] Re-ranking avant génération (%s candidats)", len(articles))
                articles = await self.llm_service.rerank(query, articles)

            articles = self._filter_relevant_articles(articles, channel)
            articles = self._select_top_articles(articles, top_k)
            
            sources = [{"id": a.id, "title": a.title, "url": a.link, "published_at": a.published_at} for a in articles]

            if not articles:
                logger.info("[RAGService] Aucun article trouvé. Message générique retourné.")
                return {
                    "verdict": "Je n’ai pas trouvé d’article suffisamment lié dans le corpus consulté. Cela ne permet pas de conclure si l’information est vraie ou fausse.",
                    "sources": []
                }

            logger.info("[RAGService] Appel Mistral/Ollama (generate_full_answer, %s sources)", len(articles))
            verdict = await self.llm_service.summarize_full(query, articles, channel=channel)
            result = {"verdict": verdict, "sources": sources}
            await set_cached(query, channel, verdict, sources)
            return result

        except Exception as e:
            logger.error(f"Erreur critique dans le flux complet RAG: {e}")
            detail = str(e)
            if _is_postgres_connection_error(detail):
                detail = (
                    "[PostgreSQL — vérifie DB_* / .env_file, "
                    "`python scripts/check_db_connection.py`] "
                    + detail
                )
            return {
                "verdict": f"⚠️ Une erreur interne est survenue lors de l'analyse (Mistral indisponible : {detail})",
                "sources": []
            }
