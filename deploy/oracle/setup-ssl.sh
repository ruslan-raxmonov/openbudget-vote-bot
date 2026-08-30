#!/bin/bash
# Let's Encrypt SSL + nginx
set -euo pipefail

DOMAIN="${1:-}"
if [ -z "$DOMAIN" ]; then
  echo "Usage: sudo ./setup-ssl.sh your-domain.com"
  exit 1
fi

if [ "$(id -u)" -ne 0 ]; then
  echo "sudo kerak"
  exit 1
fi

# nginx server_name ni yangilash
sed -i "s/server_name .*/server_name $DOMAIN;/" /etc/nginx/sites-available/openbudget-bot
nginx -t
systemctl reload nginx

certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect || \
  certbot --nginx -d "$DOMAIN" --agree-tos --redirect

echo "✅ SSL tayyor: https://$DOMAIN"
echo "Endi .env da: WEBHOOK_URL=https://$DOMAIN"
echo "Keyin: sudo /var/www/openbudget-vote-bot/deploy/oracle/set-webhook.sh"
