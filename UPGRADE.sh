#!/usr/bin/env sh
set -eu

test -f artisan || { echo "Run this script from the Laravel project root"; exit 1; }
command -v php >/dev/null 2>&1 || { echo "PHP 8.3+ is required"; exit 1; }
command -v composer >/dev/null 2>&1 || { echo "Composer is required"; exit 1; }
command -v npm >/dev/null 2>&1 || { echo "Node.js and npm are required"; exit 1; }

set_env_value() {
    php -r '$p=".env"; $k=$argv[1]; $v=$argv[2]; $s=is_file($p)?file_get_contents($p):""; $line=$k."=".$v; $pattern="/^".preg_quote($k,"/")."=.*/m"; $s=preg_match($pattern,$s)?preg_replace($pattern,$line,$s):rtrim($s).PHP_EOL.$line.PHP_EOL; file_put_contents($p,$s);' "$1" "$2"
}

set_env_value APP_VERSION 1.6.7
set_env_value VITE_APP_VERSION 1.6.7

php artisan down --retry=60 || true
trap 'php artisan up || true' EXIT

composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan ai-knowledge:recover --limit=500 --retry-errors
php artisan queue:restart
php artisan almoatamer:verify-release
php artisan up
trap - EXIT

echo "Upgrade to v1.6.7 completed. WA2 UI, functional knowledge and bounded WhatsApp replies are operational."
