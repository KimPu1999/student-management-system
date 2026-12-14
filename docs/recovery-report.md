# EDUCORE recovery report

Date: 2026-12-14 (Asia/Yangon)

## Executive result

Development status: **GO for the recovered core and integrated table-backed enterprise baseline**. Composer dependencies are installed from the configured mirror, the real Laravel runtime boots, the additive Phase 01–27 SQL contracts apply to an isolated disposable PostgreSQL cluster, Sanctum authentication/security endpoints work, tenant-scoped module browsing works, and both web builds pass.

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
| Protected dashboard | Passed for recovered core | Tenant-scoped dashboard returned 200 with live student/branch counts, attendance rate, academic performance, notification/calendar data, examination sessions, enrollment trend, finance trend, and explicit nulls for unavailable modules. |
| Public website | Passed | `npm run build --prefix website` generated 26 routes, including login, email verification, MFA, password recovery, public content collections, online admissions, and dynamic CMS pages. |
| API-backed CRUD | Passed for recovered core | Student list/create/update/archive and cross-tenant denial passed; public contact returned 201 against disposable PostgreSQL. |
| Enterprise module baseline | Passed for integrated baseline | Additive migration applied the existing phase SQL contracts; whitelisted module catalog/API and admin navigation expose real tables with tenant scoping. |
| Cross-module acceptance workflow | Passed on disposable tenant | `make acceptance` exercises real branch, teacher/guardian/student setup, guardian relationship approval/history/access grants/account link and safeguarding, HR attendance/leave/salary/tax/payroll, clinic visit/health profile/medication, transport assignment/trip dispatch/boarding/GPS/drop-off/handover/ETA/maintenance/fees, inventory purchase order/goods receipt/stock movement/balance projection, fixed asset registration/depreciation/disposal, library borrow/renew/return/reservation/fine assessment, hostel allocation/roll-call/incident/handover/emergency muster/fees, academics/timetable, enrollment, attendance, examination/result, transcript/certificate issuance, LMS course/lesson/enrollment/progress and quiz publication/attempt/evaluation/result publication, assignment publication/submission/evaluation, invoice/discount/scholarship/payment/refund/accounting report with balanced journals and report totals, student transfer request/approval, dashboard/executive analytics, CMS, announcement publication, notification inbox/read state, announcement acknowledgement, direct messaging/retrieval, moderation report/evidence, queued notification campaign, portal overview/service request, public admissions, admission review/approval/student conversion, unauthorized access, logout, token revocation, and tenant isolation. |
| MFA/security acceptance | Passed on disposable account | `make security-acceptance` exercises TOTP setup/confirmation, MFA-required mobile login, challenge verification, security/profile/login-history APIs, and cleanup. |
| RBAC boundary | Passed on disposable tenant | Super Administrator access succeeds; a tenant member without a role is denied with `PERMISSION_DENIED` HTTP 403. |
| Phase 01–30 | Partially implemented | [phase-30-actual-audit.md](./phase-30-actual-audit.md) distinguishes runtime-verified baselines from incomplete domain workflows. |

## Changes made

- Repaired `Makefile` targets for `setup`, `backend`, `frontend`, `website`, `dev`, `build`, `check`, and safe environment initialization.
- Changed native-development examples to avoid requiring Redis or Docker: file cache, database queue, file sessions, and local PostgreSQL defaults.
- Added a repeatable Laravel migration for the core users/auth token/reset-token schema, including fields required by the login controller.
- Configured UUID identity behavior on `App\\Models\\User`.
- Added `php artisan educore:admin` for secure, idempotent administrator creation. New passwords require at least 12 characters; existing passwords are never overwritten.
- Added tenant-scoped student CRUD and API-backed dashboard metrics with an explicit `X-Tenant-Id` membership check.
- Added a data-preserving additive migration that applies the repository’s existing Phase 01–27 SQL contracts without resetting data; repaired three source-contract defects that prevented migration (guardian constraint closure, attendance policy uniqueness, and missing timestamp columns used by indexes).
- Added a whitelist-driven module catalog/API and an authenticated responsive admin shell covering the enterprise navigation groups. Module writes are tenant-scoped and archive rather than delete where the table supports status.
- Added server-side module pagination, sorting, status filtering, tenant-scoped CSV export, and visible unavailable/read-only states in the admin workspace.
- Added explicit transactional workflow endpoints for academic setup, enrollment, attendance marking, examination registration, result/GPA calculation, invoices, payments/receipts/double-entry journals, CMS publication, public admissions, and admission review/approval/student conversion.
- Added explicit transactional workflow endpoints for employee attendance/leave, salary structure/benefit assignment, payroll tax policy calculation, payroll calculation/payment, health profiles/medication authorization/administration, timetable drafting/publication/lesson occurrences, fixed-asset registration/depreciation/disposal, clinic visits/incidents, transport route/subscription/assignment/trip dispatch/boarding/GPS/drop-off/guardian handover/ETA/maintenance/fee billing, inventory purchase orders/goods receipts/stock movements/balance projections, library borrow/renew/return/reservation/fine assessment, and hostel bed allocation/roll-call/incident/guardian handover/emergency muster/fee billing.
- Extended the authenticated guardian workflow with workspace-user account linking and safeguarding records for custody authority, access restrictions, and branch-scoped pickup authorizations; consent versioning, document verification, and full parent portal workflows remain deferred.
- Added question-bank-backed LMS quiz publication, student attempts, answer submission, answer-key evaluation, and result publication with tenant-scoped persistence.
- Added explicit communication and portal workflows for announcement publication, tenant recipient materialization, notification inbox/read state, announcement acknowledgement, direct messages, moderation evidence, queued notification campaigns, portal overview/access events, and portal service requests; recipient and notification writes honor the database idempotency constraints.
- Added LMS enrollment/progress and assignment publication/submission/evaluation workflows, plus transcript generation and certificate issuance with sequence-safe numbers and hashed verification tokens.
- Added student transfer approval and refund request/approval workflows; approved refunds restore invoice balances and post balanced reversal journals.
- Added transactional finance discount application and scholarship award/allocation workflows; both recalculate invoice totals/balances and are covered by disposable acceptance assertions.
- Added tenant-scoped executive analytics over transactional tables with privacy scope, deterministic risk insights, and explicit external-provider state.
- Added direct conversation/message send and retrieval with active tenant-member checks, client idempotency, ordered sequences, and read cursors.
- Added role-aware tenant middleware and idempotent Super Administrator provisioning; unprivileged tenant members are denied on module/workflow routes.
- Added explicit profile/password, signed email-verification, TOTP MFA, recovery-code, login-history, challenge, and session-management APIs plus authenticated admin Profile/Security views.
- Added Sanctum session login for the web app and a separate bearer-token endpoint for mobile clients.
- Added generic password-recovery, security-status, session-listing, and token-revocation endpoints; full MFA and production mail-provider integration are not claimed.
- Added a rate-limited, validated public contact API backed by a PostgreSQL table and connected the Next.js contact form to it.
- Added reusable public-site navigation and About, Schools, Academics, Admissions, Contact, portal, Privacy, and Terms routes.
- Added public Courses, News, Events, Announcements, FAQ, online application, and dynamic published-CMS routes backed by Laravel public APIs.
- Replaced the mobile placeholder navigation with secure-token login, `/auth/me` workspace discovery, secure storage, workspace selection, logout, and student portal shell flows using the existing Flutter dependencies.
- Extended the mobile shell with selected-tenant persistence, live module-backed portal cards for student/teacher/guardian flows, MFA challenge handling, role-aware portal routing, profile/settings routes, and secure logout. Flutter compilation remains unavailable here.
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
DB_HOST=/private/tmp/educore-pg-socket DB_PORT=55432 make check

# Opt-in against a disposable tenant/database; this creates acceptance fixtures.
DB_HOST=/private/tmp/educore-pg-socket DB_PORT=55432 \
EDUCORE_ACCEPTANCE_EMAIL=... EDUCORE_ACCEPTANCE_PASSWORD=... \
EDUCORE_ACCEPTANCE_TENANT=... EDUCORE_ACCEPTANCE_BRANCH=... \
make acceptance

# Opt-in against the same disposable account; enables and then disables MFA.
DB_HOST=/private/tmp/educore-pg-socket DB_PORT=55432 \
EDUCORE_SECURITY_EMAIL=... EDUCORE_SECURITY_PASSWORD=... \
make security-acceptance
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

Admin login URL: `http://localhost:5173/#login` or the public website `/login` route.

API health URL: `http://127.0.0.1:8000/api/v1/health`.

Readiness URL: `http://127.0.0.1:8000/api/v1/readiness`.

## Remaining blockers

1. Point the recovered backend at the intended non-disposable PostgreSQL instance and run a reviewed production migration plan; no production database was touched during recovery.
2. Implement and test the missing domain controllers, policies, resources, validation, approval workflows, reports, exports, and frontend workflows before treating any Phase 01–30 report as complete.
3. Run browser, financial-integrity, full tenant-isolation, mobile-contract, and security regression tests against a disposable non-production database.
4. Install Flutter/Dart to compile and analyze the updated mobile client; the toolchain is not installed on this machine.

## Modified/created files

- `.env.example`
- `Makefile`
- `backend/.env.example`
- `backend/app/Models/User.php`
- `backend/routes/console.php`
- `backend/app/Http/Controllers/Api/DashboardController.php`
- `backend/app/Http/Controllers/Api/AuthController.php`
- `backend/app/Http/Controllers/Api/ModuleController.php`
- `backend/config/modules.php`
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
- `backend/database/migrations/2026_12_13_000005_integrate_phase_contracts.php`
- `docs/phase-30-actual-audit.md`

Removed obsolete files: none.

Screenshots: not captured because the full backend and website could not be started; no screenshot is represented as a successful runtime proof.
