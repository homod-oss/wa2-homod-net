#!/usr/bin/env sh
set -eu

test -f artisan || { echo "Run this script from the Laravel project root"; exit 1; }
command -v php >/dev/null 2>&1 || { echo "PHP 8.3+ is required"; exit 1; }

php artisan down --retry=60 || true
trap 'php artisan up || true' EXIT
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan queue:restart
php artisan up
trap - EXIT

echo "Upgrade to v1.6.1 completed. Open Assistant Settings and upload a knowledge file."
