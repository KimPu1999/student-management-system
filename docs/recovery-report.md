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
| Admin account | Passed | `educore:admin` created an active verified administrator and workspace, then a second run preserved the password and reported idempotent verification; the opt-in acceptance command also exercised `educore:admin:create` and verified the new user, workspace, membership, Super Administrator assignment, and password hash. |
| Admin login | Passed | Bearer-token login and Sanctum session-cookie login both returned 200; `/auth/me` returned the authenticated user and workspace membership. |
| Stateful web auth/MFA/logout | Passed on disposable account | `backend/tests/web-auth.php` passed CSRF cookie acquisition, browser session login, `/auth/me`, web MFA challenge/verification, authenticated session, logout, post-logout 401 denial, and bearer-token MFA cleanup. |
| Protected dashboard | Passed for recovered core | Tenant-scoped dashboard returned 200 with live student/branch counts, attendance rate, academic performance, notification/calendar data, examination sessions, enrollment trend, finance trend, and role-filtered API-backed quick actions that open live module workspaces; read-only roles receive no write actions and unavailable values remain explicit nulls. |
| Public website | Passed | `npm run build --prefix website` generated 29 routes, including invitation registration, login, email verification, MFA, password recovery, public content collections, online admissions, certificate/admit-card verification, dynamic CMS pages, and operational Privacy/Terms pages. |
| API-backed CRUD | Passed for recovered core | Student list/create/update/archive and cross-tenant denial passed; public contact returned 201 against disposable PostgreSQL. |
| Enterprise module baseline | Passed for integrated baseline | Additive migration applied the existing phase SQL contracts; whitelisted module catalog/API and admin navigation expose real tables with tenant scoping. Generic writes now use live PostgreSQL column metadata for required/default/nullability/type/length validation, PostgreSQL-safe typed search, permission-aware read-only metadata, and branch-context enforcement; they fail clearly when a registered module omits a required non-managed column or a body branch conflicts with the selected branch workspace. Acceptance covered missing-field, over-length, and conflicting-branch 422 responses before persistence plus a view-only role's 403 write denial. |
| Module catalog/API smoke | Passed on disposable tenant | `make acceptance` iterated all 132 registered navigation modules and verified each index endpoint returned HTTP 200 when available or the explicit HTTP 501 unavailable boundary; provider-dependent AI/RAG entries remain visibly unavailable. |
| Cross-module acceptance workflow | Passed on disposable tenant | `make acceptance` exercises school-profile creation/update, real branch, teacher/guardian/student setup, guardian relationship approval/history/access grants/account link, consent template versioning/grant/withdrawal, student/guardian document registration and verification, finance-only guardian child-scope denial, custody/restriction/pickup safeguarding, HR attendance/leave/salary/tax/payroll, clinic visit/health profile/medication/disclosure audit, facility booking/maintenance, transport assignment/trip dispatch/boarding/GPS/drop-off/handover/ETA/maintenance/inspection/geofence/emergency/fees, inventory purchase order/goods receipt/stock movement/balance projection, fixed asset registration/depreciation/assignment/disposal, library borrow/renew/return/reservation/fine assessment, hostel allocation/roll-call/incident/handover/emergency muster/fees/leave/outpass/visitor/meals/maintenance/inspection/inventory, academics/timetable, enrollment, attendance, examination registration/session/paper preparation/attempt/answer revision/submission/evaluation/moderation/admit-card/incident, result, transcript/certificate issuance, LMS course/lesson/enrollment/progress/completion/offline manifest/sync and quiz publication/attempt/evaluation/result publication, assignment publication/submission/evaluation, invoice/discount/scholarship/payment/refund/accounting report/reconciliation/statement/period close with balanced journals and report totals, student transfer request/approval, dashboard/executive analytics, CMS, announcement publication, notification inbox/read state, announcement acknowledgement, direct messaging/retrieval, moderation report/evidence, queued notification campaign, portal overview/service request, public admissions, admission review/approval/student conversion, unauthorized access, logout, token revocation, and tenant isolation. |
| MFA/security acceptance | Passed on disposable account | `make security-acceptance` exercises TOTP setup/confirmation, MFA-required mobile login, challenge verification, security/profile/login-history APIs, and cleanup. |
| RBAC boundary | Passed on disposable tenant | Super Administrator access succeeds; a tenant member without a role is denied with `PERMISSION_DENIED` HTTP 403. |
| Phase 01–30 | Partially implemented | [phase-30-actual-audit.md](./phase-30-actual-audit.md) distinguishes runtime-verified baselines from incomplete domain workflows. |

## Changes made

- Repaired `Makefile` targets for `setup`, `backend`, `frontend`, `website`, `dev`, `build`, `check`, and safe environment initialization.
- Made `make setup` install missing Composer/npm dependencies through their normal package managers when available, and expanded `make test` to run the backend smoke suite plus frontend tests and TypeScript checks.
- Changed native-development examples to avoid requiring Redis or Docker: file cache, database queue, file sessions, and local PostgreSQL defaults.
- Added a repeatable Laravel migration for the core users/auth token/reset-token schema, including fields required by the login controller.
- Configured UUID identity behavior on `App\\Models\\User`.
- Added `php artisan educore:admin` for secure, idempotent administrator creation. New and changed passwords require 8–12 characters; existing passwords are never overwritten.
- Added `backend/tests/admin-command.php` to the acceptance target; it invokes the real `educore:admin:create` Artisan command and verifies persisted user/workspace/membership/role/password-hash state. The workflow harness uses a per-run reserved test IP so repeated disposable runs do not exhaust the production public-contact throttle bucket.
- Added tenant-scoped invitation creation and one-time invited registration. Tokens are stored as SHA-256 digests, accepted users receive the invited membership/role transactionally, email verification is required before login, and replayed invitations are rejected; additive migrations reconcile the existing Phase 02 invitation schema.
- Added public self-registration requests backed by the existing `registration_requests` contract. Passwords are hashed, terms/privacy acceptance is timestamped, and no user or tenant access is created until a later provisioning review.
- Connected invitation registration to the Vite admin auth shell and Next.js public site at `/register`; both clients use the existing Sanctum CSRF contract and expose validation, success, and error states.
- Added tenant-scoped student CRUD and API-backed dashboard metrics with an explicit `X-Tenant-Id` membership check.
- Added a data-preserving additive migration that applies the repository’s existing Phase 01–27 SQL contracts without resetting data; repaired three source-contract defects that prevented migration (guardian constraint closure, attendance policy uniqueness, and missing timestamp columns used by indexes).
- Added a whitelist-driven module catalog/API and an authenticated responsive admin shell covering the enterprise navigation groups, including live Schools and privileged read-only Tenants organization pages. Module reads/writes are tenant-scoped, honor an optional validated branch context, and archive rather than delete where the table supports status.
- Replaced the stale foundation-only source navigation registry with the complete 22-group/132-item enterprise inventory and added a frontend test that guards the inventory count and representative module keys.
- Added schema-aware validation to the whitelist-driven module API: required fields, database string lengths, PostgreSQL scalar types, JSON normalization, unavailable provider boundaries, and incomplete writable contracts are reported before persistence.
- Hardened the module catalog/API with PostgreSQL-safe text-cast search across numeric/date/UUID/JSON columns, fail-closed tenant-scope availability detection, and `can_manage`/`read_only` metadata so view-only roles do not see write controls; acceptance verifies a view-only read/write boundary.
- Added live module field metadata to the admin API and schema-driven React controls for required fields, lengths, dates, numbers, booleans, and JSON values; frontend validation errors now surface field-level API messages.
- Added permission-gated transactional workflow panels to the admin module workspace for academic setup, enrollment, attendance, examination registration, result/GPA calculation, invoice/payment, LMS course/lesson authoring, guardian linking, and CMS publication; each panel posts to the existing Laravel workflow endpoint and surfaces validation/API errors.
- Added server-side module pagination, sorting, status filtering, tenant-scoped CSV export, and visible unavailable/read-only states in the admin workspace.
- Added explicit transactional workflow endpoints for academic setup, enrollment, attendance marking, examination registration, result/GPA calculation, invoices, payments/receipts/double-entry journals, CMS publication, public admissions, and admission review/approval/student conversion; public admission discovery/submission now uses an explicit public projection, enforces public status, open/close windows, and intake-branch membership, with acceptance proving closed intakes are hidden/rejected and tenant/audit columns are not exposed.
- Added explicit transactional examination delivery workflows for session/paper preparation, attempts, answer revisions, submission hashes, evaluations, moderation, admit-card verification tokens, and incident recording; the disposable acceptance chain verifies each step.
- Added examination eligibility review, accommodation approval, and makeup-request approval workflows; the disposable acceptance chain verifies these controls before delivery.
- Added attendance correction review with immutable revisions, anomaly intake, attendance locks, leave approval/day materialization, timetable entry/conflict detection/resolution, dated exceptions, substitute assignments, and tenant-aware website platform slugs; these paths pass the disposable PostgreSQL acceptance chain.
- Added tenant/branch-scoped attendance report generation with persisted completed report jobs and status totals; the disposable PostgreSQL acceptance chain verifies the generated summary.
- Added tenant/branch-scoped finance report generation with persisted completed report jobs and invoice/receivable/confirmed-payment totals; the disposable PostgreSQL acceptance chain verifies the generated summary.
- Added explicit transactional workflow endpoints for employee attendance/leave, salary structure/benefit assignment, payroll tax policy calculation, payroll calculation/payment, health profiles/medication authorization/administration/disclosure audit, facility booking/maintenance, timetable drafting/publication/lesson occurrences, fixed-asset registration/depreciation/assignment/disposal, clinic visits/incidents, transport route/subscription/assignment/trip dispatch/boarding/GPS/drop-off/guardian handover/ETA/maintenance/fee billing/inspection/geofence/emergency escalation, inventory purchase orders/goods receipts/stock movements/balance projections, library borrow/renew/return/reservation/fine assessment, and hostel bed allocation/roll-call/incident/guardian handover/emergency muster/fee billing/leave/outpass/visitor/meals/maintenance/inspection/inventory assignment.
- Added accounting ledger reconciliation, financial statement snapshots, and balanced period-close workflows, plus LMS completion policy/completion records and offline manifest/device synchronization.
- Added academic result moderation, versioned correction request/review, approval, locking, and publication workflows after GPA calculation, plus promotion eligibility, graduation requirement configuration, and graduation eligibility review; acceptance now verifies the calculated-result governance chain before transcript/certificate generation.
- Added a read-only fresh-process persistence verifier chained after workflow acceptance, confirming committed tenant records remain available after the Laravel application process restarts.
- Extended the authenticated guardian workflow with workspace-user account linking, consent-template versioning and grant/withdrawal decisions, student/guardian document registration and review, child-scoped education/finance portal authorization, and safeguarding records for custody authority, access restrictions, and branch-scoped pickup authorizations; private storage/scanning, full restriction policy, and the complete parent portal remain deferred.
- Added question-bank-backed LMS quiz publication, student attempts, answer submission, answer-key evaluation, and result publication with tenant-scoped persistence.
- Added LMS resource/media registration and processing state, completion credit award review with academic ledger posting, and certificate request review/issuance; acceptance verifies these flows while object storage/private delivery and external assessment providers remain deferred.
- Added explicit communication and portal workflows for announcement publication, tenant recipient materialization, notification inbox/read state, announcement acknowledgement, direct messages, moderation evidence, queued notification campaigns, portal account linking, identity-scoped overview/resource reads, access events, and portal service requests; recipient and notification writes honor the database idempotency constraints.
- Separated portal API routing from admin module permissions and added explicit student/teacher/guardian role checks; mobile portal cards now consume authenticated identity-scoped overview summaries and resource endpoints.
- Repaired local startup targets so `make migrate`, `make seed`, and `make queue` use Laravel Artisan, while `make dev` starts Laravel, React, Next.js, and the database queue worker together when their dependencies are available.
- Added LMS enrollment/progress and assignment publication/submission/evaluation workflows, plus transcript generation and certificate issuance with sequence-safe numbers and hashed verification tokens.
- Added assignment attachments, deadline extensions, submission-file metadata with pending scan state, rubric creation/linking/scoring, feedback, grade-review decisions, and peer-review policy/allocation/submission workflows; acceptance verifies these flows while private scanning/delivery, reporting/exports, and academic-integrity providers remain deferred.
- Added student transfer approval and refund request/approval workflows; approved refunds restore invoice balances and post balanced reversal journals.
- Added transactional finance discount application and scholarship award/allocation workflows; both recalculate invoice totals/balances and are covered by disposable acceptance assertions.
- Added tenant-scoped executive analytics over transactional tables with privacy scope, deterministic risk insights, and explicit external-provider state.
- Connected the admin Analytics navigation item to the tenant-scoped executive analytics API with live KPI cards, attendance/academic summaries, deterministic insight states, and explicit provider disclosure.
- Marked provider-dependent AI assistant/RAG catalog entries unavailable in the live module catalog until an approved provider/retrieval runtime exists; acceptance verifies the 501 boundary rather than presenting a misleading CRUD page.
- Added additive tenant scoping for public contact submissions, tenant-filtered contact-message administration, and a dashboard-safe module endpoint; authenticated catalog smoke returns 200 for every available module route and an explicit provider-unavailable response for AI/RAG entries.
- Added admission document registration, scan-state transitions, and document review decisions with compatibility for the repository's legacy admissions document columns; the full acceptance chain verifies these before admission approval/conversion.
- Added direct conversation/message send and retrieval with active tenant-member checks, client idempotency, ordered sequences, and read cursors.
- Hardened announcement audience materialization so branch audiences use active `branch_memberships` and user audiences require active tenant membership; acceptance verifies branch recipients cannot escape branch scope.
- Added role-aware tenant middleware and idempotent Super Administrator provisioning; unprivileged tenant members are denied on module/workflow routes.
- Hardened workflow and domain-route authorization so non-super users must hold an implemented permission in the mapped domain; acceptance now proves a dashboard-only view role receives `403` on `/workflows/attendance`, `/students`, `/communication/messages`, and `/analytics/executive`, while a role with `analytics.access` receives `200`.
- Added explicit profile/password, signed email-verification, TOTP MFA, recovery-code, login-history, challenge, and session-management APIs plus authenticated admin Profile/Security views.
- Added explicit admin-app route handling for `/login`, `/forgot-password`, `/reset-password`, `/verify-email`, `/mfa`, `/dashboard`, `/profile`, and `/security`, including web MFA completion and redirect into the protected workspace.
- Added an authenticated Profile verification action that calls the Laravel verification-notification endpoint, an accessible admin profile menu, and OS-aware System theme handling; public-site footer navigation now exposes Admin, Student, Teacher, and Guardian login entry points.
- Added Sanctum session login for the web app and a separate bearer-token endpoint for mobile clients.
- Added a non-destructive compatibility migration for pre-existing Sanctum token tables and finite-lived bearer tokens (`EDUCORE_TOKEN_TTL_DAYS`, default 30 days); token responses expose `expires_at` and active-session revocation remains available.
- Added a stateful web-auth acceptance script covering CSRF, session login, `/auth/me`, web MFA challenge/verification, logout/session denial, and token cleanup; fixed logout to avoid calling `delete()` on Sanctum's browser-session `TransientToken`.
- Applied the same Sanctum CSRF-cookie/XSRF-header contract to browser mutations in the admin profile/recovery/module/workflow clients and public contact, admission, portal-token, and MFA forms.
- Added generic password-recovery, security-status, session-listing, and token-revocation endpoints; full MFA and production mail-provider integration are not claimed.
- Added a rate-limited, validated public contact API backed by a PostgreSQL table and connected the Next.js contact form to it.
- Added reusable public-site navigation and About, Schools, Academics, Admissions, Contact, portal, Privacy, and Terms routes; public student/teacher/guardian portals now load `/auth/me`, select an authorized tenant, and read live identity-scoped overview/resources after token/MFA login.
- Added public Courses, News, Events, Announcements, FAQ, online application, and dynamic published-CMS routes backed by Laravel public APIs.
- Added the local website origin (`http://localhost:3000`) to the working CORS and Sanctum stateful-domain contract so public Next.js forms can use credentialed Laravel APIs alongside the Vite admin app; the committed `.env.example` already carries the same defaults.
- Replaced the mobile placeholder navigation with secure-token login, `/auth/me` workspace discovery, secure storage, workspace selection, logout, and student portal shell flows using the existing Flutter dependencies.
- Extended the mobile and public portal shells with selected-tenant persistence, live identity-scoped portal summary/resource cards for student/teacher/guardian flows, MFA challenge/recovery-code handling, finite-token expiry persistence, startup session restoration, server-side token revocation on logout, role-aware portal routing, profile/settings routes, and secure local purge. Flutter compilation remains unavailable here.
- Added an authenticated `/portal/sync-status` API and connected the mobile Synchronization view to server time, recent portal access, scoped offline devices, and received sync events; the workflow acceptance verifies the teacher-portal response contract.
- Added public portal workspace switching: after `/auth/me`, Student/Teacher/Guardian web portals expose every authorized workspace and reload overview/resources with the selected tenant context; the Next.js build verifies the integrated client contract.
- Added identity-scoped portal CSV exports for attendance, timetable, results, courses, assignments, balances, notifications, and teacher resources, with a web download control; disposable acceptance verifies the linked teacher attendance export returns HTTP 200.
- Connected the public portal to the authenticated service-request workflow, including selected-workspace submission and recent request status; the API remains covered by the disposable acceptance suite and the web client by the Next.js build.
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

Screenshots: not captured because the in-app browser-control runtime was not exposed in this session. A temporary Laravel server did boot on port 8010 and returned HTTP 200 for health, readiness, and public configuration; no screenshot is represented as a successful runtime proof.
