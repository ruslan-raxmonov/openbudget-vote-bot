# OpenBudget Vote Bot — Local Development Setup

This is a PHP-based Telegram bot for OpenBudget voting. It uses webhook mode (required since Telegram API is blocked in Uzbekistan).

## Quick Start

```bash
# 1. Configure environment
cp .env.example .env
# Edit .env with your values:
# - BOT_TOKEN from @BotFather
# - OWNER_ID (your Telegram ID: 5868790565)
# - PROJECT_ID from OpenBudget
# - WEBHOOK_URL (will be auto-generated via cloudflared)

# 2. Run setup
./setup.sh

# 3. Start webhook server (with auto cloudflared tunnel)
./run_webhook.sh

# 4. In another terminal, start background cron
./run_crone_daemon.sh
```

## Files

| File | Purpose |
|------|---------|
| `hook.php` | Main webhook handler (receives Telegram updates) |
| `crone.php` | Background cron (notifications, scheduled tasks) |
| `opb.php` | API proxy for openbudget.uz (deploy to public server) |
| `functions.php` | Core logic: voting, SMS, payments, referrals |
| `Telegram.php` | Telegram Bot API wrapper |
| `data/owners.dat` | Admin user IDs (pipe-separated) |
| `data/description.dat` | Bot welcome message |
| `data/vote_payment.dat` | Payment per vote (so'm) |
| `data/ref_payment.dat` | Payment per referral (so'm) |

## Architecture

```
Telegram → cloudflared tunnel → localhost:8080/hook.php → functions.php → openbudget.uz API
                                              ↓
                                        crone.php (background)
```

## Required Services

1. **PHP 8.0+** with curl, json, mbstring extensions
2. **cloudflared** (for HTTPS tunnel in Uzbekistan)
3. **Telegram Bot** (create via @BotFather)
4. **OpenBudget Project** (get project ID from admin.openbudget.uz)

## Deploy opb.php

The `opb.php` file must be hosted on a public server (not localhost) because it makes API calls to `admin.openbudget.uz` with spoofed IP headers.

```bash
./deploy_opb.sh user@your-server.com /var/www/html/opb.php
```

Then update `functions.php` to point to your deployed `opb.php` URL.

## Commands

| Script | Description |
|--------|-------------|
| `./setup.sh` | Configure bot from .env |
| `./run_webhook.sh` | Start PHP server + cloudflared + set webhook |
| `./run_crone.sh` | Run cron once (foreground) |
| `./run_crone_daemon.sh` | Run cron as background daemon |
| `./deploy_opb.sh` | Deploy opb.php to remote server |

## Logs

- Webhook: `/tmp/php-server.log` + `/tmp/cloudflared.log`
- Cron: `crone.log` (in bot directory)
- PHP errors: Check `php-error.log` (uncomment error reporting in hook.php)

## Telegram Bot Setup

1. Create bot with @BotFather → get token
2. Set commands via @BotFather:
   ```
   start - Botni ishga tushirish
   help - Yordam
   ```
3. Webhook will be auto-set by `run_webhook.sh`

## Admin Features (Owner Only)

- 🗣 Ovozlar - View votes
- 🏦 Murojaatlar - View requests  
- 📝 Matn - Edit messages
- 🗄 Loyiha - Project settings
- 💴 Ovoz berish - Vote payment config
- 💶 Referal - Referral payment config
- ✍️ Bildirishnoma - Broadcast messages
- 🟢 Holat - Bot status
- 📁 Excel - Export data
- 🗑 Tozalash - Clear data
- 👨‍👩‍👧 Foydalanuvchilar - Users list
- 👨‍💻 Adminlar - Admin management

## Troubleshooting

**"Required 'token' key not supplied"** → Run `./setup.sh` first

**Webhook not receiving updates** → Check cloudflared URL is HTTPS and accessible

**Cron not running** → Check `crone.log` for errors

**Votes not counting** → Verify `opb.php` is deployed and accessible, check `functions.php` API URL