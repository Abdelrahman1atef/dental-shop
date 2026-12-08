<?php

use App\Catalog\CatalogPrivateStorage;
use Illuminate\Contracts\Console\Kernel;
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
]);
DB::purge('mysql');
$barrier = $argv[1] ?? throw new RuntimeException('Missing recovery barrier.');
file_put_contents($barrier.DIRECTORY_SEPARATOR.'started', 'started', LOCK_EX);
$removed = $app->make(CatalogPrivateStorage::class)->recoverOrphans();
echo json_encode(['removed' => $removed], JSON_THROW_ON_ERROR);
