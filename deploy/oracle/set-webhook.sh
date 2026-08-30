#!/bin/bash
# Telegram webhook o'rnatish
set -euo pipefail

APP_DIR="/var/www/openbudget-vote-bot"
ENV_FILE="$APP_DIR/.env"

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

if [ -z "${BOT_TOKEN:-}" ] || [ -z "${WEBHOOK_URL:-}" ]; then
  echo "BOT_TOKEN va WEBHOOK_URL .env da bo'lishi shart"
  exit 1
fi

# trailing slash olib tashlash
BASE="${WEBHOOK_URL%/}"
HOOK_URL="${BASE}/hook.php"

php -r "
require '$APP_DIR/Telegram.php';
\$tg = new Telegram(['token' => getenv('BOT_TOKEN') ?: '$BOT_TOKEN']);
\$r = \$tg->set_webhook('$HOOK_URL');
echo json_encode(\$r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
"

echo ""
echo "Webhook: $HOOK_URL"
curl -sS "https://api.telegram.org/bot${BOT_TOKEN}/getWebhookInfo" | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN), true), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE), PHP_EOL;'
