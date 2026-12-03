"""Synthèses rédigées par le modèle de langage à partir d'articles déjà sélectionnés.

- « story » : plusieurs médias rapportent le même fait → ce qu'ils disent en commun, ce qui diffère.
- « digest » : note de veille d'une province ou d'un thème sur quelques jours.
- « reply » : courte reformulation pour la messagerie.

Le modèle ne reçoit que les extraits fournis et a pour consigne de ne rien ajouter, de nommer
les médias et de ne jamais rendre de verdict vrai/faux.
"""

from __future__ import annotations

import os
from dataclasses import dataclass

LANG_NAMES = {"fr": "français", "en": "anglais", "sw": "kiswahili"}

COMMON_RULES = (
    "Règles : utilise uniquement les extraits fournis ; n'invente ni chiffre, ni date, ni citation ; "
    "nomme les médias ; reste neutre ; ne dis jamais qu'une information est vraie ou fausse ; "
    "si les extraits ne suffisent pas, dis-le."
)


@dataclass
class BriefItem:
    title: str
    source: str
    date: str
    text: str


def answer_language(lang: str | None) -> str:
    """Langue de rédaction : français ou anglais ; kiswahili seulement si BRIEF_SWAHILI=1.

    Mistral 7B écrit un kiswahili fautif et invente des détails en le faisant (essai du 3 décembre 2026) :
    on préfère un résumé juste en français, annoncé comme tel en kiswahili par l'API.
    Lingala, tshiluba, kikongo → français.
    """
    if lang == "sw" and os.getenv("BRIEF_SWAHILI", "0") != "1":
        return "fr"
    return lang if lang in LANG_NAMES else "fr"


def _items_block(items: list[BriefItem], chars: int) -> str:
    lines = []
    for i, it in enumerate(items, start=1):
        excerpt = " ".join(it.text.split())[:chars]
        lines.append(f"[{i}] {it.source} — {it.date} — « {it.title} » : {excerpt}")
    return "\n".join(lines)


def story_prompt(items: list[BriefItem], lang: str = "fr") -> str:
    language = LANG_NAMES[answer_language(lang)]
    return f"""[INST] Tu es documentaliste pour une veille de l'actualité en RDC.
Plusieurs médias rapportent le même fait. Rédige en {language}, en 3 à 5 phrases au total :
1. ce que tous les médias rapportent en commun ;
2. ce qui diffère d'un média à l'autre (chiffres, bilans, responsabilités, dates), en nommant les médias ;
3. s'il y a lieu, ce qui reste incertain.
Pas de titre, pas de liste à puces, pas d'introduction. {COMMON_RULES}

Articles :
{_items_block(items, 700)}
[/INST]"""


# Début de réponse imposé au modèle : il suit alors la forme demandée au lieu de lister tous les articles.
DIGEST_PREFILL = "L'ESSENTIEL\n1."


def digest_prompt(items: list[BriefItem], scope: str, days: int, lang: str = "fr") -> str:
    language = LANG_NAMES[answer_language(lang)]
    return f"""[INST] Tu rédiges la note de veille « {scope} » des {days} derniers jours pour des lecteurs congolais
(ONG, rédactions, chercheurs). Rédige en {language}, en texte simple sans markdown, exactement sous cette forme :

L'ESSENTIEL
1. (fait le plus important, une phrase, média entre parenthèses)
2. (deuxième fait)
3. (troisième fait)
À SURVEILLER
- (un point qui évolue : sécurité, santé, prix ou décision)

Choisis les faits qui comptent le plus pour la population ; ignore les annonces mineures. 110 mots au plus.
{COMMON_RULES}

Articles :
{_items_block(items, 300)}
[/INST] {DIGEST_PREFILL}"""


def build_prompt(mode: str, items: list[BriefItem], lang: str = "fr", scope: str = "", days: int = 7) -> tuple[str, int]:
    """Prompt et longueur maximale de réponse (en jetons) pour un mode donné."""
    if mode == "story":
        return story_prompt(items, lang), 260
    if mode == "digest":
        return digest_prompt(items, scope or "RDC", days, lang), 320
    raise ValueError(f"mode inconnu : {mode}")


# --- Vérification « même fait » (claim matching, 2e étape) -----------------------------------

@dataclass
class MatchCandidate:
    id: int
    title: str
    text: str = ""


def match_prompt(claim: str, items: list[MatchCandidate]) -> tuple[str, int]:
    """Demande au modèle quels articles rapportent le même fait précis que le message.

    Inspiré du claim matching (Kazemi et al., 2021) : deux textes « se répondent » seulement si une
    même vérification peut les servir. Les articles sont numérotés 1..n (le modèle renumérote sinon) ;
    la sortie est une ligne « n: OUI|NON » par article. Un exemple court guide le petit modèle.
    """
    lines = [
        "Tu aides à vérifier des messages qui circulent sur WhatsApp en RDC.",
        "Pour chaque article, réponds OUI s'il rapporte le MÊME fait que le message, même s'il le dit",
        "avec d'autres mots ou s'il le contredit. Réponds NON s'il parle d'un autre événement, d'un autre",
        "lieu, d'une autre personne, ou s'il cite seulement le même nom dans une autre histoire.",
        "Un nom de famille seul (« Fayulu ») désigne la personne de ce nom citée dans l'article.",
        "Juge uniquement d'après le texte des articles, jamais d'après ce que tu crois savoir.",
        "",
        "Exemple :",
        "MESSAGE : Kabila est arrêté",
        "[1] Joseph Kabila interpellé à Lubumbashi — L'ancien président a été arrêté hier.",
        "[2] Kabila réagit à l'arrestation de son garde du corps — Il dénonce une injustice.",
        "1: OUI",
        "2: NON",
        "",
        f"MESSAGE : {claim.strip()[:600]}",
    ]
    for n, it in enumerate(items, 1):
        lines.append(f"[{n}] {it.title.strip()[:200]} — {it.text.strip()[:400]}")
    lines.append("")
    return "\n".join(lines), 6 * len(items) + 10


def parse_match(text: str, ids: list[int]) -> dict[int, bool]:
    """Lit « 1: OUI » / « [2] NON » (numéros 1..n) et rend {id d'article: même fait ?}.
    Un numéro absent de la réponse n'est pas tranché."""
    import re

    out: dict[int, bool] = {}
    for m in re.finditer(r"\[?(\d+)\]?\s*[:\-–]?\s*(OUI|NON|YES|NO)\b", text, flags=re.IGNORECASE):
        n = int(m.group(1))
        if 1 <= n <= len(ids) and ids[n - 1] not in out:
            out[ids[n - 1]] = m.group(2).upper() in ("OUI", "YES")
    return out
