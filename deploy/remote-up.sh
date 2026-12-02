#!/usr/bin/env bash
# Sur le serveur, depuis le dossier du projet : crée infra/.env.prod si besoin, puis (re)construit et lance tout.
# Usage : bash deploy/remote-up.sh rdc.mondomaine.com [--behind-proxy] [--llm]
set -euo pipefail
cd "$(dirname "$0")/../infra"
DOMAIN="${1:-}"; shift || true
BEHIND=0; PROFILE=""
for a in "$@"; do
  case "$a" in --behind-proxy) BEHIND=1 ;; --llm) PROFILE="--profile llm" ;; esac
done

if [ ! -f .env.prod ]; then
  [ -n "$DOMAIN" ] || { echo "Premier lancement : donner le domaine, ex. bash deploy/remote-up.sh rdc.mondomaine.com"; exit 1; }
  rnd() { openssl rand -hex "$1"; }
  esc=$(printf '%s' "$DOMAIN" | sed 's/\./\\./g')
  if [ "$BEHIND" = 1 ]; then SITE=":80"; HB="127.0.0.1:8088"; HSB="127.0.0.1:8443"; else SITE="$DOMAIN"; HB="80"; HSB="443"; fi
  umask 077
  cat > .env.prod <<ENV
PUBLIC_URL=https://$DOMAIN
SITE_ADDRESS=$SITE
HTTP_BIND=$HB
HTTPS_BIND=$HSB
CORS_ALLOW_ORIGIN=^https://$esc\$
POSTGRES_PASSWORD=$(rnd 24)
APP_SECRET=$(rnd 32)
ML_INTERNAL_TOKEN=$(rnd 32)
ADMIN_API_TOKEN=$(rnd 32)
ENV
  echo "infra/.env.prod créé (secrets aléatoires, lisible par root seulement)."
fi

docker compose -f docker-compose.prod.yml --env-file .env.prod $PROFILE up -d --build --remove-orphans
docker compose -f docker-compose.prod.yml --env-file .env.prod ps
