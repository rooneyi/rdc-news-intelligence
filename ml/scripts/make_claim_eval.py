"""Jeu d'évaluation du bot : messages « rumeur » et article attendu.

Produit un CSV (claim, kind, article_id, note) à partir d'articles réels de la base :
- pos         : le fait d'un article réel, reformulé en message WhatsApp par le modèle (lieu et chiffres gardés) ;
- neg_place   : le même message, lieu remplacé par une ville d'une autre province (même sujet, autre fait) ;
- neg_number  : le même message, chiffre changé ;
- neg_invented: rumeur inventée par le modèle (aucun article attendu).

Les négatifs « lieu » et « chiffre » sont les cas difficiles décrits par le claim matching (Kazemi et al., 2021) :
même sujet, mais une vérification ne peut pas servir les deux. Le jeu est synthétique : à relire à la main
(colonne note) avant d'en tirer des conclusions définitives.

Usage (sur le serveur) :  python3 make_claim_eval.py articles.csv sortie.csv
articles.csv : id;title;lead;provinces;source_id (export psql).
"""

from __future__ import annotations

import csv
import json
import os
import random
import re
import subprocess
import sys

random.seed(42)
CAPITALS = {
    "KN": "Kinshasa", "KC": "Matadi", "KS": "Tshikapa", "KE": "Kananga", "KO": "Mbuji-Mayi", "MA": "Kindu",
    "SK": "Bukavu", "NK": "Goma", "IT": "Bunia", "TO": "Kisangani", "EQ": "Mbandaka", "HK": "Lubumbashi",
    "LU": "Kolwezi", "TA": "Kalemie", "HL": "Kamina", "KL": "Bandundu", "SU": "Gemena", "NU": "Gbadolite",
}
ALL_PLACES = ["Goma", "Bukavu", "Bunia", "Beni", "Butembo", "Uvira", "Kinshasa", "Lubumbashi", "Kolwezi", "Kisangani",
              "Kananga", "Mbuji-Mayi", "Matadi", "Kindu", "Kalemie", "Mbandaka", "Tshikapa", "Kikwit", "Likasi",
              "Boma", "Gemena", "Isiro", "Kamina", "Fizi", "Masisi", "Rutshuru", "Walikale", "Kalehe", "Djugu", "Mahagi"]


def llm(prompt: str, max_tokens: int = 60, temperature: float = 0.3) -> str:
    body = {"model": os.environ["OLLAMA_MODEL"], "prompt": prompt, "stream": False,
            "options": {"num_predict": max_tokens, "temperature": temperature}}
    with open("/tmp/claim_eval_req.json", "w") as f:
        json.dump(body, f)
    out = subprocess.run(
        ["curl", "-s", "-m", "90", "-H", "Authorization: Bearer " + os.environ.get("OLLAMA_AUTH_TOKEN", ""),
         "-H", "Content-Type: application/json", "-d", "@/tmp/claim_eval_req.json", os.environ["OLLAMA_HOST"] + "/api/generate"],
        capture_output=True, text=True).stdout
    text = json.loads(out).get("response", "").strip().split("\n")[0].strip().strip('"«» ')
    return re.sub(r"^(message|rumeur)\s*:\s*", "", text, flags=re.I)


def as_rumour(title: str, lead: str) -> str:
    return llm(
        "[INST] Réécris ce fait comme un message court qui circule sur WhatsApp en RDC : une seule phrase de 8 à 20 mots, "
        "comme l'écrirait un habitant, sans nommer de média, en gardant le lieu et les chiffres. Réponds par la phrase seule.\n\n"
        f"Titre : {title}\nDébut : {lead[:300]} [/INST]"
    )


def invented() -> str:
    place = random.choice(ALL_PLACES)
    topic = random.choice(["une épidémie", "une attaque armée", "une hausse des prix", "une décision du gouvernement",
                           "une grève", "un accident", "une catastrophe naturelle", "une arrestation", "une distribution d'argent"])
    return llm(
        f"[INST] Invente une fausse rumeur sur {topic} à {place} (RDC), écrite comme un message WhatsApp : une phrase de "
        "10 à 20 mots, avec un chiffre précis. Réponds par la phrase seule. [/INST]", temperature=0.9)


def swap_place(claim: str, provinces: str) -> str | None:
    own = set(p for p in provinces.strip(",").split(",") if p)
    for place in sorted(ALL_PLACES, key=len, reverse=True):
        if re.search(rf"\b{re.escape(place)}\b", claim):
            others = [c for code, c in CAPITALS.items() if code not in own and c != place]
            return re.sub(rf"\b{re.escape(place)}\b", random.choice(others), claim)
    return None


def swap_number(claim: str) -> str | None:
    m = re.search(r"(?<![\d/:])(\d{2,})(?![\d/:])", claim)
    if not m or 1900 < int(m.group(1)) < 2100:
        return None
    n = int(m.group(1))
    return claim[: m.start()] + str(n * 3 + 7) + claim[m.end():]


def main(src: str, dst: str, n_pos: int = 80, n_inv: int = 30) -> None:
    rows = list(csv.DictReader(open(src, encoding="utf-8"), delimiter=";"))
    random.shuffle(rows)
    per_source: dict[str, int] = {}
    out = []
    for r in rows:
        if sum(1 for o in out if o["kind"] == "pos") >= n_pos:
            break
        if per_source.get(r["source_id"], 0) >= 6:
            continue
        claim = as_rumour(r["title"], r["lead"])
        if len(claim.split()) < 5:
            continue
        per_source[r["source_id"]] = per_source.get(r["source_id"], 0) + 1
        out.append({"claim": claim, "kind": "pos", "article_id": r["id"], "note": r["title"][:120]})
        if (p := swap_place(claim, r["provinces"])) is not None:
            out.append({"claim": p, "kind": "neg_place", "article_id": r["id"], "note": "lieu changé"})
        if (q := swap_number(claim)) is not None:
            out.append({"claim": q, "kind": "neg_number", "article_id": r["id"], "note": "chiffre changé"})
        print(len(out), claim, flush=True)
    for _ in range(n_inv):
        out.append({"claim": invented(), "kind": "neg_invented", "article_id": "", "note": "inventé"})
    with open(dst, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=["claim", "kind", "article_id", "note"], delimiter=";")
        w.writeheader()
        w.writerows(out)




# --- Nettoyage des négatifs ambigus ---------------------------------------------------------------
MONTHS = r"(janv|févr|fevr|mars|avr|mai|juin|juil|août|aout|sept|oct|nov|déc|dec|jan|feb|apr|may|jun|jul|aug|sep)"


def ambiguous(row: dict, original: str) -> bool:
    """Un négatif ambigu ne mesure rien : on l'écarte.
    - lieu changé alors qu'un autre lieu du fait d'origine reste dans le message ;
    - chiffre changé qui est un jour du mois, une heure, un numéro de téléphone ou une année."""
    claim = row["claim"]
    if row["kind"] == "neg_place":
        kept = [p for p in ALL_PLACES if re.search(rf"\b{re.escape(p)}\b", original) and re.search(rf"\b{re.escape(p)}\b", claim)]
        provinces = ["Nord-Kivu", "Sud-Kivu", "Ituri", "Kongo Central", "Kongo-Central", "Haut-Katanga", "Maniema", "Tanganyika",
                     "Kasaï", "Lualaba", "Équateur", "Tshopo", "Kwilu", "Kwango", "Lomami", "Sankuru", "Mai-Ndombe"]
        kept += [p for p in provinces if p in original and p in claim]
        return bool(kept)
    if row["kind"] == "neg_number":
        return bool(re.search(rf"\b\d{{1,2}}\s*(er\s*)?{MONTHS}|\d{{1,2}}/\d{{1,2}}|\+\d|\b\d{{1,2}}(th|st|nd|rd)\b|\d{{1,2}}\s*h\b", claim, re.I))
    return False


def clean(src: str, dst: str) -> None:
    rows = list(csv.DictReader(open(src, encoding="utf-8"), delimiter=";"))
    originals = {r["article_id"]: r["claim"] for r in rows if r["kind"] == "pos"}
    kept = [r for r in rows if not ambiguous(r, originals.get(r["article_id"], ""))]
    with open(dst, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=["claim", "kind", "article_id", "note"], delimiter=";")
        w.writeheader()
        w.writerows(kept)
    print(f"{len(rows) - len(kept)} négatif(s) ambigu(s) écarté(s), {len(kept)} gardé(s)")


def other_fact(title: str) -> str:
    event = random.choice(["est mort", "a été arrêté", "a démissionné", "a été suspendu", "a fui le pays",
                           "a été hospitalisé", "a été limogé", "a annoncé sa candidature"])
    return llm(
        "[INST] Voici un titre de presse. Écris une FAUSSE rumeur WhatsApp sur la principale personne ou institution "
        f"de ce titre, qui dit qu'elle {event} : une phrase de 8 à 18 mots, sans reprendre le fait du titre. "
        f"Réponds par la phrase seule.\n\nTitre : {title} [/INST]", temperature=0.7)


def add_entity_negatives(src_articles: str, dataset: str, n: int = 25) -> None:
    """Négatifs « même personne, autre fait » (le cas « Fayulu est mort ») : le plus dangereux pour un bot."""
    rows = list(csv.DictReader(open(src_articles, encoding="utf-8"), delimiter=";"))
    random.shuffle(rows)
    names = re.compile(r"\b(Tshisekedi|Fayulu|Katumbi|Kabila|Suminwa|Kamerhe|Mukwege|Bemba|Muzito|Mulumba|Sesanga|Bumba|"
                       r"Kabund|Nangaa|Muyaya|Kabamba|Lumbala|Mutamba|ministre|gouverneur|maire|FARDC|CENI|CENCO|MONUSCO|Assemblée)\b")
    picked = [r for r in rows if names.search(r["title"])][:n]
    out = list(csv.DictReader(open(dataset, encoding="utf-8"), delimiter=";"))
    for r in picked:
        c = other_fact(r["title"])
        if len(c.split()) >= 5:
            out.append({"claim": c, "kind": "neg_entity", "article_id": r["id"], "note": r["title"][:120]})
            print("neg_entity", c, flush=True)
    with open(dataset, "w", newline="", encoding="utf-8") as f:
        w = csv.DictWriter(f, fieldnames=["claim", "kind", "article_id", "note"], delimiter=";")
        w.writeheader()
        w.writerows(out)


if __name__ == "__main__":
    if sys.argv[1] == "--entity":
        add_entity_negatives(sys.argv[2], sys.argv[3])
    elif sys.argv[1] == "--clean":
        clean(sys.argv[2], sys.argv[3])
    else:
        main(sys.argv[1], sys.argv[2])
