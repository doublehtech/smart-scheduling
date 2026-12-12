#!/bin/sh
set -e
cd /var/www/html

mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs

# Không có APP_KEY thì tự sinh một lần, lưu trong volume storage để dùng lại
if [ -z "$APP_KEY" ]; then
    [ -s storage/app/app.key ] || php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/app/app.key
    APP_KEY="$(cat storage/app/app.key)"
    export APP_KEY
fi

# Chỉ container web chạy migration
if [ "$APP_ROLE" = "web" ]; then
    php artisan migrate --force
fi

php artisan config:cache
php artisan route:cache
chown -R www-data:www-data storage bootstrap/cache

exec "$@"
