# Backend recovery report

## Root cause

The repository has no Laravel application tree: `artisan`, `app/`, `bootstrap/`, Laravel config/routes, migrations, and `vendor/autoload.php` are absent. `backend/composer.json` declares a Laravel target, but the checked-out files are a dependency-light PHP front controller and additive SQL contracts. Therefore the `Could not open input file: artisan` error is accurate; there is no recoverable Laravel entrypoint in the current worktree or available repository history.

## Repair completed

- Repaired `backend/tests/run.php` to execute deterministic child-process smoke tests without binding a local port.
- Preserved the existing PHP probe and its fail-closed protected routes.
- Validated `backend/composer.json` syntax and recorded the missing-lock/vendor boundary.
- Verified the repaired smoke suite: health PASS, public config PASS, protected analytics fail-closed PASS.

## Not fabricated

No `artisan`, Laravel application files, migrations, controllers, authentication service, Composer lockfile, or vendor directory was invented. Reconstructing those from a remote repository or installing dependencies requires an authorized source and available package network.
