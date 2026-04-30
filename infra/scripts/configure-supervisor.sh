#!/usr/bin/env bash
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/sendpilot}"
SOURCE_CONF="${SOURCE_CONF:-$APP_DIR/infra/supervisor/sendpilot-workers.conf}"
TARGET_CONF="${TARGET_CONF:-/etc/supervisor/conf.d/sendpilot-workers.conf}"

sudo cp "$SOURCE_CONF" "$TARGET_CONF"
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status

echo "Supervisor configuration applied."

