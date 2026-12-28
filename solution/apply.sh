#!/usr/bin/env bash
# Apply the reference solution on top of a workspace checkout.
# Usage: bash solution/apply.sh [repo-root]   (default: current directory)
set -euo pipefail
ROOT="${1:-.}"
cp "$ROOT/solution/backend/app/Http/Controllers/OrderController.php" \
   "$ROOT/workspace/backend/app/Http/Controllers/OrderController.php"
cp "$ROOT/solution/backend/database/migrations/2026_12_28_000002_add_order_list_indexes.php" \
   "$ROOT/workspace/backend/database/migrations/"
cp "$ROOT/solution/frontend/src/App.vue" \
   "$ROOT/workspace/frontend/src/App.vue"
echo "solution applied: optimized OrderController + index migration + virtual-scroll App.vue"
echo "next: run the new migration (php artisan migrate) and rebuild the frontend (npm run build)"
