#!/usr/bin/env bash
# Configure les jetons WhatsApp (Whapi) et Telegram du bot, sans ouvrir .env à la main.
# Usage (en root) : rdc-messaging-setup
# Les jetons tapés ne s'affichent pas. Laisser une réponse vide garde la valeur actuelle.
set -euo pipefail
APP=/home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/app/api
ENV="$APP/.env"
[ -f "$ENV" ] || { echo "Fichier introuvable : $ENV"; exit 1; }

set_kv() { # set_kv CLE VALEUR : remplace la ligne CLE=… (ou l'ajoute)
  local key="$1" val="$2"
  [ -n "$val" ] || return 0
  if ! [[ "$val" =~ ^[A-Za-z0-9:_@.+-]+$ ]]; then echo "Valeur refusée pour $key (caractères inattendus)."; exit 1; fi
  if grep -q "^$key=" "$ENV"; then sed -i "s|^$key=.*|$key=$val|" "$ENV"; else echo "$key=$val" >> "$ENV"; fi
  echo "  $key : enregistré"
}

echo "== WhatsApp (Whapi) =="
read -rsp "Jeton API du canal Whapi : " WT; echo
read -rp  "Numéro WhatsApp du bot (chiffres seulement, ex. 243812345678) : " WN
WN="${WN//[^0-9]/}"
echo "== Telegram =="
read -rsp "Jeton donné par @BotFather : " TT; echo
read -rp  "Nom du bot (sans @, ex. RdcNewsVeilleBot) : " TU
TU="${TU#@}"

set_kv WHAPI_TOKEN "$WT"
set_kv WHATSAPP_BOT_NUMBER "$WN"
set_kv TELEGRAM_BOT_TOKEN "$TT"
set_kv TELEGRAM_BOT_USERNAME "$TU"
chown rooney:rooney "$ENV"; chmod 600 "$ENV"

cd "$APP"
sudo -u rooney php8.4 /usr/local/bin/composer dump-env prod -q
chmod 600 .env.local.php
sudo -u rooney php8.4 bin/console cache:clear -q
echo "Configuration rechargée."

if grep -q '^TELEGRAM_BOT_TOKEN=.\+' "$ENV"; then
  echo "== Branchement de Telegram =="
  sudo -u rooney php8.4 bin/console app:telegram:webhook || true
fi
echo
echo "== Adresse à coller dans Whapi (Settings → Webhooks, mode Body, événement messages, POST) =="
grep '^WHAPI_WEBHOOK_SECRET=' "$ENV" | sed 's#^WHAPI_WEBHOOK_SECRET=#https://rooney-rdc.rooneykalumba.tech/api/v1/webhooks/whapi?secret=#'
