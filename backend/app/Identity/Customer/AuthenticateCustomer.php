<?php

namespace App\Identity\Customer;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class AuthenticateCustomer
{
    public function __construct(
        private readonly CustomerFirebaseAuth $firebase,
        private readonly CustomerIdentityPolicy $policy,
    ) {}

    /**
     * The `optional` mode is for the cart, which a visitor may use before there is
     * an account. A request with no identity at all continues; a request that
     * carries one is checked exactly as it is everywhere else, so a broken or
     * forged session is refused rather than quietly downgraded to a guest cart.
     *
     * A guest write carries no CSRF token because it carries no session, and the
     * guest cart cookie is SameSite=Lax, so a cross-site page cannot make the
     * browser send it. The signed-in branch keeps its CSRF check untouched.
     */
    public function handle(Request $request, Closure $next, string ...$modes): Response
    {
        $optional = in_array('optional', $modes, true);
        if (! config('customer_identity.enabled') && ! app()->environment('testing')) {
            if ($optional) {
                // Identity is switched off, so there is no session to read and the
                // cart continues as a visitor's. The switch still governs identity
                // rather than being bypassed by the cart's optional mode.
                return $next($request);
            }

            return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
        }
        $authorization = $request->header('Authorization');
        $identityProof = $request->header('X-Customer-Identity-Proof');
        $sessionHandle = $request->cookie(config('customer_identity.session_cookie'));
        if (($authorization !== null || $identityProof !== null) && $sessionHandle !== null && ($authorization !== null || $request->method() !== 'PATCH')) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }
        if ($identityProof !== null && ($authorization !== null || $sessionHandle === null || $request->method() !== 'PATCH')) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }

        if ($authorization !== null) {
            if (! preg_match('/\ABearer ([^\s]{20,8192})\z/', $authorization, $matches)) {
                return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
            }
            if ($request->headers->has('Origin')
                && ! hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim((string) $request->header('Origin'), '/'))) {
                return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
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
        } elseif (is_string($sessionHandle) && preg_match('/\A[a-f0-9]{64}\z/', $sessionHandle)) {
            $session = DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $sessionHandle))
                ->whereNull('revoked_at')->first();
            if (! $session || now()->greaterThanOrEqualTo($session->expires_at)) {
                return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
            }
            if ($request->headers->has('Origin') && ! $this->sameOrigin($request)) {
                return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
            }
            if (! $request->isMethodSafe()
                && (! $this->sameOrigin($request) || ! $this->csrfMatches($request, $session->csrf_hash))) {
                return CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
            }
            try {
                $firebaseCookie = Crypt::decryptString($session->firebase_session_cookie_ciphertext);
                $principal = $this->firebase->verifySessionCookie($firebaseCookie);
            } catch (FirebaseIdentityRejected) {
                DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $sessionHandle))->update(['revoked_at' => now()]);

                return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
            } catch (FirebaseIdentityUnavailable) {
                return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
            } catch (Throwable) {
                return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
            }
            if ((int) $session->auth_version < 1) {
                return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
            }
            $request->attributes->set('customerSession', $session);
            if ($identityProof !== null) {
                if (! preg_match('/\A[^\s]{20,8192}\z/', $identityProof)
                    || ! $this->sameOrigin($request)
                    || ! $this->csrfMatches($request, $session->csrf_hash)) {
                    return CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
                }
                try {
                    $proof = $this->firebase->verifyIdToken($identityProof);
                } catch (FirebaseIdentityRejected) {
                    return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
                } catch (FirebaseIdentityUnavailable) {
                    return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
                } catch (Throwable) {
                    return CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
                }
                if (! hash_equals($principal->uid, $proof->uid) || ! hash_equals($principal->projectId, $proof->projectId)) {
                    return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
                }
                $principal = $proof;
                $request->attributes->set('customerIdentityProofValidated', true);
            }
        } elseif ($optional) {
            return $next($request);
        } else {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }

        try {
            $session = $request->attributes->get('customerSession');
            $customer = $this->policy->resolve($principal, session: $session);
        } catch (HttpException $exception) {
            $code = match ($exception->getStatusCode()) {
                409 => 'IDENTITY_SYNC_REQUIRED',
                403 => $exception->getMessage() === 'EMAIL_VERIFICATION_REQUIRED' ? 'EMAIL_VERIFICATION_REQUIRED' : 'FORBIDDEN',
                default => 'UNAUTHENTICATED',
            };

            return CustomerIdentityResponse::fail($request, $exception->getStatusCode(), $code);
        }
        if (! $customer) {
            return CustomerIdentityResponse::fail($request, 409, 'PROFILE_REQUIRED');
        }

        $request->attributes->set('firebasePrincipal', $principal);
        $request->attributes->set('customer', $customer);

        return $next($request);
    }

    private function sameOrigin(Request $request): bool
    {
        $origin = $request->headers->get('Origin');

        return is_string($origin)
            && hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim($origin, '/'));
    }

    private function csrfMatches(Request $request, string $expectedHash): bool
    {
        $cookie = $request->cookie(config('customer_identity.csrf_cookie'));
        $header = $request->header('X-Customer-CSRF');

        return is_string($cookie) && is_string($header) && hash_equals($cookie, $header)
            && hash_equals($expectedHash, hash('sha256', $cookie));
    }
}
