#!/usr/bin/env sh
set -eu

cd /app

if [ ! -d node_modules ] || [ ! -f node_modules/.bin/vite ]; then
  echo "[pms-frontend] Installing npm dependencies..."
  npm install --no-audit --no-fund
fi

exec "$@"
