"""En-tête d'authentification vers Ollama quand il tourne ailleurs (ex. GPU loué sur RunPod derrière un proxy à jeton)."""

import os


def ollama_headers() -> dict[str, str]:
    token = os.getenv("OLLAMA_AUTH_TOKEN", "").strip()
    return {"Authorization": f"Bearer {token}"} if token else {}
