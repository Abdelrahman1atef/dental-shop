<?php

use App\Http\ApiExceptionRenderer;
use App\Http\Middleware\RequestContext;
use App\Identity\AdminIdentityController;
use App\Identity\Customer\CustomerIdentityController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('/sanctum/customer/csrf-cookie', [CustomerIdentityController::class, 'csrfCookie']);
            if (config('admin_identity.enabled')) {
                Route::get('/sanctum/admin/csrf-cookie', [AdminIdentityController::class, 'transport']);
            } else {
                // The panel's own transport route is part of the surface, so a closed surface answers the same 503 here
                // rather than a 404 that reads like a wrong address.
                Route::get('/sanctum/admin/csrf-cookie', static fn () => response()->json(['status' => false,
                    'message' => 'The admin surface is not configured on this deployment.',
                    'code' => 'ADMIN_SURFACE_CLOSED', 'data' => null], 503)->header('Cache-Control', 'no-store'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContext::class);
        // Both CSRF cookies are read by their browser app and echoed in a header,
        // so they travel in the clear by design. The session cookies stay encrypted.
        $middleware->encryptCookies(except: ['__Host-dental-customer-csrf', '__Host-dental-admin-csrf']);
        $middleware->trimStrings(except: [fn (Request $request) => $request->is('api/v1/admin/*')]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(ApiExceptionRenderer::render(...));
        // One record per api failure, written by the renderer, which is the only place that
        // knows the status and can keep a query's bindings out of the log. This closure's
        // whole job is to stop the framework writing a second one, with its full context: a
        // QueryException's context carries the bindings, and those are the shop's customers.
        $exceptions->report(function (Throwable $exception) {
            return request()->is('api/*') ? false : null;
        });
    })->create();
