<?php

use App\Http\ApiExceptionRenderer;
use App\Http\Middleware\RequestContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RequestContext::class);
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
