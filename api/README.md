# API Symfony — RDC News Intelligence

API métier CQRS (Domain / Write / Read / Infrastructure) avec crawler intégré.

## Structure

- `src/Domain` — entités et ports
- `src/Application/Write` — commandes
- `src/Application/Read` — requêtes
- `src/Infrastructure` — Doctrine, client ML, sécurité
- `src/Crawler` — collecte HTML + commande `app:crawler:run`
- `src/UserInterface` — controllers HTTP

## Démarrage

```bash
composer install
# configurer .env (DATABASE_URL, ML_SERVICE_BASE_URL, ML_INTERNAL_TOKEN, ADMIN_API_TOKEN)
php bin/console doctrine:migrations:migrate -n
php -S 127.0.0.1:8080 -t public
```

## Endpoints

- `GET /api/v1/health`
- `POST /api/v1/checks/stream` — NDJSON via ML `/internal/v1/generate/stream`
- `GET /api/v1/admin/overview` — Bearer `ADMIN_API_TOKEN`
- `GET /api/v1/admin/crawler`
- `POST /api/v1/admin/crawler/run`
- `GET /api/v1/admin/corpus`

```bash
php bin/console app:crawler:run --limit=30
```
