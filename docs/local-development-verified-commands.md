# Verified local development commands

Available in this repository:

```bash
php -l backend/public/index.php
php backend/tests/run.php
php backend/bin/console status
make lint
make test
make status
```

Target commands that remain blocked until the corresponding toolchain/service exists:

```bash
composer install
php artisan migrate
php artisan queue:work
php artisan schedule:work
npm ci --prefix frontend && npm run typecheck --prefix frontend && npm run build --prefix frontend
npm ci --prefix website && npm run build --prefix website
flutter pub get && flutter analyze && flutter test
docker compose up -d
```
