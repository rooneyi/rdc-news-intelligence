from app.services.rdc import enrich_text
from app.services.rdc.tone import detect_tone


def test_conflict_report_is_negative():
    t = detect_tone("Rutshuru : nouveaux affrontements entre le M23 et les FARDC, plusieurs civils tués et des milliers de déplacés")
    assert t.tone == "negative"
    assert t.score <= -0.25
    assert "affrontements" in t.negative


def test_peace_agreement_is_positive():
    t = detect_tone("Signature d'un accord de paix à Kinshasa : les parties saluent un progrès vers la réconciliation")
    assert t.tone == "positive"


def test_single_hit_stays_neutral():
    assert detect_tone("Le gouvernement annonce une réunion sur la crise").tone == "neutral"


def test_negation_is_ignored():
    t = detect_tone("Aucune victime n'a été signalée, pas de violence ni de pillage selon la police")
    assert t.negative == []


def test_swahili_and_lingala():
    assert detect_tone("Mapigano makali Rutshuru, watu kumi waliuawa na wakimbizi wengi").tone == "negative"
    assert detect_tone("Esengo mingi: kimya ezongi mpe boboto na Bunia").tone == "positive"


def test_enrich_exposes_tone():
    ctx = enrich_text("Flambée de mpox à Kamituga", "L'épidémie progresse, trois décès et de nombreuses victimes.").to_dict()
    assert ctx["tone"] == "negative"
    assert -1.0 <= ctx["tone_score"] <= 1.0
