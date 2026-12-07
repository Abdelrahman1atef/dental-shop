<?php

declare(strict_types=1);

// Read-only local launcher helper. Never provision or modify any account.
use App\Identity\AdminIdentity;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

try {
    $backend = dirname(__DIR__).'/backend';
    chdir($backend);
    require $backend.'/vendor/autoload.php';
    $app = require $backend.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    // Refuse any non-preview profile BEFORE opening a database connection.
    if (! $app->environment('testing')
        || config('admin_identity.owner_preview') !== true
        || ! config('admin_identity.enabled')
        || config('database.default') !== 'mysql'
        || config('database.connections.mysql.host') !== '127.0.0.1'
        || (int) config('database.connections.mysql.port') !== 3309
        || config('database.connections.mysql.database') !== 'dental_shop_test'
        || config('database.connections.mysql.username') !== 'dental_preview'
        || ! is_string(config('database.connections.mysql.password'))
        || ! preg_match('/\A[0-9a-f]{64}\z/', config('database.connections.mysql.password'))
        || config('database.connections.mysql.url')
        || config('database.connections.mysql.unix_socket')) {
        throw new RuntimeException('Invalid owner preview profile.');
    }

    $app->make(AdminIdentity::class)->ensureSynthetic();
    $count = DB::table('admin_owner_bootstrap')->count();
    if ($count === 0) {
        echo "OWNER_ABSENT\n";
        exit(10);
    }
    if ($count === 1) {
        echo "OWNER_PRESENT\n";
        exit(0);
    }
    fwrite(STDERR, "Unexpected owner bootstrap state; no data changed.\n");
    exit(1);
} catch (Throwable $exception) {
    // Do not print DSNs, SQL parameters, passwords or tokens.
    fwrite(STDERR, "Owner preview status check failed (".get_class($exception)."). Verify the local preview profile and migrations.\n");
    exit(1);
}
