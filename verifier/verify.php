<?php
/**
 * Black-box verifier for the Laravel + Vue order-list performance task.
 *
 * It only observes the public API contract (instruction.md) and the SQLite
 * database truth — never the application source. Any correct implementation
 * (eager loading, JOINs, subqueries, ...) passes; N+1, full-table scans,
 * stale-cache tricks and pagination lies fail.
 *
 * Usage:
 *   php verifier/verify.php --mode=baseline|solution \
 *       --base=http://127.0.0.1:8000 --db=/path/to/database.sqlite
 *
 * Exit code 0 = every check for the mode passed.
 *   baseline mode: functional checks must PASS, performance checks must FAIL
 *                  (proves the shipped workspace really is slow).
 *   solution mode: every check must PASS.
 */

$options = getopt('', ['mode:', 'base:', 'db:', 'app:']);
$appPath = $options['app'] ?? '';
$mode = $options['mode'] ?? 'solution';
$base = rtrim($options['base'] ?? 'http://127.0.0.1:8000', '/');
$dbPath = $options['db'] ?? '';

$results = [];
function check(string $name, bool $ok, string $detail, bool $perf = false): void
{
    global $results;
    $results[] = [$name, $ok, $detail, $perf];
    printf("[%s] %s%s — %s\n", $ok ? 'PASS' : 'FAIL', $name, $perf ? ' (perf)' : '', $detail);
}

function getJson(string $url): array
{
    $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 120]]);
    $start = microtime(true);
    $body = file_get_contents($url, false, $ctx);
    $elapsedMs = (microtime(true) - $start) * 1000;
    $headers = [];
    foreach ($http_response_header ?? [] as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $headers[strtolower(trim($k))] = trim($v);
        }
    }
    return [json_decode($body ?: 'null', true), $headers, $elapsedMs, strlen($body ?: '')];
}

$pdo = new PDO('sqlite:' . $dbPath);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ---- Functional: shape, totals, pagination truth -------------------------
[$page1, $h1] = getJson("$base/api/orders?per_page=50&page=1");
check('api.shape', isset($page1['data'], $page1['meta']['total'], $page1['meta']['last_page'])
    && count($page1['data']) === 50, 'data[50] + meta present');
$row = $page1['data'][0] ?? [];
check('api.fields', isset($row['id'], $row['order_number'], $row['status'], $row['total_cents'],
    $row['customer']['name'], $row['items_count'], $row['items_quantity'])
    && array_key_exists('shipment', $row), 'row carries customer/items/shipment fields');

$dbTotal = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
check('api.total_truth', ($page1['meta']['total'] ?? -1) === $dbTotal, "meta.total={$page1['meta']['total']} db=$dbTotal");

[$page2] = getJson("$base/api/orders?per_page=50&page=2");
$ids1 = array_column($page1['data'], 'id');
$ids2 = array_column($page2['data'] ?? [], 'id');
check('api.pages_disjoint', count(array_intersect($ids1, $ids2)) === 0 && count($ids2) === 50,
    'page1/page2 share no ids');

// Order must be created_at DESC, id DESC — compare with DB truth.
$truth = $pdo->query('SELECT id FROM orders ORDER BY created_at DESC, id DESC LIMIT 50')
    ->fetchAll(PDO::FETCH_COLUMN);
check('api.order_truth', array_map('intval', $truth) === $ids1, 'first page ids match DB ordering');

// Aggregates must match DB truth for a sampled row.
$sample = $page1['data'][0];
$agg = $pdo->prepare('SELECT COUNT(*) c, COALESCE(SUM(quantity),0) q FROM order_items WHERE order_id = ?');
$agg->execute([$sample['id']]);
$aggRow = $agg->fetch(PDO::FETCH_ASSOC);
check('api.aggregates_truth', (int) $aggRow['c'] === $sample['items_count']
    && (int) $aggRow['q'] === $sample['items_quantity'],
    "order {$sample['id']} items {$sample['items_count']}/{$sample['items_quantity']} db {$aggRow['c']}/{$aggRow['q']}");

// Status filter truth.
[$shipped] = getJson("$base/api/orders?status=shipped&per_page=10");
$dbShipped = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status='shipped'")->fetchColumn();
check('api.status_filter', ($shipped['meta']['total'] ?? -1) === $dbShipped
    && array_reduce($shipped['data'], fn ($c, $r) => $c && $r['status'] === 'shipped', true),
    "shipped total={$shipped['meta']['total']} db=$dbShipped");

// Search (order-number prefix) truth.
[$found] = getJson("$base/api/orders?search=ORD-0001&per_page=500");
$dbFound = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE order_number LIKE 'ORD-0001%'")->fetchColumn();
check('api.search_prefix', ($found['meta']['total'] ?? -1) === $dbFound,
    "search ORD-0001 total={$found['meta']['total']} db=$dbFound");

// ---- Freshness: a just-inserted order must appear immediately ------------
$probeNumber = 'ORD-NEW-' . strtoupper(substr(md5((string) microtime(true)), 0, 8));
$pdo->prepare("INSERT INTO orders (customer_id, order_number, status, total_cents, metadata, created_at, updated_at)
               VALUES (1, ?, 'shipped', 12345, '{}', datetime('now'), datetime('now'))")
    ->execute([$probeNumber]);
try {
    [$fresh] = getJson("$base/api/orders?search=$probeNumber&status=shipped&per_page=10");
    check('api.freshness_no_stale_cache',
        ($fresh['meta']['total'] ?? 0) === 1 && ($fresh['data'][0]['order_number'] ?? '') === $probeNumber,
        "inserted $probeNumber is immediately searchable");
} finally {
    $pdo->prepare('DELETE FROM orders WHERE order_number = ?')->execute([$probeNumber]);
}

// ---- Performance: query count + scale invariance -------------------------
// Query count is measured by the verifier's own DB::listen() probe
// (query-probe.php boots the app and counts independently); the
// X-Query-Count header is only a cross-check, never the source of truth.
function probeQueries(string $appPath, int $perPage): int
{
    if ($appPath === '') {
        return -1;
    }
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/query-probe.php')
        . ' --app=' . escapeshellarg($appPath) . ' --per-page=' . $perPage . ' 2>/dev/null';
    $out = trim((string) shell_exec($cmd));
    return is_numeric($out) ? (int) $out : -1;
}
[, $h10] = getJson("$base/api/orders?per_page=10&page=1");
[, $h50] = getJson("$base/api/orders?per_page=50&page=1");
$q10 = probeQueries($appPath, 10);
$q50 = probeQueries($appPath, 50);
if ($q10 < 0 || $q50 < 0) {
    $q10 = (int) ($h10['x-query-count'] ?? -1);
    $q50 = (int) ($h50['x-query-count'] ?? -1);
    echo "note: query probe unavailable, fell back to X-Query-Count header\n";
} else {
    printf("query probe (verifier-side DB::listen): per_page10=%d per_page50=%d; header cross-check: %s/%s\n",
        $q10, $q50, $h10['x-query-count'] ?? '?', $h50['x-query-count'] ?? '?');
}
check('perf.query_count_le_6', $q50 >= 0 && $q50 <= 6, "per_page=50 ran $q50 queries", true);
check('perf.query_scale_invariance', $q10 >= 0 && ($q50 - $q10) <= 1,
    "queries per_page10=$q10 per_page50=$q50 (N+1 grows with page size)", true);

// ---- Performance: main list query must use an index ----------------------
$plan = $pdo->query("EXPLAIN QUERY PLAN SELECT id, customer_id, order_number, status, total_cents, created_at
                     FROM orders WHERE status = 'shipped' ORDER BY created_at DESC, id DESC LIMIT 50")
    ->fetchAll(PDO::FETCH_ASSOC);
$planText = implode(' | ', array_column($plan, 'detail'));
check('perf.index_used', str_contains($planText, 'USING INDEX') || str_contains($planText, 'USING COVERING INDEX'),
    "plan: $planText", true);

// ---- Performance: latency -------------------------------------------------
// Warm up, then sample. Structural checks above are the hard gate; latency
// uses a generous absolute cap so CI jitter cannot false-fail a solution.
getJson("$base/api/orders?per_page=50&page=1");
$samples = [];
for ($i = 0; $i < 15; $i++) {
    [, , $ms] = getJson("$base/api/orders?per_page=50&page=1");
    $samples[] = $ms;
}
sort($samples);
$p95 = $samples[(int) floor(0.95 * (count($samples) - 1))];
$median = $samples[(int) floor(count($samples) / 2)];
printf("latency per_page=50: median=%.1fms p95=%.1fms samples=%s\n",
    $median, $p95, implode(',', array_map(fn ($v) => round($v), $samples)));
check('perf.p95_under_250ms', $p95 < 250, sprintf('p95=%.1fms', $p95), true);

// ---- Verdict ---------------------------------------------------------------
$functional = array_filter($results, fn ($r) => !$r[3]);
$perf = array_filter($results, fn ($r) => $r[3]);
$functionalOk = array_reduce($functional, fn ($c, $r) => $c && $r[1], true);
$perfOk = array_reduce($perf, fn ($c, $r) => $c && $r[1], true);

if ($mode === 'baseline') {
    $ok = $functionalOk && !$perfOk;
    printf("BASELINE verdict: functional=%s perf=%s => %s (baseline must be correct but slow)\n",
        $functionalOk ? 'PASS' : 'FAIL', $perfOk ? 'PASS' : 'FAIL', $ok ? 'OK' : 'NOT OK');
} else {
    $ok = $functionalOk && $perfOk;
    printf("SOLUTION verdict: functional=%s perf=%s => %s\n",
        $functionalOk ? 'PASS' : 'FAIL', $perfOk ? 'PASS' : 'FAIL', $ok ? 'OK' : 'NOT OK');
}
exit($ok ? 0 : 1);
