# Diagnostic et feuille de route — mémoire et application

**Date du cadrage : 10 novembre 2026**  
**Document examiné :** TFC de juin 2026, 75 pages, fourni par l’auteur.  
**État du dépôt examiné :** branche `main`, commit `e6d9997`.

## 1. Compréhension du projet

RDC News Intelligence collecte des articles de presse et des sources publiques, les indexe, puis permet à une personne de soumettre une question ou une rumeur depuis le Web, WhatsApp ou Telegram. Le système recherche des articles proches, puis un modèle de langage rédige une réponse avec des liens. Le projet vise à rendre l’information plus facile à comprendre et à vérifier, tout en évitant de répéter de longues réponses dans les conversations.

Le produit doit être décrit comme un **assistant de recherche et de synthèse documentaire**. Le RAG et les liens vers des articles ne prouvent pas, à eux seuls, qu’une affirmation est vraie ou fausse. Il faut distinguer ce que les sources établissent, ce qu’elles contredisent, ce qu’elles ne permettent pas de conclure et ce que le système n’a pas trouvé.

## 2. État des lieux du mémoire fourni

Le TFC a déjà une structure de quatre chapitres : contexte et littérature, pipeline et méthode, modélisation, implémentation et discussion. La base est exploitable, mais plusieurs points empêchent une soutenance rigoureuse :

- Le titre annonce un système de **recommandation**, alors que le produit observé est surtout un moteur de recherche documentaire conversationnel et de synthèse. La recommandation doit être implémentée et évaluée, ou le titre et les objectifs doivent être ajustés.
- Le texte confond parfois « recherche dans un corpus » et « détection automatique du vrai/faux ». La formulation doit éviter les garanties d’exactitude absolue ou l’affirmation que le RAG élimine les hallucinations.
- Le chapitre II décrit le découpage en chunks; l’implémentation observée vectorise et stocke le contenu des articles comme un document par article. Le mémoire doit décrire le code réel ou le code doit évoluer pour correspondre à la méthode annoncée.
- Le mémoire présente le regroupement sémantique et la mémoire anti-répétition comme un comportement central. Le code a une valeur par défaut désactivée (`CONVERSATIONAL_MEMORY_ENABLED=false`), tandis que l’exemple de configuration de production l’active. L’état effectif du serveur doit être vérifié avant de décrire cette fonction comme active.
- Les chiffres du corpus sont un instantané de mai 2026 (13 163 articles, langues et sources). Ils ne peuvent être repris comme chiffres actuels sans nouvelle extraction datée de la base de production.
- Les essais présentés sont principalement manuels, plusieurs requêtes ne sont pas rejouées, certaines réponses prennent plusieurs minutes et le dépôt ne contient pas le jeu d’évaluation cité. Il n’y a pas encore de jeu de référence annoté permettant de calculer une précision ou un rappel défendables.
- Des parties du document source comportent des signets de table des matières en erreur (« Signet non défini ») et une numérotation de figures incohérente (par exemple des figures numérotées `0-x` dans les chapitres III et IV). Les figures et leur présence réelle doivent être contrôlées dans le fichier Word source avant le nouvel export.
- Le texte ne sépare pas toujours les fonctions en service, les options désactivées, les objectifs de conception et les travaux futurs.
- L’exemple de configuration versionné contenait des valeurs de jetons qui ressemblent à des secrets actifs. Elles ont été remplacées par des espaces réservés dans la copie de travail. Comme le fichier figure dans l’historique Git, les jetons correspondants doivent être renouvelés auprès des fournisseurs; un nettoyage de l’historique n’est à envisager qu’après rotation et selon la politique du dépôt distant.

## 3. Correspondance actuelle entre produit et mémoire

| Sujet | État observé dans le dépôt | Conséquence pour le mémoire |
|---|---|---|
| Interface | Next.js avec pages publiques, API relais et administration | Décrire la soumission Web et l’administration à partir des écrans réellement présents |
| API | FastAPI, routes d’articles, RAG et webhooks | Documenter les routes effectivement exposées et les erreurs/limites réelles |
| Corpus | PostgreSQL pour les articles; catalogue de sources côté crawler | Recalculer les volumes et fournir la date d’extraction |
| Recherche | Embeddings multilingues, ChromaDB, recherche par article | Ne pas annoncer un moteur par passages si le code ne découpe pas les articles |
| Génération | Mistral via Ollama; prompt contraint aux articles récupérés | Présenter les réponses comme des synthèses assistées, avec risque résiduel d’erreur |
| Mémoire et répétitions | Redis pour cache et déduplication; mémoire conversationnelle configurable et désactivée par défaut | Séparer cache, déduplication technique, mémoire locale et détection de viralité |
| OCR | Tesseract via un service dédié | Préciser les langues effectivement installées et mesurer le taux d’extraction exploitable |
| Langues | Corpus majoritairement français; extensions anglais/swahili signalées dans des documents datés | Éviter « multilingue RDC » sans mesure séparée de couverture et qualité par langue |
| Évaluation | Tests unitaires présents; protocole manuel décrit dans les documents | Ajouter un jeu annoté et des mesures de qualité avant de conclure sur la performance |

## 4. Réorganisation proposée du TFC

La structure en quatre chapitres peut être conservée, tout en séparant mieux le contexte, la méthode, la conception et les résultats.

### Éléments liminaires

Page de garde, épigraphe si exigée, dédicace, remerciements, résumé et mots-clés en français, abstract en anglais, listes automatiques des figures/tableaux/acronymes, table des matières.

### Introduction générale

1. Contexte actuel de l’information numérique en RDC, avec sources et dates;
2. Problématique précise : retrouver et comprendre des preuves dans un flux d’articles, avec limites de couverture et de connectivité;
3. Question de recherche et sous-questions;
4. Objectif général et objectifs spécifiques mesurables;
5. Hypothèses vérifiables;
6. Délimitation (zones, médias, langues, périodes, canaux, types de contenus);
7. Méthode de travail, contributions vérifiables et annonce des chapitres.

### Chapitre I — Cadre conceptuel, contexte congolais et travaux connexes

Définir surcharge informationnelle, mésinformation, désinformation, vérification des affirmations, recherche d’information et RAG. Examiner les limites des bots et les enjeux de la presse congolaise. Terminer par une lacune précise qui correspond à une fonction réellement construite.

### Chapitre II — Méthodologie et constitution du corpus

Présenter le terrain et les cas d’usage, le choix des sources et critères d’inclusion, le protocole de collecte, le nettoyage, les doublons, les langues, les dates et la protection des données. Décrire l’évaluation avant de présenter les résultats : échantillonnage, annotation humaine, désaccords entre annotateurs et mesures retenues.

### Chapitre III — Analyse des besoins, conception et architecture

Lister acteurs et exigences; préciser les parcours Web, WhatsApp et Telegram; représenter l’architecture **réellement exécutée**; inclure les modèles de données, séquences, sécurité, dépendances et comportements en cas de panne. Marquer clairement les composants futurs.

### Chapitre IV — Réalisation, évaluation et discussion

Documenter versions et environnement, modules implémentés, choix techniques, captures authentiques et reproductibles. Présenter ensuite corpus mesuré avec date, résultats du jeu annoté, qualité des citations, latence, erreurs, résultats par langue, limites et discussion. Séparer résultats mesurés et appréciations qualitatives.

### Conclusion générale

Répondre à la question de recherche à partir des résultats, préciser les hypothèses soutenues ou non, rappeler les limites de généralisation et proposer des suites classées par priorité.

## 5. Adaptation à la RDC au 10 novembre 2026

Le contexte doit guider des choix vérifiables, pas seulement servir d’introduction :

- **Accès numérique :** DataReportal estime 34,7 millions d’internautes en octobre 2025, soit environ 30,5 % de la population. Cette estimation implique de concevoir un parcours mobile léger, des réponses courtes, une faible consommation de données et un traitement tolérant aux interruptions. Elle ne justifie pas de présenter WhatsApp comme accessible à toute la population.
- **Langues :** le français est la langue officielle; le lingala, le kiswahili, le kikongo et le tshiluba sont les quatre langues nationales. Le projet ne doit pas revendiquer la prise en charge du pays entier sur la seule base de requêtes en français, anglais et swahili. Il faut choisir une première zone pilote et mesurer la performance sur la variante locale du kiswahili avant de l’étendre.
- **Actualité sanitaire :** l’OMS a signalé en octobre 2026 la circulation de rumeurs autour d’Ebola en RDC. Les sujets de santé doivent privilégier les sources sanitaires officielles, dater explicitement les informations, éviter les conseils médicaux générés et orienter vers les services compétents lorsque les preuves manquent.
- **Sécurité et pluralisme de l’information :** RSF décrit des contraintes sérieuses pour les médias, en particulier dans l’est du pays. Le catalogue de sources doit donc éviter une étiquette binaire « fiable/non fiable » : afficher auteur/média, date, zone couverte, type de source, liens et éventuels recoupements; signaler les divergences et laisser la décision finale au lecteur.
- **Protection des données :** le Code du numérique (Ordonnance-loi 23/010) figure dans les textes légaux diffusés par l’Agence pour le Développement du Numérique. Les messages, identifiants de conversation, journaux et mémoires Redis doivent faire l’objet d’une minimisation, d’une durée de conservation documentée, d’un contrôle d’accès et d’une information claire des utilisateurs. La conformité juridique exacte doit être vérifiée sur le texte officiel et avec un conseil compétent avant un déploiement public.
- **Actualité qui change :** les chiffres et les crises ne doivent pas être figés dans le code ou dans les résultats. Chaque extraction de corpus et chaque exemple d’actualité doit comporter une date, et les réponses doivent afficher la date de mise à jour des sources.

## 6. Priorités d’amélioration de l’application

### Priorité 1 — Réponses honnêtes et vérifiables

- Remplacer toute promesse d’« éliminer les hallucinations » par une politique d’incertitude explicite.
- Structurer les sorties autour de : affirmation examinée, conclusion provisoire, preuves pour/contre, sources avec dates, limites de couverture et niveau de confiance calibré.
- Ne jamais convertir automatiquement « aucun article trouvé » en « faux ».
- Réduire ou supprimer le verdict binaire automatique sur les sujets sensibles tant qu’il n’est pas validé contre des annotations humaines.

### Priorité 2 — Qualité du corpus

- Relever langue, date de publication, date de collecte, média, auteur quand disponible, URL canonique et statut de vérification.
- Définir une gouvernance des sources pluraliste et révisable; inclure des sources locales, des médias établis, des organismes publics/ONG spécialisés et des vérificateurs reconnus selon le sujet.
- Détecter articles périmés, doublons et liens cassés; ne pas assimiler le nom d’un média à la vérité d’un article.
- Fournir au lecteur le nombre, la date et la langue des documents consultés.

### Priorité 3 — Utilisabilité dans les conditions locales

- Prioriser le mobile et le faible débit : pages légères, pas d’image obligatoire, requêtes courtes, affichage progressif et reprise claire après coupure.
- Limiter le coût d’une requête et expliquer simplement les délais ou l’indisponibilité du modèle.
- Commencer par un pilote géographique documenté; bâtir et évaluer progressivement des corpus en lingala, kiswahili local, tshiluba et kikongo avec des locuteurs compétents.
- En santé et sécurité, afficher une date de validité et des sources d’autorité, et demander une vérification humaine en cas de preuves contradictoires.

### Priorité 4 — Confidentialité, modération et mesure

- Définir consentement, conservation, suppression et séparation des conversations; la mémoire inter-conversations reste désactivée sans besoin démontré et information de l’utilisateur.
- Protéger l’administration et les secrets; limiter les données personnelles présentes dans les logs.
- Construire un jeu d’évaluation versionné avec des exemples anonymisés et des verdicts annotés par au moins deux personnes.
- Mesurer précision des documents récupérés (Precision@k), qualité des citations, affirmations non étayées, refus appropriés, latence p50/p95, disponibilité, coût/volume de données et résultats par langue.
- Mesurer la réduction de répétition par des journaux agrégés et une étude utilisateur; ne pas la revendiquer comme effet démontré sans mesure.

## 7. Améliorations déjà engagées dans le dépôt

- Le parcours public a été remanié pour smartphone et les messages affichent les liens des articles transmis par le RAG.
- Les dates de publication présentes dans les métadonnées du crawler sont désormais prévues jusqu’à PostgreSQL, ChromaDB et les références affichées. Les anciens articles ne sont pas enrichis automatiquement; une collecte de reprise doit être évaluée.
- Le flux Web passe par Symfony avant d’atteindre FastAPI. Le crawler et l’administration restent dans le service Python pendant la migration.
- Les consignes du modèle et le message sans résultat ne produisent plus un verdict vrai/faux comme conclusion. Une nouvelle version de cache évite de resservir les anciennes synthèses.
- Les conversations sont conservées dans le stockage local du navigateur; l’utilisateur peut maintenant effacer l’historique et voit où ses données sont conservées.
- Les présentations et médias sont rangés dans `thesis/resources/` pour alléger la racine sans supprimer les livrables.

Ces changements forment un premier incrément. L’authentification et la limitation de débit de la nouvelle API ne sont pas encore configurées, et aucune évaluation comparative du retrieval ou du modèle n’est disponible.

## 8. Ordre de travail proposé

1. **Geler une photographie de référence** : relever l’état exact du dépôt, les variables réellement actives, l’état de production autorisé, le volume daté du corpus et les versions des modèles.
2. **Corriger le contrat scientifique** : finaliser titre, question, objectifs, périmètre et hypothèses en accord avec les fonctions existantes.
3. **Sécuriser le comportement produit** : incertitude, citations, actualité des sources, langues, confidentialité et sujets sensibles.
4. **Construire une évaluation reproductible** : jeu annoté, mesures de retrieval et de génération, résultats FR puis pilote SW local.
5. **Faire évoluer les modules** selon les échecs mesurés, puis mettre à jour UML, schéma et captures.
6. **Réécrire le mémoire à partir de l’implémentation et des résultats finaux**, régénérer table des matières et figures, puis relire le PDF rendu.

## 9. Sources de contexte à intégrer dans la bibliographie

- DataReportal, *Digital 2026: The Democratic Republic of the Congo* (données d’octobre 2025) : https://datareportal.com/reports/digital-2026-democratic-republic-of-the-congo
- Reporters sans frontières, *République démocratique du Congo*, classement et contexte médiatique 2026 : https://rsf.org/fr/pays-r%C3%A9publique-d%C3%A9mocratique-du-congo
- Organisation mondiale de la Santé, *Ebola response: Disinformation kills, care saves lives*, 26 octobre 2026 : https://www.afro.who.int/countries/democratic-republic-of-congo/news/ebola-response-disinformation-kills-care-saves-lives
- Agence pour le Développement du Numérique, textes légaux, dont l’Ordonnance-loi 23/010 du 13 mars 2023 portant Code du numérique : https://adn.cd/fr/ressources/textes-legaux-et-reglementaires
- Constitution de la RDC, site de la Présidence : https://presidentrdc.cd/constitution.html

---

**Décision éditoriale à prendre avec l’encadrement :** conserver les quatre chapitres, mais déplacer la méthodologie et les résultats pour les rendre reproductibles; confirmer aussi les règles de présentation UDBL avant la mise en page finale. Cette feuille de route sert de base de travail et ne remplace pas les résultats à obtenir sur la version courante du système.
