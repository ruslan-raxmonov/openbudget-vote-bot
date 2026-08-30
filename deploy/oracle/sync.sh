#!/bin/bash
# Lokal mashinadan Oracle VPS ga sync
set -euo pipefail

HOST="${1:-}"
KEY="${2:-$HOME/.ssh/oracle_key}"

if [ -z "$HOST" ]; then
  echo "Usage: ./deploy/oracle/sync.sh ubuntu@PUBLIC_IP [ssh_key_path]"
  exit 1
fi

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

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
  --exclude '.env' \
  -e "ssh -i $KEY" \
  "$ROOT/" "$HOST:~/openbudget-vote-bot/"

echo "✅ Sync tugadi. Serverda:"
echo "  ssh -i $KEY $HOST"
echo "  cd ~/openbudget-vote-bot && sudo ./deploy/oracle/install.sh"
