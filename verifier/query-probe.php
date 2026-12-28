<?php
/**
 * Independent query counter, run by verify.php as a subprocess.
 *
 * Boots the Laravel app itself, registers its OWN DB::listen() hook from
 * the verifier side, dispatches one in-process request through the HTTP
 * kernel, and prints the number of SQL queries executed. The count never
 * relies on anything the application code reports (headers, fields), so
 * application code cannot under-report its way past the verifier.
 *
 * Usage: php verifier/query-probe.php --app=/path/to/laravel-app --per-page=50
 */
$options = getopt('', ['app:', 'per-page:']);
$appPath = rtrim($options['app'] ?? '', '/');
$perPage = (int) ($options['per-page'] ?? 50);

require $appPath . '/vendor/autoload.php';
$app = require $appPath . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

$count = 0;
Illuminate\Support\Facades\DB::listen(function () use (&$count) {
    $count++;
});

$request = Illuminate\Http\Request::create('/api/orders?per_page=' . $perPage . '&page=1', 'GET');
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

echo $count . PHP_EOL;
