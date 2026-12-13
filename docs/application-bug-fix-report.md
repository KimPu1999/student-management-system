# Application bug-fix report

## Fixed

1. Backend smoke tests no longer require a separately bound HTTP server. `backend/tests/run.php` now executes the dependency-light front controller in isolated PHP child processes and verifies public health/config plus protected-route fail-closed behavior.
2. Frontend strict TypeScript failed because direct React type declarations were missing. Added `@types/react` and `@types/react-dom` to the frontend development dependencies and lockfile.
3. Frontend localization objects were inferred as incompatible English string literals. Reworked `frontend/src/main.tsx` to use a shared `Copy` shape while preserving English/Myanmar behavior.
4. Vitest exited with code 1 because there were no tests. Added a deterministic analytics-contract regression test.

## Remaining tooling issue

`npm run lint` remains unavailable because ESLint is not declared in `frontend/package.json`. No lint result is claimed.
