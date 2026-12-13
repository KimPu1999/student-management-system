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
| Laravel/Pest tests | BLOCKED: Laravel app/vendor absent |
| Website build | BLOCKED: dependencies not installed |
| Flutter analysis/tests | BLOCKED: Flutter unavailable |
| PostgreSQL/Redis integration | BLOCKED: services unavailable |
