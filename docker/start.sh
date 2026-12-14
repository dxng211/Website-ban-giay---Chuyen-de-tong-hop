#!/usr/bin/env bash
set -e

mkdir -p storage/app/public storage/framework/sessions storage/framework/views storage/framework/cache storage/logs
chmod -R ug+rwX storage bootstrap/cache

rm -rf public/storage
php artisan storage:link

php artisan config:clear
php artisan migrate --force

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
