"""Gazetteer RDC : 26 provinces (découpage 2015), chefs-lieux, villes et territoires.

Objectif : rattacher chaque article et chaque question à une ou plusieurs provinces
pour la veille (filtres, carte, alertes) et pour orienter la recherche.

Règles :
- la correspondance ignore la casse et les accents, sauf pour les noms ambigus
  (``case_sensitive``) qui sont aussi des mots courants (« Sake », « Équateur »…) ;
- les anciennes provinces et grandes régions (« Katanga », « Grand Kasaï », « Kivu »,
  « l'Est ») sont rattachées à plusieurs provinces avec un poids réduit ;
- la liste est volontairement éditable : ajouter un lieu = ajouter une chaîne.
"""

from __future__ import annotations

import re
import unicodedata
from dataclasses import dataclass, field


@dataclass(frozen=True)
class Province:
    code: str  # code court stable, utilisé en base et dans l'API
    name: str
    capital: str
    places: tuple[str, ...] = ()
    aliases: tuple[str, ...] = ()
    case_sensitive: tuple[str, ...] = ()
    region: str = ""


PROVINCES: tuple[Province, ...] = (
    Province("KN", "Kinshasa", "Kinshasa",
             ("Gombe", "Limete", "Kintambo", "Ngaliema", "Masina", "Ndjili", "N'djili", "Kimbanseke",
              "Lemba", "Matete", "Kalamu", "Bandalungwa", "Barumbu", "Kasa-Vubu", "Lingwala",
              "Mont-Ngafula", "Makala", "Ngaba", "Selembao", "Bumbu", "Kisenso", "Maluku", "Nsele",
              "Ngiri-Ngiri", "Kingasani", "Kingabwa", "Righini", "Matonge", "Palais du peuple"),
             ("Kin-la-Belle", "Kinsasa", "Kin la belle"), ("Kin",), "Ouest"),
    Province("KC", "Kongo-Central", "Matadi",
             ("Boma", "Mbanza-Ngungu", "Muanda", "Moanda", "Tshela", "Kasangulu", "Kimpese", "Lukula",
              "Songololo", "Seke-Banza", "Inga", "Luozi", "Madimba", "Kisantu", "Inkisi", "Banana"),
             ("Kongo Central", "Bas-Congo", "Bas Congo"), (), "Ouest"),
    Province("KG", "Kwango", "Kenge",
             ("Kasongo-Lunda", "Popokabaka", "Feshi", "Kahemba"), (), (), "Ouest"),
    Province("KL", "Kwilu", "Bandundu",
             ("Kikwit", "Bulungu", "Gungu", "Idiofa", "Masi-Manimba", "Bagata"),
             ("Bandundu-ville",), (), "Ouest"),
    Province("MN", "Mai-Ndombe", "Inongo",
             ("Kutu", "Kiri", "Oshwe", "Bolobo", "Mushie", "Kwamouth", "Yumbi", "Nioki"),
             ("Mai Ndombe", "Maï-Ndombe"), (), "Ouest"),
    Province("KS", "Kasaï", "Tshikapa",
             ("Ilebo", "Luebo", "Kamonia", "Mweka", "Dekese", "Kamako"), (), ("Kasaï", "Kasai"), "Centre"),
    Province("KE", "Kasaï-Central", "Kananga",
             ("Tshimbulu", "Demba", "Dibaya", "Dimbelenge", "Kazumba", "Luiza", "Kamuina Nsapu"),
             ("Kasaï Central", "Kasai-Central", "Kasai Central"), (), "Centre"),
    Province("KO", "Kasaï-Oriental", "Mbuji-Mayi",
             ("Tshilenge", "Katanda", "Kabeya-Kamwanga", "Lupatapata", "Miabi", "MIBA"),
             ("Kasaï Oriental", "Kasai-Oriental", "Kasai Oriental", "Mbujimayi"), (), "Centre"),
    Province("LO", "Lomami", "Kabinda",
             ("Mwene-Ditu", "Lubao", "Ngandajika", "Kamiji", "Luilu"), (), (), "Centre"),
    Province("SA", "Sankuru", "Lusambo",
             ("Lodja", "Lomela", "Katako-Kombe", "Kole", "Lubefu"), (), (), "Centre"),
    Province("MA", "Maniema", "Kindu",
             ("Kasongo", "Kabambare", "Kibombo", "Pangi", "Punia", "Lubutu", "Kailo", "Salamabila"),
             (), (), "Est"),
    Province("SK", "Sud-Kivu", "Bukavu",
             ("Uvira", "Fizi", "Baraka", "Kamituga", "Mwenga", "Shabunda", "Walungu", "Kabare",
              "Kalehe", "Idjwi", "Minova", "Kavumu", "Kamanyola", "Mulenge", "Minembwe", "Kiliba",
              "Nyangezi", "Luvungi", "Sange"),
             ("Sud Kivu", "South Kivu", "Kivu Kusini"), (), "Est"),
    Province("NK", "Nord-Kivu", "Goma",
             ("Beni", "Butembo", "Rutshuru", "Masisi", "Walikale", "Lubero", "Nyiragongo",
              "Kiwanja", "Bunagana", "Oicha", "Kanyabayonga", "Kitshanga", "Rubaya", "Mweso",
              "Kibumba", "Eringeti", "Mutwanga", "Virunga", "Pinga", "Kirumba"),
             ("Nord Kivu", "North Kivu", "Kivu Kaskazini"), ("Sake",), "Est"),
    Province("IT", "Ituri", "Bunia",
             ("Djugu", "Irumu", "Mahagi", "Mambasa", "Komanda", "Mongbwalu", "Fataki", "Plaine Savo",
              "Nizi", "Kasenyi", "Tchomia", "Lopa", "Drodro"),
             (), ("Aru",), "Est"),
    Province("HU", "Haut-Uele", "Isiro",
             ("Watsa", "Dungu", "Faradje", "Niangara", "Rungu", "Durba", "Kibali", "Doruma"),
             ("Haut Uele", "Haut-Uélé"), ("Wamba",), "Nord-Est"),
    Province("BU", "Bas-Uele", "Buta",
             ("Aketi", "Ango", "Bambesa", "Bondo", "Poko"), ("Bas Uele", "Bas-Uélé"), (), "Nord-Est"),
    Province("TO", "Tshopo", "Kisangani",
             ("Yangambi", "Isangi", "Banalia", "Basoko", "Bafwasende", "Opala", "Ubundu", "Yahuma"),
             ("Kisanga",), (), "Nord-Est"),
    Province("MO", "Mongala", "Lisala", ("Bumba", "Bongandanga", "Binga"), (), (), "Nord-Ouest"),
    Province("NU", "Nord-Ubangi", "Gbadolite",
             ("Bosobolo", "Businga", "Mobayi-Mbongo", "Yakoma"), ("Nord Ubangi",), (), "Nord-Ouest"),
    Province("SU", "Sud-Ubangi", "Gemena",
             ("Zongo", "Budjala", "Kungu", "Libenge"), ("Sud Ubangi",), (), "Nord-Ouest"),
    Province("EQ", "Équateur", "Mbandaka",
             ("Bikoro", "Basankusu", "Bolomba", "Bomongo", "Ingende", "Lukolela", "Makanza"),
             ("Equateur",), ("Équateur", "Equateur"), "Nord-Ouest"),
    Province("TU", "Tshuapa", "Boende",
             ("Befale", "Bokungu", "Djolu", "Ikela", "Monkoto"), (), (), "Nord-Ouest"),
    Province("HL", "Haut-Lomami", "Kamina",
             ("Bukama", "Kabongo", "Kaniama", "Malemba-Nkulu"), ("Haut Lomami",), (), "Sud-Est"),
    Province("LU", "Lualaba", "Kolwezi",
             ("Mutshatsha", "Lubudi", "Dilolo", "Kasaji", "Fungurume", "Kapanga", "Sandoa", "Kisanfu"),
             (), (), "Sud-Est"),
    Province("HK", "Haut-Katanga", "Lubumbashi",
             ("Likasi", "Kipushi", "Kasumbalesa", "Kasenga", "Pweto", "Mitwaba", "Sakania", "Kambove", "Kilwa"),
             ("Haut Katanga", "Lubum", "L'shi"), (), "Sud-Est"),
    Province("TA", "Tanganyika", "Kalemie",
             ("Moba", "Manono", "Nyunzu", "Kabalo", "Kongolo"), (), (), "Sud-Est"),
)

PROVINCE_BY_CODE: dict[str, Province] = {p.code: p for p in PROVINCES}

# Anciennes provinces et grandes régions : rattachement à plusieurs provinces.
REGIONS: dict[str, tuple[str, ...]] = {
    "Katanga": ("HK", "LU", "HL", "TA"),
    "Grand Katanga": ("HK", "LU", "HL", "TA"),
    "Grand Kasaï": ("KS", "KE", "KO", "LO", "SA"),
    "Grand Kasai": ("KS", "KE", "KO", "LO", "SA"),
    "Grand Équateur": ("EQ", "TU", "MO", "NU", "SU"),
    "Grand Equateur": ("EQ", "TU", "MO", "NU", "SU"),
    "Grand Bandundu": ("KG", "KL", "MN"),
    "Province Orientale": ("TO", "IT", "HU", "BU"),
    "Grand Orientale": ("TO", "IT", "HU", "BU"),
    "Kivu": ("NK", "SK"),
    "Kivus": ("NK", "SK"),
    "Grand Kivu": ("NK", "SK", "MA"),
    "Est de la RDC": ("NK", "SK", "IT"),
    "est du pays": ("NK", "SK", "IT"),
    "eastern DRC": ("NK", "SK", "IT"),
    "eastern Congo": ("NK", "SK", "IT"),
    "Mashariki ya Kongo": ("NK", "SK", "IT"),
}


def _fold(text: str) -> str:
    """Minuscules sans accents, apostrophes et tirets normalisés."""
    text = unicodedata.normalize("NFKD", text)
    text = "".join(c for c in text if not unicodedata.combining(c))
    text = text.replace("’", "'").replace("‑", "-").replace("–", "-")
    return text.lower()


def _pattern(term: str, *, folded: bool) -> re.Pattern[str]:
    t = _fold(term) if folded else term
    # Tirets et espaces interchangeables : « Nord-Kivu » = « Nord Kivu ».
    escaped = re.escape(t).replace(r"\-", r"[\s\-]").replace(r"\ ", r"[\s\-]")
    return re.compile(rf"(?<![\w]){escaped}(?![\w])")


@dataclass
class _Entry:
    pattern: re.Pattern[str]
    codes: tuple[str, ...]
    weight: float
    label: str
    folded: bool


def _build_index() -> list[_Entry]:
    entries: list[_Entry] = []
    for p in PROVINCES:
        sensitive = set(p.case_sensitive)
        for term, weight in [(p.name, 3.0), (p.capital, 2.5), *[(a, 2.5) for a in p.aliases],
                             *[(pl, 1.5) for pl in p.places], *[(c, 1.5) for c in p.case_sensitive]]:
            if term in sensitive:
                entries.append(_Entry(_pattern(term, folded=False), (p.code,), weight, term, False))
            else:
                entries.append(_Entry(_pattern(term, folded=True), (p.code,), weight, term, True))
    for term, codes in REGIONS.items():
        entries.append(_Entry(_pattern(term, folded=True), codes, 0.75, term, True))
    # Les termes longs d'abord, pour que « Nord-Kivu » passe avant « Kivu ».
    entries.sort(key=lambda e: -len(e.label))
    return entries


_INDEX = _build_index()


@dataclass
class GeoMatch:
    provinces: list[str] = field(default_factory=list)  # codes triés par score décroissant
    scores: dict[str, float] = field(default_factory=dict)
    places: list[str] = field(default_factory=list)  # lieux reconnus (libellés)
    regions: list[str] = field(default_factory=list)

    def to_dict(self) -> dict:
        return {
            "provinces": self.provinces,
            "province_names": [PROVINCE_BY_CODE[c].name for c in self.provinces],
            "scores": {k: round(v, 2) for k, v in self.scores.items()},
            "places": self.places,
            "regions": sorted({PROVINCE_BY_CODE[c].region for c in self.provinces if PROVINCE_BY_CODE[c].region}),
        }


def detect_places(text: str, *, min_score: float = 1.5, max_provinces: int = 5) -> GeoMatch:
    """Repère provinces et lieux cités dans un texte.

    Un lieu déjà couvert par un terme plus long (« Nord-Kivu » dans « Nord-Kivu ») n'est
    compté qu'une fois grâce au masquage des positions consommées.
    """
    if not text:
        return GeoMatch()
    folded = _fold(text)
    same_len = len(folded) == len(text)
    consumed_f = [False] * len(folded)
    # Si la normalisation conserve les positions, un seul masque sert aux deux textes.
    consumed_o = consumed_f if same_len else [False] * len(text)
    scores: dict[str, float] = {}
    places: list[str] = []

    for entry in _INDEX:
        haystack = folded if entry.folded else text
        consumed = consumed_f if entry.folded else consumed_o
        for m in entry.pattern.finditer(haystack):
            s, e = m.span()
            if any(consumed[s:e]):
                continue
            for i in range(s, e):
                consumed[i] = True
            share = entry.weight  # une région donne le même petit poids à chacune de ses provinces
            for code in entry.codes:
                scores[code] = scores.get(code, 0.0) + share
            if entry.label not in places:
                places.append(entry.label)

    ranked = sorted((c for c, v in scores.items() if v >= min_score * 0.5), key=lambda c: -scores[c])
    # Une seule mention d'un petit lieu suffit ; une région vague seule ne suffit pas.
    kept = [c for c in ranked if scores[c] >= min_score or scores[c] >= 0.75 and len(ranked) <= 4]
    return GeoMatch(provinces=kept[:max_provinces], scores={c: scores[c] for c in kept[:max_provinces]},
                    places=places[:15])


def all_provinces() -> list[dict]:
    return [
        {"code": p.code, "name": p.name, "capital": p.capital, "region": p.region}
        for p in PROVINCES
    ]
