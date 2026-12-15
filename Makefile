COMPOSE ?= docker compose
SERVICES ?=
FILE ?=

.PHONY: up up-build pull down log backup restore help

help:
	@echo "make up       - pull the prebuilt app image from GHCR and start the stack"
	@echo "make up-build - build the app image from source and start the stack (development)"
	@echo "make pull     - pull newer images without restarting"
	@echo "make down     - stop and remove containers"
	@echo "make log      - follow logs (SERVICES=app nginx ... optional)"
	@echo "make backup   - create local DB backup (./backups) + Telegram notify if enabled"
	@echo "make restore FILE=backups/sms-....sql.gz  - restore DB (requires confirm)"

up:
	mkdir -p backups
	chmod 777 backups 2>/dev/null || true
	$(COMPOSE) pull app nginx db
	$(COMPOSE) up -d

up-build:
	mkdir -p backups
	chmod 777 backups 2>/dev/null || true
	$(COMPOSE) -f docker-compose.yml -f docker-compose.build.yml up -d --build

pull:
	$(COMPOSE) pull app nginx db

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
