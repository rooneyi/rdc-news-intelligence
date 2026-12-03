"""Routes internes avec contexte RDC — services lourds remplacés par des doublures."""

import json
import sys
import types

import pytest


def _install_stubs(monkeypatch):
    """Évite de charger sentence-transformers, ChromaDB, Tesseract et Ollama pendant les tests."""

    class FakeEmbedding:
        def generate(self, text):
            FakeEmbedding.last_text = text
            return [0.0] * 4

    class FakeVectorStore:
        added = []

        def add_articles(self, articles, embeddings, extra_metadatas=None):
            FakeVectorStore.added.append((articles, extra_metadatas))

    class FakeRetrieval:
        def search(self, emb, limit=5, where=None):
            FakeRetrieval.last_where = where
            return []

    class FakeOCR:
        def extract_text(self, data):
            return ""

    class FakeRAG:
        async def generate_answer_stream(self, query, top_k=5, channel="web", **kw):
            FakeRAG.last_kwargs = kw
            yield {"type": "sources", "sources": [{"title": "Radio Okapi", "url": "https://x"}]}
            yield {"type": "summary_chunk", "text": "Synthèse."}
            yield {"type": "done"}

    stubs = {
        "app.services.embedding_service": {"EmbeddingService": FakeEmbedding},
        "app.services.vector_store_service": {"VectorStoreService": FakeVectorStore},
        "app.services.retrieval_service": {"RetrievalService": FakeRetrieval},
        "app.services.ocr_service": {"OCRService": FakeOCR},
        "app.services.rag_service": {"RAGService": FakeRAG, "source_payload": lambda a: {}},
    }
    for name, attrs in stubs.items():
        mod = types.ModuleType(name)
        for k, v in attrs.items():
            setattr(mod, k, v)
        monkeypatch.setitem(sys.modules, name, mod)
    return FakeEmbedding, FakeVectorStore, FakeRetrieval, FakeRAG


@pytest.fixture()
def client(monkeypatch):
    monkeypatch.setenv("ML_INTERNAL_TOKEN", "t")
    fakes = _install_stubs(monkeypatch)
    monkeypatch.delitem(sys.modules, "app.api.routes.internal", raising=False)
    from fastapi import FastAPI
    from fastapi.testclient import TestClient

    from app.api.routes.internal import router

    app = FastAPI()
    app.include_router(router)
    yield TestClient(app), fakes
    sys.modules.pop("app.api.routes.internal", None)


H = {"X-Internal-Token": "t"}


def test_enrich_route(client):
    c, _ = client
    r = c.post("/internal/v1/enrich", json={"title": "Bitumba na Goma", "is_query": True}, headers=H)
    assert r.status_code == 200
    body = r.json()
    assert body["lang"] == "ln" and body["provinces"] == ["NK"] and "securite" in body["themes"]


def test_meta_route(client):
    c, _ = client
    body = c.get("/internal/v1/meta", headers=H).json()
    assert len(body["provinces"]) == 26 and any(t["code"] == "sante" for t in body["themes"])


def test_stream_emits_context_and_notice_first(client):
    c, (emb, _, _, rag) = client
    r = c.post("/internal/v1/generate/stream", json={"query": "Ezali solo nsango ya Ebola na Bunia?"}, headers=H)
    events = [json.loads(line) for line in r.text.splitlines() if line.strip()]
    assert events[0]["type"] == "context" and events[0]["context"]["provinces"] == ["IT"]
    assert events[1]["type"] == "notice" and events[1]["theme"] == "sante"
    assert any(e["type"] == "summary_chunk" for e in events)
    assert rag.last_kwargs["boost_provinces"] == ["IT"]
    assert "conseil médical" in rag.last_kwargs["extra_instructions"]
    assert "fièvre" in emb.last_text  # la requête lingala est enrichie en français


def test_stream_strict_province_filter(client):
    c, (_, _, _, rag) = client
    c.post("/internal/v1/generate/stream", json={"query": "élections", "provinces": ["KN", "HK"]}, headers=H)
    assert rag.last_kwargs["where"] == {"$or": [{"p_KN": True}, {"p_HK": True}]}


def test_index_stores_rdc_metadata(client):
    c, (_, store, _, _) = client
    r = c.post(
        "/internal/v1/index",
        json={"id": 7, "title": "Attaque à Beni", "content": "Les ADF ont attaqué Beni. Les FARDC ripostent à Beni."},
        headers=H,
    )
    assert r.json()["context"]["provinces"] == ["NK"]
    # Le vecteur est renvoyé pour être stocké côté API (pgvector).
    assert isinstance(r.json()["embedding"], list) and len(r.json()["embedding"]) > 0
    _, metas = store.added[-1]
    assert metas[0]["p_NK"] is True and metas[0]["t_securite"] is True


def test_transcribe_unavailable_without_whisper(client):
    c, _ = client
    r = c.post("/internal/v1/transcribe", files={"file": ("a.ogg", b"xx")}, headers=H)
    assert r.status_code in (200, 503)


def test_token_required(client):
    c, _ = client
    assert c.post("/internal/v1/enrich", json={"title": "x"}).status_code == 401


def test_summarize_story_uses_only_given_articles(client, monkeypatch):
    c, _ = client
    from app.services import llm_service

    seen = {}

    async def fake_complete(self, prompt, max_tokens=400, temperature=0.2):
        seen["prompt"], seen["max"] = prompt, max_tokens
        return "Radio Okapi et Actualite.cd rapportent la réouverture des écoles ; le bilan diffère."

    monkeypatch.setattr(llm_service.LLMService, "complete", fake_complete)
    items = [
        {"title": "Goma : les écoles rouvrent", "source": "Radio Okapi", "date": "2026-12-01", "text": "Les écoles rouvrent lundi."},
        {"title": "Reprise des cours à Goma", "source": "Actualite.cd", "date": "2026-12-01", "text": "Les cours reprennent."},
    ]
    r = c.post("/internal/v1/summarize", json={"mode": "story", "items": items, "lang": "sw"}, headers=H)
    assert r.status_code == 200
    # Kiswahili demandé : le petit modèle l'écrit mal, le résumé est rédigé en français.
    assert r.json()["lang"] == "fr" and "Radio Okapi" in r.json()["text"]
    assert "français" in seen["prompt"] and "[2] Actualite.cd" in seen["prompt"]
    assert "vraie ou fausse" in seen["prompt"] and seen["max"] == 260


def test_summarize_digest_lingala_falls_back_to_french(client, monkeypatch):
    c, _ = client
    from app.services import llm_service

    async def fake_complete(self, prompt, max_tokens=400, temperature=0.2):
        assert "en français" in prompt and "Nord-Kivu" in prompt
        return "L'ESSENTIEL : …"

    monkeypatch.setattr(llm_service.LLMService, "complete", fake_complete)
    r = c.post(
        "/internal/v1/summarize",
        json={"mode": "digest", "scope": "Nord-Kivu", "lang": "ln", "items": [{"title": "Goma", "source": "7sur7.cd", "text": "…"}]},
        headers=H,
    )
    assert r.status_code == 200 and r.json()["lang"] == "fr"


def test_summarize_rejects_unknown_mode_and_bad_token(client):
    c, _ = client
    assert c.post("/internal/v1/summarize", json={"mode": "free", "items": [{"title": "x"}]}, headers=H).status_code == 422
    assert c.post("/internal/v1/summarize", json={"mode": "story", "items": [{"title": "x"}]}).status_code in (401, 403)


def test_ollama_body_puts_length_limit_in_options():
    from app.services.llm_service import LLMService

    body = LLMService(model="m", host="http://x")._ollama_body("m", "p", stream=False, num_predict=42)
    assert body["options"]["num_predict"] == 42 and "num_predict" not in body



def test_claim_match_parses_model_lines(client, monkeypatch):
    c, _ = client
    from app.services import briefing, llm_service

    captured = {}

    async def fake_complete(self, prompt, max_tokens=400, temperature=0.2):
        captured["prompt"] = prompt
        return "1: OUI\n[2] NON\n9: OUI"

    monkeypatch.setattr(llm_service.LLMService, "complete", fake_complete)
    r = c.post(
        "/internal/v1/claim-match",
        headers=H,
        json={"claim": "Ebola est revenu à Bunia ?", "items": [{"id": 12, "title": "Ebola à Bunia"}, {"id": 15, "title": "Choléra à Goma"}]},
    )
    assert r.status_code == 200
    assert r.json()["same"] == [12] and r.json()["different"] == [15]
    assert "MÊME fait" in captured["prompt"] and "[2] Choléra à Goma" in captured["prompt"]
    assert briefing.parse_match("1: yes 2 : non", [40, 41]) == {40: True, 41: False}
