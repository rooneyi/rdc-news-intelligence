"""Transcription des messages vocaux (WhatsApp) avec faster-whisper.

Dépendance optionnelle : ``pip install faster-whisper``. Sans elle, ``is_available()`` vaut
False et la route ``/internal/v1/transcribe`` répond 503 avec un message clair.

Langues : Whisper reconnaît le français, l'anglais et le kiswahili. Le lingala est
reconnu par les versions multilingues récentes, avec une qualité variable ; tshiluba et
kikongo ne sont pas pris en charge de façon fiable. On renvoie donc toujours la langue
détectée et sa probabilité, et l'appelant doit confirmer le texte à l'utilisateur
(« J'ai compris : … ») avant de lancer la recherche.

Variables :
- WHISPER_MODEL (défaut ``small`` : bon compromis CPU ; ``medium`` si le serveur le permet)
- WHISPER_DEVICE (``cpu`` par défaut), WHISPER_COMPUTE_TYPE (``int8`` par défaut)
- WHISPER_MAX_SECONDS (défaut 120 : au-delà, on refuse pour limiter le coût)
"""

from __future__ import annotations

import logging
import os
import tempfile
import threading

logger = logging.getLogger(__name__)

_model = None
_lock = threading.Lock()


def is_available() -> bool:
    try:
        import faster_whisper  # noqa: F401
    except ImportError:
        return False
    return True


def _get_model():
    global _model
    if _model is None:
        with _lock:
            if _model is None:
                from faster_whisper import WhisperModel

                name = os.getenv("WHISPER_MODEL", "small")
                device = os.getenv("WHISPER_DEVICE", "cpu")
                compute = os.getenv("WHISPER_COMPUTE_TYPE", "int8")
                logger.info("[Whisper] Chargement du modèle %s (%s/%s)", name, device, compute)
                _model = WhisperModel(name, device=device, compute_type=compute)
    return _model


def transcribe(audio: bytes, *, language_hint: str | None = None, suffix: str = ".ogg") -> dict:
    """Retourne {text, language, language_probability, duration}.

    ``language_hint`` : code ISO (fr, sw, ln, en) ou None pour la détection automatique.
    """
    max_seconds = float(os.getenv("WHISPER_MAX_SECONDS", "120"))
    model = _get_model()
    with tempfile.NamedTemporaryFile(suffix=suffix, delete=True) as tmp:
        tmp.write(audio)
        tmp.flush()
        segments, info = model.transcribe(
            tmp.name,
            language=language_hint or None,
            vad_filter=True,
            beam_size=1,
        )
        if info.duration and info.duration > max_seconds:
            raise ValueError(f"Message vocal trop long ({info.duration:.0f} s > {max_seconds:.0f} s)")
        text = " ".join(seg.text.strip() for seg in segments).strip()
    return {
        "text": text,
        "language": info.language,
        "language_probability": round(float(info.language_probability or 0.0), 3),
        "duration": round(float(info.duration or 0.0), 1),
    }
