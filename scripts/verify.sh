#!/usr/bin/env sh
set -eu

composer validate --strict --no-check-publish
vendor/bin/pint --test
php artisan test
npm ci
npm run media:test
npm run backend:contract
npm test
npm run build
php artisan route:list --except-vendor

echo "Verification completed successfully."
