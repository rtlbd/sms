COMPOSE ?= docker compose
SERVICES ?=
FILE ?=

.PHONY: up down log backup restore help

help:
	@echo "make up       - start stack (detached)"
	@echo "make down     - stop and remove containers"
	@echo "make log      - follow logs (SERVICES=app nginx ... optional)"
	@echo "make backup   - create local DB backup (./backups) + Telegram notify if enabled"
	@echo "make restore FILE=backups/sms-....sql.gz  - restore DB (requires confirm)"

up:
	mkdir -p backups
	chmod 777 backups 2>/dev/null || true
	$(COMPOSE) up -d --build

down:
	$(COMPOSE) down

log:
	$(COMPOSE) logs -f --tail=200 $(SERVICES)

backup:
	mkdir -p backups
	chmod 777 backups 2>/dev/null || true
	$(COMPOSE) exec -T app php /var/www/html/docker/cli-backup.php

restore:
	@if [ -z "$(FILE)" ]; then echo "Usage: make restore FILE=backups/sms-YYYYMMDD-HHMMSS.sql.gz"; exit 1; fi
	@echo "WARNING: This will overwrite the database with $(FILE)"
	@printf "Type RESTORE to continue: " && read confirm && \
	$(COMPOSE) exec -T app php /var/www/html/docker/cli-restore.php "$$(basename "$(FILE)")" "$$confirm"
