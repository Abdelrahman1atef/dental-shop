<?php

use App\Http\ApiExceptionRenderer;
use App\Http\Middleware\RequestContext;
use App\Identity\AdminIdentityController;
use App\Identity\Customer\CustomerIdentityController;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('/sanctum/customer/csrf-cookie', [CustomerIdentityController::class, 'csrfCookie']);
            if (app()->environment('testing') && config('admin_identity.enabled')) {
                Route::get('/sanctum/admin/csrf-cookie', [AdminIdentityController::class, 'transport']);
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
        $exceptions->report(function (Throwable $exception) {
            $request = request();

            if (! $request->is('api/*')) {
                return null;
            }

            Log::error('API request failed unexpectedly.', [
                'request_id' => $request->attributes->get('requestId'),
                'exception_type' => $exception::class,
            ]);

            return false;
        });
    })->create();
