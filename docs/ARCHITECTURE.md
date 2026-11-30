# Architecture — RDC News Intelligence

## Services

| Service | Rôle |
|---|---|
| **api** (Symfony 7.4, PHP 8.4) | Propriétaire du domaine (Article, Source, Check, CrawlJob, WatchRule). Couches Domain / Application / Infrastructure / UserInterface, lectures et écritures séparées. Crawler intégré, piloté depuis l’administration. |
| **ml** (FastAPI) | API privée `/internal/v1/*` : contexte RDC (langue, provinces, thèmes, ton), embeddings, RAG, OCR, transcription. Authentification `X-Internal-Token`. |
| **frontend** (TanStack Start, React 19, Tailwind 4) | Lecture publique, espace veille et administration ; design repris de Basango (shadcn/ui, jetons OKLCH neutres). N’appelle que Symfony. Pas de chatbot web : les questions passent par WhatsApp. |
| **mobile** (Expo) | Même contrat d’API. |

PostgreSQL 16 (avec pgvector) est la source de vérité, articles **et** vecteurs (`article_embeddings`, 384 dimensions,
index HNSW cosinus). ChromaDB reste utilisé par le RAG du service ML.

## Docker (`infra/docker-compose.yml`)

| Service | Rôle |
|---|---|
| `postgres` | PostgreSQL 16 Alpine + pgvector compilé |
| `api` | Symfony (`php -S`), migrations au démarrage, `CRAWLER_MODE=worker` |
| `crawler` | `app:crawler:worker` : file de l’admin, collecte toutes les 30 min, rattrapage ML |
| `ml` | FastAPI, PyTorch CPU, modèle d’embeddings en cache (volume `ml_models`) |
| `ollama` + `ollama-pull` | Mistral pour le RAG WhatsApp (téléchargé une fois) |
| `web` | Vite (TanStack Start) sur le port 3001 |

## Ingestion

```text
Admin ──► crawl_jobs (queued) ──► worker ──► CrawlRunner (RSS, WordPress, HTML)
                                     ▲          └─ ArticleQuality : rubriques, tags, pages vides, dates invalides rejetées
              collecte planifiée ────┘          └─ source muette 5 fois → en pause 24 h
                                        │
                                        ▼
                         IngestArticleHandler
                           1. Article::create  → lien canonique (https, sans www, sans utm_*, sans #)
                                               → empreinte sha256(titre, texte, lien canonique)
                           2. saveIfNew        → INSERT … ON CONFLICT DO NOTHING RETURNING id
                           3. ML /index        → embedding (titre + texte) + contexte RDC (langue, provinces, thèmes, ton)
                              → article_embeddings (pgvector)
                           4. updateContext    → colonnes lang, provinces, themes, sensitivity, tone
                           5. AlertDispatcher  → WhatsApp | webhook
```

L’unicité est garantie par la base (index uniques sur `link` et `hash`) : deux collectes simultanées ne créent
jamais de doublon et ne ferment pas l’EntityManager. Un même fait publié par deux médias donne deux articles,
c’est voulu : le recoupement en a besoin.

Reprise de l’existant : `make enrich` (`app:articles:enrich`) recalcule le contexte des articles non enrichis.

## Recherche

```text
GET /api/v1/articles?q=… ──► DoctrineVeilleReadModel::feed
                               ├─ filtres SQL (province, thème, langue, source, ton, période)
                               ├─ plein texte : rdc_search_document(title, content) @@ websearch_to_tsquery('french', rdc_unaccent(q))
                               │    index GIN sur l’expression, titre pondéré A, texte B, tri ts_rank_cd
                               └─ repli : sous-chaîne sans accents si le plein texte ne trouve rien (mot partiel)
```

Quand des vecteurs existent et que le service ML répond, la recherche est **hybride** : les résultats plein texte et
les plus proches voisins pgvector (similarité ≥ 0,45) sont fusionnés par *reciprocal rank fusion* (1 / (60 + rang)).
« épidémie » trouve ainsi un article sur le choléra, et une requête en français un article en kiswahili.
Si le ML ne répond pas, retour aux mots-clés seuls (échec mémorisé 60 s).

Syntaxe acceptée : `"expression exacte"`, `-mot` exclu, `OR`. L’index porte sur une expression : il n’est pas dans
le mapping Doctrine, ne pas le supprimer si `doctrine:migrations:diff` le propose.

## Confiance

```text
StoryMatcher (±10 jours : sens ≥ 0,80, ou titres proches sauf si le sens < 0,55) ──► médias distincts ──┐
source_ratings (évaluation par l’administration) ──────────────┼──► ConfidenceIndex
Source::isAuthority (institutions, ONU, autorités sanitaires) ──┘     confirmé | recoupé | source unique | à vérifier
```

L’indice décrit l’état de la couverture, pas la vérité d’un fait. Les médias sont « non évalués » par défaut.

## Intelligence

Signaux (hausses anormales par province × thème), angles morts, acteurs, rumeurs WhatsApp et flux RSS :
voir [`VEILLE_RDC.md`](VEILLE_RDC.md).

## Authentification

```text
POST /api/v1/auth/login {email, password}
   ├─ limitation : 5 essais / 15 min par compte et IP, 20 / 15 min par IP (429 + Retry-After)
   ├─ même réponse « e-mail ou mot de passe incorrect » que le compte existe ou non (hachage toujours calculé)
   ├─ mots de passe hachés par Symfony (algorithme « auto », re-hachage transparent)
   └─ jeton de session aléatoire 256 bits → renvoyé une fois ; en base : SHA-256 seulement (table auth_sessions)
Authorization: Bearer <jeton> → /api/v1/admin/* (ROLE_ADMIN), /api/v1/veille/* (ROLE_ANALYST ou admin)
POST /api/v1/auth/logout → ferme la session ; GET /api/v1/auth/me → compte et expiration
```

Les sessions durent 12 h et vivent dans `sessionStorage` (fermées avec l’onglet). Les comptes se créent en ligne de
commande, sans inscription publique : `php bin/console app:user:create email@domaine --role=admin` (mot de passe demandé
sans écho, 12 caractères et trois types de caractères minimum) ; `--reset` change le mot de passe et ferme toutes les
sessions du compte. `ADMIN_API_TOKEN` reste possible pour les scripts, seulement s’il fait au moins 32 caractères.

## WhatsApp

```text
Whapi → POST /api/v1/webhooks/whapi → déduplication → WhatsAppAssistant
      → vocal : ML /transcribe → texte → ML /generate → réponse sourcée
      → commandes SUIVRE / RÉSUMÉ / STOP → règles de veille
```

## Évaluation

Protocole et commandes : [`EVALUATION.md`](EVALUATION.md) (`make eval-export`, annotation, `make eval-run`).

## Qualité

| Commande | Contenu |
|---|---|
| `make test-api` | PHPUnit : suite `unit` (sans base) et `integration` (PostgreSQL `<base>_test`, créée par `make api-test-db`) |
| `make test-ml` | pytest du module RDC, du cache et du limiteur (les tests du RAG demandent PyTorch) |
| `make test-front` | Vitest |
| `make lint` | `lint:container`, `lint:yaml`, `tsc` |

La CI (`.github/workflows/quality.yml`) exécute les trois suites à chaque push et pull request, avec PostgreSQL 16.

## Hors V1

Telegram, RabbitMQ, migration Chroma → pgvector.
