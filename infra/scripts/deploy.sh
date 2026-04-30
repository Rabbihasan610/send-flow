#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/sendpilot"
PHP_BIN="${PHP_BIN:-php}"

cd "$APP_DIR/backend"

composer install --no-interaction --prefer-dist --optimize-autoloader
"$PHP_BIN" artisan down --render="errors::503" --retry=60 || true
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan event:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan queue:restart

cd "$APP_DIR/frontend"
npm ci
npm run build

sudo systemctl reload nginx
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl restart sendpilot-worker-high:*
sudo supervisorctl restart sendpilot-worker-bulk:*
sudo supervisorctl restart sendpilot-worker-events:*
sudo supervisorctl restart sendpilot-scheduler

cd "$APP_DIR/backend"
"$PHP_BIN" artisan up

curl -fsS "http://127.0.0.1/api/v1/health" >/dev/null
curl -fsS "http://127.0.0.1/api/v1/ready" >/dev/null

echo "Deployment finished and health checks passed."
