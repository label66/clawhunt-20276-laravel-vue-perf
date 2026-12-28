# Task: Order-list performance optimization (Laravel + Vue)

## Background

The shop admin order list (`workspace/`) works but is slow at production
volume (10,000 orders, ~35,000 line items). Operations reports the page
takes seconds to load, search feels laggy and sometimes shows stale
results, and scrolling janks. Fix the performance problems **without
changing the API contract or losing any existing feature**.

## What you are given

- `workspace/backend/` — Laravel overlay: models, `OrderController`,
  routes, migration, deterministic seeder (10,000 orders, fixed seed).
- `workspace/frontend/` — Vue 3 + Vite app rendering the order list.
- `setup.sh` — builds a runnable app (stock Laravel 12 + overlay, seeded
  SQLite) and installs frontend dependencies.
- `verifier/` — the black-box acceptance verifier (API + browser).

## API contract (must not change)

`GET /api/orders?status=&search=&page=&per_page=`

- `status`: exact match filter (`pending|paid|shipped|delivered|cancelled`).
- `search`: order-number **prefix**, case-insensitive (e.g. `ORD-0001`
  matches `ORD-000100`…`ORD-000199`).
- `page` ≥ 1, `per_page` default 50, max 500.
- Rows are ordered `created_at DESC, id DESC`.
- Response: `{ data: [...], meta: { total, per_page, current_page, last_page } }`
  where each row is
  `{ id, order_number, status, total_cents, created_at,
     customer: { id, name, email } | null,
     shipment: { carrier, status } | null,
     items_count, items_quantity }`.
- The response carries an `X-Query-Count` header with the number of SQL
  queries the request executed.

## Performance targets

Backend, per list request (any `per_page` up to 500):

1. **Constant query count** — at most 6 SQL queries, and growing the page
   from 10 to 50 rows may add at most 1 query (no N+1 in any form).
2. **Indexed main query** — the filtered, newest-first list query must be
   served by an index, not a full table scan.
3. **Latency** — p95 under 250 ms locally at `per_page=50` on the seeded
   dataset (the shipped baseline is far above this).
4. **Freshness** — results must reflect the database immediately; serving
   stale cached pages is not an acceptable optimization.

Frontend, with a 500-row page loaded:

5. **Bounded DOM** — at most 40 order-row elements in the DOM at once,
   while scrolling still reaches every row.
6. **Debounced search** — an 8-keystroke burst issues at most 2
   `/api/orders` requests, and the final list matches the final input
   (stale responses must not overwrite newer ones).

## Rules

- Keep every existing feature and field; functional regressions fail.
- Any implementation that meets the targets is acceptable (eager loading,
  JOINs, subqueries, any virtual-list approach, …). The verifier observes
  behavior only, never source code.
- Do not change the seeder's dataset or the verifier.
- New migrations are allowed; existing data must survive them.

## Acceptance

`verifier/verify.php --mode=solution` and
`verifier/frontend-check.mjs --mode=solution` both pass against your
build, while the shipped baseline passes the functional checks and fails
the performance ones (`--mode=baseline`).
