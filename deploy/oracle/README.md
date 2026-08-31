# Oracle Cloud Free — OpenBudget Vote Bot

Botni 24/7 ishlatish uchun Always Free VPS.

## Faqat OPB proxy (Alwaysdata + Oracle)

Bot **Alwaysdata**da qoladi, Oracle faqat `openbudget.uz` API uchun proxy (`opb.php`).

1. Oracle VM oching (Ubuntu 22.04, port **80** ochiq).
2. Bir buyruq (noutbukdan):

```bash
cd /home/kaizen/openbudget-vote-bot
SSHPASS='Alwaysdata_parol' ./deploy/oracle/bootstrap-opb-to-alwaysdata.sh ubuntu@ORACLE_PUBLIC_IP ~/.ssh/oracle_key
```

Skript Oracle’ga `opb.php` o‘rnatadi, test qiladi, Alwaysdata `.env` da `OPB_PROXY_URL` / `OPB_PROXY_SECRET` yangilaydi.

Qo‘lda (Oracle serverda):

```bash
cd ~/opb-proxy-setup && sudo ./deploy/oracle/install-opb-proxy.sh
# chiqadigan URL va SECRET ni Alwaysdata .env ga yozing
```

**502 xato** = eski cloudflared tunnel o‘chgan. Oracle proxy yoki yangi tunnel kerak.

## 1) Oracle akkaunt va VM

1. https://cloud.oracle.com — ro‘yxatdan o‘ting (karta so‘raydi, odatda pullik olmaydi).
2. **Create a VM instance**:
   - Image: **Canonical Ubuntu 22.04** (ARM yoki x86)
   - Shape: **VM.Standard.A1.Flex** (Ampere) — 1–2 OCPU, 6–12 GB RAM (Always Free)
   - yoki **VM.Standard.E2.1.Micro** (AMD) — kichikroq, lekin Free
3. SSH key qo‘shing, **Create**.
4. **Public IP** ni yozib qo‘ying.
5. Networking → VCN → Security List → Ingress rules:
   - TCP **22** (SSH)
   - TCP **80** (HTTP)
   - TCP **443** (HTTPS)

## 2) Serverga ulanish

```bash
ssh -i ~/.ssh/oracle_key ubuntu@PUBLIC_IP
```

## 3) Kodni yuklash

Noutbukdan:

```bash
cd /home/kaizen/openbudget-vote-bot
rsync -avz --exclude '.git' --exclude 'cloudflared' --exclude 'tmp' --exclude 'backups' \
  -e "ssh -i ~/.ssh/oracle_key" \
  ./ ubuntu@PUBLIC_IP:~/openbudget-vote-bot/
```

Yoki serverda:

```bash
git clone YOUR_REPO_URL ~/openbudget-vote-bot
```

## 4) O‘rnatish (serverda)

```bash
cd ~/openbudget-vote-bot
chmod +x deploy/oracle/*.sh
sudo ./deploy/oracle/install.sh
```

Skript:
- PHP 8.1 + nginx + certbot o‘rnatadi
- loyihani `/var/www/openbudget-vote-bot` ga ko‘chiradi
- `crone.php` uchun systemd service yoqadi
- firewallda 80/443 ochadi

## 5) Domen va SSL

IP bilan HTTPS qiyin — **tekin domen** oling (DuckDNS, Freenom o‘xshash) yoki mavjud domen.

DNS A-record → Oracle public IP.

So‘ng:

```bash
sudo ./deploy/oracle/setup-ssl.sh your-domain.com
```

## 6) .env va webhook

```bash
sudo nano /var/www/openbudget-vote-bot/.env
# BOT_TOKEN, OWNER_ID, PROJECT_ID, WEBHOOK_URL=https://your-domain.com

sudo ./deploy/oracle/configure.sh
sudo ./deploy/oracle/set-webhook.sh
```

## 7) Tekshirish

```bash
sudo systemctl status openbudget-crone
curl -I https://your-domain.com/hook.php
# Telegramga /start yuboring
```

## Foydali buyruqlar

```bash
sudo systemctl restart openbudget-crone
sudo systemctl restart nginx
sudo journalctl -u openbudget-crone -f
sudo tail -f /var/log/nginx/error.log
```

## Muhim

- Oracle VM **o‘chib qolmasin** deb Always Free limit ichida qoling.
- Uzbekistan’dan farqli o‘laroq, Oracle (US/EU/Asia) dan Telegram API odatda ochiq — cloudflared shart emas.
- Backup: `/admin` → 💾 Backup yoki serverda `tar` qiling.
