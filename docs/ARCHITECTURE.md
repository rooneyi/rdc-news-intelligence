# Architecture — RDC News Intelligence

## Services

- **api** (Symfony 7.4) : propriétaire du domaine (Article, Source, Check, CrawlJob, User). CQRS Write/Read. Crawler intégré. Auth admin par jeton. Rate limit sur les checks.
- **ml** (FastAPI) : API privée `/internal/v1/*` (embed, retrieve, generate/stream, ocr, index). Auth `X-Internal-Token`.
- **frontend** (TanStack Start + shadcn) : Ask + Admin, composants partagés, appelle uniquement Symfony.
- **mobile** (Expo) : Ask sur le même contrat API.

## Flux Ask

```text
Client → POST /api/v1/checks/stream → CreateCheckHandler → MlClient → /internal/v1/generate/stream
```

## Flux Crawl

```text
Admin/CLI → RunCrawlHandler → CrawlRunner → IngestArticleHandler → DB + MlClient.index
```

## Flux veille

```text
Crawl → IngestArticleHandler → ML /index (embedding + contexte RDC) → articles.lang/provinces/themes → AlertDispatcher → WhatsApp | webhook
Client → GET /api/v1/veille/{feed,provinces,digest} (jeton VEILLE_API_TOKENS)
```

## Flux WhatsApp

```text
Whapi → POST /api/v1/webhooks/whapi → déduplication → (après réponse) WhatsAppAssistant
      → vocal : ML /transcribe → texte → ML /generate → réponse sourcée
      → commandes SUIVRE / RÉSUMÉ / STOP → règles de veille
```

Détails : [`VEILLE_RDC.md`](VEILLE_RDC.md).

## Hors V1

Telegram, RabbitMQ, migration Chroma → pgvector.
