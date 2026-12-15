.PHONY: setup dev backend frontend website queue up down logs migrate seed test acceptance security-acceptance web-auth-acceptance lint build check status backup restore-verify
setup:
	@test -f .env || cp .env.example .env
	@test -f backend/.env || cp backend/.env.example backend/.env
	@if [ ! -f backend/vendor/autoload.php ]; then command -v composer >/dev/null 2>&1 || { echo "Composer is required to install Laravel dependencies."; exit 2; }; composer install --working-dir=backend --no-interaction --prefer-dist; fi
	@if [ ! -d frontend/node_modules ]; then command -v npm >/dev/null 2>&1 || { echo "npm is required to install frontend dependencies."; exit 2; }; npm ci --prefix frontend; fi
	@if [ ! -d website/node_modules ]; then command -v npm >/dev/null 2>&1 || { echo "npm is required to install website dependencies."; exit 2; }; npm ci --prefix website; fi
	@mkdir -p backend/bootstrap/cache backend/storage/framework/{cache/data,sessions,views} backend/storage/logs
	@echo "EDUCORE setup files are ready. Existing environment files were preserved."
dev:
	@$(MAKE) -j4 backend frontend website queue
backend:
	@if [ ! -f backend/vendor/autoload.php ]; then echo "Laravel dependencies are missing. Run composer install in backend/ when Packagist is reachable."; exit 2; fi
	@php backend/artisan serve --host=127.0.0.1 --port=8000
frontend:
	@if [ ! -d frontend/node_modules ]; then echo "frontend/node_modules is missing. Run npm ci --prefix frontend."; exit 2; fi
	@npm run dev --prefix frontend -- --host=localhost --port=5173
website:
	@if [ ! -d website/node_modules ]; then echo "website/node_modules is missing. Run npm ci --prefix website."; exit 2; fi
	@npm run dev --prefix website
queue:
	@if [ ! -f backend/vendor/autoload.php ]; then echo "Laravel dependencies are missing. Run composer install in backend/ when Packagist is reachable."; exit 2; fi
	@php backend/artisan queue:work --tries=1
up:
	docker compose up -d
down:
	docker compose down
logs:
	docker compose logs -f
migrate:
	@if [ ! -f backend/vendor/autoload.php ]; then echo "Laravel dependencies are missing. Run composer install in backend/ when Packagist is reachable."; exit 2; fi
	@php backend/artisan migrate --force
seed:
	@if [ ! -f backend/vendor/autoload.php ]; then echo "Laravel dependencies are missing. Run composer install in backend/ when Packagist is reachable."; exit 2; fi
	@php backend/artisan db:seed --force
test:
	@php backend/tests/run.php
	@if [ ! -d frontend/node_modules ]; then echo "frontend/node_modules is missing. Run make setup."; exit 2; fi
	@npm run test --prefix frontend
	@npm run typecheck --prefix frontend
acceptance:
	@php backend/tests/workflow.php
	@php backend/tests/persistence.php
	@php backend/tests/admin-command.php
	@php backend/tests/web-auth.php
	@php backend/tests/platform-recovery.php
web-auth-acceptance:
	@php backend/tests/web-auth.php
security-acceptance:
	@php backend/tests/security.php
lint:
	@php -l backend/public/index.php
	@php -l backend/routes/console.php
	@php -l backend/app/Http/Controllers/Api/ModuleController.php
	@php -l backend/app/Http/Controllers/Api/AuthController.php
	@php -l backend/app/Http/Controllers/Api/DashboardController.php
	@php -l backend/app/Http/Controllers/Api/StudentController.php
	@php -l backend/app/Http/Controllers/Api/WorkflowController.php
	@php -l backend/app/Http/Middleware/ResolveTenant.php
	@php -l backend/app/Http/Middleware/AuthorizeTenantAction.php
	@php -l backend/app/Http/Middleware/RequirePlatformAdmin.php
	@php -l backend/app/Http/Controllers/Api/PlatformController.php
	@php -l backend/database/migrations/2026_12_14_000009_scope_contact_messages.php
	@php -l backend/database/migrations/2026_12_14_000010_create_student_portal_account_links.php
	@php -l backend/database/migrations/2026_12_14_000011_add_personal_access_token_expiry.php
	@php -l backend/database/migrations/2026_12_14_000012_create_user_invitations.php
	@php -l backend/database/migrations/2026_12_14_000013_complete_user_invitation_columns.php
	@php -l backend/database/migrations/2026_12_14_000014_add_user_invitation_updated_at.php
	@php -l backend/database/migrations/2026_12_14_000015_allow_platform_role_assignments.php
	@php -l backend/database/migrations/2026_12_15_000016_add_school_dashboard_permission.php
	@php -l backend/tests/workflow.php
	@php -l backend/tests/persistence.php
	@php -l backend/tests/admin-command.php
	@php -l backend/tests/web-auth.php
	@php -l backend/tests/platform-recovery.php
build:
	@npm run typecheck --prefix frontend
	@npm run build --prefix frontend
	@if [ ! -d website/node_modules ]; then echo "Website dependencies are missing. Run npm ci --prefix website."; exit 2; fi
	@npm run build --prefix website
check: lint test
status:
	@if [ -f backend/vendor/autoload.php ]; then php backend/artisan about; else php backend/bin/console status; fi
backup:
	@deploy/scripts/backup-database.sh
restore-verify:
	@deploy/scripts/verify-backup-restore.sh

