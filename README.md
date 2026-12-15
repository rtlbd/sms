# SMS Gateway

Private Docker stack for the RTLBD SMS gateway  
Repo: https://github.com/zamibd/sms

## 1-minute setup

```bash
git clone https://github.com/zamibd/sms.git
cd sms
make up
```

That uses the committed `.env` and TLS files in `certs/`.

| URL | |
|-----|---|
| App | https://sms.rtlbd.com |
| Health | https://sms.rtlbd.com/health |
| phpMyAdmin | https://sms.rtlbd.com/phpmyadmin/ |
| API docs | https://sms.rtlbd.com/api.php |

Local without DNS:

```bash
curl -fsSk --resolve sms.rtlbd.com:443:127.0.0.1 https://sms.rtlbd.com/health
```

## Make shortcuts

| Command | |
|---------|---|
| `make up` | Build & start (`docker compose up -d --build`) |
| `make down` | Stop containers |
| `make log` | Follow logs (`make log SERVICES=app nginx`) |
| `make backup` | Create local DB backup in `./backups` (+ Telegram if enabled) |
| `make restore FILE=backups/sms-….sql.gz` | Restore DB (prompts for `RESTORE`) |

## Backups

Local dumps land in `./backups/` (mounted into app + cron).

- **Admin UI:** sidebar → **Backups** (create / download / upload / restore / delete)
- **Settings:** nightly schedule hour, retention count, Telegram backup event + optional file attach
- **CLI:** `make backup` / `make restore FILE=...`
- Restore overwrites the live database — type `RESTORE` to confirm

## Before first production boot

1. **DNS** — point `sms.rtlbd.com` A/AAAA to this server  
2. **Secrets** — edit `.env` if needed (`DB_PASS`, `MYSQL_ROOT_PASSWORD`, `APP_SECRET_KEY`)  
3. **Public URL** — keep:
   ```env
   PMA_ABSOLUTE_URI=https://sms.rtlbd.com/phpmyadmin/
   ```
4. **DB import (optional)** — drop a `.sql` into `docker/mysql/init/` (runs only on empty volume)  
5. `make up`

## phpMyAdmin login

Cookie auth at `/phpmyadmin/`. Use `.env` DB credentials:

- User `app_cloudsms` / password `DB_PASS`
- or `root` / `MYSQL_ROOT_PASSWORD`

## Requirements

- Docker + Compose v2  
- Make  
- Ports `80` and `443` free on the host  
- Certs: `certs/fullchain.pem` + `certs/privkey.pem` (already in repo; must cover `sms.rtlbd.com` or `*.rtlbd.com`)

## Database notes

MariaDB is internal-only (not published on the host).

```bash
# Shell into DB
docker compose exec db mariadb -u app_cloudsms -p

# Optional: publish 3306 for local GUI clients
docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d
```

## MimSMS pending fallback

If a send stays `Pending` because the Android device is offline, cron can auto-send via [MimSMS API V2](https://www.mimsms.com/mimsms-api-v2-release) after N seconds.

In `.env`:

```env
MIM_FALLBACK_ENABLED=1
MIM_FALLBACK_AFTER_SECONDS=60
MIM_USER_NAME=your@email.com
MIM_API_KEY=your_api_key
MIM_SENDER_ID=YourSender
MIM_TRANSACTION_TYPE=T
MIM_CAMPAIGN_NAME=SMSGateway
```

Whitelist your **server public IP** in the MimSMS panel (Utility → Developer / IP whitelist), then `make up`. Without that, MimSMS returns `IP Black List` after the request validates.

Failover covers:
1. **Pending** SMS aged past `MIM_FALLBACK_AFTER_SECONDS` while the device is offline
2. **Queued** SMS the phone claimed but never reported Sent/Delivered (orphans) under the same age/offline rules
3. **DLR polling** via `/api/V2/DlrApi` for MimSMS `Sent` messages (`resultCode` starts with `MIM:`) → `Delivered` or `Failed`

## API smoke

```bash
curl -fsSk -X POST https://sms.rtlbd.com/services/read-messages.php \
  -d 'key=YOUR_API_KEY' \
  -d 'q=SEARCH'
```

## Stack

| Service | Role |
|---------|------|
| `nginx` | TLS, rate limits, reverse proxy |
| `app` | PHP 8.4 + Apache |
| `db` | MariaDB 11.8 |
| `cron` | Periodic `cron.php` / subscriptions |
| `phpmyadmin` | UI at `/phpmyadmin/` |

```bash
docker compose ps
docker compose restart nginx
docker compose down -v   # wipe DB + uploads — destructive
```
