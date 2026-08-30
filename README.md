# OpenBudget Vote Bot

Telegram bot for collecting OpenBudget votes, rewarding users, referrals, and managing withdrawals via an admin panel.

**Stack:** PHP 8+, Telegram Bot API (webhook), OpenBudget API, nginx / PHP built-in server, optional systemd cron worker.

---

## Features

### User
- Vote flow: phone → captcha → SMS OTP → reward
- Colored reply keyboard (`primary` / `success` / `danger`)
- Balance, withdraw, invite (referral), TOP 10

### Admin (`/admin` only — not on `/start`)
- Stats, finance summary, withdraw approve/reject + history
- User search, balance edit, ban/unban
- Initiative UUID from OpenBudget **link**
- OPB API test, daily vote stats, duplicate phones
- Broadcast preview / progress / schedule
- Health check, backup, audit log, vote rate limit, min withdraw
- Excel export (votes + withdrawals)

---

## Requirements

- PHP 8.0+ with `curl`, `mbstring`, `json`, `zip`
- Public HTTPS URL for Telegram webhook
- Bot token from [@BotFather](https://t.me/BotFather)
- OpenBudget initiative UUID (from project URL)

> In Uzbekistan, Telegram API may be blocked on residential IPs. Use a VPS abroad (e.g. **Oracle Cloud Free**) or a tunnel.

---

## Quick start (local)

```bash
git clone https://github.com/ruslan-raxmonov/openbudget-vote-bot.git
cd openbudget-vote-bot
cp .env.example .env
# Edit .env: BOT_TOKEN, OWNER_ID, PROJECT_ID, WEBHOOK_URL

chmod +x setup.sh run_webhook.sh run_crone_daemon.sh
./setup.sh
./run_webhook.sh          # PHP server + cloudflared (if used)
./run_crone_daemon.sh     # notifications / scheduled broadcasts
```

Set webhook (after you have HTTPS URL):

```bash
# WEBHOOK_URL=https://your-host in .env
php -r "
require 'env.php'; load_dotenv(); require 'Telegram.php';
\$tg = new Telegram(['token' => bot_token()]);
print_r(\$tg->set_webhook(rtrim(getenv('WEBHOOK_URL'),'/').'/hook.php'));
"
```

---

## Environment (`.env`)

| Variable | Description |
|----------|-------------|
| `BOT_TOKEN` | Telegram bot token |
| `OWNER_ID` | Admin Telegram user ID |
| `WEBHOOK_URL` | Public base URL (`https://domain.com`) |
| `PROJECT_ID` | OpenBudget initiative UUID |
| `BOT_DESCRIPTION` | Welcome text (`\n` supported) |
| `VOTE_PAYMENT` | Reward per vote (so'm) |
| `REF_PAYMENT` | Reward per referral (so'm) |

**Never commit `.env`.** Tokens are loaded via `env.php` — not hardcoded.

---

## Project layout

```
hook.php              # Webhook entry
crone.php             # Background worker (broadcast queue)
opb.php               # OpenBudget API helpers
functions.php         # Core bot logic
admin_features.php    # Admin tools (withdraw, ban, finance, …)
Telegram.php          # Bot API wrapper
env.php               # .env + bot_token()
excel.php             # Votes export
excel_withdrawals.php # Withdrawals export
data/                 # Config (payments, project id, owners, …)
users/                # Per-user JSON state
votes/                # Successful votes
requests/             # Pending withdrawals
deploy/oracle/        # Oracle Free install scripts
```

---

## Admin usage

1. Message the bot `/admin` (owner only).
2. Reply keyboard appears with admin tools.
3. `🏠 Asosiy menyu` returns to the user menu.
4. **🗄 Loyiha** — paste OpenBudget URL or UUID.

---

## Deploy on Oracle Cloud Free

Full guide: [`deploy/oracle/README.md`](deploy/oracle/README.md)

```bash
# From your laptop
./deploy/oracle/sync.sh ubuntu@PUBLIC_IP ~/.ssh/oracle_key

# On the server
cd ~/openbudget-vote-bot
sudo ./deploy/oracle/install.sh
sudo nano /var/www/openbudget-vote-bot/.env
sudo ./deploy/oracle/configure.sh
sudo ./deploy/oracle/setup-ssl.sh your-domain.com
# set WEBHOOK_URL=https://your-domain.com in .env
sudo ./deploy/oracle/set-webhook.sh
```

Services:
- **nginx + PHP-FPM** → `hook.php`
- **systemd** `openbudget-crone` → `crone.php` (auto-restart)

---

## Security notes

- `.env`, user JSON, votes, requests are gitignored
- nginx config denies direct access to `data/`, `users/`, `.env`
- Rotate the bot token if it was ever committed historically
- Keep `OWNER_ID` private to trusted admins

---

## Scripts

| Script | Purpose |
|--------|---------|
| `setup.sh` | Apply `.env` into `data/*` and verify config |
| `run_webhook.sh` | Local PHP server (+ tunnel helpers) |
| `run_crone_daemon.sh` | Background cron worker |
| `deploy/oracle/install.sh` | Server install (nginx, PHP, systemd) |
| `deploy/oracle/set-webhook.sh` | Register Telegram webhook |

---

## License / credit

Original project structure by the OpenBudget vote-bot authors.  
Local Oracle deploy, admin panel upgrades, and env-based config added for production use.

---

## Troubleshooting

| Problem | Check |
|---------|--------|
| Bot silent | Webhook URL HTTPS + `getWebhookInfo` |
| Captcha / OTP fail | Valid initiative UUID; `🧪 OPB test` in admin |
| No notifications | `systemctl status openbudget-crone` / `crone.log` |
| Withdraw stuck | Admin → 🏦 Murojaatlar → approve/reject |
