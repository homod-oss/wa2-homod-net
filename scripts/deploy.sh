#!/usr/bin/env sh
set -eu

test "${APP_ENV:-}" = "production" || { echo "APP_ENV must be production"; exit 1; }

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart

echo "Deployment steps completed. Verify /up, queues, webhooks, and a sandbox booking."
