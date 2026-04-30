#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/sendpilot/backend}"
BASE_URL="${BASE_URL:-https://api.sendpilot.example}"
PHP_BIN="${PHP_BIN:-php}"

cd "$APP_DIR"

"$PHP_BIN" artisan launch:preflight

curl -fsS "$BASE_URL/api/v1/health" >/dev/null
curl -fsS "$BASE_URL/api/v1/ready" >/dev/null

echo "Launch gate passed. Ready for production launch."

