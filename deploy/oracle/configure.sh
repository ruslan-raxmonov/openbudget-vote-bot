#!/bin/bash
# .env dan token/owner/project sozlash
set -euo pipefail

APP_DIR="/var/www/openbudget-vote-bot"
ENV_FILE="$APP_DIR/.env"

if [ ! -f "$ENV_FILE" ]; then
  echo ".env topilmadi: $ENV_FILE"
  exit 1
fi

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

if [ -z "${BOT_TOKEN:-}" ] || [ "$BOT_TOKEN" = "your_bot_token_here" ]; then
  echo "BOT_TOKEN ni .env da to'ldiring"
  exit 1
fi

cd "$APP_DIR"
bash "$APP_DIR/setup.sh"

# get_url() uchun HTTPS kerak — WEBHOOK_URL ni saqlang
chown -R www-data:www-data "$APP_DIR"
systemctl restart openbudget-crone || true

echo "✅ configure.sh OK"
echo "WEBHOOK_URL=${WEBHOOK_URL:-not set}"
