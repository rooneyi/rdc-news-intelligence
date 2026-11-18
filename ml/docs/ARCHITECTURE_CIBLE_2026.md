# Architecture cible — RDC News Intelligence

**Cadrage technique : 10 novembre 2026**  
**But :** transformer le prototype en assistant de recherche d’information mobile, prudent, sourcé et adapté aux contraintes d’usage en RDC.

## Décision de départ

La pile proposée est cohérente, à condition de donner un rôle distinct à chaque technologie :

| Couche | Choix proposé | Responsabilité |
|---|---|---|
| Interface (décision de migration) | Next.js 16 + React + Tailwind CSS 4 déjà présents | Conserver les parcours d’administration et de streaming; simplifier l’expérience publique et la rendre mobile/PWA |
| Composants | Composants accessibles légers, shadcn/ui au besoin | Réutiliser les composants dans le dépôt; adopter shadcn progressivement si le nombre d’écrans le justifie |
| API métier | Symfony 7.4 LTS + API Platform 5.x | Comptes et rôles, catalogue des médias, articles, demandes de vérification, historique, administration et documentation OpenAPI |
| Traitement IA | Python 3.12 + FastAPI + Pydantic | Crawler et traitement des articles, embeddings, recherche, OCR et orchestration de génération |
| Données | PostgreSQL + pgvector | Source de vérité des articles, sources, preuves et vecteurs, après migration contrôlée depuis Chroma |
| Travaux asynchrones | RabbitMQ + Symfony Messenger (AMQP) + worker Python | Événements d’ingestion/indexation partagés entre PHP et Python |
| Cache et limitation | Redis | Cache, déduplication et limitation de débit; pas de file interlangage |
| Modèle de génération local | Ollama derrière une interface de fournisseur Python | Déploiement local ou VPS sans verrouiller la logique métier à un modèle donné |

TanStack Start est une option viable, mais remplacer Next.js ne donne pas ici assez de valeur pour justifier la réécriture immédiate des pages d’administration, des webhooks relais et du streaming déjà présents. Le frontend a donc été nettoyé et rendu mobile dans Next.js; on réévaluera Start si une migration séparée apporte un bénéfice mesuré. Tailwind CSS 4 est déjà installé; shadcn/ui reste une bibliothèque possible pour des composants complexes, pas une dépendance obligatoire du chat. Symfony 7.4 est le LTS retenu et le socle `backend/api` résout API Platform 5.0.6. [TanStack Start](https://tanstack.com/start/latest/docs/framework/react/overview), [shadcn/ui](https://ui.shadcn.com/docs/installation/tanstack), [Tailwind CSS](https://tailwindcss.com/docs/installation/framework-guides/tanstack-start), [Symfony 7.4](https://symfony.com/releases/7.4), [API Platform](https://api-platform.com/docs/).

## Frontières de services

```mermaid
flowchart LR
    U[Utilisateur mobile / Web / messagerie] --> WEB[Next.js\ninterface mobile]
    WEB --> API[Symfony 7.4\nAPI métier + Auth + OpenAPI]
    API --> PG[(PostgreSQL + pgvector)]
    API --> Q[RabbitMQ\nmessages v1]
    Q --> AI[Workers Python\nFastAPI + crawler + OCR]
    API --> C[Redis\ncache + déduplication]
    AI --> PG
    AI --> LLM[Ollama\nmodèle configurable]
    WH[WhatsApp / Telegram] --> API
    AI --> API
```

**Symfony est propriétaire des règles métier et des données de l’application.** L’API IA expose un contrat privé versionné (`/internal/v1/...`) et reçoit des tâches par RabbitMQ ou des appels internes authentifiés. Le navigateur n’appelle jamais Python directement. Les webhooks des messageries arrivent sur Symfony, qui valide, déduplique et publie des messages versionnés. Les services Python traitent les tâches sans bloquer l’accusé de réception. Redis reste réservé au cache et à la déduplication; cela évite de faire consommer à Python le format interne des messages Symfony Messenger.

Le crawler Python reste le meilleur endroit pour les connecteurs RSS et HTML déjà écrits. Il remet les articles normalisés à Symfony, ou publie un événement d’ingestion. Symfony persiste l’article et émet une tâche d’indexation. Python calcule l’embedding et le dépose dans la table de vecteurs qu’il possède. Les responsabilités et migrations restent séparées même si les deux services utilisent PostgreSQL.

## Pourquoi remplacer Chroma à terme

Le dépôt utilise PostgreSQL pour les articles et ChromaDB pour les vecteurs. Cette séparation exige de maintenir la cohérence entre deux magasins. Pour un corpus de l’ordre de 13 000 articles, pgvector permet de garder les vecteurs et métadonnées dans PostgreSQL, d’effectuer des recherches exactes ou approximatives et d’utiliser les index HNSW. Cela simplifie la sauvegarde et les jointures. La migration n’est pas la première opération : on conserve Chroma pendant une comparaison en parallèle, on compare les résultats, puis on bascule après validation et sauvegarde. [Documentation pgvector](https://github.com/pgvector/pgvector).

## Modèle IA proposé

### Embeddings

Conserver `paraphrase-multilingual-MiniLM-L12-v2` comme **référence de comparaison** : il est déjà utilisé par le dépôt, produit des vecteurs de 384 dimensions et reste relativement léger. Ne pas remplacer ce modèle avant d’avoir préparé un petit jeu congolais couvrant français, kiswahili local et formulations de messagerie. Toute substitution impose une réindexation complète et une mesure de la qualité de recherche.

### Génération

Garder Ollama derrière une interface Python (`LLMProvider`) afin de pouvoir comparer plusieurs modèles sans changer les routes métier. **Qwen3 4B quantifié est un candidat à benchmarker**, pas une décision de production : le registre Ollama indique une taille de modèle d’environ 2,5 Go et une prise en charge multilingue générale. Cela ne garantit pas la maîtrise du français congolais, du kiswahili parlé en RDC, du lingala, du kikongo ou du tshiluba. La comparaison doit se faire sur des questions annotées en RDC et sur le matériel réel du serveur. [Catalogue Qwen3 d’Ollama](https://ollama.com/library/qwen3).

Les réponses ne doivent pas déléguer le verdict final au modèle. Le moteur devrait renvoyer des passages de preuve et des citations; l’interface présente une **synthèse des éléments trouvés**, les dates, les désaccords et les limites de couverture. « Non trouvé dans le corpus » ne signifie pas « faux ». Pour la santé, afficher les sources sanitaires d’autorité et leurs dates; ne pas produire de conseil médical.

### Recherche

Évaluer un retrieval hybride : recherche lexicale PostgreSQL (noms propres, lieux, dates) + similarité vectorielle, puis fusion des rangs. Enregistrer le document récupéré, son score, la source, la langue et sa date. Mesurer Precision@5 et le taux de citation correcte. Le reranking par LLM ne reste activé que s’il améliore les mesures assez pour justifier son coût et sa latence.

## Adaptation à l’usage en RDC

- Interface conçue d’abord pour smartphone, avec texte prioritaire, images facultatives et réponses courtes.
- Une application PWA peut mettre en cache l’interface et sauvegarder une demande en brouillon. Elle ne doit jamais présenter une ancienne vérification comme fraîche ni prétendre fonctionner hors ligne pour l’actualité.
- Afficher l’horodatage de la collecte et de publication, la langue, le média et les liens de toutes les sources utilisées.
- Distinguer les langues nationales et les variantes régionales. Un modèle qui sait générer du swahili standard n’est pas automatiquement validé pour le kiswahili de Lubumbashi ou de l’est de la RDC.
- Le chiffre de 34,7 millions d’internautes (octobre 2025) est une estimation DataReportal et non un recensement; concevoir malgré tout pour une connectivité inégale et des forfaits limités. [DataReportal, Digital 2026 RDC](https://datareportal.com/reports/digital-2026-democratic-republic-of-the-congo).
- Le catalogue de sources doit être pluraliste, daté, vérifiable et révisable; éviter le label immuable « média fiable ».
- Les conversations et identifiants de messagerie ne sont conservés que le temps nécessaire; la mémoire entre conversations reste une option désactivée par défaut, expliquée et contrôlée par l’utilisateur.

## Plan de migration

1. **Hygiène et inventaire** — renouveler les secrets exposés dans l’historique, établir une configuration sans secrets et fixer les fonctions à conserver.
2. **Contrat API** — décrire les ressources, les rôles, les événements et le format de réponse des preuves dans OpenAPI.
3. **Socle Symfony** — créer l’API Symfony 7.4 LTS, ajouter sécurité, migrations, rôles, ressources Article/Source/Check et Messenger.
4. **Service IA isolé** — versionner l’API FastAPI, déplacer progressivement les appels internes et garder le pipeline RAG existant comme référence.
5. **Données et recherche** — ajouter la langue, les dates et les champs de provenance; remplir pgvector en parallèle et comparer aux résultats Chroma avant bascule.
6. **Interface mobile** — conserver Next.js; migrer les écrans publics et l’administration vers le contrat Symfony au fur et à mesure; conserver le streaming NDJSON.
7. **Messageries** — rediriger les webhooks vers Symfony, mettre les traitements en file, puis mesurer retries, pertes, latence et doublons.
8. **Validation produit et mémoire** — évaluer les verdicts, citations, performances linguistiques, faible débit, confidentialité et charge avant publication.

La migration se fait par parcours et avec compatibilité temporaire des contrats; elle ne remplace pas d’un seul coup les services utilisés par le déploiement existant.

## Points de sécurité à traiter maintenant

Le fichier `ai-service/.env.production.example` versionné contenait des jetons ressemblant à des secrets. Ils ont été remplacés localement par `CHANGER_MOI`. Ces valeurs sont aussi présentes dans l’historique Git à la dernière modification connue. Il faut les révoquer/renouveler auprès de Whapi et Telegram, ainsi que renouveler les secrets de file concernés avant toute exposition publique. Une simple modification du fichier courant ne retire pas les anciennes valeurs du dépôt distant.

## Critères de décision avant passage en production

- La nouvelle recherche retrouve au moins aussi bien les documents pertinents que Chroma sur un corpus de requêtes annoté.
- Chaque synthèse affiche les références utilisées et leurs dates; aucune sortie sans preuve ne se présente comme un verdict certain.
- Les temps de réponse p50 et p95 sont mesurés sur le VPS réel et par langue.
- Les versions de messages réessayées ne créent pas plusieurs réponses; une panne IA laisse une demande récupérable et un état compréhensible.
- Les parcours principaux restent utilisables sur smartphone et avec une connexion lente.
- Les durées de conservation, suppression des historiques et contrôle des accès sont documentés et testés.
