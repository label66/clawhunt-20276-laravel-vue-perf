# Verification log

Real end-to-end run on 2026-12-28 (clean build via `bash setup.sh`):
PHP 8.3.32 (cli), Composer 2.11.4, Laravel 12, Node v24.22.1, SQLite,
Playwright Chromium headless shell 131. Dataset seeded deterministically
(10,000 orders). The same sequence is encoded in
`.github/workflows/verify.yml` for CI reproduction.

## Benchmark summary

| Metric (per_page=50 unless noted) | Baseline | Reference solution |
|---|---|---|
| SQL queries per request | 327 | 4 |
| Queries per_page=10 → 50 | 65 → 327 (N+1) | 4 → 4 (constant) |
| Main-query plan | `SCAN orders` + temp B-tree | `SEARCH orders USING INDEX orders_status_created_idx` |
| Latency median / p95 | 414.8 ms / 429.1 ms | 151.7 ms / 154.9 ms |
| DOM order rows (500-row page) | 500 | 27 |
| Search requests (8 keystrokes) | 8 | 1 |

Latency includes PHP built-in-server + framework boot per request on a
small VM; structural metrics (query count, index use, DOM bound) are the
hard gates in the verifier.

## Backend verifier — baseline (`--mode=baseline`)

```
[PASS] api.shape — data[50] + meta present
[PASS] api.fields — row carries customer/items/shipment fields
[PASS] api.total_truth — meta.total=10000 db=10000
[PASS] api.pages_disjoint — page1/page2 share no ids
[PASS] api.order_truth — first page ids match DB ordering
[PASS] api.aggregates_truth — order 9915 items 2/4 db 2/4
[PASS] api.status_filter — shipped total=2048 db=2048
[PASS] api.search_prefix — search ORD-0001 total=100 db=100
[PASS] api.freshness_no_stale_cache — inserted ORD-NEW-46B040E0 is immediately searchable
[FAIL] perf.query_count_le_6 (perf) — per_page=50 ran 327 queries
[FAIL] perf.query_scale_invariance (perf) — queries per_page10=65 per_page50=327 (N+1 grows with page size)
[FAIL] perf.index_used (perf) — plan: SCAN orders | USE TEMP B-TREE FOR ORDER BY
latency per_page=50: median=414.8ms p95=429.1ms samples=409,410,412,413,414,414,414,415,417,418,418,422,422,429,442
[FAIL] perf.p95_under_250ms (perf) — p95=429.1ms
BASELINE verdict: functional=PASS perf=FAIL => OK (baseline must be correct but slow)
```

## Backend verifier — reference solution (`--mode=solution`)

```
[PASS] api.shape — data[50] + meta present
[PASS] api.fields — row carries customer/items/shipment fields
[PASS] api.total_truth — meta.total=10000 db=10000
[PASS] api.pages_disjoint — page1/page2 share no ids
[PASS] api.order_truth — first page ids match DB ordering
[PASS] api.aggregates_truth — order 9915 items 2/4 db 2/4
[PASS] api.status_filter — shipped total=2048 db=2048
[PASS] api.search_prefix — search ORD-0001 total=100 db=100
[PASS] api.freshness_no_stale_cache — inserted ORD-NEW-01496CFD is immediately searchable
[PASS] perf.query_count_le_6 (perf) — per_page=50 ran 4 queries
[PASS] perf.query_scale_invariance (perf) — queries per_page10=4 per_page50=4 (N+1 grows with page size)
[PASS] perf.index_used (perf) — plan: SEARCH orders USING INDEX orders_status_created_idx (status=?)
latency per_page=50: median=151.7ms p95=154.9ms samples=150,150,151,151,151,152,152,152,152,152,153,153,154,155,155
[PASS] perf.p95_under_250ms (perf) — p95=154.9ms
SOLUTION verdict: functional=PASS perf=PASS => OK
```

## Frontend verifier — baseline

```
rows in DOM: 500; total label: 10000 orders
[FAIL] frontend.dom_rows_le_40 — 500 order rows rendered for a 500-row page
[FAIL] frontend.scroll_window_moves — first row before="ORD-009915
shipped
Customer 1129
2 items" after="ORD-009915
shipped
Customer 1129
2 items"
[FAIL] frontend.search_debounced — 8 /api/orders requests for an 8-keystroke burst
[FAIL] frontend.search_result — first row after search: "ORD-009915
shipped
Customer 1129
2 items"
BASELINE frontend verdict: 4 perf failures => OK (slow as shipped)
```

## Frontend verifier — reference solution

```
rows in DOM: 27; total label: 10000 orders
[PASS] frontend.dom_rows_le_40 — 27 order rows rendered for a 500-row page
[PASS] frontend.scroll_window_moves — first row before="ORD-009915
shipped
Customer 1129
2 items" after="ORD-004486
paid
Customer 1831
5 items / "
[PASS] frontend.search_debounced — 1 /api/orders requests for an 8-keystroke burst
[PASS] frontend.search_result — first row after search: "ORD-000156
delivered
Customer 1846
2 ite"
SOLUTION frontend verdict: 0 failures => OK
```
