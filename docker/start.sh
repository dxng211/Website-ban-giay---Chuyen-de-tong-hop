#!/usr/bin/env bash
set -e

mkdir -p storage/app/public storage/framework/sessions storage/framework/views storage/framework/cache storage/logs
chmod -R ug+rwX storage bootstrap/cache

rm -rf public/storage
php artisan storage:link

export MYSQL_ATTR_SSL_CA="$(pwd)/docker/ca.pem"

php -r '
$lines = [];
foreach (getenv() as $k => $v) {
    if (! preg_match("/^[A-Za-z_][A-Za-z0-9_]*$/", $k)) {
        continue;
    }
    $escaped = str_replace(["\\", "\"", "$", "\r", "\n"], ["\\\\", "\\\"", "\\$", "", "\\n"], (string) $v);
    $lines[] = $k . "=\"" . $escaped . "\"";
}
file_put_contents(".env", implode("\n", $lines) . "\n");
'

php artisan config:clear
php artisan migrate --force

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
