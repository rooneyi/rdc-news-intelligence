"""Détection légère des langues parlées en RDC + glossaire d'expansion des requêtes.

Langues : français (fr), anglais (en), kiswahili (sw, y compris le kingwana de l'Est et
du Katanga), lingala (ln), tshiluba (lua) et kikongo / kituba (kg).

Pourquoi pas un modèle de type fastText ? Les modèles génériques confondent souvent
lingala, kituba et tshiluba, et classent le kiswahili congolais comme « autre ». Une
approche par marqueurs lexicaux est explicable, rapide (aucune dépendance) et
améliorable par des locuteurs. Les listes ci-dessous sont une **graine** : elles doivent
être relues et complétées par des locuteurs natifs, et la précision doit être mesurée
sur le jeu d'évaluation (voir ``docs/VEILLE_RDC.md``).
"""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, field

LANG_NAMES = {
    "fr": "français",
    "en": "anglais",
    "sw": "kiswahili",
    "ln": "lingala",
    "lua": "tshiluba",
    "kg": "kikongo",
}

# Mots-outils et marqueurs fréquents. Poids 1 par défaut ; un marqueur très distinctif
# peut être doublé via MARKERS_STRONG. Les mots partagés entre langues (« na », « ya »,
# « nini », « wapi ») sont exclus ou affaiblis.
MARKERS: dict[str, set[str]] = {
    "fr": {
        "le", "la", "les", "des", "est", "une", "dans", "pour", "que", "qui", "pas", "sur", "avec",
        "ce", "il", "elle", "sont", "au", "aux", "du", "et", "en", "un", "mais", "ou", "vrai",
        "faux", "c'est", "est-ce", "quoi", "comment", "pourquoi", "combien", "selon", "aussi",
    },
    "en": {
        "the", "and", "is", "of", "to", "in", "that", "for", "on", "with", "are", "was", "what",
        "who", "how", "why", "true", "fake", "news", "about", "this", "it", "did", "does",
    },
    "sw": {
        "ni", "kwa", "katika", "hii", "huu", "kuwa", "watu", "habari", "leo", "sana", "pia",
        "lakini", "ndiyo", "gani", "kweli", "kama", "hiyo", "yao", "wake", "siku", "iko", "uko",
        "njo", "ile", "hapa", "kitu", "fasi", "sasa", "bado", "tena", "vile", "kwenye", "hapana",
        "ndio", "wanasema", "anasema", "inasemekana", "ukweli", "uongo", "serikali", "vita",
        "uchaguzi", "ugonjwa", "nani", "wapi", "mji", "jeshi",
    },
    "ln": {
        "ezali", "azali", "bazali", "ozali", "tozali", "nazali", "te", "mpe", "oyo", "kasi",
        "bato", "mokili", "ndenge", "likambo", "makambo", "bongo", "solo", "lokuta", "nsango",
        "boni", "mpo", "pona", "lisusu", "eloko", "awa", "tango", "mokolo", "ndako", "leta",
        "ebele", "mingi", "malamu", "mabe", "boye", "lokola", "bango", "biso", "bino", "ngai",
        "yo", "ye", "esalemi", "koloba", "kosala", "bitumba", "maponami", "bokono", "mboka",
        "elongo", "sikoyo", "sik'oyo", "bayebi", "nayebi", "toyebi", "elobi", "balobi",
    },
    "lua": {
        "bua", "kudi", "badi", "udi", "tshia", "tshidi", "muntu", "malu", "bualu", "bionso",
        "kabidi", "mudimu", "dituku", "lelu", "kadi", "anyi", "mmunyi", "bimpe", "wetu", "kuamba",
        "baamba", "wamba", "nanku", "nunku", "tshintu", "kakuyi", "mukalenge",
        "bakalenge", "luseke", "mpindieu", "tshilejelu", "dilongolola",
    },
    "kg": {
        "kele", "ve", "yina", "mpi", "beto", "beno", "bau", "yandi", "nki", "nde", "mambu",
        "mbote", "kima", "ntangu", "zandu", "kuvanda", "kusala", "kieleka", "luvunu", "nsangu",
        "inki", "sambu", "ata", "mosi", "zole", "ntoto", "bakala", "nkento", "ke", "vandaka",
        "kuna", "mingi", "mbala",
    },
}

MARKERS_STRONG: dict[str, set[str]] = {
    "ln": {"ezali", "azali", "bazali", "lokuta", "nsango", "likambo", "makambo", "bitumba", "maponami",
           "esalemi", "sikoyo", "sik'oyo"},
    "sw": {"habari", "katika", "kweli", "uongo", "uchaguzi", "wanasema", "inasemekana", "ukweli"},
    "lua": {"bualu", "kudi", "tshidi", "mudimu", "dituku", "mmunyi", "bionso"},
    "kg": {"kele", "yina", "kieleka", "luvunu", "nsangu", "yandi"},
}

# Préfixes / suffixes morphologiques distinctifs (regex sur un mot).
MORPHO: dict[str, list[re.Pattern[str]]] = {
    "ln": [re.compile(r"^(ba|ma|li|mo|e)[a-z]{3,}(i|a)$")],  # faible : seulement en appoint
    "lua": [re.compile(r"^tsh[aeiou]")],
    "sw": [re.compile(r"^(wa|ali|ana|ata|hali|haku)[a-z]{3,}a$")],
}

# Glossaire d'expansion : mot local → équivalents français pour interroger un corpus
# majoritairement francophone. À valider par des locuteurs.
GLOSSARY: dict[str, str] = {
    # lingala
    "lokuta": "fausse information rumeur", "nsango": "nouvelles actualité", "solo": "vrai vérité",
    "bitumba": "guerre combats", "maponami": "élections vote", "bokono": "maladie épidémie",
    "leta": "État gouvernement", "mokonzi": "chef président", "basoda": "militaires soldats",
    "mbongo": "argent prix", "ntalo": "prix coût", "kokufa": "décès morts",
    "bakufi": "morts décès", "mopepe": "vent tempête", "mvula": "pluie inondation",
    "kimia": "paix", "mobulu": "désordre violences troubles", "bayibi": "voleurs bandits",
    # kiswahili (y compris kingwana)
    "uongo": "fausse information rumeur", "ukweli": "vérité vrai", "habari": "nouvelles actualité",
    "vita": "guerre combats", "uchaguzi": "élections", "ugonjwa": "maladie", "kipindupindu": "choléra",
    "homa": "fièvre", "serikali": "gouvernement État", "jeshi": "armée FARDC", "wanajeshi": "militaires",
    "waasi": "rebelles", "wakimbizi": "réfugiés déplacés", "amani": "paix", "bei": "prix",
    "mafuriko": "inondations", "chanjo": "vaccin vaccination", "vifo": "décès morts",
    "kuuawa": "tués", "mashambulizi": "attaques", "madini": "minerais mines",
    # tshiluba
    "bualu": "affaire nouvelle", "malu": "affaires nouvelles", "tshilejelu": "élections",
    "disama": "maladie", "mvita": "guerre", "mfumu": "chef autorité",
    # kikongo / kituba
    "luvunu": "fausse information mensonge", "kieleka": "vérité vrai", "nsangu": "nouvelles",
    "maladi": "maladie",
    # sigles et graphies locales courantes
    "mpox": "mpox variole simienne monkeypox", "monkeypox": "mpox variole simienne",
    "ebola": "Ebola fièvre hémorragique", "m23": "M23 AFC rébellion", "adf": "ADF rebelles",
    "codeco": "CODECO Ituri", "wazalendo": "Wazalendo groupes armés",
    "fardc": "FARDC armée", "monusco": "MONUSCO casques bleus", "ceni": "CENI élections",
    "fc": "franc congolais", "cdf": "franc congolais",
}

_WORD = re.compile(r"[\w']+", re.UNICODE)


def _fold(text: str) -> str:
    text = unicodedata.normalize("NFKD", text.replace("’", "'"))
    return "".join(c for c in text if not unicodedata.combining(c)).lower()


@dataclass
class LangGuess:
    lang: str
    confidence: float
    scores: dict[str, float] = field(default_factory=dict)
    expansion: str = ""

    def to_dict(self) -> dict:
        return {
            "lang": self.lang,
            "lang_name": LANG_NAMES.get(self.lang, self.lang),
            "confidence": round(self.confidence, 2),
            "scores": {k: round(v, 2) for k, v in self.scores.items() if v > 0},
            "expansion": self.expansion,
        }


def detect_language(text: str, *, default: str = "fr") -> LangGuess:
    words = [_fold(w) for w in _WORD.findall(text or "")]
    if not words:
        return LangGuess(default, 0.0)

    scores = {lang: 0.0 for lang in MARKERS}
    for w in words:
        for lang, vocab in MARKERS.items():
            if w in vocab:
                scores[lang] += 2.0 if w in MARKERS_STRONG.get(lang, set()) else 1.0
        for lang, patterns in MORPHO.items():
            if any(p.match(w) for p in patterns):
                scores[lang] += 0.25

    # Normaliser par la longueur pour comparer textes courts et longs.
    n = max(len(words), 1)
    norm = {k: v / n for k, v in scores.items()}
    best = max(norm, key=norm.get)
    total = sum(norm.values())
    if norm[best] <= 0.0:
        return LangGuess(default, 0.0, norm)
    confidence = norm[best] / total if total else 0.0
    # Trop peu d'indices : on reste sur la langue par défaut.
    if scores[best] < 1.5 and best != default:
        return LangGuess(default, confidence * 0.5, norm, expand_query(text))
    return LangGuess(best, confidence, norm, expand_query(text) if best not in {"fr", "en"} else "")


def expand_query(text: str) -> str:
    """Ajoute les équivalents français des termes locaux reconnus (sans doublons)."""
    seen: list[str] = []
    for w in _WORD.findall(text or ""):
        gloss = GLOSSARY.get(_fold(w))
        if gloss and gloss not in seen:
            seen.append(gloss)
    return " ".join(seen)
