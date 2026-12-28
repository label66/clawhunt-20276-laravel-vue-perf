#!/usr/bin/env bash
# Build a runnable app from the workspace overlay:
#   1. create a stock Laravel 12 app in build/backend (needs PHP 8.2+ & Composer)
#   2. overlay workspace/backend (models, controller, routes, migration, seeder)
#   3. install frontend deps in workspace/frontend (needs Node 20+)
# Then:  (cd build/backend && php artisan migrate:fresh --seed && php artisan serve)
#        (cd workspace/frontend && npm run dev)
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
mkdir -p "$ROOT/build"

if [ ! -d "$ROOT/build/backend/vendor" ]; then
  composer create-project laravel/laravel:^12.0 "$ROOT/build/backend" --no-interaction --prefer-dist
fi
cp -r "$ROOT/workspace/backend/app" "$ROOT/build/backend/"
cp -r "$ROOT/workspace/backend/routes" "$ROOT/build/backend/"
cp -r "$ROOT/workspace/backend/bootstrap" "$ROOT/build/backend/"
cp -r "$ROOT/workspace/backend/database" "$ROOT/build/backend/"
cd "$ROOT/build/backend"
[ -f .env ] || cp .env.example .env
# SQLite, absolute path so CLI tools (verifier) can find the file.
sed -i.bak -E 's|^DB_CONNECTION=.*|DB_CONNECTION=sqlite|' .env
grep -q '^DB_DATABASE=' .env \
  && sed -i.bak -E "s|^DB_DATABASE=.*|DB_DATABASE=$ROOT/build/backend/database/database.sqlite|" .env \
  || echo "DB_DATABASE=$ROOT/build/backend/database/database.sqlite" >> .env
touch database/database.sqlite
php artisan key:generate --force
php artisan migrate:fresh --seed --force

cd "$ROOT/workspace/frontend"
npm install --no-audit --no-fund
echo "setup done: backend build/backend (seeded), frontend workspace/frontend"
