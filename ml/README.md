# ML — RDC News Intelligence

Service FastAPI **privé** : embeddings, retrieval, génération (stream), OCR, indexation vectorielle.

Le navigateur n’appelle jamais ce service. Seule l’API Symfony utilise `X-Internal-Token`.

## Routes

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/health` | santé |
| POST | `/internal/v1/embed` | embeddings |
| POST | `/internal/v1/retrieve` | recherche vecteurs |
| POST | `/internal/v1/generate` | synthèse complète |
| POST | `/internal/v1/generate/stream` | synthèse NDJSON |
| POST | `/internal/v1/ocr` | OCR image |
| POST | `/internal/v1/index` | indexer un article Symfony |

## Démarrage

```bash
python -m venv .venv
# Windows: .venv\Scripts\activate
pip install -r requirements.txt
cp .env.example .env   # définir ML_INTERNAL_TOKEN (identique à api/.env)
uvicorn app.main:app --host 127.0.0.1 --port 8000
```
