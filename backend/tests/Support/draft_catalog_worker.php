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
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308),
    'database.connections.mysql.database' => 'dental_shop_test',
    'database.connections.mysql.username' => 'dental_test',
    'database.connections.mysql.password' => 'synthetic-local-test',
    'database.connections.mysql.url' => null,
    'database.connections.mysql.unix_socket' => null,
    'admin_identity.enabled' => true,
    'admin_identity.owner_preview' => false,
    'admin_identity.origin' => 'http://127.0.0.1:5174',
    // Match the deterministic synthetic key configured by the concurrency test.
    'app.key' => 'base64:'.base64_encode(str_repeat('r', 32)),
    'catalog_evidence.synthetic_scanner_enabled' => true,
    'catalog_evidence.synthetic_scanner_outcome' => 'clean',
]);
if (getenv('DENTAL_MYSQL_TEST') !== '1'
    || getenv('DENTAL_MYSQL_TEST_PORT') === false
    || config('database.connections.mysql.database') !== 'dental_shop_test'
    || config('database.connections.mysql.username') !== 'dental_test'
    || app()->environment() !== 'testing') {
    throw new RuntimeException('Catalog workers require the explicit isolated MySQL test profile.');
}
DB::purge('mysql');

[$script, $inputPath, $barrierPath, $workerId] = $argv;
$manifest = json_decode(file_get_contents($inputPath), true, flags: JSON_THROW_ON_ERROR);
$input = $manifest['workers'][(string) $workerId] ?? throw new RuntimeException('Missing worker request.');
$ready = $barrierPath.DIRECTORY_SEPARATOR.$workerId.'.session-read';
$release = $barrierPath.DIRECTORY_SEPARATOR.'release';
$armed = true;
DB::listen(function (QueryExecuted $query) use (&$armed, $ready, $release): void {
    if (! $armed || ! str_contains(strtolower($query->sql), 'from `admin_sessions`')) {
        return;
    }
    $armed = false;
    file_put_contents($ready, 'observed', LOCK_EX);
    $deadline = microtime(true) + 30;
    while (! is_file($release)) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Draft catalog DB barrier timed out.');
        }
        usleep(1000);
    }
});

$method = $input['method'];
$headers = $input['headers'];
$server = [
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_ORIGIN' => 'http://127.0.0.1:5174',
    'HTTP_X_ADMIN_CSRF' => $input['csrf'],
    'CONTENT_TYPE' => isset($input['upload_file'])
        ? 'multipart/form-data; boundary=synthetic-worker-boundary'
        : 'application/json',
    'REMOTE_ADDR' => '127.0.0.1',
] + $headers;
$request = Request::create($input['path'], $method, [], $input['cookies'], [], $server,
    $method === 'GET' || isset($input['upload_file']) ? null : json_encode((object) $input['body'], JSON_THROW_ON_ERROR));
if (isset($input['upload_file'])) {
    $file = new UploadedFile($input['upload_file'], $input['upload_name'] ?? 'fixture.pdf',
        $input['upload_mime'] ?? 'application/pdf', UPLOAD_ERR_OK, true);
    $request->files->set('file', $file);
    $request->request->add($input['body'] ?? []);
}
$response = $app->make(Kernel::class)->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'headers' => ['Location' => $response->headers->get('Location'), 'ETag' => $response->headers->get('ETag')],
    'body' => json_decode($response->getContent(), true),
], JSON_THROW_ON_ERROR);
$app->make(Kernel::class)->terminate($request, $response);
