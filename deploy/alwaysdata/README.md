# Alwaysdata deploy

Account host (your values):
- FTP: `ftp-coderdoda.alwaysdata.net`
- SSH: `ssh-coderdoda.alwaysdata.net`
- Site URL (typical): `https://coderdoda.alwaysdata.net`

## 1) Upload

From your laptop (replace USER / path if different):

```bash
./deploy/alwaysdata/sync.sh coderdoda@ssh-coderdoda.alwaysdata.net
```

Or FTP to `www/openbudget-vote-bot/` (or site document root).

## 2) .env on server

```bash
ssh coderdoda@ssh-coderdoda.alwaysdata.net
cd ~/www/openbudget-vote-bot   # or your site path
cp .env.example .env
nano .env
```

Set:

```
BOT_TOKEN=...
OWNER_ID=...
WEBHOOK_URL=https://coderdoda.alwaysdata.net
PROJECT_ID=...
```

If the bot lives in a subfolder:

```
WEBHOOK_URL=https://coderdoda.alwaysdata.net/openbudget-vote-bot
```

Then:

```bash
php setup.sh
# or: bash setup.sh
chmod -R u+rwX data users votes requests notifications referals history scheduled tmp backups
```

## 3) Webhook

```bash
bash deploy/alwaysdata/set-webhook.sh
```

Or:

`https://api.telegram.org/bot<TOKEN>/setWebhook?url=https://coderdoda.alwaysdata.net/openbudget-vote-bot/hook.php`

## 4) Cron (required)

Alwaysdata panel → **Cron** → add:

```
* * * * * php $HOME/www/openbudget-vote-bot/crone_once.php >> $HOME/www/openbudget-vote-bot/crone.log 2>&1
```

Do **not** run `crone.php` (infinite loop) on Alwaysdata.

## 5) PHP extensions

Panel → Sites → PHP: enable `curl`, `mbstring`, `json`.

## Check

```bash
curl -I https://coderdoda.alwaysdata.net/openbudget-vote-bot/hook.php
# Telegram → /start
```
