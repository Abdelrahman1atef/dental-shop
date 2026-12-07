<?php

use App\Identity\Customer\CustomerFirebaseAuth;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Tests\Support\ConcurrentCustomerFirebaseAuth;

$root = dirname(__DIR__, 2);
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$app->instance(CustomerFirebaseAuth::class, new ConcurrentCustomerFirebaseAuth);
config([
    'database.default' => 'mysql',
    'database.connections.mysql.host' => '127.0.0.1',
    'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308),
    'database.connections.mysql.database' => 'dental_shop_test',
    'database.connections.mysql.username' => 'dental_test',
    'database.connections.mysql.password' => 'synthetic-local-test',
    'database.connections.mysql.url' => null,
    'customer_identity.enabled' => true,
    'customer_identity.project_id' => 'synthetic-dental-project',
    'customer_identity.secure_cookies' => false,
    'app.key' => 'base64:'.base64_encode(str_repeat('s', 32)),
]);

[$script, $inputPath, $barrierDir, $workerId] = $argv;
$input = json_decode(file_get_contents($inputPath), true, flags: JSON_THROW_ON_ERROR);
if (isset($input['workers'][$workerId])) {
    $input = $input['workers'][$workerId];
}
$readyPath = $barrierDir.DIRECTORY_SEPARATOR.$workerId.'.ready';
file_put_contents($readyPath, 'ready', LOCK_EX);
$deadline = microtime(true) + 30;
while (! is_file($barrierDir.DIRECTORY_SEPARATOR.'go')) {
    if (microtime(true) > $deadline) {
        fwrite(STDERR, 'Concurrency barrier timed out.');
        exit(2);
    }
    usleep(1000);
}

$request = Request::create(
    '/api/v1/auth/register',
    'POST',
    [],
    [],
    [],
    [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
        'HTTP_IDEMPOTENCY_KEY' => $input['key'],
        'REMOTE_ADDR' => '127.0.0.1',
    ],
    json_encode($input['profile'], JSON_THROW_ON_ERROR),
);
$response = $app->make(Kernel::class)->handle($request);
echo json_encode([
    'status' => $response->getStatusCode(),
    'requestId' => $response->headers->get('X-Request-ID'),
    'body' => json_decode($response->getContent(), true),
], JSON_THROW_ON_ERROR);
$app->make(Kernel::class)->terminate($request, $response);
