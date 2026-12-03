"""Synthèses rédigées par le modèle de langage à partir d'articles déjà sélectionnés.

- « story » : plusieurs médias rapportent le même fait → ce qu'ils disent en commun, ce qui diffère.
- « digest » : note de veille d'une province ou d'un thème sur quelques jours.
- « reply » : courte reformulation pour la messagerie.

Le modèle ne reçoit que les extraits fournis et a pour consigne de ne rien ajouter, de nommer
les médias et de ne jamais rendre de verdict vrai/faux.
"""

from __future__ import annotations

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
    """Langue de rédaction : français, anglais ou kiswahili (lingala, tshiluba, kikongo → français)."""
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


def digest_prompt(items: list[BriefItem], scope: str, days: int, lang: str = "fr") -> str:
    language = LANG_NAMES[answer_language(lang)]
    return f"""[INST] Tu rédiges la note de veille « {scope} » des {days} derniers jours pour des lecteurs congolais
(ONG, rédactions, chercheurs). Rédige en {language}, en texte simple sans markdown :
- L'ESSENTIEL : 3 faits marquants maximum, une phrase chacun, avec le média entre parenthèses ;
- À SURVEILLER : 1 ou 2 points qui évoluent (sécurité, santé, prix, décisions) ;
Au total 120 mots maximum. {COMMON_RULES}

Articles :
{_items_block(items, 350)}
[/INST]"""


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
    même vérification peut les servir. Sortie courte et contrôlable : une ligne « id: OUI|NON » par article.
    """
    lines = [
        "Tu aides à vérifier des messages qui circulent sur WhatsApp en RDC.",
        "Pour chaque article, réponds OUI seulement s'il parle du MÊME fait précis que le message :",
        "même événement, même lieu, même personne dans le même rôle, mêmes chiffres s'il y en a.",
        "Un article sur un sujet voisin, un autre lieu, une autre personne ou un autre événement : NON.",
        "Un article qui contredit le message mais parle du même fait : OUI.",
        "",
        f"MESSAGE : {claim.strip()[:600]}",
        "",
    ]
    for it in items:
        lines.append(f"[{it.id}] {it.title.strip()[:200]} — {it.text.strip()[:400]}")
    lines += ["", "Réponds uniquement par une ligne par article, au format « id: OUI » ou « id: NON »."]
    return "\n".join(lines), 12 * len(items) + 20


def parse_match(text: str, ids: list[int]) -> dict[int, bool]:
    """Lit « 12: OUI » / « [12] NON » ; un id absent de la réponse n'est pas tranché."""
    import re

    out: dict[int, bool] = {}
    for m in re.finditer(r"\[?(\d+)\]?\s*[:\-–]?\s*(OUI|NON|YES|NO)\b", text, flags=re.IGNORECASE):
        i = int(m.group(1))
        if i in ids:
            out[i] = m.group(2).upper() in ("OUI", "YES")
    return out
