#!/bin/bash
# Sync project to Alwaysdata over SSH/SFTP
set -euo pipefail

HOST="${1:-coderdoda@ssh-coderdoda.alwaysdata.net}"
REMOTE_DIR="${2:-www/openbudget-vote-bot}"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

echo "Sync -> $HOST:$REMOTE_DIR"
rsync -avz --delete \
  --exclude '.git' \
  --exclude 'cloudflared' \
  --exclude 'tmp' \
  --exclude 'backups' \
  --exclude 'crone.log' \
  --exclude 'crone.pid' \
  --exclude 'users/*.json' \
  --exclude 'votes/*.json' \
  --exclude 'requests/*.json' \
  --exclude 'notifications/*.json' \
  --exclude 'history/withdrawals/*.json' \
  --exclude 'scheduled/*.json' \
  --exclude '.env' \
  -e ssh \
  "$ROOT/" "$HOST:$REMOTE_DIR/"

echo "✅ Sync done."
echo "Next on server:"
echo "  ssh $HOST"
echo "  cd ~/$REMOTE_DIR && cp -n .env.example .env && nano .env && bash setup.sh"
echo "  bash deploy/alwaysdata/set-webhook.sh"
echo "Add cron: * * * * * php \$HOME/$REMOTE_DIR/crone_once.php >> \$HOME/$REMOTE_DIR/crone.log 2>&1"
