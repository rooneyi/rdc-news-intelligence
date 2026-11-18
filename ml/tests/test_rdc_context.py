"""Tests du module de contexte RDC (géographie, langues, thèmes)."""

from app.services.rdc.enrich import chroma_metadata, enrich_text, prompt_block
from app.services.rdc.geo import PROVINCES, detect_places
from app.services.rdc.lang import detect_language, expand_query
from app.services.rdc.themes import detect_themes


def test_26_provinces_with_unique_codes():
    assert len(PROVINCES) == 26
    assert len({p.code for p in PROVINCES}) == 26


def test_capitals_map_to_their_province():
    cases = {
        "Goma": "NK", "Bukavu": "SK", "Bunia": "IT", "Kananga": "KE", "Mbuji-Mayi": "KO",
        "Kolwezi": "LU", "Lubumbashi": "HK", "Kisangani": "TO", "Mbandaka": "EQ", "Matadi": "KC",
        "Kalemie": "TA", "Gemena": "SU", "Kindu": "MA", "Tshikapa": "KS", "Kikwit": "KL",
    }
    for place, code in cases.items():
        assert detect_places(f"Situation à {place} ce matin").provinces[:1] == [code], place


def test_hyphen_and_accent_variants():
    assert detect_places("Les combats au Nord Kivu").provinces == ["NK"]
    assert detect_places("Pluies sur le Kasai-Oriental").provinces == ["KO"]
    assert "EQ" in detect_places("Inondations en Equateur à Mbandaka").provinces


def test_ambiguous_names_are_case_sensitive():
    assert detect_places("un verre de sake japonais").provinces == []
    assert detect_places("Les déplacés de Sake").provinces == ["NK"]
    assert detect_places("sous l'équateur il fait chaud").provinces == []


def test_old_regions_spread_over_provinces():
    res = detect_places("Les investissements miniers au Katanga", min_score=0.5)
    assert set(res.provinces) <= {"HK", "LU", "HL", "TA"}
    assert res.provinces


def test_language_detection_national_languages():
    assert detect_language("Ezali solo te nsango ya Ebola na Kinshasa ?").lang == "ln"
    assert detect_language("Je, ni kweli kuna kipindupindu Uvira?").lang == "sw"
    assert detect_language("Bualu bua maladi ku Kananga mmunyi?").lang == "lua"
    assert detect_language("Yandi kele kusala na Matadi, yina kele kieleka?").lang == "kg"
    assert detect_language("Est-ce vrai que la CENI a reporté le scrutin ?").lang == "fr"
    assert detect_language("Is it true that ADF attacked Beni?").lang == "en"


def test_short_ambiguous_text_falls_back_to_french():
    assert detect_language("Goma").lang == "fr"


def test_query_expansion_adds_french_glosses():
    exp = expand_query("lokuta to solo? bitumba na Goma")
    assert "rumeur" in exp and "guerre" in exp


def test_themes_and_sensitivity():
    m = detect_themes("Le M23 et les FARDC s'affrontent près de Rutshuru")
    assert m.themes[0] == "securite" and m.sensitivity == "high"
    m = detect_themes("Nouveaux cas de mpox à Kamituga")
    assert m.themes[0] == "sante" and m.notices()
    m = detect_themes("Le prix du cobalt remonte")
    assert m.themes == ["economie"] and m.sensitivity == "normal"


def test_acronyms_do_not_match_inside_words():
    assert "securite" not in detect_themes("une gaffe en cuisine").themes


def test_enrich_query_builds_prompt_and_notices():
    ctx = enrich_text("Ezali solo nsango ya Ebola na Mbandaka?", is_query=True)
    d = ctx.to_dict()
    assert d["lang"] == "ln" and d["answer_lang"] == "fr"
    assert "EQ" in d["provinces"] and "sante" in d["themes"]
    assert d["notices"] and d["sensitivity"] == "high"
    block = prompt_block(ctx)
    assert "lingala" in block and "Équateur" in block and "conseil médical" in block
    assert "fièvre" in ctx.search_text and "nouvelles" in ctx.search_text  # expansion française


def test_chroma_metadata_is_flat():
    ctx = enrich_text("Attaque des ADF à Beni", "Les ADF ont attaqué Beni et Butembo. Les FARDC ripostent.")
    meta = chroma_metadata(ctx)
    assert meta["p_NK"] is True and meta["t_securite"] is True
    assert all(isinstance(v, (str, bool, int, float)) for v in meta.values())
