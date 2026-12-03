#!/usr/bin/env bash
# Maintenance quotidienne de RDC News Intelligence (lancée par rdc-maintenance.timer) :
# 1. sauvegarde de la base PostgreSQL (format custom, 7 jours gardés) ;
# 2. minimisation : texte des messages reçus par le bot effacé après 90 jours.
set -euo pipefail
APP=/home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/app
DEST=/var/backups/rdc-news
mkdir -p "$DEST"
chmod 700 "$DEST"
STAMP=$(date +%Y%m%d)
sudo -u postgres pg_dump -Fc rdc_intel > "$DEST/rdc_intel-$STAMP.dump.tmp"
mv "$DEST/rdc_intel-$STAMP.dump.tmp" "$DEST/rdc_intel-$STAMP.dump"
chmod 600 "$DEST/rdc_intel-$STAMP.dump"
find "$DEST" -name 'rdc_intel-*.dump' -mtime +7 -delete
echo "Sauvegarde : $DEST/rdc_intel-$STAMP.dump ($(du -h "$DEST/rdc_intel-$STAMP.dump" | cut -f1))"
sudo -u rooney -H bash -c "cd $APP/api && php8.4 bin/console app:privacy:purge --days=90 -n"
