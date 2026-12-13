<?php

namespace App\Identity;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class AuditIdentityFailures
{
    public function __construct(private readonly AdminIdentity $identity) {}

    /**
     * The operations that must be reachable before an owner exists: signing in, and nothing else.
     *
     * They are exempt from the reachability guard because the guard's outside-testing branch requires a seeded owner,
     * and an owner is exactly what these operations exist to create. Everything else is asked the question once, here,
     * before its controller runs.
     */
    private const PRE_OWNER = ['login'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->route()?->getActionMethod(), self::PRE_OWNER, true)) {
            $this->identity->ensureSynthetic();
        }
        try {
            $response = $next($request);
        } catch (Throwable $error) {
            $status = match (true) {
                $error instanceof HttpResponseException => $error->getResponse()->getStatusCode(),
                $error instanceof HttpExceptionInterface => $error->getStatusCode(),
                $error instanceof ValidationException => 422,
                default => 500,
            };
            $this->record($request, $status);

            throw $error;
        }
        $this->record($request, $response->getStatusCode());

        return $response;
    }

    private function record(Request $request, int $status): void
    {
        if ($status < 400) {
            return;
        }

        $operation = $request->route()->getActionMethod();
        $event = match ($operation) {
            'login' => 'login_attempt',
            'challenge', 'verify', 'startEnrollment', 'enrollment' => 'mfa_attempt',
            'activate' => 'activation_attempt',
            'recover' => 'recovery_attempt',
            'changePassword' => 'password_change_attempt',
            default => 'security_operation_denied',
        };
        $reason = match ($status) {
            401 => 'UNAUTHENTICATED',
            403 => 'ACCESS_DENIED',
            404 => 'RESOURCE_UNAVAILABLE',
            409 => 'CONFLICT',
            412, 428 => 'PRECONDITION',
            419 => 'CSRF_FAILED',
            429 => 'THROTTLED',
            503 => 'SECURITY_SERVICE_UNAVAILABLE',
            default => $status < 500 ? 'INVALID_REQUEST' : 'SECURITY_OPERATION_FAILED',
        };

        // Business transactions have already unwound here. Saturation is
        // bounded per route/IP; IP is used only for the transient keyed limit.
        $key = bin2hex($this->identity->digest('audit-budget', $operation.'|'.$request->ip()));
        RateLimiter::attempt($key, 30, function () use ($request, $event, $reason): void {
            $actor = $request->attributes->get('adminAuditActor');
            $subject = $actor && in_array($event, ['mfa_attempt', 'password_change_attempt'], true)
                ? (string) $actor->id : null;
            $this->identity->audit($event, $actor, $subject, $request, 'denied', $reason);
        }, 60);
    }
}
