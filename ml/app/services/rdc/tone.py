"""Ton d'un article (négatif, neutre, positif) par lexique, en français, kiswahili et lingala.

Pourquoi un lexique et pas un modèle ? Les modèles de sentiment disponibles sont entraînés
sur des avis de consommateurs en anglais ou en français de France ; ils lisent mal la presse
congolaise et ignorent le kiswahili et le lingala. Un lexique est explicable (on voit les mots
qui ont décidé), rapide et améliorable par des locuteurs. Il mesure le **ton** du texte, pas
la vérité ni la gravité des faits : un article sur une épidémie aura un ton négatif.

Règles :
- chaque mot du lexique trouvé compte 1 (préfixe accepté pour les termes de 5 lettres ou plus :
  « affrontement » couvre « affrontements ») ;
- un terme précédé d'une négation dans les 3 mots ne compte pas (« aucune victime ») ;
- moins de 2 occurrences au total : ton neutre ;
- score = (positifs − négatifs) / total, dans [−1, 1] ; négatif si ≤ −0,25, positif si ≥ 0,25.
"""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, field

NEGATIVE = (
    # français
    "attaque", "affrontement", "combat", "tue", "tues", "tuee", "tuees", "meurtre", "massacre", "mort", "morts",
    "deces", "victime", "blesse", "violence", "viol", "enlevement", "kidnapp", "pillage", "incendie", "explosion",
    "conflit", "guerre", "crise", "epidemie", "flambee", "contamination", "deplace", "refugie", "corruption",
    "detournement", "fraude", "arrestation", "greve", "penurie", "inondation", "eboulement", "catastrophe",
    "echec", "menace", "insecurite", "panique", "deuil", "famine", "malnutrition", "condamn", "denonc",
    "accus", "bombard", "embuscade", "rebelle", "assassin", "exaction", "noyade", "naufrage", "effondr",
    # kiswahili
    "vita", "mapigano", "shambulio", "mashambulizi", "waliuawa", "kuuawa", "vifo", "kifo", "mlipuko",
    "wakimbizi", "ubakaji", "utekaji", "hofu", "njaa", "mafuriko", "rushwa", "uporaji", "ghasia",
    # lingala
    "bitumba", "etumba", "liwa", "kobunda", "mobulu", "nzala", "kobotola", "mpasi",
)

POSITIVE = (
    # français
    "paix", "accord", "cessez-le-feu", "liberation", "libere", "reconciliation", "inaugur", "rehabilit",
    "construction", "investissement", "croissance", "reussite", "succes", "victoire", "progres",
    "amelioration", "guerison", "gueri", "vaccination", "soutien", "sauvetage", "accalmie", "lancement",
    "signature", "reouverture", "rouvert", "felicit", "celebr", "recompense", "solidarite", "apaisement",
    "relance", "electrification", "subvention", "bourse", "diplome",
    # kiswahili
    "amani", "makubaliano", "maendeleo", "msaada", "ushindi", "furaha", "uzinduzi", "chanjo", "kupona",
    "mafanikio", "ujenzi",
    # lingala
    "kimya", "boboto", "esengo", "lisalisi", "bolamu", "elonga",
)

NEGATIONS = {"ne", "pas", "sans", "aucun", "aucune", "jamais", "ni", "plus", "hakuna", "si", "bila", "te", "ata"}

_WORD = re.compile(r"[a-z0-9]+(?:-[a-z0-9]+)*")


def _fold(text: str) -> str:
    text = unicodedata.normalize("NFKD", text.lower())
    return "".join(c for c in text if not unicodedata.combining(c))


def _matches(token: str, term: str) -> bool:
    if len(term) >= 5:
        return token.startswith(term)
    return token == term


@dataclass
class Tone:
    tone: str
    score: float
    positive: list[str] = field(default_factory=list)
    negative: list[str] = field(default_factory=list)

    def to_dict(self) -> dict:
        return {
            "tone": self.tone,
            "score": self.score,
            "positive": self.positive,
            "negative": self.negative,
        }


def detect_tone(text: str) -> Tone:
    tokens = _WORD.findall(_fold(text))
    pos: list[str] = []
    neg: list[str] = []
    for i, token in enumerate(tokens):
        negated = any(t in NEGATIONS for t in tokens[max(0, i - 3):i])
        if negated:
            continue
        if any(_matches(token, term) for term in NEGATIVE):
            neg.append(token)
        elif any(_matches(token, term) for term in POSITIVE):
            pos.append(token)
    total = len(pos) + len(neg)
    if total < 2:
        return Tone("neutral", 0.0, pos, neg)
    score = round((len(pos) - len(neg)) / total, 2)
    tone = "negative" if score <= -0.25 else "positive" if score >= 0.25 else "neutral"
    return Tone(tone, score, pos, neg)
