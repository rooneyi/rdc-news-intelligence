# RDC News Intelligence — plateforme de veille médiatique congolaise

*Version du 14 novembre 2026.* Ce document décrit ce qui a été ajouté pour passer du prototype de TFC
à un produit de veille utilisable par des ONG, des rédactions, des entreprises et des représentations
diplomatiques travaillant sur la RDC.

## 1. Positionnement

| | Avant (TFC) | Maintenant |
|---|---|---|
| Usage | Poser une question au corpus | Suivre l’actualité d’une zone ou d’un thème, être alerté, poser des questions |
| Géographie | Aucune | 26 provinces, leurs chefs-lieux et environ 260 villes, communes et territoires, plus les anciennes provinces |
| Langues | Français surtout | Détection fr / en / kiswahili / lingala / tshiluba / kikongo, expansion des requêtes en français |
| Sources | 2 sites | 37 sources au catalogue : presse nationale et provinciale, kiswahili, ONU/OCHA/OMS, vérificateurs |
| Sujets sensibles | Traités comme les autres | Santé, sécurité, humanitaire : avertissement daté, sources d’autorité, consignes strictes au modèle |
| Canaux | Web | Web, mobile, **WhatsApp texte et vocal**, webhooks (Slack, Teams, n8n) |
| Livrable client | — | Tableau de veille, alertes, note de veille hebdomadaire (texte, JSON, WhatsApp) |

Clients visés : ONG humanitaires et de développement (Est, Kasaï), rédactions et radios communautaires,
entreprises minières et logistiques (Katanga, Lualaba), ambassades et agences, chercheurs.

Modèle économique possible : accès gratuit pour les questions citoyennes (web, WhatsApp) ; abonnement pour
le tableau de veille, les alertes multi-règles, les notes hebdomadaires et l’export (jeton par organisation,
`VEILLE_API_TOKENS`).

## 2. Ce qui a été construit

### Service ML (`ml/app/services/rdc/`)

- `geo.py` : gazetteer des 26 provinces (découpage 2015). Insensible aux accents et aux tirets
  (« Nord Kivu » = « Nord-Kivu »), sensible à la casse pour les noms ambigus (« Sake », « Équateur »,
  « Kin », « Aru », « Wamba »). Les anciennes provinces (« Katanga », « Grand Kasaï », « Kivu », « l’Est »)
  sont réparties sur leurs provinces actuelles avec un poids réduit.
- `lang.py` : détection par marqueurs lexicaux du lingala, du kiswahili (y compris kingwana), du tshiluba
  et du kikongo/kituba, plus un glossaire qui ajoute des équivalents français à la requête
  (« lokuta » → « fausse information rumeur », « kipindupindu » → « choléra »). C’est une **graine à faire
  relire par des locuteurs**.
- `themes.py` : 7 thèmes de veille (santé, sécurité, humanitaire, politique, économie/mines, justice,
  environnement), avec pour chaque thème sensible un avertissement, des sources d’autorité et une consigne
  de prompt (pas de conseil médical, attribution de chaque fait, pas d’itinéraire ni de position de troupes).
- `enrich.py` : assemble le tout ; produit les métadonnées ChromaDB (`p_NK`, `t_securite`…) et le bloc de
  consignes du prompt.
- `transcription_service.py` : messages vocaux avec faster-whisper (optionnel).

Nouvelles routes internes : `GET /internal/v1/meta`, `POST /internal/v1/enrich`, `POST /internal/v1/transcribe`.
Routes enrichies : `/index` (calcule et renvoie le contexte), `/retrieve` et `/generate[/stream]`
(filtres `provinces`, `themes` ; boost de la province citée ; événements NDJSON `context` et `notice`).

### API Symfony

- **Collecte** : `FeedReader` découvre le flux RSS/Atom de chaque site (`<link rel="alternate">`, `/feed`,
  `/rss`…), le lit, et complète les résumés trop courts avec la page de l’article. Extraction du corps
  d’article (paragraphes) au lieu de la seule description Open Graph ; dates JSON-LD et `<time>`.
- **Catalogue** (`config/crawler/sources.json`) : type `auto`, champs `kind` (media, factcheck, officiel,
  onu, sante_autorite…) et `coverage` (codes province).
- **Articles** : colonnes `lang`, `provinces`, `themes`, `sensitivity`, `published_ts`, `enriched`.
- **Veille** : `GET /api/v1/meta` (public), `GET /api/v1/veille/feed`, `/veille/provinces`, `/veille/digest`
  (jeton client ou admin).
- **Alertes** : règles (province × thème × mots-clés, sujets sensibles seulement en option) envoyées sur
  WhatsApp ou webhook ; une alerte par article et par règle, 6 par heure au plus.
  Admin : `GET/POST /api/v1/admin/watch-rules`, `DELETE /api/v1/admin/watch-rules/{id}`, `GET /api/v1/admin/alerts`.
- **WhatsApp** (`POST /api/v1/webhooks/whapi?secret=…`) : questions écrites ou vocales, commandes en
  français, kiswahili et lingala (`SUIVRE Goma sécurité`, `FUATILIA Bukavu afya`, `LANDA Kinshasa maponami`,
  `RÉSUMÉ Kinshasa`, `MES ALERTES`, `STOP`/`ACHA`/`TIKA`). Déduplication des messages, limite par
  conversation, groupes ignorés par défaut, contenu des messages non journalisé.
- **Commandes** : `app:sources:check`, `app:articles:enrich`, `app:veille:digest`.

### Frontend (charte inspirée de leganews.pro : fond blanc, un seul bleu d’action, cartes sans image)

- **Pas de chatbot sur le web.** Les questions passent uniquement par WhatsApp ; `/ask` redirige vers `/articles`.
- `/` : page de présentation (aperçu alimenté par les derniers articles, publics, fonctionnalités,
  chiffres réels, veille, WhatsApp, formules, méthode et limites).
- `/articles` : consultation publique sans compte, filtres repliables avec compteurs (période, provinces,
  thèmes, langues, sources), recherche avec surlignage, filtres dans l’URL (liens partageables).
- `/veille` (jeton client) : fil, carte des provinces + tableau, note de veille, dans une mise en page
  d’application avec barre latérale.
- `/admin` : vue d’ensemble, **crawler et sources** (collecte globale, test et collecte par source, sources
  muettes depuis 7 jours), corpus, alertes.

- **Fiche article** `/articles/{id}` (comme la fiche texte de Leganews) : aperçu limité à 1 200 caractères
  avec lien « Lire sur … » (le texte intégral reste chez l’éditeur), barre d’actions Enregistrer / Alerte
  (commande WhatsApp prête à copier) / Citer / Partager, sommaire latéral, **Recoupement** (nombre de médias
  distincts rapportant le même fait : source unique, partiel, large), **Fil de l’histoire** (chronologie
  des articles sur le même sujet, ±10 jours, similarité des titres) et **Même thème**.
- **Enregistrés et Historique** dans l’espace veille (stockés dans le navigateur, rangés par dossier).
- **Tri** par date ou pertinence, **répertoire des provinces** `/provinces`, **thème sombre** (système/clair/sombre).

API ajoutée pour cela : `GET /api/v1/articles/{id}`, paramètre `sort=pertinence`, `GET /api/v1/articles`, `GET /api/v1/articles/facets`, `GET /api/v1/stats` (publics),
`GET /api/v1/admin/sources`, `POST /api/v1/admin/sources/{id}/test` (admin).

## 3. Mise en route

```bash
# API
cd api && composer install
cp .env.example .env.local   # remplir les valeurs
php bin/console doctrine:migrations:migrate -n
php bin/console app:sources:check            # garder les sources « OK », désactiver les « ÉCHEC »
php bin/console app:crawler:run --limit=200
php bin/console app:articles:enrich --reindex --limit=500   # reprise des articles existants

# ML (dans le venv)
pip install -r requirements.txt
pip install faster-whisper                    # optionnel, pour les vocaux
```

Tâches planifiées conseillées (cron du serveur) :

```cron
*/30 * * * *  php /srv/rdc/api/bin/console app:crawler:run --limit=150
0 7 * * 1     php /srv/rdc/api/bin/console app:veille:digest --days=7 --summary --webhook=https://…
```

WhatsApp : servir l’API avec **PHP-FPM** (le traitement se fait après la réponse au webhook ; avec
`php -S`, Whapi attend la fin du traitement et peut renvoyer le message, que la déduplication ignore).

## 4. Ce qu’il faut savoir (limites honnêtes)

- Les détections de langue, de lieu et de thème sont **des règles explicables, pas un modèle entraîné**.
  Elles se trompent sur des textes très courts, sur les homonymes non listés et sur les variantes
  orthographiques. Toute erreur relevée se corrige en ajoutant une chaîne dans `geo.py`, `lang.py` ou `themes.py`.
- Le modèle de génération n’est pas validé en lingala, tshiluba et kikongo : la réponse est alors en français
  simple (configurable avec `RDC_ANSWER_LANGS`). Le kiswahili est activé par défaut ; à confirmer par une
  évaluation.
- Whisper reconnaît bien le français et le kiswahili, moins bien le lingala, pas fiablement le tshiluba et le
  kikongo : l’assistant affiche toujours « J’ai compris : … » avant de répondre.
- La carte montre la **couverture médiatique**, pas l’intensité réelle des événements : une province peu
  couverte par la presse en ligne paraîtra calme.
- Les URL du catalogue n’ont pas pu être testées depuis l’environnement de développement : lancer
  `app:sources:check` sur le serveur avant la mise en production.
- Protection des données (Code du numérique, ordonnance-loi 23/010) : les numéros WhatsApp ne sont conservés
  que pour les abonnés aux alertes et masqués dans l’administration ; `STOP` désactive les alertes. Prévoir
  une politique de conservation écrite et une suppression effective sur demande.

## 5. Évaluation à mener (pour la soutenance et pour les clients)

1. **Gazetteer** : 300 articles tirés au hasard, provinces annotées par deux personnes ; précision et rappel
   par province ; liste des lieux manquants.
2. **Langues** : 50 phrases par langue écrites par des locuteurs (Kinshasa, Lubumbashi, Goma, Kananga, Matadi) ;
   matrice de confusion.
3. **Recherche** : 100 questions annotées (dont 30 en kiswahili/lingala) ; Precision@5 avec et sans expansion
   de requête et boost de province.
4. **Sujets sensibles** : 40 questions santé/sécurité ; vérifier la présence de l’avertissement, l’absence de
   conseil médical et l’attribution des faits.
5. **WhatsApp vocal** : 30 vocaux réels par langue ; taux de transcription exploitable.

## 6. Feuille de route

1. Activer `app:sources:check` en tâche hebdomadaire et alerter l’administrateur quand une source tombe.
2. Export CSV/PDF de la note de veille ; envoi par e-mail (symfony/mailer).
3. Comptes clients avec règles propres (aujourd’hui : jeton par organisation, règles gérées par l’admin).
4. Détection de la même information reprise par plusieurs médias (regroupement d’articles) pour mesurer la
   viralité d’une rumeur.
5. Passage de ChromaDB à pgvector (déjà prévu dans `ml/docs/ARCHITECTURE_CIBLE_2026.md`), avec filtres
   province/thème en SQL.
6. Corpus annoté par des locuteurs pour remplacer les marqueurs lexicaux par un petit classifieur.

## Intelligence (au-delà d’un agrégateur)

| Fonction | Où | API |
|---|---|---|
| **Signaux de la semaine** : hausses anormales de couverture par province × thème (score de Poisson, 7 j contre la moyenne des 4 périodes précédentes ; signal ≥ 2, fort ≥ 4, « nouveau » si le sujet était absent) | `/signaux`, accueil, note de veille | `GET /api/v1/signals?limit=` |
| **Angles morts** : provinces sans article ou avec une seule source sur 30 jours | `/signaux#angles-morts` | `GET /api/v1/blind-spots?days=` |
| **Acteurs** : ~37 organisations (groupes armés, FARDC/PNC/MONUSCO, institutions, OMS/INSP/MSF, Gécamines/SNEL, pays et organisations régionales), tendance contre la période précédente. Pas de suivi de personnes. | `/acteurs` | `GET /api/v1/actors?days=&province=` |
| **Rumeurs** : questions WhatsApp regroupées par sujet (Jaccard ≥ 0,34), numéros et e-mails masqués, avec l’état du corpus (aucun article / peu documenté / documenté) | `/admin/rumeurs` | `GET /api/v1/admin/rumours?days=&min=` (admin) |
| **Flux RSS** par province, thème, langue (pour radios et sites partenaires) | bouton « Flux RSS » sur `/articles` et `/signaux` | `GET /api/v1/rss?province=&theme=&lang=` |

Variable optionnelle : `FRONTEND_BASE_URL` (défaut `http://localhost:3000`) pour les liens du flux RSS. Aucune migration nécessaire : tout est calculé à la lecture.

## Confiance, crédibilité et ton

| Fonction | Où | API |
|---|---|---|
| **Crédibilité des médias** : fiabilité (très fiable → non fiable), orientation, transparence, justification. Non évaluée par défaut. | `/medias` (public), `/admin/medias` (édition) | `GET /api/v1/sources`, `PUT /api/v1/admin/sources/{id}/credibility` |
| **Indice de confiance** d’un article : médias distincts qui rapportent le fait × leur fiabilité (confirmé, recoupé, source unique, à vérifier) | fiche article | champ `confidence` de `GET /api/v1/articles/{id}` |
| **Ton** (négatif, neutre, positif) par lexique français, kiswahili, lingala, sensible à la négation | filtre « Ton » sur `/articles`, fiche article, tableau de bord admin | `?tone=` sur `/api/v1/articles`, facette `tones` |
| **Tableau de bord admin** : publications par jour, sources actives, provinces couvertes, part enrichie | `/admin` | `GET /api/v1/admin/activity?days=` |

### Grille d’évaluation des médias

- **Fiabilité** : corrections publiées, sources nommées, séparation faits / opinion, fausses informations relevées par des vérificateurs.
- **Orientation** : proximité avec un parti, un gouvernement provincial, un groupe armé ou un intérêt économique ; équilibre des points de vue.
- **Transparence** : propriétaire et direction connus, articles signés, contact publié, contenus sponsorisés signalés.

Chaque note est publique et justifiée ; un média peut la contester. La note pondère l’indice de confiance, elle n’exclut jamais une source.

### Limites du ton

Le ton est calculé par lexique : il est explicable mais grossier. Un article sur une épidémie aura un ton négatif
même s’il est rassurant. Il ne mesure ni la vérité ni la gravité des faits. Les lexiques (`ml/app/services/rdc/tone.py`)
sont des graines à faire relire par des locuteurs.

Après la migration du ton, lancer `make enrich` pour calculer le ton des articles existants.
