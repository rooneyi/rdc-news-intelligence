"""
ITNCC / Conference PowerPoint — RDC News Intelligence (English)
Outline requested by Ferdos (04 Aug 2026):
  1. Short introduction
  2. Work Objective
  3. Similar or related work
  4. Experimental setup and Results
  5. Discussion
  6. Conclusion
Placeholders left for M. Jonathan's contributions.
"""
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN
from pathlib import Path

# ── Palette ────────────────────────────────────────────────────────────────────
NAVY = RGBColor(0x0D, 0x2B, 0x55)
BLUE = RGBColor(0x1A, 0x73, 0xE8)
TEAL = RGBColor(0x0F, 0x96, 0x6B)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
BG = RGBColor(0xF4, 0xF6, 0xFB)
TEXT = RGBColor(0x33, 0x33, 0x33)
MUTED = RGBColor(0xAA, 0xCC, 0xFF)
AMBER = RGBColor(0xE8, 0x71, 0x1A)
RED = RGBColor(0xCC, 0x00, 0x00)
SOFT_NAVY = RGBColor(0x14, 0x38, 0x6E)
SOFT_BLUE = RGBColor(0xEA, 0xF2, 0xFF)
SOFT_GREEN = RGBColor(0xE8, 0xF5, 0xE9)
SOFT_RED = RGBColor(0xFF, 0xEB, 0xEE)
SOFT_AMBER = RGBColor(0xFF, 0xF0, 0xCC)
SOFT_SKY = RGBColor(0xE3, 0xF2, 0xFD)
PURPLE = RGBColor(0x6A, 0x1B, 0x9A)

TOTAL = 10

prs = Presentation()
prs.slide_width = Inches(13.33)
prs.slide_height = Inches(7.5)
BLANK = prs.slide_layouts[6]


def add_rect(slide, l, t, w, h, fill_rgb=None):
    shape = slide.shapes.add_shape(1, Inches(l), Inches(t), Inches(w), Inches(h))
    shape.line.fill.background()
    if fill_rgb:
        shape.fill.solid()
        shape.fill.fore_color.rgb = fill_rgb
    else:
        shape.fill.background()
    return shape


def add_text(slide, text, l, t, w, h,
             size=Pt(18), bold=False, italic=False,
             color=WHITE, align=PP_ALIGN.LEFT, wrap=True):
    txBox = slide.shapes.add_textbox(Inches(l), Inches(t), Inches(w), Inches(h))
    tf = txBox.text_frame
    tf.word_wrap = wrap
    p = tf.paragraphs[0]
    p.alignment = align
    run = p.add_run()
    run.text = text
    run.font.size = size
    run.font.bold = bold
    run.font.italic = italic
    run.font.color.rgb = color
    run.font.name = "Calibri"
    return txBox


def add_bullet_box(slide, items, l, t, w, h,
                   size=Pt(15), color=TEXT,
                   bullet_color=TEAL, bullet="▶  "):
    txBox = slide.shapes.add_textbox(Inches(l), Inches(t), Inches(w), Inches(h))
    tf = txBox.text_frame
    tf.word_wrap = True
    for i, item in enumerate(items):
        p = tf.add_paragraph() if i > 0 else tf.paragraphs[0]
        p.space_before = Pt(5)
        br = p.add_run()
        br.text = bullet
        br.font.size = size
        br.font.color.rgb = bullet_color
        br.font.bold = True
        br.font.name = "Calibri"
        tr = p.add_run()
        tr.text = item
        tr.font.size = size
        tr.font.color.rgb = color
        tr.font.name = "Calibri"
    return txBox


def header_bar(slide, title, subtitle=None):
    add_rect(slide, 0, 0, 13.33, 1.35, fill_rgb=NAVY)
    add_text(slide, title, 0.35, 0.18, 12.5, 0.65,
             size=Pt(26), bold=True, color=WHITE)
    if subtitle:
        add_text(slide, subtitle, 0.35, 0.82, 12.5, 0.4,
                 size=Pt(13), color=MUTED)
    add_rect(slide, 0, 1.35, 13.33, 0.06, fill_rgb=BLUE)


def footer(slide, num):
    add_rect(slide, 0, 7.15, 13.33, 0.35, fill_rgb=NAVY)
    add_text(
        slide,
        "RDC News Intelligence  ·  ITNCC Conference  ·  04 August 2026",
        0.3, 7.17, 10.5, 0.28, size=Pt(9), color=MUTED,
    )
    add_text(slide, f"{num} / {TOTAL}", 12.2, 7.17, 0.9, 0.28,
             size=Pt(9), color=WHITE, align=PP_ALIGN.RIGHT)


def placeholder_note(slide, text, l, t, w, h):
    """Light dashed-style note area for Jonathan / co-author additions."""
    add_rect(slide, l, t, w, h, fill_rgb=SOFT_AMBER)
    add_text(slide, "✏️  To be completed / enriched by M. Jonathan",
             l + 0.1, t + 0.05, w - 0.2, 0.32,
             size=Pt(10), bold=True, italic=True, color=AMBER)
    add_text(slide, text, l + 0.1, t + 0.35, w - 0.2, h - 0.45,
             size=Pt(11), italic=True, color=TEXT)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 1 — Title
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=NAVY)
for i in range(8):
    add_rect(sl, 0, 7.5 - (i + 1) * 0.35, 13.33, 0.35,
             fill_rgb=RGBColor(0x0D + i * 3, 0x2B + i * 5, 0x55 + i * 8))

add_rect(sl, 0.4, 0.35, 1.15, 1.0, fill_rgb=BLUE)
add_text(sl, "UDBL", 0.4, 0.55, 1.15, 0.55,
         size=Pt(18), bold=True, color=WHITE, align=PP_ALIGN.CENTER)

add_text(sl, "UNIVERSITÉ DON BOSCO DE LUBUMBASHI",
         1.8, 0.35, 11, 0.4, size=Pt(13), color=MUTED)
add_text(sl, "Faculty of Computer Science  ·  Software Engineering",
         1.8, 0.72, 11, 0.35, size=Pt(11), italic=True,
         color=RGBColor(0x88, 0xAA, 0xDD))
add_rect(sl, 0.4, 1.55, 12.5, 0.05, fill_rgb=BLUE)

add_text(
    sl,
    "Infobesity and Fake News Mitigation on\nWhatsApp and Telegram",
    0.4, 1.8, 12.5, 1.3,
    size=Pt(28), bold=True, color=WHITE, align=PP_ALIGN.CENTER,
)
add_text(
    sl,
    "A Retrieval-Augmented Generation Approach",
    0.4, 3.15, 12.5, 0.45,
    size=Pt(18), italic=True, color=MUTED, align=PP_ALIGN.CENTER,
)

add_rect(sl, 2.2, 3.85, 8.9, 2.15, fill_rgb=SOFT_NAVY)
add_text(sl, "Authors", 2.4, 3.95, 8.5, 0.35,
         size=Pt(12), bold=True, color=MUTED)
add_text(
    sl,
    "Rooney Kalumba  ·  Ferdinand Kahenga  ·  Jonathan Bayongwa  ·  Jovita Mateus",
    2.4, 4.35, 8.5, 0.4, size=Pt(14), bold=True, color=WHITE,
)
add_text(
    sl,
    "UDBL (DRC)  ·  NUST (Namibia)  ·  University of the Western Cape (South Africa)",
    2.4, 4.85, 8.5, 0.35, size=Pt(12), color=MUTED,
)
add_text(sl, "Conference presentation  ·  04 August 2026",
         2.4, 5.3, 8.5, 0.35, size=Pt(12), color=RGBColor(0x88, 0xBB, 0xFF))

add_text(
    sl,
    "Testbed: RDC News Intelligence  ·  Local corpus · Multilingual (FR / EN / SW)",
    0.4, 6.5, 12.5, 0.35, size=Pt(11), italic=True,
    color=RGBColor(0x88, 0xAA, 0xDD), align=PP_ALIGN.CENTER,
)
footer(sl, 1)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 2 — Agenda
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "Agenda", "Conference outline")

agenda = [
    ("01", "Short Introduction", "Context, dual crisis, research question"),
    ("02", "Work Objective", "Framework goals and contributions"),
    ("03", "Similar or Related Work", "Literature strategies and identified gap"),
    ("04", "Experimental Setup & Results", "Architecture, corpus, prototype evaluation"),
    ("05", "Discussion", "Strengths, limits, ethics"),
    ("06", "Conclusion", "Key takeaways and future work"),
]
for i, (num, title, desc) in enumerate(agenda):
    row, col = divmod(i, 2)
    x = 0.35 + col * 6.45
    y = 1.65 + row * 1.7
    add_rect(sl, x, y, 6.2, 1.5, fill_rgb=WHITE)
    add_rect(sl, x, y, 0.12, 1.5, fill_rgb=BLUE)
    add_text(sl, num, x + 0.35, y + 0.25, 1.0, 0.55,
             size=Pt(28), bold=True, color=BLUE)
    add_text(sl, title, x + 1.4, y + 0.3, 4.5, 0.45,
             size=Pt(16), bold=True, color=NAVY)
    add_text(sl, desc, x + 1.4, y + 0.85, 4.5, 0.4,
             size=Pt(12), color=TEXT)
footer(sl, 2)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 3 — 1. Short Introduction
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "1. Short Introduction",
           "Messengerized societies face a dual informational crisis")

add_rect(sl, 0.3, 1.6, 6.2, 3.35, fill_rgb=WHITE)
add_text(sl, "Context", 0.45, 1.7, 5.9, 0.4,
         size=Pt(14), bold=True, color=NAVY)
add_bullet_box(sl, [
    "Rapid adoption of WhatsApp & Telegram in the DRC",
    "Encrypted meso-spaces amplify speed and volume of sharing",
    "Local media ecosystem: Radio Okapi, 7sur7, mediacongo…",
    "Multilingual setting: French, English, Swahili",
    "Sensitive topics: health, security, politics",
], 0.45, 2.2, 5.9, 2.5, size=Pt(13))

add_rect(sl, 6.75, 1.6, 6.25, 1.55, fill_rgb=SOFT_RED)
add_text(sl, "Fake News (Disinformation)", 6.9, 1.7, 5.95, 0.35,
         size=Pt(13), bold=True, color=RED)
add_bullet_box(sl, [
    "False or misleading claims shared as facts",
    "Trust in the sender ≠ trust in the source",
    "Hidden virality inside closed groups",
], 6.9, 2.1, 5.95, 0.95, size=Pt(12), bullet_color=RED)

add_rect(sl, 6.75, 3.3, 6.25, 1.65, fill_rgb=SOFT_AMBER)
add_text(sl, "Infobesity (Information Overload)", 6.9, 3.4, 5.95, 0.35,
         size=Pt(13), bold=True, color=AMBER)
add_bullet_box(sl, [
    "Message volume exceeds cognitive capacity",
    "Repetition creates an illusion of truth",
    "Uncontrolled fact-bots can add more noise",
], 6.9, 3.8, 5.95, 1.0, size=Pt(12), bullet_color=AMBER)

add_rect(sl, 0.3, 5.15, 12.7, 1.75, fill_rgb=NAVY)
add_text(sl, "Research Question", 0.5, 5.25, 12.3, 0.35,
         size=Pt(13), bold=True, color=MUTED)
add_text(
    sl,
    "How can we design a RAG-based conversational assistant that turns curated local news "
    "into structured, cited answers—while reducing both disinformation and information "
    "overload on WhatsApp and Telegram in the DRC?",
    0.5, 5.7, 12.3, 0.95, size=Pt(14), color=WHITE,
)
footer(sl, 3)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 4 — 2. Work Objective
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "2. Work Objective",
           "A flexible framework for dual mitigation inside messaging apps")

objectives = [
    ("01", "Trusted scanning",
     "Crawl and refresh reliable news sources at short intervals"),
    ("02", "Multi-channel verification",
     "Private or group checks on WhatsApp / Telegram (on-demand or automatic)"),
    ("03", "Topic & relevance scoring",
     "Topic Gate filters noise; relevance decides when full RAG is needed"),
    ("04", "Concise RAG answers",
     "Verdict + explanation + citations; signal if already processed"),
    ("05", "Context-aware sources",
     "Geographic and linguistic diversity (FR / EN / SW)"),
    ("06", "Extensibility",
     "Connect to external tools and fact-checking APIs"),
]
for i, (num, title, desc) in enumerate(objectives):
    row, col = divmod(i, 3)
    x = 0.3 + col * 4.3
    y = 1.6 + row * 2.35
    add_rect(sl, x, y, 4.1, 2.15, fill_rgb=WHITE)
    add_rect(sl, x, y, 4.1, 0.08, fill_rgb=BLUE)
    add_text(sl, num, x + 0.2, y + 0.25, 0.7, 0.45,
             size=Pt(20), bold=True, color=BLUE)
    add_text(sl, title, x + 1.0, y + 0.3, 2.9, 0.4,
             size=Pt(14), bold=True, color=NAVY)
    add_text(sl, desc, x + 0.2, y + 0.95, 3.7, 0.95,
             size=Pt(12), color=TEXT)
footer(sl, 4)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 5 — 3. Similar or Related Work
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "3. Similar or Related Work",
           "Existing strategies rarely address fake news and infobesity together")

# Table header
cols = [
    (0.3, 3.3, "Strategy"),
    (3.65, 2.2, "Primary target"),
    (5.9, 4.0, "Key mechanism"),
    (9.95, 3.05, "Limitation vs. our gap"),
]
add_rect(sl, 0.3, 1.55, 12.7, 0.45, fill_rgb=NAVY)
for x, w, label in cols:
    add_text(sl, label, x + 0.08, 1.6, w - 0.1, 0.35,
             size=Pt(11), bold=True, color=WHITE)

rows = [
    ("Algorithmic ranking\n(WhatsApp Monitor)", "Fake news",
     "XGBoost fakeness scores on viral images", "Prioritizes checkers; does not answer users"),
    ("Fact bots", "Fake news",
     "Automated facts in WhatsApp groups", "Extra messages may worsen overload"),
    ("Segmented summarization", "Infobesity",
     "BART / spectral segmentation of long docs", "Not messenger-native fact-checking"),
    ("TRHF / LLM replies", "Toxicity / fake news",
     "Low-toxicity rational responses", "Not grounded in a local news corpus"),
    ("Community gatekeeping", "Fake news",
     "Trusted leaders as informal moderators", "Human-scaled; hard to automate"),
]
for i, (a, b, c, d) in enumerate(rows):
    y = 2.05 + i * 0.72
    bg = WHITE if i % 2 == 0 else SOFT_BLUE
    add_rect(sl, 0.3, y, 12.7, 0.68, fill_rgb=bg)
    vals = [(0.3, 3.3, a), (3.65, 2.2, b), (5.9, 4.0, c), (9.95, 3.05, d)]
    for x, w, val in vals:
        add_text(sl, val, x + 0.08, y + 0.08, w - 0.1, 0.55,
                 size=Pt(10), color=TEXT)

add_rect(sl, 0.3, 5.75, 12.7, 1.15, fill_rgb=TEAL)
add_text(sl, "Identified gap → Our positioning",
         0.5, 5.85, 12.3, 0.3, size=Pt(13), bold=True, color=WHITE)
add_text(
    sl,
    "Prior work treats fact-checking and overload separately. We integrate both in one "
    "conversational RAG framework: closed DRC corpus, OCR for image rumors, Topic Gate, "
    "and conversational memory so the bot does not spam groups with repeated full answers.",
    0.5, 6.2, 12.3, 0.55, size=Pt(12), color=WHITE,
)
footer(sl, 5)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 6 — 4a. Experimental Setup (Architecture)
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "4. Experimental Setup — System Architecture",
           "From messenger message to grounded verdict")

steps = [
    ("1", "Ingest", "WhatsApp / Telegram\nwebhooks (FastAPI)"),
    ("2", "Filter", "OCR · Topic Gate\nDeduplication"),
    ("3", "Retrieve", "Multilingual embeddings\nChromaDB Top-K"),
    ("4", "Generate", "Mistral-7B (Ollama)\nStrict grounded prompt"),
    ("5", "Reply", "Verdict + sources\nShort reuse if known"),
]
for i, (num, title, desc) in enumerate(steps):
    x = 0.3 + i * 2.6
    add_rect(sl, x, 1.6, 2.4, 2.85, fill_rgb=NAVY)
    add_text(sl, num, x, 1.75, 2.4, 0.45,
             size=Pt(22), bold=True, color=BLUE, align=PP_ALIGN.CENTER)
    add_text(sl, title, x, 2.3, 2.4, 0.4,
             size=Pt(14), bold=True, color=WHITE, align=PP_ALIGN.CENTER)
    add_rect(sl, x + 0.3, 2.8, 1.8, 0.04, fill_rgb=BLUE)
    add_text(sl, desc, x + 0.1, 3.0, 2.2, 1.2,
             size=Pt(11), color=MUTED, align=PP_ALIGN.CENTER)
    if i < len(steps) - 1:
        add_text(sl, "→", x + 2.35, 2.7, 0.35, 0.4,
                 size=Pt(18), bold=True, color=BLUE, align=PP_ALIGN.CENTER)

# Stack row
stack = [
    ("API", "FastAPI + Redis queue"),
    ("Store", "PostgreSQL + ChromaDB"),
    ("Embed", "MiniLM multilingual"),
    ("LLM", "Mistral-7B local"),
    ("OCR", "Tesseract fra+eng"),
]
for i, (k, v) in enumerate(stack):
    x = 0.3 + i * 2.6
    add_rect(sl, x, 4.65, 2.45, 1.15, fill_rgb=WHITE)
    add_text(sl, k, x + 0.1, 4.75, 2.25, 0.35,
             size=Pt(12), bold=True, color=BLUE)
    add_text(sl, v, x + 0.1, 5.2, 2.25, 0.45,
             size=Pt(12), color=TEXT)

add_rect(sl, 0.3, 6.0, 12.7, 0.9, fill_rgb=SOFT_NAVY)
add_text(
    sl,
    "Parameters: similarity threshold 0.40 (messaging) · Top-K = 3 · Verdicts: TRUE / FALSE / "
    "IMPRECISE / NOT VERIFIABLE · Deployment: single Linux VPS (CPU)",
    0.5, 6.2, 12.3, 0.5, size=Pt(13), color=WHITE,
)
footer(sl, 6)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 7 — 4b. Results
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "4. Experimental Setup & Results",
           "Prototype evaluation on a DRC-focused news corpus (no gold-standard benchmark yet)")

metrics = [
    (NAVY, "13,000+", "articles indexed"),
    (TEAL, "100%", "embedding coverage"),
    (AMBER, "~51", "configured sources"),
    (PURPLE, "FR · EN · SW", "interface languages"),
]
for i, (color, val, label) in enumerate(metrics):
    x = 0.3 + i * 3.25
    add_rect(sl, x, 1.55, 3.1, 1.25, fill_rgb=color)
    add_text(sl, val, x, 1.65, 3.1, 0.65,
             size=Pt(26), bold=True, color=WHITE, align=PP_ALIGN.CENTER)
    add_text(sl, label, x, 2.35, 3.1, 0.35,
             size=Pt(12), color=WHITE, align=PP_ALIGN.CENTER)

# Corpus language table
add_text(sl, "Corpus language distribution", 0.35, 3.0, 6, 0.35,
         size=Pt(13), bold=True, color=NAVY)
lang_rows = [
    ("French", "~94%", "Radio Okapi, 7sur7, mediacongo, RFI…"),
    ("English", "~5%", "BBC, Guardian, VOA, DW…"),
    ("Swahili", "~1.3%", "VOA / BBC / DW / RFI Swahili…"),
]
add_rect(sl, 0.3, 3.4, 6.5, 0.4, fill_rgb=NAVY)
for j, (lab, x) in enumerate([("Language", 0.4), ("Share", 2.0), ("Main sources", 3.2)]):
    add_text(sl, lab, x, 3.45, 2.5, 0.3, size=Pt(11), bold=True, color=WHITE)
for i, (lang, share, src) in enumerate(lang_rows):
    y = 3.85 + i * 0.42
    bg = WHITE if i % 2 == 0 else SOFT_BLUE
    add_rect(sl, 0.3, y, 6.5, 0.4, fill_rgb=bg)
    add_text(sl, lang, 0.4, y + 0.05, 1.5, 0.3, size=Pt(11), bold=True, color=NAVY)
    add_text(sl, share, 2.0, y + 0.05, 1.0, 0.3, size=Pt(11), color=TEXT)
    add_text(sl, src, 3.2, y + 0.05, 3.4, 0.3, size=Pt(10), color=TEXT)

# Qualitative results
add_rect(sl, 7.05, 3.0, 5.95, 2.85, fill_rgb=WHITE)
add_text(sl, "Early qualitative findings", 7.2, 3.1, 5.65, 0.35,
         size=Pt(13), bold=True, color=NAVY)
add_bullet_box(sl, [
    "FR: coherent TRUE / FALSE / IMPRECISE when covered",
    "EN: workable via EN articles + cross-lingual retrieval",
    "SW: interface OK; evidence still mostly French → often IMPRECISE",
    "Honest NOT VERIFIABLE when corpus lacks evidence",
    "Latency bottleneck: ~5–7 min/query on CPU (LLM)",
], 7.2, 3.55, 5.65, 2.15, size=Pt(11))

add_rect(sl, 0.3, 6.0, 12.7, 0.9, fill_rgb=SOFT_AMBER)
add_text(
    sl,
    "Note: evaluation is prototype-level (manual FR/EN/SW test grid). Formal precision/recall "
    "against annotated claims and a user study remain future work — open for Jonathan’s additions "
    "(figures, extended metrics, demos).",
    0.5, 6.2, 12.3, 0.55, size=Pt(12), color=TEXT,
)
footer(sl, 7)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 8 — Placeholder for Jonathan (results extras)
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "4. Results — Additional Material",
           "Reserved for figures, screenshots, and extended analysis")

placeholder_note(
    sl,
    "Suggested additions:\n"
    "• Architecture / pipeline diagrams from the paper (Fig. 1–3)\n"
    "• WhatsApp / Telegram demo screenshots (private + group)\n"
    "• Extended evaluation table or verdict distribution charts\n"
    "• Live demo notes or QR link to the deployed testbed",
    0.3, 1.65, 12.7, 2.6,
)

# Three empty cards as visual scaffolding
for i, title in enumerate(["Figure / diagram", "Demo screenshot", "Extended metrics"]):
    x = 0.3 + i * 4.3
    add_rect(sl, x, 4.5, 4.1, 2.35, fill_rgb=WHITE)
    add_rect(sl, x, 4.5, 4.1, 0.08, fill_rgb=AMBER)
    add_text(sl, title, x + 0.2, 4.7, 3.7, 0.4,
             size=Pt(14), bold=True, color=NAVY)
    add_text(sl, "[ Insert content here ]",
             x + 0.2, 5.4, 3.7, 0.8,
             size=Pt(13), italic=True, color=RGBColor(0x88, 0x88, 0x88),
             align=PP_ALIGN.CENTER)
footer(sl, 8)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 9 — 5. Discussion
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "5. Discussion",
           "What the prototype shows — and what it does not claim")

add_rect(sl, 0.3, 1.55, 4.1, 4.3, fill_rgb=SOFT_GREEN)
add_text(sl, "Strengths", 0.45, 1.7, 3.8, 0.4,
         size=Pt(15), bold=True, color=TEAL)
add_bullet_box(sl, [
    "Deployable local stack (data sovereignty)",
    "Messenger-native UX (WhatsApp + Telegram)",
    "Grounded answers with citations",
    "Honest NOT VERIFIABLE when unsupported",
    "Anti-redundancy via conversational memory",
    "OCR for image-based rumors",
], 0.45, 2.25, 3.8, 3.3, size=Pt(12), bullet_color=TEAL)

add_rect(sl, 4.6, 1.55, 4.1, 4.3, fill_rgb=SOFT_RED)
add_text(sl, "Limitations", 4.75, 1.7, 3.8, 0.4,
         size=Pt(15), bold=True, color=RED)
add_bullet_box(sl, [
    "CPU latency on a single VPS",
    "French-dominated corpus (~94%)",
    "Swahili coverage still early-stage",
    "OCR quality on degraded images",
    "No formal user study yet",
    "Assists users — does not replace journalists",
], 4.75, 2.25, 3.8, 3.3, size=Pt(12), bullet_color=RED)

add_rect(sl, 8.9, 1.55, 4.1, 4.3, fill_rgb=SOFT_SKY)
add_text(sl, "Ethics & scope", 9.05, 1.7, 3.8, 0.4,
         size=Pt(15), bold=True, color=BLUE)
add_bullet_box(sl, [
    "Aggregates published journalism only",
    "IMPRECISE ≠ absolute neutrality",
    "Bot does not delete peer messages",
    "WhatsApp Stories not API-accessible",
    "Privacy-aware closed-channel design",
    "Room for co-author ethical framing",
], 9.05, 2.25, 3.8, 3.3, size=Pt(12), bullet_color=BLUE)

add_rect(sl, 0.3, 6.05, 12.7, 0.85, fill_rgb=NAVY)
add_text(
    sl,
    "Trade-off: grounded local RAG improves traceability; coverage and inference speed "
    "remain the main bottlenecks for production UX.",
    0.5, 6.25, 12.3, 0.5, size=Pt(13), color=WHITE,
)
footer(sl, 9)


# ══════════════════════════════════════════════════════════════════════════════
#  SLIDE 10 — 6. Conclusion
# ══════════════════════════════════════════════════════════════════════════════
sl = prs.slides.add_slide(BLANK)
add_rect(sl, 0, 0, 13.33, 7.5, fill_rgb=BG)
header_bar(sl, "6. Conclusion",
           "Dual mitigation is feasible — and adaptable across sources and languages")

takeaways = [
    ("Dual problem",
     "Fake news and infobesity share the same channels; solutions must address both."),
    ("Grounded RAG",
     "Closed corpus + strict prompting yields cited verdicts and honest non-answers."),
    ("Messenger fit",
     "Topic Gate + memory reuse reduce redundant bot replies in groups."),
    ("Partial confirmation",
     "Hypothesis holds when corpus covers the claim; quality tracks coverage."),
]
for i, (title, desc) in enumerate(takeaways):
    x = 0.3 + (i % 2) * 6.45
    y = 1.55 + (i // 2) * 1.55
    add_rect(sl, x, y, 6.25, 1.4, fill_rgb=WHITE)
    add_rect(sl, x, y, 0.12, 1.4, fill_rgb=TEAL)
    add_text(sl, title, x + 0.35, y + 0.2, 5.7, 0.35,
             size=Pt(14), bold=True, color=NAVY)
    add_text(sl, desc, x + 0.35, y + 0.65, 5.7, 0.55,
             size=Pt(12), color=TEXT)

add_rect(sl, 0.3, 4.8, 8.3, 2.05, fill_rgb=NAVY)
add_text(sl, "Future work", 0.5, 4.95, 7.9, 0.35,
         size=Pt(13), bold=True, color=MUTED)
add_bullet_box(sl, [
    "Enrich Swahili (and other local) coverage",
    "Accelerate inference (GPU / lighter models)",
    "Formal metrics + real-user field trials",
], 0.5, 5.4, 7.9, 1.25, size=Pt(12), color=WHITE, bullet_color=BLUE)

placeholder_note(
    sl,
    "Closing remarks, acknowledgements,\nor Q&A framing.",
    8.85, 4.8, 4.15, 2.05,
)
footer(sl, 10)


# ── Save ──────────────────────────────────────────────────────────────────────
out = Path(__file__).resolve().parent / "RDC_News_Intelligence_Conference_EN.pptx"
prs.save(str(out))
print(f"Generated: {out}")
