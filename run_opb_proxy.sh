#!/bin/bash
# Run opb.php behind cloudflared so Alwaysdata can call OpenBudget via this proxy.
# Usage: ./run_opb_proxy.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"

if [ ! -f .env ]; then
  echo "Missing .env"
  exit 1
fi
set -a
# shellcheck disable=SC1091
source .env
set +a

if [ -z "${OPB_PROXY_SECRET:-}" ]; then
  OPB_PROXY_SECRET="$(openssl rand -hex 16)"
  if grep -q '^OPB_PROXY_SECRET=' .env; then
    sed -i "s|^OPB_PROXY_SECRET=.*|OPB_PROXY_SECRET=$OPB_PROXY_SECRET|" .env
  else
    echo "OPB_PROXY_SECRET=$OPB_PROXY_SECRET" >> .env
  fi
  echo "Generated OPB_PROXY_SECRET"
fi

PORT="${OPB_PROXY_PORT:-8091}"
pkill -f "php -S 0.0.0.0:$PORT" 2>/dev/null || true
pkill -f "cloudflared tunnel --url http://localhost:$PORT" 2>/dev/null || true
sleep 1

echo "Starting PHP on :$PORT (opb.php router)"
# Router so /opb.php and / work
cat > /tmp/opb_router.php <<'PHP'
<?php
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if ($uri === '/' || $uri === '/opb.php' || str_ends_with($uri, '/opb.php')) {
    require __DIR__ . '/opb_docroot/opb.php';
    return true;
}
$file = __DIR__ . '/opb_docroot' . $uri;
if (is_file($file)) {
    return false;
}
http_response_code(404);
header('Content-Type: application/json');
echo json_encode(['code'=>404,'data'=>['error'=>'not found']]);
return true;
PHP

rm -rf /tmp/opb_docroot
mkdir -p /tmp/opb_docroot
# minimal files needed by opb.php
cp "$ROOT/opb.php" "$ROOT/env.php" /tmp/opb_docroot/
# .env for secret
cp "$ROOT/.env" /tmp/opb_docroot/.env
# Fix router path
sed -i "s|__DIR__ . '/opb_docroot/opb.php'|'/tmp/opb_docroot/opb.php'|g; s|__DIR__ . '/opb_docroot'|'/tmp/opb_docroot'|g" /tmp/opb_router.php

php -S 0.0.0.0:$PORT -t /tmp/opb_docroot > /tmp/opb-php.log 2>&1 &
echo $! > /tmp/opb-php.pid
sleep 1

CFBIN="$ROOT/cloudflared"
if [ ! -x "$CFBIN" ]; then
  CFBIN="$(command -v cloudflared || true)"
fi
if [ -z "$CFBIN" ]; then
  echo "cloudflared not found"
  exit 1
fi

echo "Starting cloudflared..."
"$CFBIN" tunnel --url "http://localhost:$PORT" > /tmp/opb-cf.log 2>&1 &
echo $! > /tmp/opb-cf.pid

URL=""
for i in $(seq 1 30); do
  URL=$(grep -oE 'https://[a-zA-Z0-9.-]+\.trycloudflare\.com' /tmp/opb-cf.log | head -1 || true)
  if [ -n "$URL" ]; then break; fi
  sleep 1
done

if [ -z "$URL" ]; then
  echo "Failed to get cloudflared URL. See /tmp/opb-cf.log"
  exit 1
fi

PROXY="${URL}/opb.php"
echo ""
echo "✅ OPB proxy public URL:"
echo "   $PROXY"
echo "Secret: (from .env OPB_PROXY_SECRET)"
echo ""
echo "Alwaysdata .env ga qo'ying:"
echo "OPB_PROXY_URL=$PROXY"
echo "OPB_PROXY_SECRET=$OPB_PROXY_SECRET"
echo ""
echo "Test (localhost):"
curl -sS -X POST -H "Content-Type: application/json" -H "X-OPB-Proxy-Secret: $OPB_PROXY_SECRET" \
  -d '{}' "http://127.0.0.1:$PORT/opb.php?method=captcha" | head -c 200 || true
echo
