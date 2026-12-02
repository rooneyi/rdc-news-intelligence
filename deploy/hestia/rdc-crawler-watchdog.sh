#!/usr/bin/env bash
# Chien de garde du crawler (timer systemd, toutes les 15 min) :
#  - service arrêté → redémarré ;
#  - aucun nouvel article depuis 2 h alors que l'objectif n'est pas atteint → redémarré (blocage réseau, file coincée…).
# Journal : journalctl -t rdc-watchdog
set -u
TARGET="${RDC_TARGET:-50000}"
log() { logger -t rdc-watchdog "$*"; }
if ! systemctl is-active --quiet rdc-crawler; then
  log "crawler arrêté : redémarrage"; systemctl restart rdc-crawler; exit 0
fi
read -r COUNT IDLE < <(cd /tmp && sudo -u postgres psql -d rdc_intel -tAF' ' -c \
  "SELECT count(*), COALESCE(EXTRACT(EPOCH FROM (now() AT TIME ZONE 'UTC') - max(created_at))::int, 999999) FROM articles")
if [ "${COUNT:-0}" -lt "$TARGET" ] && [ "${IDLE:-0}" -gt 7200 ]; then
  log "aucun nouvel article depuis $((IDLE/60)) min ($COUNT en base) : redémarrage"
  systemctl restart rdc-crawler
fi
