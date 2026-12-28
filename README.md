# Laravel + Vue order-list performance task

A complete, self-verifying performance-optimization task package:
a deliberately slow but functionally correct **workspace**, a **reference
solution**, and a **black-box verifier** that proves the baseline is slow
and the solution is fast — on a real Laravel 12 + Vue 3 stack.

- Task brief / API contract / targets: [`instruction.md`](instruction.md)
- Verification evidence (real CI logs): [`docs/verification-log.md`](docs/verification-log.md)
  and the GitHub Actions runs of this repository.
- Origin, licensing: [`ATTRIBUTION.md`](ATTRIBUTION.md), [`LICENSE`](LICENSE)

## Acceptance-criteria map

| # | Criterion | Where it is satisfied |
|---|-----------|-----------------------|
| 1 | Complete Laravel + Vue performance task: instructions, initial workspace, reference solution, verifier | `instruction.md`; `workspace/backend` (models, controller, migration, 10k-order deterministic seeder) + `workspace/frontend` (Vue 3); `solution/` (optimized controller, index migration, virtual-scroll `App.vue`, `apply.sh`); `verifier/verify.php` + `verifier/frontend-check.mjs` |
| 2 | Environment starts independently and reproduces stably | `bash setup.sh` (stock Laravel 12 + overlay + seeded SQLite, fixed PRNG seed 20261228) or `docker build -t order-perf . && docker run -p 8000:8000 -p 5173:5173 order-perf`; CI rebuilds from scratch every push |
| 3 | Verifier independently designed: functional + regression + correctness + performance | Functional: response shape/fields, totals & ordering & aggregates vs. SQLite truth, disjoint pages, status/search filters. Performance: query count ≤ 6, page-size scale invariance, `EXPLAIN QUERY PLAN` index check, p95 latency, DOM-row bound, search debounce (Playwright) |
| 4 | Incomplete implementations / test-gaming fail; different correct implementations pass | Verifier is black-box (HTTP + DB truth, no source scanning): N+1 fails scale invariance, cache-masking fails the insert-then-search freshness probe, missing indexes fail the plan check; eager loading, JOINs or subqueries all pass |
| 5 | Source & authorization statement | `ATTRIBUTION.md` + `LICENSE`: 100% original synthetic code/data (MIT), upstream Laravel/Vue/SQLite licenses listed |

## Quick start

```bash
bash setup.sh                                   # Laravel app + seed, frontend deps
(cd build/backend && php artisan serve)         # API on :8000
(cd workspace/frontend && npm run dev)          # UI on :5173

# Prove the baseline is correct-but-slow:
php verifier/verify.php --mode=baseline --base=http://127.0.0.1:8000 \
    --db="$PWD/build/backend/database/database.sqlite"
node verifier/frontend-check.mjs --mode=baseline --url=http://127.0.0.1:5173

# Apply the reference solution and prove it passes everything:
bash solution/apply.sh .
cp workspace/backend/app/Http/Controllers/OrderController.php build/backend/app/Http/Controllers/
cp workspace/backend/database/migrations/2026_12_28_000002_add_order_list_indexes.php build/backend/database/migrations/
(cd build/backend && php artisan migrate)
(cd workspace/frontend && npm run build && npm run preview)
php verifier/verify.php --mode=solution --base=http://127.0.0.1:8000 \
    --db="$PWD/build/backend/database/database.sqlite"
node verifier/frontend-check.mjs --mode=solution --url=http://127.0.0.1:5173
```

The GitHub Actions workflow (`.github/workflows/verify.yml`) runs exactly
this sequence from a clean checkout on every push and uploads the raw logs
as the `verification-logs` artifact.

## What is slow, what the solution changes

Baseline problems (5, compounding): full-table `->get()` with PHP-side
paging; N+1 lazy loading of customer/shipment/items/product; PHP-side
aggregation; `LOWER(order_number) LIKE '%…%'` search; `SELECT *` dragging
a wide `metadata` blob; missing indexes; Vue renders all 500 rows;
search fires per keystroke without cancellation.

Reference solution: SQL pagination; constrained eager loading
(`customer:id,name,email`, `shipment:id,order_id,carrier,status`);
`withCount`/`withSum` aggregates; index-friendly prefix search; explicit
column list; composite indexes `(status, created_at)`,
`(customer_id, created_at)`, `order_number`, `order_items(order_id)`,
`shipments(order_id)`; windowed virtual scrolling (≤ ~30 DOM rows);
300 ms debounce + `AbortController`. No caching — results stay fresh.
