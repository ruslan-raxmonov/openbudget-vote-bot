#!/bin/bash
# Oracle Free / Ubuntu — install nginx, PHP, bot, systemd
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
  echo "sudo bilan ishga tushiring: sudo ./deploy/oracle/install.sh"
  exit 1
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
APP_DIR="/var/www/openbudget-vote-bot"
WEB_USER="www-data"

export DEBIAN_FRONTEND=noninteractive

echo "==> Paketlar"
apt-get update -y
apt-get install -y nginx php-fpm php-cli php-curl php-mbstring php-xml php-zip \
  curl unzip tar rsync ufw certbot python3-certbot-nginx

PHP_VER="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
PHP_SOCK="/run/php/php${PHP_VER}-fpm.sock"
if [ ! -S "$PHP_SOCK" ]; then
  # fallback
  PHP_SOCK="$(ls /run/php/php*-fpm.sock 2>/dev/null | head -1)"
fi
echo "PHP-FPM socket: $PHP_SOCK"

echo "==> Loyihani ko'chirish: $REPO_DIR -> $APP_DIR"
mkdir -p "$APP_DIR"
rsync -a --delete \
  --exclude '.git' \
  --exclude 'cloudflared' \
  --exclude 'tmp/*' \
  --exclude 'backups/*' \
  --exclude 'deploy/oracle/README.md' \
  "$REPO_DIR/" "$APP_DIR/"

mkdir -p "$APP_DIR"/{tmp,backups,history/withdrawals,scheduled,notifications,requests,votes,referals,users,data}
chown -R "$WEB_USER:$WEB_USER" "$APP_DIR"
chmod -R u+rwX,g+rwX "$APP_DIR"

if [ ! -f "$APP_DIR/.env" ] && [ -f "$APP_DIR/.env.example" ]; then
  cp "$APP_DIR/.env.example" "$APP_DIR/.env"
  echo "⚠️  $APP_DIR/.env yaratildi — tahrirlang (BOT_TOKEN, OWNER_ID, WEBHOOK_URL)"
fi

echo "==> Nginx site"
sed "s|__APP_DIR__|$APP_DIR|g; s|__PHP_SOCK__|$PHP_SOCK|g" \
  "$SCRIPT_DIR/nginx.conf" > /etc/nginx/sites-available/openbudget-bot
ln -sfn /etc/nginx/sites-available/openbudget-bot /etc/nginx/sites-enabled/openbudget-bot
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl enable --now nginx
systemctl reload nginx

echo "==> systemd: openbudget-crone"
sed "s|__APP_DIR__|$APP_DIR|g; s|__WEB_USER__|$WEB_USER|g" \
  "$SCRIPT_DIR/openbudget-crone.service" > /etc/systemd/system/openbudget-crone.service
systemctl daemon-reload
systemctl enable --now openbudget-crone

echo "==> Firewall"
ufw allow OpenSSH || true
ufw allow 'Nginx Full' || true
ufw --force enable || true

echo ""
echo "✅ O'rnatish tugadi."
echo "Keyingi qadamlar:"
echo "  1) nano $APP_DIR/.env"
echo "  2) sudo $APP_DIR/deploy/oracle/configure.sh"
echo "  3) Domen DNS -> shu server IP"
echo "  4) sudo $APP_DIR/deploy/oracle/setup-ssl.sh your-domain.com"
echo "  5) sudo $APP_DIR/deploy/oracle/set-webhook.sh"
