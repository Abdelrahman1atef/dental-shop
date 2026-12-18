<?php

namespace App\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\OriginMismatchException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionRenderer
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($exception instanceof HttpResponseException && $exception->getResponse() instanceof JsonResponse) {
            $response = $exception->getResponse()->header('X-Request-ID', $request->attributes->get('requestId') ?? (string) Str::uuid());
            if (self::isCatalog($request)) {
                $response->header('Cache-Control', 'no-store');
            }

            return $response;
        }

        $status = match (true) {
            $exception instanceof AuthenticationException => 401,
            $exception instanceof ValidationException => 422,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };

        $code = match ($status) {
            400 => 'BAD_REQUEST',
            401 => 'UNAUTHENTICATED',
            403 => $exception->getPrevious() instanceof OriginMismatchException ? 'CSRF_FAILED' : 'FORBIDDEN',
            404 => 'RESOURCE_NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => match ($request->route()?->getName()) {
                'supplier.submit' => 'IDEMPOTENCY_CONFLICT',
                'supplier.issue' => 'DUPLICATE_REFERENCE',
                'supplier.decline','F02-API-013' => 'SUBMISSION_REVIEWED',
                default => 'INTERNAL_ERROR',
            },
            412 => 'VERSION_CONFLICT',
            413 => 'FILE_TOO_LARGE',
            415 => 'UNSUPPORTED_MEDIA_TYPE',
            419 => 'CSRF_FAILED',
            422 => 'VALIDATION_ERROR',
            428 => 'PRECONDITION_REQUIRED',
            429 => 'RATE_LIMIT_EXCEEDED',
            503 => 'SERVICE_UNAVAILABLE',
            default => 'INTERNAL_ERROR',
        };

        // The body is deliberately the same sentence for every failure, so the log is the
        // only place a 500 is named. Without this line a missing import and a broken query
        // read identically from the outside, and finding out costs a round trip per guess.
        if ($status === 500) {
            $context = [
                'exception' => $exception::class,
                'at' => $exception->getFile().':'.$exception->getLine(),
                'request_id' => $request->attributes->get('requestId'),
                'path' => $request->path(),
            ];
            // A broken query is the fault this line exists to make findable, and it is also
            // the one whose message and bindings carry the shop's customers: the SQL keeps the
            // shape of the fault, the count says whether a value is missing, and neither
            // writes a name or a phone number into a plaintext log.
            if ($exception instanceof QueryException) {
                $context['sql'] = $exception->getSql();
                $context['bindings'] = count($exception->getBindings());
            } else {
                $context['message'] = $exception->getMessage();
            }
            Log::error('api.unhandled_exception', $context);
        }

        $body = [
            'status' => false,
            'message' => __("api.$code"),
            'code' => $code,
            'data' => null,
        ];

        if ($exception instanceof ValidationException) {
            $body['errors'] = (object) $exception->errors();
        }

        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $publicHeaders = array_intersect_key(array_change_key_case($headers), array_flip([
            'allow', 'retry-after', 'www-authenticate',
        ]));

        $response = response()->json($body, $status === 419 ? 403 : $status, $publicHeaders)
            ->header('X-Request-ID', $request->attributes->get('requestId') ?? (string) Str::uuid());
        if (self::isCatalog($request)) {
            $response->header('Cache-Control', 'no-store');
        }

        return $response;
    }

    private static function isCatalog(Request $request): bool
    {
        $name = $request->route()?->getName();

        return is_string($name) && (str_starts_with($name, 'F02-API-') || str_starts_with($name, 'F07-API-')
            || in_array($name, ['F14-API-022', 'F14-API-023', 'F14-API-024'], true));
    }
}
