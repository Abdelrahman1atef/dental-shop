<?php

namespace App\Identity\Customer;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class AuthenticateCustomer
{
    public function __construct(private readonly CustomerFirebaseAuth $firebase) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('customer_identity.enabled') && ! app()->environment('testing')) {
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
        } else {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }

        if (! $principal->emailVerified || $principal->disabled) {
            return CustomerIdentityResponse::fail($request, 403, 'EMAIL_VERIFICATION_REQUIRED');
        }
        if ($principal->tokenEmail !== $principal->email) {
            return CustomerIdentityResponse::fail($request, 409, 'IDENTITY_SYNC_REQUIRED');
        }

        $customer = DB::table('customers')->where('firebase_project_id', $principal->projectId)
            ->where('firebase_uid', $principal->uid)->first();
        if (! $customer) {
            return CustomerIdentityResponse::fail($request, 409, 'PROFILE_REQUIRED');
        }
        if ($customer->status !== 'active') {
            return CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }
        if (mb_strtolower($customer->email) !== $principal->email) {
            return CustomerIdentityResponse::fail($request, 409, 'IDENTITY_SYNC_REQUIRED');
        }
        if ((int) $customer->auth_version !== (int) ($request->attributes->get('customerSession')->auth_version ?? $customer->auth_version)) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }
        if ($this->beforeAuthCutoff($customer->auth_valid_after, $principal->authTime)) {
            return CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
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

    private function beforeAuthCutoff(?string $cutoff, int $authTime): bool
    {
        if ($cutoff === null) {
            return false;
        }
        $instant = Carbon::parse($cutoff, 'UTC');
        $minimumAuthTime = $instant->timestamp + ((int) $instant->format('u') > 0 ? 1 : 0);

        return $authTime < $minimumAuthTime;
    }
}
