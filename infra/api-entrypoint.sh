#!/bin/sh
# Prépare le cache Symfony ; seul le conteneur « api » applique les migrations.
set -e
php bin/console cache:warmup --no-interaction >/dev/null
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
  php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
fi
exec "$@"
