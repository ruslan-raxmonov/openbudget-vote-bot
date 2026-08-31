#!/bin/bash
# Oracle VPS ga OPB proxy o'rnatadi va Alwaysdata .env ni yangilaydi.
# Usage: SSHPASS='...' ./deploy/oracle/bootstrap-opb-to-alwaysdata.sh ubuntu@ORACLE_IP [ssh_key]
set -euo pipefail

ORACLE_HOST="${1:-}"
KEY="${2:-$HOME/.ssh/oracle_key}"
AD_HOST="${AD_HOST:-coderdoda@ssh-coderdoda.alwaysdata.net}"
AD_DIR="${AD_DIR:-www/openbudget-vote-bot}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

if [ -z "$ORACLE_HOST" ]; then
  echo "Usage: SSHPASS='parol' $0 ubuntu@ORACLE_PUBLIC_IP [ssh_key]"
  echo "       AD uchun SSHPASS ham kerak (Alwaysdata)"
  exit 1
fi

SSH_ORACLE=(ssh -o StrictHostKeyChecking=accept-new)
[ -f "$KEY" ] && SSH_ORACLE+=(-i "$KEY")

RSYNC_SSH="ssh -o StrictHostKeyChecking=accept-new"
[ -f "$KEY" ] && RSYNC_SSH="$RSYNC_SSH -i $KEY"

AD_SSH=(ssh -o StrictHostKeyChecking=accept-new)
AD_SCP=(scp -o StrictHostKeyChecking=accept-new)
[ -n "${SSHPASS:-}" ] && AD_SSH=(sshpass -e ssh -o StrictHostKeyChecking=accept-new) && AD_SCP=(sshpass -e scp -o StrictHostKeyChecking=accept-new)

echo "==> Sync to Oracle $ORACLE_HOST"
mkdir -p /tmp/opb-proxy-bundle/deploy/oracle
cp "$ROOT/opb.php" "$ROOT/env.php" /tmp/opb-proxy-bundle/
cp "$ROOT/deploy/oracle/install-opb-proxy.sh" "$ROOT/deploy/oracle/nginx-opb-only.conf" /tmp/opb-proxy-bundle/deploy/oracle/
rsync -avz -e "$RSYNC_SSH" /tmp/opb-proxy-bundle/ "$ORACLE_HOST:~/opb-proxy-setup/"

"${SSH_ORACLE[@]}" "$ORACLE_HOST" 'chmod +x ~/opb-proxy-setup/deploy/oracle/install-opb-proxy.sh'

echo "==> Install on Oracle (sudo)"
"${SSH_ORACLE[@]}" "$ORACLE_HOST" "cd ~/opb-proxy-setup && sudo bash -c 'mkdir -p /tmp/opb-src && cp -r . /tmp/opb-src/ && cd /tmp/opb-src && ./deploy/oracle/install-opb-proxy.sh'"

echo "==> Read proxy URL + secret from Oracle"
REMOTE_INFO=$("${SSH_ORACLE[@]}" "$ORACLE_HOST" 'grep ^OPB_PROXY_SECRET= /var/www/opb-proxy/.env | cut -d= -f2-; curl -sS --max-time 5 ifconfig.me 2>/dev/null || hostname -I | awk "{print \$1}"')
SECRET=$(echo "$REMOTE_INFO" | head -1)
ORACLE_IP=$(echo "$REMOTE_INFO" | tail -1)
PROXY_URL="http://${ORACLE_IP}/opb.php"

echo "Proxy: $PROXY_URL"
echo "Secret length: ${#SECRET}"

echo "==> Test from here"
HTTP=$(curl -sS -o /tmp/oracle_opb.json -w "%{http_code}" --max-time 45 -X POST \
  -H "Content-Type: application/json" -H "X-OPB-Proxy-Secret: $SECRET" \
  -d '{}' "${PROXY_URL}?method=captcha" || echo 000)
echo "oracle_proxy_http=$HTTP"
head -c 120 /tmp/oracle_opb.json; echo

if [ -z "${SSHPASS:-}" ]; then
  echo ""
  echo "Alwaysdata .env ga qo'ying:"
  echo "OPB_PROXY_URL=$PROXY_URL"
  echo "OPB_PROXY_SECRET=$SECRET"
  exit 0
fi

echo "==> Update Alwaysdata"
export SSHPASS
"${AD_SCP[@]}" \
  "$ROOT/functions.php" "$ROOT/opb.php" "$ROOT/env.php" \
  "$AD_HOST:$AD_DIR/"
"${AD_SSH[@]}" "$AD_HOST" "cd $AD_DIR && \
  sed -i 's|^OPB_PROXY_URL=.*|OPB_PROXY_URL=$PROXY_URL|' .env; \
  grep -q '^OPB_PROXY_URL=' .env || echo OPB_PROXY_URL=$PROXY_URL >> .env; \
  sed -i 's|^OPB_PROXY_SECRET=.*|OPB_PROXY_SECRET=$SECRET|' .env; \
  grep -q '^OPB_PROXY_SECRET=' .env || echo OPB_PROXY_SECRET=$SECRET >> .env; \
  php -r 'require \"env.php\"; load_dotenv(); require \"functions.php\"; \$r=api(\"captcha\",[]); echo \"alwaysdata_code=\".(\$r[\"code\"]??0).\" key=\".(!empty(\$r[\"data\"][\"captchaKey\"])?\"yes\":\"no\").PHP_EOL;'"

echo "✅ Tayyor. Botda ovoz bering."
