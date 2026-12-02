#!/usr/bin/env bash
# Depuis le poste de dev (Linux, macOS ou WSL) : envoie le code sur le VPS et relance.
# Usage : deploy/deploy.sh user@ip-du-vps rdc.mondomaine.com [--behind-proxy] [--llm]
# Connexion par clé SSH (pas de mot de passe dans ce script).
set -euo pipefail
TARGET="${1:?user@hote}"; shift
REMOTE_DIR="${REMOTE_DIR:-/opt/rdc-news-intelligence}"
cd "$(dirname "$0")/.."
ssh "$TARGET" "mkdir -p '$REMOTE_DIR'"
rsync -az --delete \
  --exclude .git --exclude node_modules --exclude 'api/vendor' --exclude 'api/var' \
  --exclude 'frontend/dist' --exclude '_deploy*.py' --exclude '.env' --exclude '.env.local' \
  --exclude 'api/.env.dev' --exclude 'infra/.env.prod' --exclude 'ml/data' --exclude 'ml/.venv' \
  --exclude '__pycache__' --exclude 'Claude outputs' --exclude 'mobile' --exclude '*.pptx' \
  ./ "$TARGET:$REMOTE_DIR/"
ssh "$TARGET" "cd '$REMOTE_DIR' && bash deploy/remote-up.sh $*"
