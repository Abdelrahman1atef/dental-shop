<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Throwable;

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

/** @return array{status: int, code: ?string, cache_control: ?string} */
$probe = static function (string $path, string $method = 'GET', ?array $body = null) use ($kernel, $app): array {
    $server = ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1'];
    if ($body !== null) {
        $server['CONTENT_TYPE'] = 'application/json';
    }
    $request = Request::create($path, $method, [], [], [], $server,
        $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
    // What the router itself says about this request, before any middleware runs: the matched uri, its domain (if the
    // group carries one) and its middleware. A route in the table that does not match its own path is exactly the shape
    // this probe has to be able to tell apart from a route that matches and then refuses.
    $matched = 'no match';
    try {
        $route = $app->make('router')->getRoutes()->match($request);
        $matched = ['uri' => $route->uri(), 'domain' => $route->getDomain(),
            'middleware' => array_values($route->gatherMiddleware())];
    } catch (Throwable $exception) {
        $matched = get_class($exception).': '.$exception->getMessage();
    }
    $response = $kernel->handle($request);
    $decoded = json_decode((string) $response->getContent(), true);
    $result = ['status' => $response->getStatusCode(),
        'code' => is_array($decoded) ? ($decoded['code'] ?? null) : null,
        'cache_control' => $response->headers->get('Cache-Control'),
        'matched' => $matched, 'body' => $decoded, 'host' => $request->getHost()];
    $kernel->terminate($request, $response);

    return $result;
};

echo json_encode([
    'environment' => $app->environment(),
    'admin_identity_enabled' => (bool) config('admin_identity.enabled'),
    'admin_route_count' => count($adminUris),
    'admin_picks_present' => in_array('api/v1/admin/picks', $adminUris, true),
    'dev_login_present' => in_array('api/v1/admin/auth/dev-login', $adminUris, true),
    // The surface being registered is not the same as the surface being guarded, so the probe asks it: an anonymous
    // read of the pick list has to be refused, and a login with a body that does not parse has to be a validation
    // refusal rather than an unauthenticated one.
    'admin_status' => $probe('/api/v1/admin/me'),
    'admin_login_status' => $probe('/api/v1/admin/auth/login', 'POST', ['nonsense' => true]),
    'health_status' => $probe('/up'),
], JSON_THROW_ON_ERROR);
