.PHONY: setup dev up down logs migrate seed test lint build check status
setup:
	@cp -n .env.example .env 2>/dev/null || true
	@echo "EDUCORE setup files are ready. Install app dependencies when network access is available."
dev:
	@php -S 127.0.0.1:8000 -t backend/public backend/public/index.php
up:
	docker compose up -d
down:
	docker compose down
logs:
	docker compose logs -f
migrate:
	@php backend/bin/console migrate
seed:
	@php backend/bin/console seed
test:
	@php backend/tests/run.php
lint:
	@php -l backend/public/index.php
build:
	@echo "Frontend/website builds require npm install; Flutter requires the Flutter SDK."
check: lint test
status:
	@php backend/bin/console status

