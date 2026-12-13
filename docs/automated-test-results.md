# Automated test results

| Command | Result |
|---|---|
| `php -l backend/public/index.php` | PASS |
| `php backend/tests/run.php` | PASS: 3 checks |
| `composer validate --no-check-publish --no-interaction backend/composer.json` | PASS with license warning |
| `npm run typecheck` in `frontend` | PASS |
| `npm run build` in `frontend` | PASS |
| `npm run test` in `frontend` | PASS: 1 test |
| `npm run lint` in `frontend` | BLOCKED: `eslint` not installed |
| Laravel workflow acceptance | PASS: `make acceptance` against disposable PostgreSQL |
| MFA security acceptance | PASS: `make security-acceptance` against disposable PostgreSQL |
| Website build | PASS: Next.js production build, 24 routes |
| Flutter analysis/tests | BLOCKED: Flutter unavailable |
| PostgreSQL integration | PASS: disposable migration and runtime acceptance; production DB untouched |
| Redis integration | NOT REQUIRED for local baseline; optional infrastructure remains unverified |
