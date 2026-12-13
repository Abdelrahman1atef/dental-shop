<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

$root = dirname(__DIR__, 2);
putenv('APP_ENV=production');
$_ENV['APP_ENV'] = 'production';
$_SERVER['APP_ENV'] = 'production';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Every admin route, by uri, so the probe can say whether the surface exists in this environment at all.
$adminUris = [];
foreach ($app->make('router')->getRoutes()->getRoutes() as $route) {
    // The closed-surface catch-all is not part of the surface: it is what answers when there is no surface.
    if (str_starts_with($route->uri(), 'api/v1/admin') && $route->uri() !== 'api/v1/admin/{any?}') {
        $adminUris[] = $route->uri();
    }
}

$probe = static function (string $path) use ($kernel): int {
    $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1']);
    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $kernel->terminate($request, $response);

    return $status;
};

echo json_encode([
    'environment' => $app->environment(),
    'admin_identity_enabled' => (bool) config('admin_identity.enabled'),
    'admin_route_count' => count($adminUris),
    'admin_picks_present' => in_array('api/v1/admin/picks', $adminUris, true),
    'dev_login_present' => in_array('api/v1/admin/auth/dev-login', $adminUris, true),
    'admin_status' => $probe('/api/v1/admin/picks'),
    'health_status' => $probe('/up'),
], JSON_THROW_ON_ERROR);
