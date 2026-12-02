#!/usr/bin/env bash
# Mise à jour de RDC News Intelligence sur le VPS HestiaCP (rooney-rdc.rooneykalumba.tech).
# Depuis le poste de dev, à la racine du dépôt :  bash deploy/hestia/update.sh [root@213.156.134.72]
# Connexion par clé SSH. Les secrets restent sur le serveur (api/.env, /etc/rdc-news/ml.env).
set -euo pipefail
HOST="${1:-root@213.156.134.72}"
APP=/home/rooney/web/rooney-rdc.rooneykalumba.tech/public_html/app
cd "$(dirname "$0")/../.."

rsync -az --delete --chmod=D755,F644 \
  --exclude .git --exclude node_modules --exclude 'api/vendor' --exclude 'api/var' --exclude 'frontend/dist' \
  --exclude '_deploy*.py' --exclude '.env' --exclude '.env.local' --exclude '.env.local.php' --exclude 'api/.env.dev' \
  --exclude 'api/public/.htaccess' --exclude 'infra/.env.prod' --exclude 'ml/data' --exclude 'ml/.venv' --exclude '__pycache__' \
  --exclude '.pytest_cache' --exclude 'Claude outputs' --exclude 'mobile' --exclude 'thesis' --exclude '*.pptx' --exclude '*.docx' \
  --exclude '*.pdf' --exclude '~$*' --exclude 'api/docker-api.log' --exclude '.phpunit.cache' \
  ./ "$HOST:$APP/"

ssh "$HOST" bash -s <<REMOTE
set -euo pipefail
chown -R rooney:rooney $APP
sudo -u rooney -H bash -c "cd $APP/api && php8.4 /usr/local/bin/composer install --no-dev -o --classmap-authoritative -n -q --no-scripts && php8.4 bin/console cache:clear -q && php8.4 bin/console doctrine:migrations:migrate -n --allow-no-migration -q"
sudo -u rooney -H bash -c "cd $APP/ml && .venv/bin/pip install -q -r requirements.txt"
sudo -u rooney -H bash -c "cd $APP/frontend && npm ci --no-audit --no-fund --silent && VITE_API_BASE_URL=https://rooney-rdc.rooneykalumba.tech npm run build --silent"
systemctl restart rdc-ml rdc-web rdc-crawler
sleep 5; systemctl is-active rdc-ml rdc-web rdc-crawler
REMOTE
