# EDUCORE recovery report

Date: 2026-12-13 (Asia/Yangon)

## Executive result

Development status: **GO for the recovered core**. Composer dependencies are installed from the configured mirror, the real Laravel runtime boots, migrations apply to an isolated disposable PostgreSQL cluster, Sanctum authentication works, tenant-scoped student CRUD works, and both web builds pass.

Production status: **NO-GO**. The production database/credentials are not configured here, the full Phase 01–30 enterprise surface is not implemented, Flutter cannot be compiled on this machine, and browser-level regression evidence is still outstanding.

No database reset, destructive migration, secret overwrite, or existing application deletion was performed.

## Evidence-backed gate matrix

| Gate | Status | Evidence |
|---|---|---|
| Composer dependencies | Passed | `composer validate`, `composer check-platform-reqs`, real `composer.lock`, and `vendor/` pass. Composer used the configured Aliyun mirror because Packagist DNS was unavailable. |
| Laravel HTTP boot | Passed | `php artisan --version`, `about`, `route:list`, `optimize:clear`, and the real HTTP kernel pass on Laravel 11.44.7. |
| PostgreSQL | Passed for disposable verification | A new cluster at `/private/tmp/educore-pg-recovery` was started on a Unix socket/port 55432; existing databases were not modified. |
| Admin account | Passed | `educore:admin` created an active verified administrator and workspace, then a second run preserved the password and reported idempotent verification. |
| Admin login | Passed | Bearer-token login and Sanctum session-cookie login both returned 200; `/auth/me` returned the authenticated user and workspace membership. |
| Protected dashboard | Passed for recovered core | Tenant-scoped dashboard returned 200 with live student/branch counts and explicit nulls for not-yet-migrated modules. |
| Public website | Passed | `npm run build --prefix website` generated 13 static routes successfully. |
| API-backed CRUD | Passed for recovered core | Student list/create/update/archive and cross-tenant denial passed; public contact returned 201 against disposable PostgreSQL. |
| Phase 01–30 | Partially implemented | The matrix below distinguishes runtime-verified core recovery from SQL contracts and unimplemented enterprise modules. |

## Changes made

- Repaired `Makefile` targets for `setup`, `backend`, `frontend`, `website`, `dev`, `build`, `check`, and safe environment initialization.
- Changed native-development examples to avoid requiring Redis or Docker: file cache, database queue, file sessions, and local PostgreSQL defaults.
- Added a repeatable Laravel migration for the core users/auth token/reset-token schema, including fields required by the login controller.
- Configured UUID identity behavior on `App\\Models\\User`.
- Added `php artisan educore:admin` for secure, idempotent administrator creation. New passwords require at least 12 characters; existing passwords are never overwritten.
- Added tenant-scoped student CRUD and API-backed dashboard metrics with an explicit `X-Tenant-Id` membership check.
- Added Sanctum session login for the web app and a separate bearer-token endpoint for mobile clients.
- Added a rate-limited, validated public contact API backed by a PostgreSQL table and connected the Next.js contact form to it.
- Added reusable public-site navigation and About, Schools, Academics, Admissions, Contact, portal, Privacy, and Terms routes.
- Replaced the mobile placeholder navigation with secure-token login, `/auth/me` workspace discovery, secure storage, workspace selection, logout, and student portal shell flows using the existing Flutter dependencies.
- Added Composer lock/vendor recovery, framework-table/core-domain migrations, disposable PostgreSQL verification, and a real Laravel-kernel smoke suite.
- Fixed UUID Sanctum token relationships and trusted tenant assignment for student/branch writes.

## Verified commands

Passed:

```text
composer validate --no-check-publish --no-interaction
php -l backend/public/index.php
php -l backend/routes/console.php
php -l backend/database/migrations/2026_12_13_000001_align_core_auth_schema.php
make lint
make test
frontend: npm run typecheck
frontend: npm run build
npm run build --prefix website
composer check-platform-reqs
```

The smoke suite now exercises the real Laravel HTTP kernel without binding a port or writing business data. It passed health, readiness, public config, protected-resource authentication, request validation, and public-contact validation.

Runtime HTTP verification against the disposable database passed: readiness 200; token and session login 200; `/auth/me` 200; dashboard 200; student list/create/update/archive 200/201; cross-tenant access 403; and public contact 201. With the database offline, readiness truthfully returned 503/`NOT_READY`.

## Administrator instructions after dependencies are available

```bash
cd backend
composer install --prefer-dist
cp -n .env.example .env
php artisan key:generate
php artisan migrate
php artisan educore:admin admin@example.com --name="EDUCORE Administrator" --school="EDUCORE Demo School"
php artisan serve --host=127.0.0.1 --port=8000
```

Admin login URL: `http://localhost:5173/#login`.

API health URL: `http://127.0.0.1:8000/api/v1/health`.

Readiness URL: `http://127.0.0.1:8000/api/v1/readiness`.

## Remaining blockers

1. Point the recovered backend at the intended non-disposable PostgreSQL instance and run a reviewed production migration plan; no production database was touched during recovery.
2. Implement and test the missing domain controllers, policies, resources, validation, migrations, and frontend workflows before treating any Phase 01–30 report as complete.
3. Run browser, financial-integrity, full tenant-isolation, mobile-contract, and security regression tests against a disposable non-production database.
4. Install Flutter/Dart to compile and analyze the updated mobile client; the toolchain is not installed on this machine.

## Modified/created files

- `.env.example`
- `Makefile`
- `backend/.env.example`
- `backend/app/Models/User.php`
- `backend/routes/console.php`
- `backend/app/Http/Controllers/Api/DashboardController.php`
- `backend/app/Http/Controllers/Api/StudentController.php`
- `backend/app/Http/Middleware/ResolveTenant.php`
- `backend/app/Models/{Tenant,Branch,Student}.php`
- `backend/database/migrations/2026_12_13_00000{2,3}_*.php`
- `frontend/src/main.tsx`
- `frontend/src/styles.css`
- `frontend/vite.config.ts`
- `mobile/lib/main.dart`
- `docs/phase-verification-matrix.md`
- `backend/database/migrations/2026_12_13_000001_align_core_auth_schema.php`

Removed obsolete files: none.

Screenshots: not captured because the full backend and website could not be started; no screenshot is represented as a successful runtime proof.
