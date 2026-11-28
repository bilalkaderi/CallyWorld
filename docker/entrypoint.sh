#!/bin/sh
# Container start-up: listen on $PORT, restore shipped images, cache config,
# and optionally migrate and seed the database.
set -e

cd /var/www/html

# Hosting platforms tell the app which port to use.
PORT="${PORT:-8080}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

if [ -z "$APP_KEY" ]; then
  echo "APP_KEY is not set. Generate one with: php artisan key:generate --show" >&2
  exit 1
fi

# A volume mounted on public/img hides the demo images baked into the image.
cp -rn /opt/callyworld-img/. public/img/ 2>/dev/null || true
chown -R www-data:www-data storage bootstrap/cache public/img public/profiles public/videos

php artisan config:cache
php artisan route:cache
php artisan view:cache

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  # The database may still be starting; retry for about a minute.
  i=0
  until php artisan migrate --force; do
    i=$((i + 1))
    if [ "$i" -ge 12 ]; then
      echo "Database is not reachable, giving up." >&2
      exit 1
    fi
    echo "Waiting for the database..."
    sleep 5
  done

  if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    php artisan db:seed --force
  fi
fi

exec "$@"
