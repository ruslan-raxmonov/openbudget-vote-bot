#!/bin/bash
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$APP_DIR"

set -a
# shellcheck disable=SC1091
source .env
set +a

BASE="${WEBHOOK_URL%/}"
# If site is in subfolder and WEBHOOK_URL is only domain, allow override
HOOK_URL="${BASE}/hook.php"

php -r "
require '$APP_DIR/env.php';
load_dotenv();
require '$APP_DIR/Telegram.php';
\$tg = new Telegram(['token' => bot_token()]);
\$r = \$tg->set_webhook('$HOOK_URL');
echo json_encode(\$r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
"
echo "Webhook: $HOOK_URL"
