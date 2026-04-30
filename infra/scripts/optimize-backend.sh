#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/sendpilot/backend}"
PHP_BIN="${PHP_BIN:-php}"

cd "$APP_DIR"

composer install --no-interaction --prefer-dist --optimize-autoloader
composer dump-autoload -o --no-interaction

"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan event:cache
"$PHP_BIN" artisan view:cache

echo "Backend optimization complete."

