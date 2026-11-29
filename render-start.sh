#!/bin/sh
set -eu
export APP_URL="${RENDER_EXTERNAL_URL:?Render external URL is required}"
case "$APP_KEY" in
    base64:*) ;;
    *) export APP_KEY="base64:$APP_KEY" ;;
esac
sed -i "s/Listen 80/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -i "s/\*:80/*:${PORT:-10000}/" /etc/apache2/sites-available/000-default.conf
php artisan migrate --force --no-interaction
php artisan resort:initialize-deployment --no-interaction
php artisan resort:refresh-availability --no-interaction
php artisan storage:link --no-interaction
php artisan config:cache --no-interaction
php artisan view:cache --no-interaction
chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
