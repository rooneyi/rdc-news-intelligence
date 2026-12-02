"""RDC News ML service — embeddings, retrieval, generation, OCR (private API)."""

from __future__ import annotations

import logging
import os
import time

import app.core.config  # noqa: F401

import asyncio
from fastapi import FastAPI
from fastapi.responses import JSONResponse
from starlette.requests import Request

_LOG_FMT = "%(asctime)s [%(levelname)s] %(name)s: %(message)s"
_LOG_DATEFMT = "%Y-%m-%d %H:%M:%S"


def _configure_logging() -> None:
    if os.getenv("RDC_SKIP_LOGGING_CONFIG", "").lower() in {"1", "true", "yes"}:
        return
    level_name = os.getenv("LOG_LEVEL", "INFO").upper()
    level = getattr(logging, level_name, logging.INFO)
    logging.basicConfig(
        level=level,
        format=_LOG_FMT,
        datefmt=_LOG_DATEFMT,
        force=True,
    )


_configure_logging()
logger = logging.getLogger(__name__)

app = FastAPI(
    title="RDC News ML",
    description="API privée embeddings / retrieval / génération / OCR",
    version="2.0.0",
)

app.state.bootstrap_ok = False
app.state.bootstrap_error = None

_skip_health = os.getenv("RDC_HTTP_LOG_SKIP_HEALTH", "").strip().lower() in {"1", "true", "yes", "on"}


@app.middleware("http")
async def http_request_response_logging(request: Request, call_next):
    path = request.url.path
    if _skip_health and path == "/health":
        return await call_next(request)
    started = time.perf_counter()
    client = request.client.host if request.client else "-"
    logger.info("[HTTP] ← %s %s client=%s", request.method, path, client)
    response = await call_next(request)
    logger.info(
        "[HTTP] → %s %s status=%s %.1fms",
        request.method,
        path,
        response.status_code,
        (time.perf_counter() - started) * 1000,
    )
    return response


async def _check_redis() -> dict:
    import redis.asyncio as aioredis
    from app.core.config import REDIS_URL

    t0 = time.perf_counter()
    try:
        r = aioredis.from_url(REDIS_URL, decode_responses=True)
        await asyncio.wait_for(r.ping(), timeout=2.0)
        await r.aclose()
        return {"ok": True, "latency_ms": round((time.perf_counter() - t0) * 1000, 1)}
    except Exception as e:  # noqa: BLE001
        return {"ok": False, "error": str(e)[:120]}


async def _check_ollama() -> dict:
    import httpx

    host = os.getenv("OLLAMA_HOST", "http://127.0.0.1:11434")
    t0 = time.perf_counter()
    try:
        from app.core.ollama_auth import ollama_headers

        async with httpx.AsyncClient(headers=ollama_headers(), timeout=5.0) as client:
            resp = await client.get(f"{host}/api/tags")
        return {"ok": resp.status_code == 200, "latency_ms": round((time.perf_counter() - t0) * 1000, 1)}
    except Exception as e:  # noqa: BLE001
        return {"ok": False, "error": str(e)[:120]}


async def _check_chromadb() -> dict:
    t0 = time.perf_counter()
    try:
        from app.services.vector_store_service import VectorStoreService

        count = await asyncio.wait_for(
            asyncio.to_thread(lambda: VectorStoreService().collection.count()),
            timeout=3.0,
        )
        return {"ok": True, "latency_ms": round((time.perf_counter() - t0) * 1000, 1), "doc_count": count}
    except Exception as e:  # noqa: BLE001
        return {"ok": False, "error": str(e)[:120]}


@app.get("/health", tags=["Health"])
async def health_check():
    redis_status, ollama_status, chroma_status = await asyncio.gather(
        _check_redis(),
        _check_ollama(),
        _check_chromadb(),
    )
    all_ok = all(s.get("ok") for s in [redis_status, ollama_status, chroma_status])
    body = {
        "status": "ok" if all_ok else "degraded",
        "service": "rdc-ml",
        "ready": app.state.bootstrap_ok,
        "dependencies": {
            "redis": redis_status,
            "ollama": ollama_status,
            "chromadb": chroma_status,
        },
    }
    if app.state.bootstrap_error:
        body["error"] = app.state.bootstrap_error
    return JSONResponse(content=body, status_code=200 if app.state.bootstrap_ok else 503)


def _bootstrap() -> None:
    from app.api.routes.internal import router as internal_router

    app.include_router(internal_router)

    @app.on_event("startup")
    async def startup_event():
        logger.info("[Startup] ML service prêt — routes /internal/v1/* uniquement")
        if not (os.getenv("ML_INTERNAL_TOKEN") or "").strip():
            logger.error("[Config] ML_INTERNAL_TOKEN manquant — les routes internes refuseront les appels")


try:
    _bootstrap()
    app.state.bootstrap_ok = True
except Exception as e:  # noqa: BLE001
    app.state.bootstrap_error = f"{type(e).__name__}: {e}"
    logger.exception("Bootstrap ML incomplet")
