<?php

namespace App\Identity\Customer;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ResolveFirebaseIdentity
{
    public function __construct(private readonly CustomerFirebaseAuth $firebase) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('customer_identity.enabled') && ! app()->environment('testing')) {
            return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
        }

        $authorization = $request->header('Authorization');
        if (! is_string($authorization) || ! preg_match('/\ABearer ([^\s]{20,8192})\z/', $authorization, $matches)) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }

        if (! $this->originIsAllowed($request)) {
            return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }

        $sessionHandle = $request->cookie(config('customer_identity.session_cookie'));
        if ($sessionHandle !== null) {
            if (! $request->routeIs('customer.identity-sync') || ! is_string($sessionHandle)
                || ! preg_match('/\A[a-f0-9]{64}\z/', $sessionHandle)) {
                return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
            }
            $session = DB::table('customer_web_sessions as s')
                ->join('customers as c', 'c.id', '=', 's.customer_id')
                ->where('s.handle_hash', hash('sha256', $sessionHandle))->whereNull('s.revoked_at')
                ->where('s.expires_at', '>', now())->first(['s.csrf_hash', 's.customer_id', 'c.firebase_project_id', 'c.firebase_uid']);
            if (! $session || ! $this->csrfMatches($request)
                || ! hash_equals($session->csrf_hash, hash('sha256', (string) $request->cookie(config('customer_identity.csrf_cookie'))))) {
                return CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
            }
            $request->attributes->set('customerSession', $session);
        }

        if ($request->isMethodSafe() === false && $request->headers->has('Origin')) {
            if (! $this->csrfMatches($request)) {
                return CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
            }
        }

        try {
            $principal = $this->firebase->verifyIdToken($matches[1]);
        } catch (FirebaseIdentityRejected) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        } catch (FirebaseIdentityUnavailable) {
            return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
        } catch (Throwable) {
            return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
        }

        $request->attributes->set('firebasePrincipal', $principal);
        $session = $request->attributes->get('customerSession');
        if ($session && (! hash_equals($session->firebase_project_id, $principal->projectId)
            || ! hash_equals($session->firebase_uid, $principal->uid))) {
            return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }

        return $next($request);
    }

    private function originIsAllowed(Request $request): bool
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null) {
            return true;
        }

        return hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim($origin, '/'));
    }

    private function csrfMatches(Request $request): bool
    {
        $cookie = $request->cookie(config('customer_identity.csrf_cookie'));
        $header = $request->header('X-Customer-CSRF');

        return is_string($cookie) && is_string($header) && strlen($cookie) >= 32
            && hash_equals($cookie, $header);
    }
}
