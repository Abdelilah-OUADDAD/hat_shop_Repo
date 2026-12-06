#!/usr/bin/env bash
# One-shot installer: creates the Laravel project, adds our code, migrates, seeds and runs the tests.
# Requires Docker (with Compose). Safe to re-run: it skips steps already done.
set -euo pipefail
cd "$(dirname "$0")/.."

[ -f .env ] || cp .env.example .env
mkdir -p laravel
RUN="docker compose run --rm --no-deps app"

echo "==> Building the PHP image"
docker compose build
docker compose up -d postgres mailpit

if [ ! -f laravel/artisan ]; then
  echo "==> Creating a fresh Laravel 13 project"
  # built in /tmp (fast) then copied: vendor/ is a Docker volume and the target folder is never "empty"
  $RUN sh -c "composer create-project laravel/laravel:^13.0 /tmp/app --prefer-dist --no-interaction && cp -a /tmp/app/. /var/www/html/"
fi

echo "==> Installing packages (translations, Pest)"
$RUN composer require spatie/laravel-translatable:^6.0 --no-interaction
$RUN composer require --dev pestphp/pest pestphp/pest-plugin-laravel --with-all-dependencies --no-interaction

echo "==> Copying the shop code into the project"
$RUN sh -c 'rm -f tests/Feature/ExampleTest.php tests/Unit/ExampleTest.php && cp -a /overlay/. /var/www/html/'
$RUN php /scripts/register-provider.php
$RUN composer dump-autoload --no-interaction

echo "==> Creating the database tables and the starter data"
docker compose run --rm app php artisan migrate --force
docker compose run --rm app php artisan db:seed --force
docker compose run --rm app php artisan storage:link || true

echo "==> Running the automated tests (separate hats_testing database)"
docker compose run --rm app php artisan test

echo "==> Starting everything"
docker compose up -d
echo
echo "Done. Site: http://localhost:8000   Mail inbox (dev): http://localhost:8025"
