<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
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
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3314),
    'database.connections.mysql.database' => 'dental_shop_test',
    'database.connections.mysql.username' => 'dental_test',
    'database.connections.mysql.password' => 'synthetic-local-test',
    'database.connections.mysql.url' => null,
    'database.connections.mysql.unix_socket' => null,
    'admin_identity.enabled' => true,
    'admin_identity.owner_preview' => false,
    'admin_identity.origin' => 'http://127.0.0.1:5174',
    'app.key' => 'base64:'.base64_encode(str_repeat('r', 32)),
]);
DB::purge('mysql');
if (getenv('DENTAL_MYSQL_TEST') !== '1' || getenv('DENTAL_MYSQL_TEST_PORT') === false
    || app()->environment() !== 'testing' || DB::getDatabaseName() !== 'dental_shop_test'
    || config('database.connections.mysql.username') !== 'dental_test') {
    throw new RuntimeException('Dispatch workers require the explicit isolated MySQL profile.');
}

[$script, $inputPath, $barrierPath, $workerId] = $argv;
$input = json_decode(file_get_contents($inputPath), true, flags: JSON_THROW_ON_ERROR)['workers'][(string) $workerId];
$barrierPoint = $input['barrier_point'] ?? 'session';
$armed = true;
// `DB::listen` fires QueryExecuted after the statement returns, and the worker that loses the race never returns from
// `select ... for update`: its callback would never run and the barrier would time out with both workers authenticated.
// `beforeExecuting` fires before the statement is sent, which is the moment the test actually claims.
DB::beforeExecuting(function (string $query, array $bindings, $connection) use (&$armed, $barrierPath, $workerId, $barrierPoint): void {
    if (! $armed) {
        return;
    }
    $sql = strtolower($query);
    $atSession = $barrierPoint === 'session' && str_contains($sql, 'from `admin_sessions`');
    $atGrant = $barrierPoint === 'grant' && str_contains($sql, 'from `admin_role_assignments`')
        && str_contains($sql, 'for update');
    // The order row is the serialization point dispatch takes first, so a worker marks the barrier the moment its
    // `select ... for update` on `orders` is about to be sent: the first worker holds the lock and the second is already
    // inside its transaction, waiting on it, before either is released.
    $atOrder = $barrierPoint === 'order' && str_contains($sql, 'from `orders`') && str_contains($sql, 'for update');
    if (! $atSession && ! $atGrant && ! $atOrder) {
        return;
    }
    $armed = false;
    file_put_contents($barrierPath.DIRECTORY_SEPARATOR.$workerId.'.'.$barrierPoint, 'locked', LOCK_EX);
    $deadline = microtime(true) + 30;
    while (! is_file($barrierPath.DIRECTORY_SEPARATOR.'release')) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Dispatch worker barrier timed out.');
        }
        usleep(1000);
    }
});

$method = $input['method'];
$request = Request::create($input['path'], $method, [], $input['cookies'], [], [
    'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'http://127.0.0.1:5174',
    'HTTP_X_ADMIN_CSRF' => $input['csrf'], 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1',
] + $input['headers'], $method === 'GET' ? null : json_encode((object) $input['body'], JSON_THROW_ON_ERROR));
$response = $app->make(Kernel::class)->handle($request);
echo json_encode(['status' => $response->getStatusCode(),
    'headers' => ['Location' => $response->headers->get('Location'), 'ETag' => $response->headers->get('ETag')],
    'body' => json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR);
$app->make(Kernel::class)->terminate($request, $response);
