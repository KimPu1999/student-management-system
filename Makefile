.PHONY: setup dev backend frontend website up down logs migrate seed test acceptance security-acceptance lint build check status
setup:
	@test -f .env || cp .env.example .env
	@test -f backend/.env || cp backend/.env.example backend/.env
	@mkdir -p backend/bootstrap/cache backend/storage/framework/{cache/data,sessions,views} backend/storage/logs
	@echo "EDUCORE setup files are ready. Existing environment files were preserved."
dev:
	@$(MAKE) backend
backend:
	@if [ ! -f backend/vendor/autoload.php ]; then echo "Laravel dependencies are missing. Run composer install in backend/ when Packagist is reachable."; exit 2; fi
	@php backend/artisan serve --host=127.0.0.1 --port=8000
frontend:
	@if [ ! -d frontend/node_modules ]; then echo "frontend/node_modules is missing. Run npm ci --prefix frontend."; exit 2; fi
	@npm run dev --prefix frontend -- --host=localhost --port=5173
website:
	@if [ ! -d website/node_modules ]; then echo "website/node_modules is missing. Run npm ci --prefix website."; exit 2; fi
	@npm run dev --prefix website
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
acceptance:
	@php backend/tests/workflow.php
security-acceptance:
	@php backend/tests/security.php
lint:
	@php -l backend/public/index.php
	@php -l backend/routes/console.php
build:
	@npm run typecheck --prefix frontend
	@npm run build --prefix frontend
	@if [ ! -d website/node_modules ]; then echo "Website dependencies are missing. Run npm ci --prefix website."; exit 2; fi
	@npm run build --prefix website
check: lint test
status:
	@php backend/bin/console status

