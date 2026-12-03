#!/usr/bin/env bash
# Démarrage d'un pod RunPod (GPU) pour RDC News Intelligence : Ollama + proxy à jeton.
# Commande de démarrage du pod :  bash -c "curl -fsSL https://rooney-rdc.rooneykalumba.tech/runpod-start.sh | bash"
# Variables du pod : RDC_TOKEN (obligatoire, ≥ 32 caractères), RDC_MODEL (facultatif).
# Port HTTP exposé : 8080. Ollama n'écoute qu'en local : sans le jeton, le proxy répond 401.
set -euo pipefail

# Tout le script est dans une fonction : lancé par « curl … | bash », bash le lit en entier avant de
# l'exécuter, et les commandes qui lisent l'entrée standard (apt, installateur Ollama) ne peuvent plus
# « avaler » la suite du script (le conteneur s'arrêtait alors avec le code 0).
main() {
  : "${RDC_TOKEN:?Définir la variable RDC_TOKEN dans le pod}"
  [ "${#RDC_TOKEN}" -ge 32 ] || { echo "RDC_TOKEN trop court (32 caractères minimum)"; exit 1; }
  MODEL="${RDC_MODEL:-mistral:7b-instruct-v0.3-q4_K_M}"
  export OLLAMA_HOST=127.0.0.1:11434 OLLAMA_MODELS=/workspace/ollama OLLAMA_KEEP_ALIVE=24h
  mkdir -p /workspace/ollama

  export DEBIAN_FRONTEND=noninteractive
  echo "[rdc] installation d'Ollama et de Caddy…"
  if ! command -v ollama >/dev/null; then
    apt-get update -qq && apt-get install -y -qq zstd pciutils >/dev/null
    curl -fsSL https://ollama.com/install.sh | sh
  fi
  if ! command -v caddy >/dev/null; then
    curl -fsSL "https://caddyserver.com/api/download?os=linux&arch=amd64" -o /usr/local/bin/caddy
    chmod +x /usr/local/bin/caddy
  fi

  nohup ollama serve > /workspace/ollama.log 2>&1 &
  for i in $(seq 1 30); do curl -sf http://127.0.0.1:11434/api/tags >/dev/null && break; sleep 2; done
  echo "[rdc] téléchargement du modèle $MODEL…"
  ollama pull "$MODEL"
  # Préchargement en mémoire GPU : la première question n'attend pas le chargement.
  curl -s http://127.0.0.1:11434/api/generate -d "{\"model\":\"$MODEL\",\"prompt\":\"ok\",\"stream\":false,\"options\":{\"num_predict\":1}}" >/dev/null || true

  cat > /etc/Caddyfile <<'CADDY'
:8080 {
	@auth header Authorization "Bearer {$RDC_TOKEN}"
	handle @auth {
		reverse_proxy 127.0.0.1:11434 {
			# Ollama refuse (403) les requêtes dont l'hôte n'est pas local : on se présente comme tel.
			header_up Host 127.0.0.1:11434
			header_up -Origin
			flush_interval -1
		}
	}
	respond "unauthorized" 401
}
CADDY
  echo "Pod prêt : modèle $MODEL, proxy sur le port 8080."
  exec caddy run --config /etc/Caddyfile --adapter caddyfile
}

main "$@" < /dev/null
