# RDC News Intelligence — commandes courantes. « make help » liste tout.
.DEFAULT_GOAL := help
.PHONY: help install dev-api dev-ml dev-front migrate enrich worker eval-export eval-run api-test-db test test-api test-ml test-front lint build

help: ## Liste les commandes
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-14s\033[0m %s\n", $$1, $$2}'

install: ## Installe les dépendances des trois services
	cd api && composer install
	cd ml && python3 -m pip install -r requirements.txt
	cd frontend && npm ci

dev-api: ## API Symfony sur :8080
	cd api && php -S 127.0.0.1:8080 -t public

dev-ml: ## Service ML (FastAPI) sur :8000
	cd ml && python3 -m uvicorn app.main:app --reload --port 8000

dev-front: ## Site web sur :3001 (le port 3000 est souvent pris)
	cd frontend && npx vite dev --port 3001

migrate: ## Applique les migrations de la base
	cd api && php bin/console doctrine:migrations:migrate --no-interaction

enrich: ## Calcule langue, provinces, thèmes et ton des articles non enrichis
	cd api && php bin/console app:articles:enrich --embeddings --limit 500

worker: ## Collecte en continu (file de l'admin + toutes les 30 min + rattrapage ML)
	cd api && php bin/console app:crawler:worker --interval=30

eval-export: ## Exporte 300 articles et 200 paires à annoter (docs/EVALUATION.md)
	cd api && php bin/console app:eval:export

eval-run: ## Mesure précision / rappel / F1 sur les annotations
	cd api && php bin/console app:eval:run

api-test-db: ## Crée et migre la base de test (<base>_test)
	cd api && php bin/console doctrine:database:create --env=test --if-not-exists
	cd api && php bin/console doctrine:migrations:migrate --env=test --no-interaction

test: test-api test-ml test-front ## Lance tous les tests

test-api: ## Tests PHPUnit (unitaires + intégration PostgreSQL)
	cd api && vendor/bin/phpunit

test-ml: ## Tests pytest du service ML (sans le RAG)
	cd ml && python3 -m pytest -q --ignore=tests/test_message_chunking.py --ignore=tests/test_rag_filter.py

test-front: ## Tests Vitest du site web
	cd frontend && npm test

lint: ## Vérifications statiques
	cd api && php bin/console lint:container && php bin/console lint:yaml config
	cd frontend && npm run typecheck

build: ## Construit le site web
	cd frontend && npm run build
