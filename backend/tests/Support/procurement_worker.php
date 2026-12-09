<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3316),
    'database.connections.mysql.database' => 'dental_shop_test',
    'database.connections.mysql.username' => 'dental_test',
    'database.connections.mysql.password' => 'synthetic-local-test',
    'database.connections.mysql.url' => null,
    'database.connections.mysql.unix_socket' => null,
    'admin_identity.enabled' => true,
    'admin_identity.owner_preview' => false,
    'admin_identity.origin' => 'http://127.0.0.1:5174',
    'app.key' => 'base64:'.base64_encode(str_repeat('p', 32)),
    'catalog_evidence.synthetic_scanner_enabled' => true,
    'catalog_evidence.synthetic_scanner_outcome' => 'clean',
]);
DB::purge('mysql');
if (getenv('DENTAL_MYSQL_TEST') !== '1' || getenv('DENTAL_MYSQL_TEST_PORT') !== '3316'
    || app()->environment() !== 'testing' || DB::getDatabaseName() !== 'dental_shop_test'
    || config('database.connections.mysql.username') !== 'dental_test') {
    throw new RuntimeException('Procurement workers require the verified disposable MySQL profile.');
}

[$script, $inputPath, $barrierPath, $workerId] = $argv;
$input = json_decode(file_get_contents($inputPath), true, flags: JSON_THROW_ON_ERROR)['workers'][(string) $workerId];
if (isset($input['private_root'])) {
    $root = (string) (getenv('PROCUREMENT_TEST_PRIVATE_ROOT') ?: '');
    if ($root === '' || ! str_starts_with(strtolower($input['private_root']), strtolower($root))) {
        throw new RuntimeException('Worker private root is outside the verified test root.');
    }
    config(['filesystems.disks.catalog_private.root' => $input['private_root']]);
}
$armed = true;
DB::listen(function (QueryExecuted $query) use (&$armed, $barrierPath, $workerId): void {
    if (! $armed || ! str_contains(strtolower($query->sql), 'from `admin_sessions`')) {
        return;
    }
    $armed = false;
    file_put_contents($barrierPath.DIRECTORY_SEPARATOR.$workerId.'.session', 'reached', LOCK_EX);
    $deadline = microtime(true) + 30;
    while (! is_file($barrierPath.DIRECTORY_SEPARATOR.'release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Procurement worker barrier timed out.');
        }
        usleep(1000);
    }
});

$method = $input['method'];
$files = [];
$parameters = $input['body'] ?? [];
$contentType = 'application/json';
$content = json_encode((object) $parameters, JSON_THROW_ON_ERROR);
if (isset($input['file_path'])) {
    $files['file'] = new UploadedFile($input['file_path'], $input['file_name'] ?? 'fixture.pdf',
        $input['mime_type'] ?? 'application/pdf', null, true);
    $contentType = 'multipart/form-data; boundary=procurement-worker-boundary';
    $content = null;
}
$request = Request::create($input['path'], $method, $parameters, $input['cookies'], $files, [
    'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://127.0.0.1:5174',
    'HTTP_X_ADMIN_CSRF' => $input['csrf'], 'CONTENT_TYPE' => $contentType, 'REMOTE_ADDR' => '127.0.0.1',
] + $input['headers'], $content);
$response = $app->make(Kernel::class)->handle($request);
echo json_encode(['status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR);
$app->make(Kernel::class)->terminate($request, $response);
