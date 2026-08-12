#!/usr/bin/env bash
set -Eeuo pipefail

if [[ $# -ne 1 ]]; then
  echo "الاستخدام: ./upgrade.sh /المسار/الكامل/لمجلد-الموقع" >&2
  exit 2
fi

target="${1%/}"
package_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
payload="$package_dir/payload"

if [[ ! -f "$target/artisan" || ! -f "$target/.env" || ! -f "$target/composer.json" ]]; then
  echo "المسار لا يحتوي مشروع Laravel صالحًا أو ملف .env" >&2
  exit 3
fi
if [[ ! -f "$payload/media-service/server.mjs" || ! -f "$payload/app/Services/NodeMediaService.php" || ! -f "$payload/database/migrations/2026_08_10_000016_add_node_media_and_retire_sections.php" || ! -f "$payload/public/build/manifest.json" ]]; then
  echo "ملفات تحديث v1.5.10 غير مكتملة" >&2
  exit 4
fi
for command_name in php composer rsync node openssl curl; do
  command -v "$command_name" >/dev/null || { echo "يلزم توفر $command_name على الخادم" >&2; exit 5; }
done

backup="${target}-backup-before-v1.5.10-$(date +%Y%m%d-%H%M%S)"
php "$package_dir/backup-before-upgrade.php" "$target"
mkdir -p "$backup"
rsync -a --exclude='storage/logs/*' "$target/" "$backup/"

migrated=0
installed_new_service=0
rollback() {
  echo "فشل التحديث. جارٍ استرجاع الإصدار السابق من: $backup" >&2
  if [[ "$migrated" -eq 1 ]]; then
    (cd "$target" && php artisan migrate:rollback --force --step=1) || true
  fi
  rsync -a --delete --exclude='storage/app/' --exclude='storage/logs/' "$backup/" "$target/"
  cp "$backup/.env" "$target/.env"
  if [[ "$installed_new_service" -eq 1 ]]; then
    systemctl disable --now almoatamer-media.service >/dev/null 2>&1 || true
    rm -f /etc/systemd/system/almoatamer-media.service
    systemctl daemon-reload || true
  fi
  php "$target/artisan" optimize:clear || true
  php "$target/artisan" up || true
}
trap rollback ERR

php "$target/artisan" down --retry=30 || true
rsync -a --delete \
  --exclude='.env' --exclude='vendor/' --exclude='node_modules/' \
  --exclude='storage/app/' --exclude='storage/logs/' --exclude='storage/framework/' \
  "$payload/" "$target/"

set_env() {
  local key="$1" value="$2"
  if grep -q "^${key}=" "$target/.env"; then
    sed -i "s#^${key}=.*#${key}=${value}#" "$target/.env"
  else
    printf '\n%s=%s\n' "$key" "$value" >> "$target/.env"
  fi
}
set_env APP_VERSION 1.5.10
set_env VITE_APP_VERSION 1.5.10
set_env MEDIA_SERVICE_ENABLED true
set_env MEDIA_SERVICE_PORT 3107
set_env MEDIA_SERVICE_INTERNAL_URL http://127.0.0.1:3107
set_env MEDIA_STORAGE_ROOT "$target/storage/app/private"
if ! grep -Eq '^MEDIA_SERVICE_TOKEN=.{32,}$' "$target/.env"; then set_env MEDIA_SERVICE_TOKEN "$(openssl rand -hex 32)"; fi
if ! grep -Eq '^MEDIA_SIGNING_KEY=.{32,}$' "$target/.env"; then set_env MEDIA_SIGNING_KEY "$(openssl rand -hex 32)"; fi

cd "$target"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan migrate --force
migrated=1
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan almoatamer:verify-release || verify_status=$?
verify_status="${verify_status:-0}"
if [[ "$verify_status" -eq 2 ]]; then
  echo "فشل فحص سلامة الإصدار" >&2
  exit 6
fi

if [[ "$(id -u)" -eq 0 ]] && command -v systemctl >/dev/null 2>&1; then
  if [[ ! -f /etc/systemd/system/almoatamer-media.service ]]; then installed_new_service=1; fi
  node_binary="$(command -v node)"
  escaped_target="$(printf '%s' "$target" | sed 's/[&|]/\\&/g')"
  escaped_node="$(printf '%s' "$node_binary" | sed 's/[&|]/\\&/g')"
  sed -e "s|^WorkingDirectory=.*|WorkingDirectory=${escaped_target}|" \
      -e "s|^EnvironmentFile=.*|EnvironmentFile=${escaped_target}/.env|" \
      -e "s|^ExecStart=.*|ExecStart=${escaped_node} media-service/server.mjs|" \
      "$target/media-service/almoatamer-media.service" > /etc/systemd/system/almoatamer-media.service
  systemctl daemon-reload
  systemctl enable --now almoatamer-media.service
  systemctl restart almoatamer-media.service
  for attempt in 1 2 3 4 5; do
    if curl --fail --silent http://127.0.0.1:3107/health >/dev/null; then media_healthy=1; break; fi
    sleep 1
  done
  [[ "${media_healthy:-0}" -eq 1 ]] || { journalctl -u almoatamer-media.service -n 30 --no-pager >&2; exit 7; }
else
  echo "تنبيه: لم تُثبت خدمة systemd تلقائيًا. اتبع docs/NODE-MEDIA-AR.md؛ وسيبقى مسار Laravel الاحتياطي فعالًا." >&2
fi

php artisan up
trap - ERR

echo "تمت الترقية إلى v1.5.10 بنجاح. النسخة الاحتياطية: $backup"
if [[ "$verify_status" -eq 1 ]]; then echo "التحديث ناجح مع تحذيرات تكامل؛ راجع مخرجات الفحص أعلاه."; fi
