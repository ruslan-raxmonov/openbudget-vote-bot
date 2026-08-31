#!/bin/bash
# Oracle Free — faqat OpenBudget API proxy (opb.php). Bot Alwaysdata'da qoladi.
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "sudo bilan: sudo ./deploy/oracle/install-opb-proxy.sh"
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
APP_DIR="/var/www/opb-proxy"
WEB_USER="www-data"

export DEBIAN_FRONTEND=noninteractive

echo "==> Paketlar (minimal)"
apt-get update -y
apt-get install -y nginx php-fpm php-cli php-curl curl ufw

PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
PHP_SOCK="/run/php/php${PHP_VER}-fpm.sock"
[ -S "$PHP_SOCK" ] || PHP_SOCK="$(ls /run/php/php*-fpm.sock 2>/dev/null | head -1)"

mkdir -p "$APP_DIR"
cp "$REPO_DIR/opb.php" "$REPO_DIR/env.php" "$APP_DIR/"

if [ ! -f "$APP_DIR/.env" ]; then
  SECRET="obp_proxy_$(openssl rand -hex 12)"
  echo "OPB_PROXY_SECRET=$SECRET" > "$APP_DIR/.env"
  echo "Created OPB_PROXY_SECRET in $APP_DIR/.env"
elif ! grep -q '^OPB_PROXY_SECRET=' "$APP_DIR/.env"; then
  echo "OPB_PROXY_SECRET=obp_proxy_$(openssl rand -hex 12)" >> "$APP_DIR/.env"
fi

chown -R "$WEB_USER:$WEB_USER" "$APP_DIR"
chmod 640 "$APP_DIR/.env"

sed "s|__APP_DIR__|$APP_DIR|g; s|__PHP_SOCK__|$PHP_SOCK|g" \
  "$SCRIPT_DIR/nginx-opb-only.conf" > /etc/nginx/sites-available/opb-proxy
ln -sfn /etc/nginx/sites-available/opb-proxy /etc/nginx/sites-enabled/opb-proxy
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl enable --now nginx php${PHP_VER}-fpm
systemctl reload nginx

ufw allow OpenSSH || true
ufw allow 'Nginx HTTP' || true
ufw allow 80/tcp || true
ufw --force enable || true

PUBLIC_IP="$(curl -sS --max-time 5 ifconfig.me 2>/dev/null || hostname -I | awk '{print $1}')"
SECRET="$(grep '^OPB_PROXY_SECRET=' "$APP_DIR/.env" | cut -d= -f2-)"

echo ""
echo "✅ OPB proxy tayyor"
echo "URL: http://${PUBLIC_IP}/opb.php"
echo "SECRET: $SECRET"
echo ""
echo "OpenBudget test:"
curl -sS -o /dev/null -w "openbudget.uz HTTP %{http_code}\n" --connect-timeout 12 --max-time 20 https://openbudget.uz/ || echo "openbudget.uz: FAIL (check region/firewall)"
echo ""
echo "Proxy captcha test:"
curl -sS -X POST -H "Content-Type: application/json" -H "X-OPB-Proxy-Secret: $SECRET" \
  -d '{}' "http://127.0.0.1/opb.php?method=captcha" | head -c 200
echo ""
