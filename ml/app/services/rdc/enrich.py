"""Enrichissement « contexte RDC » d'un article ou d'une question.

Sortie stable (JSON) consommée par Symfony (colonnes ``lang``, ``provinces``, ``themes``,
``sensitivity``, ``tone``), par ChromaDB (métadonnées filtrables) et par le RAG (consignes de prompt,
avertissements, expansion de requête).
"""

from __future__ import annotations

import os
from dataclasses import dataclass

from app.services.rdc.geo import PROVINCE_BY_CODE, detect_places
from app.services.rdc.lang import LANG_NAMES, detect_language
from app.services.rdc.themes import detect_themes
from app.services.rdc.tone import detect_tone

# Langues dans lesquelles le modèle répond directement. Pour les autres, la réponse est
# en français avec une phrase d'explication (le modèle n'est pas validé en lingala,
# tshiluba ou kikongo). Modifiable sans toucher au code.
ANSWER_LANGS = {
    x.strip() for x in os.getenv("RDC_ANSWER_LANGS", "fr,en,sw").split(",") if x.strip()
}


@dataclass
class RdcContext:
    lang: dict
    geo: dict
    themes: dict
    notices: list[dict]
    prompt_rules: list[str]
    answer_lang: str
    search_text: str
    tone: dict | None = None

    def to_dict(self) -> dict:
        return {
            "lang": self.lang["lang"],
            "lang_name": self.lang["lang_name"],
            "lang_confidence": self.lang["confidence"],
            "answer_lang": self.answer_lang,
            "provinces": self.geo["provinces"],
            "province_names": self.geo["province_names"],
            "places": self.geo["places"],
            "regions": self.geo["regions"],
            "themes": self.themes["themes"],
            "theme_labels": self.themes["theme_labels"],
            "sensitivity": self.themes["sensitivity"],
            "notices": self.notices,
            "tone": (self.tone or {}).get("tone", "neutral"),
            "tone_score": (self.tone or {}).get("score", 0.0),
        }


def enrich_text(title: str, content: str = "", *, is_query: bool = False) -> RdcContext:
    text = f"{title}\n{content}".strip()
    lang = detect_language(text).to_dict()
    geo = detect_places(text, min_score=1.5 if is_query else 2.5).to_dict()
    themes_match = detect_themes(text, min_hits=1 if is_query else 2)
    answer_lang = lang["lang"] if lang["lang"] in ANSWER_LANGS else "fr"
    search_text = text
    if lang.get("expansion"):
        search_text = f"{text}\n{lang['expansion']}"
    return RdcContext(
        lang=lang,
        geo=geo,
        themes=themes_match.to_dict(),
        notices=themes_match.notices() if is_query else [],
        prompt_rules=themes_match.prompt_rules(),
        answer_lang=answer_lang,
        search_text=search_text,
        tone=detect_tone(text).to_dict(),
    )


def prompt_block(ctx: RdcContext) -> str:
    """Consignes ajoutées au prompt du RAG selon la langue, les lieux et les thèmes."""
    lines: list[str] = []
    q_lang = ctx.lang["lang"]
    if ctx.answer_lang == "fr" and q_lang not in {"fr", "en"}:
        lines.append(
            f"La question semble rédigée en {LANG_NAMES.get(q_lang, q_lang)}. Réponds en français simple, "
            "avec des phrases courtes, et commence par une phrase indiquant que la réponse est en français."
        )
    elif ctx.answer_lang != "fr":
        lines.append(f"Réponds en {LANG_NAMES.get(ctx.answer_lang, ctx.answer_lang)} simple et clair.")
    if ctx.geo["provinces"]:
        names = ", ".join(PROVINCE_BY_CODE[c].name for c in ctx.geo["provinces"])
        lines.append(
            f"Zone concernée par la question : {names}. Si un article parle d'une autre province, "
            "dis-le explicitement au lieu de le présenter comme concernant cette zone."
        )
    lines.extend(ctx.prompt_rules)
    return "\n".join(lines)


def chroma_metadata(ctx: RdcContext) -> dict:
    """Métadonnées plates (Chroma n'accepte que des scalaires) : un booléen par province/thème."""
    meta: dict = {
        "lang": ctx.lang["lang"],
        "provinces": ",".join(ctx.geo["provinces"]),
        "themes": ",".join(ctx.themes["themes"]),
        "sensitivity": ctx.themes["sensitivity"],
    }
    for code in ctx.geo["provinces"]:
        meta[f"p_{code}"] = True
    for code in ctx.themes["themes"]:
        meta[f"t_{code}"] = True
    return meta
