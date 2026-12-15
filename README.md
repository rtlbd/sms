# SMS Gateway

Private Docker stack for the RTLBD SMS gateway  
Repo: https://github.com/rtlbd/sms

## 1-minute setup

```bash
git clone https://github.com/rtlbd/sms.git
cd sms
cp .env.example .env
# Fill in the REQUIRED secrets (the stack refuses to start with defaults):
sed -i "s/^APP_SECRET_KEY=.*/APP_SECRET_KEY=$(openssl rand -hex 32)/" .env
sed -i "s/^DB_PASS=.*/DB_PASS=$(openssl rand -hex 24)/" .env
sed -i "s/^MYSQL_ROOT_PASSWORD=.*/MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)/" .env
# TLS: put certs/fullchain.pem and certs/privkey.pem in place (not committed).
# nginx runs as non-root (UID 101), so it must be able to read the key:
sudo chgrp 101 certs/privkey.pem && sudo chmod 640 certs/privkey.pem
make up
```

`.env` and `certs/` are git-ignored and must be created on each server.

| URL | |
|-----|---|
| App | https://sms.rtlbd.com |
| Health | https://sms.rtlbd.com/health |
| phpMyAdmin | https://sms.rtlbd.com/phpmyadmin/ (only when started, see below) |
| API docs | https://sms.rtlbd.com/api.php |

Local without DNS:

```bash
curl -fsSk --resolve sms.rtlbd.com:443:127.0.0.1 https://sms.rtlbd.com/health
```

## Make shortcuts

| Command | |
|---------|---|
| `make up` | Pull the prebuilt image from GHCR and start (no build on the server) |
| `make up-build` | Build the app image from source and start (development) |
| `make pull` | Pull newer images without restarting |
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
2. **Secrets** — `DB_PASS`, `MYSQL_ROOT_PASSWORD`, `APP_SECRET_KEY` are required. The app container exits if `APP_SECRET_KEY` is empty, a default, or shorter than 32 characters. Never reuse the values from `.env.example` or CI.
3. **Public URL** — keep:
   ```env
   PMA_ABSOLUTE_URI=https://sms.rtlbd.com/phpmyadmin/
   ```
4. **DB import (required on a new server)** — the repo does not ship the full schema. Drop your production `.sql` dump into `docker/mysql/init/` before the first start (runs only on an empty volume), or restore one with `make restore`.
5. `make up`

## phpMyAdmin login

phpMyAdmin is **off by default** (it is a public database login page). Start it only while you need it, then stop it:

```bash
docker compose --profile tools up -d phpmyadmin
docker compose stop phpmyadmin
```

Cookie auth at `/phpmyadmin/`. Use `.env` DB credentials:

- User `app_cloudsms` / password `DB_PASS`
- or `root` / `MYSQL_ROOT_PASSWORD`

## Requirements

- Docker + Compose v2  
- Make  
- Ports `80`/tcp, `443`/tcp and `443`/udp free on the host, and **UDP 443 open in the firewall / cloud security group** (HTTP/3)
- Certs: `certs/fullchain.pem` + `certs/privkey.pem` (not in the repo; must cover `sms.rtlbd.com` or `*.rtlbd.com`)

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
| `nginx` | `imzami/nginx` — TLS, HTTP/2 + HTTP/3 (QUIC), Brotli, rate limits, reverse proxy (non-root) |
| `app` | PHP 8.4 + Apache — prebuilt image `ghcr.io/rtlbd/sms` |
| `db` | MariaDB 11.8 |
| `cron` | Periodic `cron.php` / subscriptions |
| `phpmyadmin` | UI at `/phpmyadmin/` (profile `tools`, off by default) |

```bash
docker compose ps
docker compose restart nginx
docker compose down -v   # wipe DB + uploads — destructive
```

## HTTP/3 (QUIC)

nginx serves HTTP/1.1 and HTTP/2 on TCP 443 and HTTP/3 on UDP 443, and advertises it with `Alt-Svc: h3=":443"`. Browsers connect over TCP first, then switch to HTTP/3 on later requests.

- If UDP 443 is blocked anywhere (firewall, cloud security group), everything keeps working over HTTP/2 — just without QUIC.
- If you publish HTTPS on a port other than 443, the `Alt-Svc` port no longer matches and browsers simply stay on HTTP/2.
- Check from outside: `curl -sI https://sms.rtlbd.com | grep -i alt-svc`, or https://http3check.net.

## Prebuilt image (GHCR)

The server does not build anything: CI builds the app image (amd64 + arm64) and publishes it to GitHub Container Registry. `app` and `cron` use the same image.

| Tag | Published when | Use for |
|-----|----------------|---------|
| `1.2.3` | Release `v1.2.3` | **Production** (pin this) |
| `1.2` | Newest `v1.2.x` release | Production, auto patch updates |
| `latest` | Newest **release** | Quick start |
| `1.3.0-rc.1` | Pre-release tag `v1.3.0-rc.1` | Staging (never becomes `latest`) |
| `main` | Every push to `main` (unreleased) | Staging / testing only |
| `sha-1a2b3c4` | Every build | Exact commit, rollback |

```env
# .env
SMS_IMAGE_TAG=1.2.3
```

```bash
make up                        # pulls the tag from .env and restarts what changed
```

**Roll back:** set `SMS_IMAGE_TAG` to the previous tag and run `make up` again (no rebuild).

**Release** (from `main`, after the PR is merged and CI is green):

```bash
git switch main && git pull
git tag -a v1.2.3 -m "v1.2.3"
git push origin v1.2.3
```

Or on GitHub: **Releases → Draft a new release → Choose a tag → `v1.2.3` (create on `main`) → Publish**. Either way the *Docker image* workflow publishes `1.2.3`, `1.2` and `latest` (about a minute). A tag whose commit is not on `main` is rejected.

**Private package:** if the package is private, log in once on the server with a token that has `read:packages`:

```bash
echo "$GHCR_TOKEN" | docker login ghcr.io -u <github-user> --password-stdin
```

Or make it public: GitHub → rtlbd → Packages → `sms` → Package settings → Change visibility → Public (the image contains no secrets; config comes from `.env` at runtime).

**Build from source instead** (development, or a server without registry access): `make up-build`.

## Contributing

All changes go through a pull request into `main`: see [CONTRIBUTING.md](CONTRIBUTING.md) (branches, commits, checks, merging) and [CODE_REVIEW.md](CODE_REVIEW.md) (review standards). Branch protection for `main` has to be enabled once by an admin: [docs/BRANCH_PROTECTION.md](docs/BRANCH_PROTECTION.md).
