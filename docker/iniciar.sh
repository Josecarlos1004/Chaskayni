#!/bin/sh
set -eu

PUERTO="${PORT:-8080}"
sed -i "s/Listen 80/Listen ${PUERTO}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PUERTO}>/" /etc/apache2/sites-available/000-default.conf

php artisan package:discover --ansi
ALMACENAMIENTO_APP="${RAILWAY_VOLUME_MOUNT_PATH:-/var/www/html/storage/app}"
mkdir -p "${ALMACENAMIENTO_APP}/private" "${ALMACENAMIENTO_APP}/public"
chown -R www-data:www-data "${ALMACENAMIENTO_APP}"
if [ -n "${RAILWAY_VOLUME_MOUNT_PATH:-}" ]; then
    echo "Almacenamiento persistente montado en ${RAILWAY_VOLUME_MOUNT_PATH}"
else
    echo "ADVERTENCIA: no hay volumen persistente; las imágenes de este contenedor pueden perderse al redesplegar."
fi
if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi
php artisan migrate --force
exec apache2-foreground
