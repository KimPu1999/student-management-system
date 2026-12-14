# Automated test results

| Command | Result |
|---|---|
| `php -l backend/public/index.php` | PASS |
| `php backend/tests/run.php` | PASS: 3 checks |
| `composer validate --no-check-publish --no-interaction backend/composer.json` | PASS with license warning |
| `npm run typecheck` in `frontend` | PASS: schema-driven module forms and permission-gated transactional workflow panels compile |
| `npm run build` in `frontend` | PASS |
| `npm run test` in `frontend` | PASS: 2 tests, including the 22-group/132-item enterprise navigation inventory |
| `make test` | PASS: Laravel smoke suite, frontend Vitest suite, and frontend TypeScript check |
| `npm run lint` in `frontend` | BLOCKED: `eslint` not installed |
| Laravel workflow acceptance | PASS: `make acceptance` against disposable PostgreSQL, including school-profile creation/update and all-module catalog smoke |
| All-module catalog smoke | PASS: acceptance iterated all 132 registered module endpoints, returning 200 for available modules and explicit 501 for unavailable provider modules |
| Typed module search | PASS: disposable PostgreSQL acceptance searched the examinations module across numeric/date columns without a PostgreSQL operator error |
| Stateful web authentication | PASS: CSRF/session login, `/auth/me`, web MFA, logout/session denial, finite bearer-token expiry, and cleanup |
| Permission-aware module/domain access | PASS: disposable acceptance gave a view-only role branch read access while catalog/index returned `read_only`, module POST returned HTTP 403, and the dashboard-only role was denied HTTP 403 on attendance workflow, student REST, communication REST, and executive analytics routes; a separate role with `analytics.access` received HTTP 200 |
| Admin workflow actions | PASS: frontend production build includes real enrollment, attendance, examination, result, finance, LMS, guardian, academic-setup, and CMS publish action panels mapped to Laravel workflow endpoints |
| Admin account/public entry-point UX | PASS: TypeScript build covers Profile email-verification resend, profile menu, OS-aware System theme, and public Admin/Student/Teacher/Guardian login links |
| Browser mutation CSRF contract | PASS: frontend and website builds include shared Sanctum CSRF-cookie/XSRF-header handling for authenticated and public POST flows |
| MFA security acceptance | PASS: `make security-acceptance` against disposable PostgreSQL |
| Website build | PASS: Next.js production build, 29 routes including operational Privacy/Terms pages and public certificate/admit-card verification |
| Flutter analysis/tests | BLOCKED: Flutter unavailable |
| PostgreSQL integration | PASS: disposable migration and runtime acceptance; production DB untouched |
| Redis integration | NOT REQUIRED for local baseline; optional infrastructure remains unverified |
