#!/bin/bash
# Restart local OPB proxy + update Alwaysdata .env (needs sshpass + SSHPASS)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

HOST="${1:-coderdoda@ssh-coderdoda.alwaysdata.net}"
REMOTE="www/openbudget-vote-bot"

echo "==> Starting local OPB proxy..."
bash "$ROOT/run_opb_proxy.sh" | tee /tmp/opb_proxy_last.txt

URL=$(grep -oE 'https://[a-zA-Z0-9.-]+\.trycloudflare\.com' /tmp/opb_proxy_last.txt | head -1)
if [ -z "$URL" ]; then
  echo "❌ Tunnel URL topilmadi"
  exit 1
fi

PROXY="${URL}/opb.php"
SECRET=$(grep '^OPB_PROXY_SECRET=' .env | cut -d= -f2-)

echo "==> Waiting for DNS..."
for i in $(seq 1 20); do
  if curl -sS -o /dev/null --connect-timeout 5 --max-time 10 "${PROXY}?method=captcha" -X POST \
    -H "Content-Type: application/json" -H "X-OPB-Proxy-Secret: $SECRET" -d '{}' 2>/dev/null; then
    break
  fi
  sleep 2
done

echo "==> Local test..."
HTTP=$(curl -sS -o /tmp/opb_test.json -w "%{http_code}" --max-time 45 -X POST \
  -H "Content-Type: application/json" -H "X-OPB-Proxy-Secret: $SECRET" \
  -d '{}' "${PROXY}?method=captcha" || echo 000)
echo "proxy_http=$HTTP"
head -c 150 /tmp/opb_test.json; echo

if [ -z "${SSHPASS:-}" ]; then
  echo ""
  echo "Alwaysdata .env ga qo'lda kiriting:"
  echo "OPB_PROXY_URL=$PROXY"
  echo "OPB_PROXY_SECRET=$SECRET"
  exit 0
fi

echo "==> Updating Alwaysdata..."
sshpass -e scp -o StrictHostKeyChecking=accept-new functions.php opb.php env.php \
  "$HOST:$REMOTE/"
sshpass -e ssh -o StrictHostKeyChecking=accept-new "$HOST" "cd $REMOTE && \
  sed -i 's|^OPB_PROXY_URL=.*|OPB_PROXY_URL=$PROXY|' .env; \
  grep -q '^OPB_PROXY_URL=' .env || echo OPB_PROXY_URL=$PROXY >> .env; \
  sed -i 's|^OPB_PROXY_SECRET=.*|OPB_PROXY_SECRET=$SECRET|' .env; \
  grep -q '^OPB_PROXY_SECRET=' .env || echo OPB_PROXY_SECRET=$SECRET >> .env; \
  php -r 'require \"env.php\"; load_dotenv(); require \"functions.php\"; \$r=api(\"captcha\",[]); echo \"ad_code=\".(\$r[\"code\"]??0).\" key=\".(!empty(\$r[\"data\"][\"captchaKey\"])?\"yes\":\"no\").PHP_EOL;'"

echo "✅ Tayyor. Botda 🧪 OPB test yoki ovoz bering."
