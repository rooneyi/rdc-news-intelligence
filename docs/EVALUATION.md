# Protocole d’évaluation

Objectif : mesurer, sur des articles réels annotés à la main, la qualité de ce que le système produit
automatiquement. Les chiffres obtenus vont dans le chapitre « Résultats » du mémoire.

## 1. Constituer l’échantillon

```bash
make eval-export            # ou : php bin/console app:eval:export --size=300 --pairs=200
```

- `api/var/eval/articles.csv` : 300 articles tirés au hasard, **stratifiés par source** (même quota par média), tirage
  reproductible (`--seed`).
- `api/var/eval/paires.csv` : 200 paires d’articles de médias différents publiés à moins de 7 jours d’écart ; la moitié
  sont les paires les plus ressemblantes, l’autre moitié au hasard (sinon presque toutes seraient « différent »).

Les prédictions du système ne sont **pas** exportées : l’annotateur ne doit pas être influencé.

## 2. Annoter

Dans un tableur, remplir pour chaque article :

| Colonne | Valeurs | Exemple |
|---|---|---|
| `gold_lang` | `fr`, `en`, `sw`, `ln`, `lua`, `kg` | `sw` |
| `gold_provinces` | codes séparés par `;`, `-` si aucune | `NK;IT` |
| `gold_themes` | codes de thèmes séparés par `;`, `-` si aucun | `securite;humanitaire` |
| `gold_tone` | `negative`, `neutral`, `positive` | `negative` |

Et pour chaque paire, `gold_same_fact` : `1` si les deux articles rapportent le même événement, `0` sinon.

Codes des provinces et des thèmes : `GET /api/v1/meta`. Règles d’annotation à fixer avant de commencer
(par exemple : une province est retenue si l’événement s’y déroule, pas si elle est seulement citée), et à décrire
dans le mémoire. Idéalement, deux annotateurs sur 50 articles communs pour mesurer leur accord (kappa de Cohen).

## 3. Mesurer

```bash
make eval-run               # ou : php bin/console app:eval:run
```

Le rapport `api/var/eval/rapport.md` contient :

- provinces et thèmes : précision, rappel et F1 en micro-moyenne, et taux de correspondance exacte ;
- langue et ton : exactitude, F1 macro et détail par classe ;
- « même fait » : comparaison **mots du titre** / **sens (embeddings)** / **combinaison utilisée par le système**,
  et balayage du seuil de similarité (0,65 à 0,90) pour justifier la valeur retenue (`StoryMatcher::SEMANTIC_THRESHOLD`).

Relancer `app:eval:run` après chaque amélioration (lexiques, seuils) donne une comparaison avant / après chiffrée.
