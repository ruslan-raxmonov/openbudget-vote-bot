#!/bin/bash
# Setup script for openbudget-vote-bot
# Usage: ./setup.sh

set -e

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="$SCRIPT_DIR/.env"

if [ ! -f "$ENV_FILE" ]; then
    echo "❌ .env file not found. Copy .env.example to .env and fill in your values."
    cp "$SCRIPT_DIR/.env.example" "$ENV_FILE"
    echo "Created .env from example. Please edit it with your values."
    exit 1
fi

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

echo "🔧 Configuring bot..."

if [ -z "${BOT_TOKEN:-}" ] || [ "$BOT_TOKEN" = "your_bot_token_here" ]; then
    echo "❌ Set BOT_TOKEN in .env"
    exit 1
fi

# Owners / project / copy
echo "$OWNER_ID" > "$SCRIPT_DIR/data/owners.dat"
echo "$PROJECT_ID" > "$SCRIPT_DIR/data/porjectid.dat"
printf "%b" "$BOT_DESCRIPTION" > "$SCRIPT_DIR/data/description.dat"
echo "$VOTE_PAYMENT" > "$SCRIPT_DIR/data/vote_payment.dat"
echo "$REF_PAYMENT" > "$SCRIPT_DIR/data/ref_payment.dat"

echo "✅ Bot configured (token is read from .env via env.php — not written into PHP)."
echo ""
echo "Next steps:"
echo "1. Local: ./run_webhook.sh && ./run_crone_daemon.sh"
echo "2. Set WEBHOOK_URL in .env to your HTTPS URL"
echo "3. Register webhook: ./deploy/oracle/set-webhook.sh  (or see README)"
echo "4. Oracle Free: see deploy/oracle/README.md"
