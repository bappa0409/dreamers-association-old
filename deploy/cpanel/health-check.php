<?php

/**
 * Boot the release and prove MySQL answers, without changing schema or data.
 * The working directory must be the release root.
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$root = getcwd();

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';

$kernel = $app->make(Kernel::class);
$request = Request::create('/up', 'GET');
$response = $kernel->handle($request);
$code = $response->getStatusCode();
$kernel->terminate($request, $response);

if ($code !== 200) {
    fwrite(STDERR, "In-process /up returned HTTP {$code}.\n");
    exit(1);
}

try {
    DB::select('select 1 as ok');
} catch (Throwable $exception) {
    fwrite(STDERR, "Database check failed: ".$exception->getMessage()."\n");
    exit(1);
}

echo "ok\n";
