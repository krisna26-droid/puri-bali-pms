#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# Ensure writable Laravel runtime directories
mkdir -p storage/framework/{cache/data,sessions,testing,views} storage/logs bootstrap/cache
chmod -R 775 storage bootstrap/cache

# Ensure vendor is installed inside the named volume on first boot
if [ ! -f vendor/autoload.php ]; then
  echo "[pms-backend] Installing Composer dependencies..."
  composer install --no-interaction --prefer-dist --optimize-autoloader
fi

# Ensure backend/.env exists for artisan commands
if [ ! -f .env ]; then
  cp .env.example .env
fi

# Generate APP_KEY if missing in both env and .env file
if [ -z "${APP_KEY:-}" ] && ! grep -q '^APP_KEY=base64:' .env; then
  echo "[pms-backend] Generating Laravel APP_KEY..."
  php artisan key:generate --force --no-interaction
fi

# Run migrations only on the primary backend container
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  echo "[pms-backend] Running Wave 0 database migrations..."
  php artisan migrate --force --no-interaction
  php artisan db:seed --force --no-interaction
fi

exec "$@"
