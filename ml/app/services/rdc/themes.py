"""Thèmes de veille RDC et politique pour les sujets sensibles.

Chaque thème a des mots-clés (FR, EN, SW, LN) et un niveau de sensibilité. Pour les
sujets « high » (santé, sécurité), la réponse générée :
- privilégie les sources d'autorité (ministère, INSP, OMS, OCHA, MONUSCO…) ;
- affiche un avertissement daté ;
- ne donne jamais de conseil médical, d'itinéraire ou de consigne de sécurité.

Les mots-clés sont des graines : ajuster selon les erreurs relevées en veille.
"""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, field


@dataclass(frozen=True)
class Theme:
    code: str
    label: str
    keywords: tuple[str, ...]
    sensitivity: str = "normal"  # normal | high
    authority_sources: tuple[str, ...] = ()
    notice: str = ""
    prompt_rule: str = ""


THEMES: tuple[Theme, ...] = (
    Theme(
        "sante", "Santé et épidémies",
        ("ebola", "mpox", "monkeypox", "variole simienne", "variole du singe", "cholera", "choléra",
         "rougeole", "paludisme", "malaria", "épidémie", "epidemie", "vaccin", "vaccination",
         "covid", "peste", "méningite", "fièvre jaune", "fievre jaune", "anthrax", "charbon",
         "malnutrition", "hôpital", "hopital", "centre de santé", "riposte sanitaire", "INSP", "INRB",
         "zone de santé", "kipindupindu", "ugonjwa", "chanjo", "homa", "bokono", "disama", "maladi",
         "outbreak", "disease"),
        "high",
        ("Ministère de la Santé publique, Hygiène et Prévoyance sociale", "INSP (Institut national de santé publique)",
         "INRB", "OMS RDC / OMS Afrique"),
        "Sujet de santé : ce résumé de presse ne remplace pas un avis médical. Vérifiez la date des "
        "informations et suivez les communiqués du ministère de la Santé, de l'INSP ou de l'OMS. En cas "
        "de symptômes, adressez-vous à la structure de santé la plus proche.",
        "Sujet de santé : ne donne aucun conseil médical, aucun traitement, aucune posologie. Indique la "
        "date des informations. Si les articles se contredisent sur des chiffres (cas, décès), cite les "
        "deux et leur date. Mentionne que les autorités sanitaires font foi.",
    ),
    Theme(
        "securite", "Sécurité et conflits",
        ("M23", "AFC", "ADF", "CODECO", "Wazalendo", "Mai-Mai", "Maï-Maï", "Twirwaneho", "CRP",
         "FDLR", "FARDC", "MONUSCO", "rebelles", "rébellion", "attaque", "massacre", "affrontements",
         "combats", "groupe armé", "groupes armés", "enlèvement", "kidnapping", "bombardement",
         "déplacés", "deplaces", "couvre-feu", "insécurité", "insecurite", "otage", "drone",
         "vita", "mashambulizi", "waasi", "bitumba", "mobulu", "armed group", "rebels", "clashes"),
        "high",
        ("MONUSCO / Radio Okapi", "OCHA RDC (ReliefWeb)", "HCR", "Communiqués FARDC / gouvernement provincial"),
        "Sujet de sécurité : la situation peut évoluer d'heure en heure et les versions des parties "
        "divergent souvent. Ce résumé reflète les articles datés ci-dessous, pas la situation actuelle "
        "sur le terrain.",
        "Sujet de sécurité : attribue chaque fait à sa source (« selon X »), date chaque événement, "
        "signale les versions contradictoires des parties. Ne donne ni itinéraire, ni position de "
        "troupes, ni consigne de déplacement. Ne qualifie pas un groupe ou une communauté au-delà de ce "
        "que disent les articles.",
    ),
    Theme(
        "politique", "Politique et élections",
        ("CENI", "élection", "elections", "élections", "scrutin", "Assemblée nationale", "Sénat",
         "gouverneur", "Union sacrée", "opposition", "révision constitutionnelle", "constitution",
         "référendum", "referendum", "Premier ministre", "gouvernement", "motion de censure", "ministre",
         "président de la République", "uchaguzi", "maponami", "tshilejelu", "parlement"),
        "normal",
        ("CENI", "Cour constitutionnelle", "Journal officiel"),
        "",
        "Sujet politique : reste neutre, présente les positions des différentes parties telles que "
        "rapportées, sans adjectif évaluatif.",
    ),
    Theme(
        "economie", "Économie, mines et prix",
        ("cobalt", "cuivre", "coltan", "mines d'or", "orpaillage", "lithium", "Gécamines", "Gecamines", "mines", "minier",
         "minerais", "franc congolais", "taux de change", "inflation", "BCC", "Banque centrale",
         "budget", "FMI", "impôts", "DGI", "DGDA", "carburant", "prix", "Kasumbalesa", "exportation",
         "madini", "bei", "mbongo", "ntalo"),
        "normal",
        ("Banque centrale du Congo", "Ministère des Finances", "Ministère des Mines"),
    ),
    Theme(
        "humanitaire", "Humanitaire et catastrophes",
        ("OCHA", "PAM", "HCR", "réfugiés", "refugies", "inondation", "inondations", "glissement de terrain",
         "éboulement", "naufrage", "aide humanitaire", "camp de déplacés", "insécurité alimentaire",
         "wakimbizi", "mafuriko", "mvula", "ndjale"),
        "high",
        ("OCHA RDC (ReliefWeb)", "HCR", "PAM", "Protection civile"),
        "Sujet humanitaire : les bilans évoluent ; vérifiez la date et la source de chaque chiffre.",
        "Sujet humanitaire : date et attribue chaque bilan chiffré ; signale les écarts entre sources.",
    ),
    Theme(
        "justice", "Justice et droits humains",
        ("procès", "proces", "tribunal", "condamné", "condamnation", "CPI", "Cour constitutionnelle",
         "cour militaire", "arrestation", "détention", "détenu", "droits de l'homme", "droits humains",
         "liberté de la presse", "journaliste arrêté", "BCNUDH", "peine de mort"),
        "normal",
        ("BCNUDH", "Ministère de la Justice"),
    ),
    Theme(
        "environnement", "Environnement et climat",
        ("forêt", "foret", "déforestation", "Virunga", "Kahuzi-Biega", "Salonga", "tourbières",
         "carbone", "climat", "érosion", "erosion", "pollution", "fleuve Congo", "barrage", "Inga"),
        "normal",
        ("ICCN", "Ministère de l'Environnement"),
    ),
)

THEME_BY_CODE = {t.code: t for t in THEMES}


def _fold(text: str) -> str:
    text = unicodedata.normalize("NFKD", text.replace("’", "'"))
    return "".join(c for c in text if not unicodedata.combining(c)).lower()


def _compile(theme: Theme) -> list[tuple[re.Pattern[str], bool]]:
    pats = []
    for kw in theme.keywords:
        stripped = kw.strip()
        # Sigles en majuscules (M23, ADF, CENI…) : sensibles à la casse pour éviter « afc » dans un mot.
        if stripped.isupper() and len(stripped) <= 6:
            pats.append((re.compile(rf"(?<!\w){re.escape(stripped)}(?!\w)"), False))
        else:
            pats.append((re.compile(rf"(?<!\w){re.escape(_fold(stripped))}(?!\w)"), True))
    return pats


_COMPILED = {t.code: _compile(t) for t in THEMES}


@dataclass
class ThemeMatch:
    themes: list[str] = field(default_factory=list)
    scores: dict[str, int] = field(default_factory=dict)
    sensitivity: str = "normal"

    def notices(self) -> list[dict]:
        out = []
        for code in self.themes:
            t = THEME_BY_CODE[code]
            if t.notice:
                out.append({"theme": code, "label": t.label, "text": t.notice,
                            "authority_sources": list(t.authority_sources)})
        return out

    def prompt_rules(self) -> list[str]:
        return [THEME_BY_CODE[c].prompt_rule for c in self.themes if THEME_BY_CODE[c].prompt_rule]

    def to_dict(self) -> dict:
        return {
            "themes": self.themes,
            "theme_labels": [THEME_BY_CODE[c].label for c in self.themes],
            "sensitivity": self.sensitivity,
            "scores": self.scores,
        }


def detect_themes(text: str, *, min_hits: int = 1, max_themes: int = 3) -> ThemeMatch:
    if not text:
        return ThemeMatch()
    folded = _fold(text)
    scores: dict[str, int] = {}
    for code, pats in _COMPILED.items():
        hits = 0
        for pat, use_folded in pats:
            hits += len(pat.findall(folded if use_folded else text))
        if hits >= min_hits:
            scores[code] = hits
    ranked = sorted(scores, key=lambda c: -scores[c])[:max_themes]
    sensitivity = "high" if any(THEME_BY_CODE[c].sensitivity == "high" for c in ranked) else "normal"
    return ThemeMatch(themes=ranked, scores={c: scores[c] for c in ranked}, sensitivity=sensitivity)


def all_themes() -> list[dict]:
    return [{"code": t.code, "label": t.label, "sensitivity": t.sensitivity,
             "authority_sources": list(t.authority_sources)} for t in THEMES]
