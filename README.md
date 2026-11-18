# RDC News Intelligence

Plateforme de veille médiatique et d’aide à la vérification sur l’actualité en République démocratique du Congo :
fil classé par **province** (26) et **thème**, questions **sur WhatsApp** en **français, kiswahili, lingala, tshiluba ou kikongo**,
alertes et questions **vocales sur WhatsApp**, note de veille hebdomadaire.

→ Présentation produit, mise en route et limites : [`docs/VEILLE_RDC.md`](docs/VEILLE_RDC.md)

## Structure

| Dossier | Rôle |
|---|---|
| `api/` | Symfony 7.4 CQRS — domaine, auth admin, crawler, OpenAPI |
| `ml/` | FastAPI privé — embeddings, retrieval, LLM, OCR |
| `frontend/` | TanStack Start + shadcn/ui — lecture publique, espace veille, administration (design Basango) |
| `mobile/` | Expo — Ask mobile sur la même API |
| `infra/` | Docker Compose (Postgres, Redis) |
| `docs/` | Architecture ([`ARCHITECTURE.md`](docs/ARCHITECTURE.md)) et guide de veille |
| `thesis/` | Mémoire |

## Flux

```text
Web / Mobile / WhatsApp → api (Symfony) → ml (/internal/v1/*)
                   ↘ crawler PHP (RSS auto + HTML) → articles → index ML + contexte RDC → alertes
```

Le navigateur n’appelle jamais Python.

## Démarrage local

```bash
# Infra
cd infra && docker compose up -d

# API
cd ../api && composer install
# Configurer .env : DATABASE_URL, ML_SERVICE_BASE_URL, ML_INTERNAL_TOKEN, ADMIN_API_TOKEN
php bin/console doctrine:migrations:migrate -n
php -S 127.0.0.1:8080 -t public

# ML
cd ../ml && python -m venv .venv
# activer .venv, puis :
pip install -r requirements.txt
# ML_INTERNAL_TOKEN identique à api/.env
uvicorn app.main:app --host 127.0.0.1 --port 8000

# Frontend
cd ../frontend && npm install && npm run dev

# Mobile (optionnel)
cd ../mobile && npm install && npx expo start
```

Pages : `/` (présentation), `/articles` (recherche plein texte et filtres), `/signaux`, `/acteurs`, `/provinces`,
`/medias` (crédibilité), `/veille` (espace client), `/admin` (tableau de bord, crawler, crédibilité, rumeurs, alertes).
Pas de chatbot web : les questions passent par WhatsApp.

Après une mise à jour : `make migrate` puis `make enrich` (calcule le ton et le contexte des articles existants).

## Qualité

```bash
make help          # toutes les commandes
make api-test-db   # une fois : crée et migre la base <base>_test
make test          # PHPUnit (unitaire + intégration PostgreSQL), pytest, Vitest
make lint
```

La CI GitHub (`.github/workflows/quality.yml`) lance les mêmes vérifications à chaque push.

Adresses : web `http://127.0.0.1:3000` · API `http://127.0.0.1:8080` · ML `http://127.0.0.1:8000`

## Principes

- Afficher les liens et dates des articles retrouvés
- Distinguer éléments trouvés / contradictoires / corpus insuffisant
- Ne pas présenter une absence de source comme un verdict « faux »
- Indice de confiance = couverture × crédibilité des médias, jamais un verdict de vérité
- Médias non évalués par défaut ; chaque note est publique et justifiée
