"""Private ML API — Symfony only. Auth via X-Internal-Token."""

from __future__ import annotations

import json
import logging
import os
import time
from typing import Any, Optional

from fastapi import APIRouter, File, Header, HTTPException, UploadFile
from fastapi.responses import StreamingResponse
from pydantic import BaseModel, Field

from app.services.embedding_service import EmbeddingService
from app.services.ocr_service import OCRService
from app.services.rag_service import RAGService
from app.services.retrieval_service import RetrievalService
from app.services.vector_store_service import VectorStoreService
from app.services import transcription_service
from app.services.rdc import all_provinces, all_themes, chroma_metadata, enrich_text, prompt_block
from app.schemas.article import ArticleOut
from app.services import briefing
from app.services.llm_service import LLMService

logger = logging.getLogger(__name__)
router = APIRouter(prefix="/internal/v1", tags=["Internal ML"])

embedding_service = EmbeddingService()
retrieval_service = RetrievalService()
rag_service = RAGService()
ocr_service = OCRService()
vector_store_service = VectorStoreService()


def _expected_token() -> str:
    return (os.getenv("ML_INTERNAL_TOKEN") or "").strip()


def _assert_token(x_internal_token: Optional[str]) -> None:
    expected = _expected_token()
    if not expected:
        raise HTTPException(status_code=503, detail="ML_INTERNAL_TOKEN non configuré")
    if not x_internal_token or x_internal_token.strip() != expected:
        raise HTTPException(status_code=401, detail="Jeton interne invalide")


class EmbedRequest(BaseModel):
    text: str = Field(..., min_length=1)


class RetrieveRequest(BaseModel):
    query: str = Field(..., min_length=1)
    top_k: int = Field(default=5, ge=1, le=50)
    provinces: list[str] = Field(default_factory=list, description="Filtre strict par codes province")
    themes: list[str] = Field(default_factory=list, description="Filtre strict par thèmes")
    lang: Optional[str] = None


class GenerateRequest(BaseModel):
    query: str = Field(..., min_length=1)
    top_k: int = Field(default=5, ge=1, le=20)
    channel: str = Field(default="web")
    # Filtres de veille optionnels (strict). Sans filtre, les provinces détectées dans la
    # question servent seulement à remonter les articles concernés.
    provinces: list[str] = Field(default_factory=list)
    themes: list[str] = Field(default_factory=list)


class EnrichRequest(BaseModel):
    title: str = ""
    content: str = ""
    is_query: bool = False


def _where(provinces: list[str], themes: list[str], lang: Optional[str] = None) -> Optional[dict]:
    clauses: list[dict] = []
    if provinces:
        clauses.append({"$or": [{f"p_{p}": True} for p in provinces]} if len(provinces) > 1 else {f"p_{provinces[0]}": True})
    if themes:
        clauses.append({"$or": [{f"t_{t}": True} for t in themes]} if len(themes) > 1 else {f"t_{themes[0]}": True})
    if lang:
        clauses.append({"lang": lang})
    if not clauses:
        return None
    return clauses[0] if len(clauses) == 1 else {"$and": clauses}


def _rdc_stream_args(payload: GenerateRequest) -> tuple[dict, dict]:
    """Contexte RDC de la question + arguments supplémentaires pour le RAG."""
    ctx = enrich_text(payload.query, is_query=True)
    embedding = embedding_service.generate(ctx.search_text)
    where = _where(payload.provinces, payload.themes)
    suffix = ""
    if where:
        suffix = f"|p={','.join(sorted(payload.provinces))}|t={','.join(sorted(payload.themes))}"
    args = {
        "query_embedding": embedding,
        "extra_instructions": prompt_block(ctx),
        "where": where,
        "boost_provinces": ctx.geo["provinces"],
        "cache_suffix": f"|rdc1{suffix}",
    }
    return ctx.to_dict(), args


@router.get("/meta")
def meta(x_internal_token: Optional[str] = Header(default=None)) -> dict[str, Any]:
    """Référentiels RDC (provinces, thèmes) pour Symfony et le frontend."""
    _assert_token(x_internal_token)
    return {
        "provinces": all_provinces(),
        "themes": all_themes(),
        "transcription": transcription_service.is_available(),
    }


@router.post("/enrich")
def enrich(payload: EnrichRequest, x_internal_token: Optional[str] = Header(default=None)) -> dict[str, Any]:
    """Langue, provinces, lieux, thèmes et sensibilité d'un texte."""
    _assert_token(x_internal_token)
    return enrich_text(payload.title, payload.content, is_query=payload.is_query).to_dict()


@router.post("/transcribe")
async def transcribe(
    file: UploadFile = File(...),
    language: Optional[str] = None,
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    """Message vocal → texte (faster-whisper), puis contexte RDC du texte obtenu."""
    _assert_token(x_internal_token)
    if not transcription_service.is_available():
        raise HTTPException(status_code=503, detail="Transcription indisponible : installer faster-whisper")
    data = await file.read()
    if not data:
        raise HTTPException(status_code=400, detail="Fichier audio vide")
    if len(data) > int(os.getenv("WHISPER_MAX_BYTES", str(8 * 1024 * 1024))):
        raise HTTPException(status_code=413, detail="Fichier audio trop volumineux")
    suffix = os.path.splitext(file.filename or "")[1] or ".ogg"
    try:
        import asyncio

        result = await asyncio.to_thread(
            transcription_service.transcribe, data, language_hint=language, suffix=suffix
        )
    except ValueError as exc:
        raise HTTPException(status_code=413, detail=str(exc)) from exc
    result["context"] = enrich_text(result.get("text") or "", is_query=True).to_dict() if result.get("text") else None
    return result


class IndexRequest(BaseModel):
    id: Optional[int] = None
    title: str
    content: str
    source_id: Optional[str] = None
    link: Optional[str] = None
    hash: Optional[str] = None
    categories: list[str] = Field(default_factory=list)
    image: Optional[str] = None
    published_at: Optional[str] = None


@router.post("/embed")
def embed(
    payload: EmbedRequest,
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    _assert_token(x_internal_token)
    vector = embedding_service.generate(payload.text)
    return {"dims": len(vector), "embedding": vector}


@router.post("/retrieve")
def retrieve(
    payload: RetrieveRequest,
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    _assert_token(x_internal_token)
    ctx = enrich_text(payload.query, is_query=True)
    query_embedding = embedding_service.generate(ctx.search_text)
    results = retrieval_service.search(
        query_embedding, limit=payload.top_k, where=_where(payload.provinces, payload.themes, payload.lang)
    )
    serialized = []
    for r in results or []:
        if hasattr(r, "model_dump"):
            serialized.append(r.model_dump())
        elif isinstance(r, dict):
            serialized.append(r)
        else:
            serialized.append({"raw": str(r)})
    return {"results": serialized, "context": ctx.to_dict()}


@router.post("/generate")
async def generate(
    payload: GenerateRequest,
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    _assert_token(x_internal_token)
    summary = ""
    sources: list[Any] = []
    context, extra = _rdc_stream_args(payload)
    async for chunk in rag_service.generate_answer_stream(
        payload.query, payload.top_k, channel=payload.channel, **extra
    ):
        if chunk.get("type") in {"token", "summary_chunk"}:
            summary += chunk.get("text") or ""
        elif chunk.get("type") == "sources":
            sources = chunk.get("sources") or sources
        elif chunk.get("type") == "final":
            summary = chunk.get("summary") or summary
            sources = chunk.get("sources") or sources
        elif chunk.get("type") == "error":
            raise HTTPException(status_code=502, detail=chunk.get("message") or "génération échouée")
    return {"summary": summary, "sources": sources, "query": payload.query, "context": context}


@router.post("/generate/stream")
async def generate_stream(
    payload: GenerateRequest,
    x_internal_token: Optional[str] = Header(default=None),
):
    _assert_token(x_internal_token)

    async def event_generator():
        t0 = time.perf_counter()
        ndjson_lines = 0
        try:
            context, extra = _rdc_stream_args(payload)
            yield json.dumps({"type": "context", "context": context}, ensure_ascii=False) + "\n"
            for notice in context.get("notices") or []:
                yield json.dumps({"type": "notice", **notice}, ensure_ascii=False) + "\n"
            ndjson_lines += 1
            async for chunk in rag_service.generate_answer_stream(
                payload.query, payload.top_k, channel=payload.channel, **extra
            ):
                ndjson_lines += 1
                yield json.dumps(chunk, ensure_ascii=False) + "\n"
        except Exception as exc:  # noqa: BLE001
            logger.exception("generate/stream error: %s", exc)
            yield json.dumps({"type": "error", "message": str(exc)}, ensure_ascii=False) + "\n"
        finally:
            logger.info(
                "[internal/generate/stream] %.1fms lines=%s",
                (time.perf_counter() - t0) * 1000,
                ndjson_lines,
            )

    return StreamingResponse(event_generator(), media_type="application/x-ndjson")


@router.post("/ocr")
async def ocr(
    file: UploadFile = File(...),
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    _assert_token(x_internal_token)
    data = await file.read()
    text = ocr_service.extract_text(data)
    return {"text": text or ""}


@router.post("/index")
def index_article(
    payload: IndexRequest,
    x_internal_token: Optional[str] = Header(default=None),
) -> dict[str, Any]:
    """Index an article already persisted by Symfony into the vector store."""
    _assert_token(x_internal_token)
    ctx = enrich_text(payload.title, payload.content)
    # Titre + début du texte : le titre porte l'essentiel du sens, et certains flux n'ont qu'un résumé court.
    embedding = embedding_service.generate(f"{payload.title.strip()}. {payload.content.strip()[:2000]}")
    article = ArticleOut(
        id=payload.id or 0,
        title=payload.title,
        content=payload.content,
        link=payload.link,
        source_id=payload.source_id,
        hash=payload.hash,
        categories=payload.categories or [],
        image=payload.image,
        published_at=payload.published_at,
    )
    vector_store_service.add_articles([article], [embedding], [chroma_metadata(ctx)])
    # Le vecteur est aussi renvoyé : Symfony le garde dans PostgreSQL (pgvector) pour la recherche
    # hybride et le regroupement des articles qui racontent le même fait.
    return {
        "status": "indexed",
        "id": article.id,
        "context": ctx.to_dict(),
        "embedding": [float(x) for x in embedding],
        "model": getattr(embedding_service, "model_name", "inconnu"),
    }


class BriefItemIn(BaseModel):
    title: str = Field(..., min_length=1, max_length=500)
    source: str = Field(default="", max_length=120)
    date: str = Field(default="", max_length=40)
    text: str = Field(default="", max_length=8000)


class SummarizeRequest(BaseModel):
    mode: str = Field(..., pattern="^(story|digest)$")
    items: list[BriefItemIn] = Field(..., min_length=1, max_length=20)
    lang: str = Field(default="fr", max_length=8)
    scope: str = Field(default="", max_length=120)
    days: int = Field(default=7, ge=1, le=31)


_brief_llm: LLMService | None = None


class MatchItem(BaseModel):
    id: int
    title: str = Field(..., max_length=500)
    text: str = Field(default="", max_length=2000)


class MatchRequest(BaseModel):
    claim: str = Field(..., min_length=3, max_length=2000)
    items: list[MatchItem] = Field(..., min_length=1, max_length=8)


@router.post("/claim-match")
async def claim_match(payload: MatchRequest, x_internal_token: Optional[str] = Header(default=None)) -> dict[str, Any]:
    """Quels articles rapportent le même fait précis que le message (vérification par le modèle)."""
    _assert_token(x_internal_token)
    global _brief_llm
    if _brief_llm is None:
        _brief_llm = LLMService()
    items = [briefing.MatchCandidate(**i.model_dump()) for i in payload.items]
    prompt, max_tokens = briefing.match_prompt(payload.claim, items)
    started = time.perf_counter()
    try:
        text = await _brief_llm.complete(prompt, max_tokens=max_tokens, temperature=0.0)
    except RuntimeError as e:
        raise HTTPException(status_code=502, detail=str(e)[:200]) from e
    verdicts = briefing.parse_match(text, [i.id for i in items])
    return {
        "same": [i for i, v in verdicts.items() if v],
        "different": [i for i, v in verdicts.items() if not v],
        "model": _brief_llm.model,
        "ms": int((time.perf_counter() - started) * 1000),
    }


@router.post("/summarize")
async def summarize(payload: SummarizeRequest, x_internal_token: Optional[str] = Header(default=None)) -> dict[str, Any]:
    """Synthèse neutre d'articles déjà choisis par l'API (même fait, ou note de veille)."""
    _assert_token(x_internal_token)
    global _brief_llm
    if _brief_llm is None:
        _brief_llm = LLMService()
    items = [briefing.BriefItem(**i.model_dump()) for i in payload.items]
    prompt, max_tokens = briefing.build_prompt(payload.mode, items, payload.lang, payload.scope, payload.days)
    started = time.perf_counter()
    try:
        text = await _brief_llm.complete(prompt, max_tokens=max_tokens)
    except RuntimeError as e:
        raise HTTPException(status_code=502, detail=str(e)[:200]) from e
    if payload.mode == "digest" and not text.lstrip().upper().startswith("L'ESSENTIEL"):
        text = f"{briefing.DIGEST_PREFILL} {text.strip()}"
    return {
        "text": text,
        "lang": briefing.answer_language(payload.lang),
        "model": _brief_llm.model,
        "ms": int((time.perf_counter() - started) * 1000),
    }
