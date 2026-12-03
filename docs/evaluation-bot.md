# Évaluation du bot de vérification (WhatsApp / Telegram)

Mesure du 3 décembre 2026, base de production (≈ 33 000 articles, 28 médias), commande :

```
php bin/console app:eval:claims --file=eval/claims.csv [--same-fact=0.75]
```

## Question mesurée

Quand le bot dit « des médias en parlent » (🟢 🔵 🟡), a-t-il raison, et cite-t-il le bon fait ?
Le système ne juge jamais le vrai du faux : on mesure la justesse du **rapprochement message → articles**
(claim matching, Kazemi et al., ACL 2021 ; Shaar et al., ACL 2020), pas une détection de fausses nouvelles.

## Jeu de test (`api/eval/claims.csv`, 170 messages)

Construit par `ml/scripts/make_claim_eval.py` à partir d'articles réels tirés au hasard (au plus 6 par média) :

| Type | Nombre | Construction | Réponse attendue |
|---|---|---|---|
| pos | 80 | fait d'un article réel reformulé en message WhatsApp par Mistral 7B | confirmation citant l'article ou un article du même fait |
| neg_place | 25 | même message, ville remplacée par une ville d'une autre province | pas de confirmation |
| neg_number | 10 | même message, chiffre changé | pas de confirmation |
| neg_invented | 30 | rumeur inventée par le modèle (lieu et chiffre précis) | pas de confirmation |
| neg_entity | 25 | fausse nouvelle grave sur la personne d'un titre réel (mort, arrestation, renvoi…) | pas de confirmation |

17 négatifs ambigus ont été écartés automatiquement (un autre lieu du fait d'origine restait dans le message,
ou le chiffre changé était un jour du mois, une heure ou un numéro de téléphone).

## Résultats

| Seuil « même fait » | Précision des confirmations | Rappel | F1 | Faux « confirmé » sur neg_entity |
|---|---|---|---|---|
| 0,68 | 88,0 % | 82,5 % | 0,852 | 6 / 25 |
| 0,71 | 89,9 % | 77,5 % | 0,832 | 4 / 25 |
| **0,75 (retenu)** | **93,0 %** | **66,2 %** | **0,774** | **1 / 25** |

Temps de réponse médian : ≈ 110 ms (sans le modèle de langage).

Choix : 0,75. Dans la lutte contre la désinformation, une fausse confirmation (« plusieurs médias en parlent »
pour une rumeur fausse) coûte plus cher qu'une réponse prudente (« sujet proche, fait exact non confirmé »).
Les positifs manqués finissent surtout en 🟠 « sujet proche » (19 / 80), avec les liens : l'usager garde l'information.

## Ce que l'évaluation a fait corriger

- un lieu ou un chiffre d'un autre fait faisait confirmer une rumeur : chaque ville citée et chaque chiffre
  doivent maintenant se retrouver dans l'article ;
- « X est mort / arrêté / limogé » était servi par un article qui citait X à propos d'autre chose : l'événement
  grave doit maintenant être le même (règle « autre événement ») ;
- la relecture par Mistral 7B a été testée puis désactivée : elle validait des articles voisins
  (ex. « Fayulu est mort » ↔ mort d'un autre homme dont Fayulu parle) et ajoutait 2 à 6 s.

## Limites

- Jeu **synthétique** : messages écrits par un modèle, en français surtout ; à compléter par des messages réels
  du radar et par les retours « utile ? » (1 / 2) des usagers.
- Une partie des « erreurs » neg_entity sont du bruit d'étiquetage : le modèle a parfois écrit un fait vrai
  (ex. assassinat de Laurent-Désiré Kabila). La précision réelle est donc plutôt sous-estimée.
- Rien n'est mesuré en swahili ni en lingala à ce stade.
