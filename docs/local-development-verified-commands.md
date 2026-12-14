# Verified local development commands

Available in this repository:

```bash
php -l backend/public/index.php
php backend/tests/run.php
php backend/bin/console status
make lint
make test
make status
make migrate
make seed
make queue
make dev
```

Commands that require a running PostgreSQL or optional external toolchain:

```bash
composer install
php artisan migrate --force
php artisan db:seed --force
php artisan queue:work --tries=1
php artisan schedule:work
flutter pub get && flutter analyze && flutter test
docker compose up -d

`npm run typecheck --prefix frontend`, `npm run build --prefix frontend`, `npm run test --prefix frontend`, and `npm run build --prefix website` pass with the checked-in dependencies. `make migrate`, `make seed`, `make queue`, and `make dev` use the real Laravel Artisan, React, Next.js, and queue processes when PostgreSQL is available. `make dev` is a long-running four-process startup target; Docker and Redis remain optional because local cache, sessions, and database queue settings are supported.
```
