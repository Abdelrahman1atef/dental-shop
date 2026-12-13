<?php

namespace App\Identity\Customer;

use App\Cart\CartOwner;
use App\Cart\CartService;
use App\Cart\GuestCartCookie;
use App\Support\DevLogin;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CustomerIdentityController
{
    private const array PROFILE_FIELDS = ['mobile', 'display_name', 'locale'];

    public function __construct(
        private readonly CustomerFirebaseAuth $firebase,
        private readonly CustomerIdentityPolicy $policy,
        private readonly CartService $carts,
    ) {}

    public function csrfCookie(Request $request): Response
    {
        $this->limitIp($request, 'customer-csrf');
        if ($request->headers->has('Origin')
            && ! hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim((string) $request->header('Origin'), '/'))) {
            CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }
        $sessionHandle = $request->cookie(config('customer_identity.session_cookie'));
        if (is_string($sessionHandle) && preg_match('/\A[a-f0-9]{64}\z/', $sessionHandle)) {
            $session = DB::table('customer_web_sessions as s')->join('customers as c', 'c.id', '=', 's.customer_id')
                ->where('s.handle_hash', hash('sha256', $sessionHandle))->whereNull('s.revoked_at')
                ->first(['s.handle_hash', 's.customer_id', 's.auth_version', 's.csrf_hash', 's.firebase_session_cookie_ciphertext', 's.expires_at', 'c.firebase_project_id', 'c.firebase_uid', 'c.auth_valid_after', 'c.auth_version as customer_auth_version']);
            if ($session && now()->lt($session->expires_at)) {
                if (! $this->trustedSessionBootstrap($request)) {
                    CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
                }
                try {
                    $principal = $this->firebase->verifySessionCookie(Crypt::decryptString($session->firebase_session_cookie_ciphertext));
                    if (! hash_equals($principal->projectId, $session->firebase_project_id)
                        || ! hash_equals($principal->uid, $session->firebase_uid)) {
                        throw new FirebaseIdentityRejected;
                    }
                    $this->policy->resolve($principal, session: $session);
                } catch (FirebaseIdentityUnavailable) {
                    CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
                } catch (\Throwable) {
                    DB::table('customer_web_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['revoked_at' => now()]);

                    return $this->csrfBootstrapResponse($request, $this->secret(), clearSession: true);
                }

                $csrf = $request->cookie(config('customer_identity.csrf_cookie'));
                if (is_string($csrf) && hash_equals($session->csrf_hash, hash('sha256', $csrf))) {
                    return $this->emptyNoStore()->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, Carbon::parse($session->expires_at, 'UTC'), false));
                }
                $csrf = $this->secret();
                DB::table('customer_web_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['csrf_hash' => hash('sha256', $csrf)]);

                return $this->emptyNoStore()->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, Carbon::parse($session->expires_at, 'UTC'), false));
            }

            return $this->csrfBootstrapResponse($request, $this->secret(), clearSession: true);
        }

        return $this->csrfBootstrapResponse($request, $this->secret(), clearSession: $sessionHandle !== null);
    }

    public function register(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $this->requireVerified($request, $principal);
        $this->assertTokenEmailCurrent($request, $principal);
        $data = $this->strictInput($request, self::PROFILE_FIELDS);
        $data = $this->validateProfile($data, true);
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || ! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key)) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR', ['Idempotency-Key' => [__('api.VALIDATION_ERROR')]]);
        }
        $this->limitRegistration($request, $principal);

        $email = $principal->email;
        $hash = hash('sha256', json_encode([
            'mobile' => $data['mobile'],
            'display_name' => $data['display_name'] ?? null,
            'locale' => $data['locale'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        try {
            [$customer, $created, $responseStatus] = DB::transaction(function () use ($principal, $data, $key, $hash, $email, $request): array {
                $replay = DB::table('customer_identity_idempotency')
                    ->where('firebase_project_id', $principal->projectId)->where('firebase_uid', $principal->uid)
                    ->where('operation', 'F01-API-001')->where('request_key', strtolower($key))->lockForUpdate()->first();
                $identity = $this->policy->resolve($principal, lock: true);
                if ($replay) {
                    abort_unless(hash_equals($replay->request_hash, $hash), 409);
                    $customer = DB::table('customers')->where('id', $replay->customer_id)->first();
                    abort_unless($customer && $identity && (int) $customer->id === (int) $identity->id
                        && $customer->status === 'active', 403);

                    return [$customer, false, (int) $replay->response_status];
                }

                $emailOwner = DB::table('customers')->where('email', $email)->lockForUpdate()->first();
                if ($identity) {
                    abort_unless($identity->status === 'active', 403);
                    abort_unless($identity->email === $email
                        && $identity->mobile === $data['mobile']
                        && $identity->display_name === ($data['display_name'] ?? null)
                        && $identity->locale === ($data['locale'] ?? null), 409);
                    $customerId = $identity->id;
                    $customer = $identity;
                } else {
                    abort_if($emailOwner !== null, 409);
                    $now = now();
                    $customerId = DB::table('customers')->insertGetId([
                        'public_id' => (string) Str::ulid(),
                        'firebase_project_id' => $principal->projectId,
                        'firebase_uid' => $principal->uid,
                        'email' => $email,
                        'mobile' => $data['mobile'],
                        'display_name' => $data['display_name'] ?? null,
                        'locale' => $data['locale'] ?? null,
                        'status' => 'active',
                        'version' => 1,
                        'auth_version' => 1,
                        'auth_valid_after' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $customer = DB::table('customers')->where('id', $customerId)->first();
                    $this->audit('customer.profile_created', (int) $customerId, $request, ['provider' => $principal->provider]);
                }

                $created = ! $identity;
                $status = $created ? 201 : 200;
                DB::table('customer_identity_idempotency')->insert([
                    'firebase_project_id' => $principal->projectId,
                    'firebase_uid' => $principal->uid,
                    'operation' => 'F01-API-001',
                    'request_key' => strtolower($key),
                    'request_hash' => $hash,
                    'customer_id' => $customerId,
                    'response_status' => $status,
                    'created_at' => now(),
                ]);

                return [$customer, $created, $status];
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array((int) ($exception->errorInfo[1] ?? 0), [1062], true)) {
                throw $exception;
            }
            $recovered = DB::transaction(function () use ($principal, $data, $key, $hash): ?array {
                $replay = DB::table('customer_identity_idempotency')->where('firebase_project_id', $principal->projectId)
                    ->where('firebase_uid', $principal->uid)->where('operation', 'F01-API-001')
                    ->where('request_key', strtolower($key))->lockForUpdate()->first();
                $identity = $this->policy->resolve($principal, lock: true);
                if ($replay) {
                    if (! hash_equals($replay->request_hash, $hash)) {
                        return null;
                    }
                    $customer = DB::table('customers')->where('id', $replay->customer_id)->first();

                    return $customer && $identity && (int) $customer->id === (int) $identity->id && $customer->status === 'active'
                        ? [$customer, false, (int) $replay->response_status] : null;
                }

                $customer = DB::table('customers')->where('firebase_project_id', $principal->projectId)
                    ->where('firebase_uid', $principal->uid)->lockForUpdate()->first();
                if (! $customer || $customer->status !== 'active'
                    || $customer->email !== $principal->email
                    || $customer->mobile !== $data['mobile']
                    || $customer->display_name !== ($data['display_name'] ?? null)
                    || $customer->locale !== ($data['locale'] ?? null)) {
                    return null;
                }

                DB::table('customer_identity_idempotency')->insert([
                    'firebase_project_id' => $principal->projectId,
                    'firebase_uid' => $principal->uid,
                    'operation' => 'F01-API-001',
                    'request_key' => strtolower($key),
                    'request_hash' => $hash,
                    'customer_id' => $customer->id,
                    'response_status' => 200,
                    'created_at' => now(),
                ]);

                return [$customer, false, 200];
            }, 3);
            if ($recovered === null) {
                $this->audit('customer.identity_conflict', null, $request, ['provider' => $principal->provider]);
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            [$customer, $created, $responseStatus] = $recovered;
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                $this->audit('customer.identity_conflict', null, $request, ['provider' => $principal->provider]);
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            if ($exception->getStatusCode() === 403) {
                CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
            }
            throw $exception;
        }

        return CustomerIdentityResponse::success($request, $this->project($customer), $responseStatus ?? ($created ? 201 : 200), ['ETag' => $this->etag($customer)]);
    }

    /**
     * The one-click local sign-in for the storefront: a synthetic customer and an
     * active session, no Firebase round trip. Refused with 404 outside local and
     * testing, and only when the flag is on.
     */
    public function devLogin(Request $request): JsonResponse
    {
        DevLogin::assertEnabled('customer_identity');
        DevLogin::assertSameOrigin($request, 'customer_identity');
        // A session the middleware can verify, not a placeholder. The cookie is minted
        // from a token the emulator issued, which is the same exchange a real sign-in
        // performs; writing a synthetic string here produced a session row and a cookie
        // and then every authenticated request answered 503, because the verifier could
        // not verify something that had never been a token.
        abort_unless(app()->bound(DevSignIn::class), 404);
        $idToken = app(DevSignIn::class)->token('dev-customer@local.test', 'dev-customer-local-password');
        $principal = $this->firebase->verifyIdToken($idToken);
        $sessionCookie = $this->firebase->createSessionCookie(
            $idToken, (int) config('customer_identity.session_lifetime_seconds'));
        $customer = DB::transaction(function () use ($principal, $sessionCookie): object {
            $now = now();
            // The row has to carry the identity the verifier will report, or the
            // middleware's own project/uid comparison refuses the session it just
            // minted: an emulator project and uid are not the ones a fixture guesses.
            // The emulator mints a new uid whenever it is restarted with an empty
            // database, and email is unique, so a row left by an earlier sign-in has to
            // be adopted rather than inserted over: an insert answers 500 on the unique
            // key, on the second click of a button that worked the first time.
            $existing = DB::table('customers')->where('firebase_project_id', $principal->projectId)
                ->where('firebase_uid', $principal->uid)->first()
                ?? DB::table('customers')->where('email', $principal->email)->first();
            if ($existing !== null && ($existing->firebase_project_id !== $principal->projectId
                || $existing->firebase_uid !== $principal->uid)) {
                DB::table('customers')->where('id', $existing->id)->update([
                    'firebase_project_id' => $principal->projectId, 'firebase_uid' => $principal->uid,
                    'updated_at' => $now]);
            }
            $id = $existing?->id ?? DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
                'firebase_project_id' => $principal->projectId, 'firebase_uid' => $principal->uid,
                'email' => $principal->email, 'mobile' => '201000000000', 'status' => 'active',
                'version' => 1, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $handle = bin2hex(random_bytes(32));
            $csrf = $this->secret();
            DB::table('customer_web_sessions')->insert(['handle_hash' => hash('sha256', $handle),
                'customer_id' => $id, 'firebase_session_cookie_ciphertext' => Crypt::encryptString($sessionCookie),
                'csrf_hash' => hash('sha256', $csrf), 'auth_version' => 1, 'created_at' => $now,
                'expires_at' => $now->copy()->addSeconds((int) config('customer_identity.session_lifetime_seconds'))]);

            return (object) ['handle' => $handle, 'csrf' => $csrf, 'id' => $id];
        }, 3);

        $expiresAt = now()->addSeconds((int) config('customer_identity.session_lifetime_seconds'));

        return $this->adoptGuestCart($request, (string) $customer->id,
            response()->json(['status' => true, 'message' => '', 'data' => ['customer_id' => (string) $customer->id]], 200)
                ->header('Cache-Control', 'no-store')
                ->withCookie($this->cookie((string) config('customer_identity.session_cookie'), $customer->handle, $expiresAt, true))
                ->withCookie($this->cookie((string) config('customer_identity.csrf_cookie'), $customer->csrf, $expiresAt, false)));
    }

    public function exchangeWebSession(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $this->requireVerified($request, $principal);
        $this->requireFresh($request, $principal);
        $this->limitIdentity($request, $principal, 'customer-web-session', 5);
        if (! $this->webOriginAndCsrf($request)) {
            CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
        }
        $this->strictInput($request, []);
        try {
            $customer = $this->policy->resolve($principal);
        } catch (HttpException $exception) {
            $this->failPolicy($request, $exception);
        }
        if (! $customer) {
            CustomerIdentityResponse::fail($request, 409, 'PROFILE_REQUIRED');
        }
        $initialAuthVersion = (int) $customer->auth_version;

        $bearer = substr((string) $request->header('Authorization'), 7);
        try {
            $firebaseCookie = $this->firebase->createSessionCookie($bearer, (int) config('customer_identity.session_lifetime_seconds'));
        } catch (FirebaseIdentityRejected) {
            CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        } catch (FirebaseIdentityUnavailable) {
            CustomerIdentityResponse::fail($request, 503, 'SERVICE_UNAVAILABLE');
        }

        $handle = bin2hex(random_bytes(32));
        $csrf = $this->secret();
        try {
            [$customer, $expiresAt] = DB::transaction(function () use ($principal, $customer, $initialAuthVersion, $firebaseCookie, $handle, $csrf): array {
                $current = $this->policy->resolve($principal, lock: true);
                abort_unless($current && (int) $current->id === (int) $customer->id
                    && (int) $current->auth_version === $initialAuthVersion, 401);
                $createdAt = now();
                $expiresAt = $createdAt->copy()->addSeconds((int) config('customer_identity.session_lifetime_seconds'));
                DB::table('customer_web_sessions')->insert([
                    'handle_hash' => hash('sha256', $handle),
                    'customer_id' => $current->id,
                    'firebase_session_cookie_ciphertext' => Crypt::encryptString($firebaseCookie),
                    'csrf_hash' => hash('sha256', $csrf),
                    'auth_version' => $current->auth_version,
                    'created_at' => $createdAt,
                    'expires_at' => $expiresAt,
                    'revoked_at' => null,
                ]);

                return [$current, $expiresAt];
            }, 3);
        } catch (HttpException $exception) {
            $this->failPolicy($request, $exception);
        }
        $this->audit('customer.web_session_created', (int) $customer->id, $request, []);

        return $this->adoptGuestCart($request, (string) $customer->id,
            CustomerIdentityResponse::success($request, ['user' => $this->project($customer)])
                ->header('ETag', $this->etag($customer))
                ->withCookie($this->cookie(config('customer_identity.session_cookie'), $handle, $expiresAt, true))
                ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, $expiresAt, false)));
    }

    public function logout(Request $request): JsonResponse
    {
        if ($request->headers->has('Authorization')) {
            CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }
        $handle = $request->cookie(config('customer_identity.session_cookie'));
        if (is_string($handle) && preg_match('/\A[a-f0-9]{64}\z/', $handle)) {
            $csrfCookie = $request->cookie(config('customer_identity.csrf_cookie'));
            $csrfHeader = $request->header('X-Customer-CSRF');
            $origin = $request->header('Origin');
            if (! is_string($csrfCookie) || ! is_string($csrfHeader) || ! hash_equals($csrfCookie, $csrfHeader)
                || ! is_string($origin) || ! hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim($origin, '/'))) {
                CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
            }
            $session = DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))->whereNull('revoked_at')->first();
            if ($session) {
                if (! hash_equals($session->csrf_hash, hash('sha256', $csrfCookie))) {
                    CustomerIdentityResponse::fail($request, 403, 'CSRF_FAILED');
                }
                DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))->update(['revoked_at' => now()]);
                $this->audit('customer.web_session_revoked', (int) $session->customer_id, $request, []);
            }
        }

        return CustomerIdentityResponse::success($request, ['revoked' => $handle !== null])
            ->withCookie($this->cookie(config('customer_identity.session_cookie'), '', now()->subYear(), true))
            ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), '', now()->subYear(), false));
    }

    public function me(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $this->limitIdentity($request, $this->principal($request), 'customer-profile-read', 120);

        return CustomerIdentityResponse::success($request, $this->project($customer), 200, ['ETag' => $this->etag($customer)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $data = $this->strictInput($request, self::PROFILE_FIELDS);
        if ($data === []) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR');
        }
        $data = $this->validateProfile($data, false);
        $ifMatch = $request->header('If-Match');
        if (! is_string($ifMatch) || $ifMatch === '') {
            CustomerIdentityResponse::fail($request, 428, 'PRECONDITION_REQUIRED');
        }
        if (! hash_equals($this->etag($customer), $ifMatch)) {
            CustomerIdentityResponse::fail($request, 412, 'VERSION_CONFLICT');
        }
        $principal = $this->principal($request);
        if (array_key_exists('mobile', $data)) {
            if ($request->attributes->get('customerSession') && ! $request->attributes->get('customerIdentityProofValidated')) {
                CustomerIdentityResponse::fail($request, 403, 'REAUTHENTICATION_REQUIRED');
            }
            $this->requireFresh($request, $principal);
        }

        try {
            $updated = DB::transaction(function () use ($customer, $data, $ifMatch, $principal, $request): object {
                $current = DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first();
                abort_unless($current && $current->status === 'active', 403);
                $authorized = $this->policy->resolve(
                    $principal,
                    session: $request->attributes->get('customerSession'),
                    lock: true,
                    request: $request,
                    lockSession: true,
                );
                abort_unless($authorized && (int) $authorized->id === (int) $current->id, 401);
                abort_unless(hash_equals($this->etag($current), $ifMatch), 412);
                $changes = [];
                foreach (self::PROFILE_FIELDS as $field) {
                    if (array_key_exists($field, $data) && $current->{$field} !== $data[$field]) {
                        $changes[$field] = $data[$field];
                    }
                }
                if ($changes !== []) {
                    $changes['version'] = $current->version + 1;
                    $changes['updated_at'] = now();
                    DB::table('customers')->where('id', $current->id)->update($changes);
                }

                return DB::table('customers')->where('id', $current->id)->first();
            }, 3);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 412) {
                CustomerIdentityResponse::fail($request, 412, 'VERSION_CONFLICT');
            }
            $this->failPolicy($request, $exception);
        }

        return CustomerIdentityResponse::success($request, $this->project($updated), 200, ['ETag' => $this->etag($updated)]);
    }

    public function synchronizeIdentity(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $this->requireVerified($request, $principal);
        $this->requireFresh($request, $principal);
        $this->limitIdentity($request, $principal, 'customer-identity-sync', 20);
        $this->strictInput($request, []);
        try {
            $customer = $this->policy->resolve($principal, allowLocalEmailMismatch: true,
                session: $request->attributes->get('customerSession'));
        } catch (HttpException $exception) {
            $this->failPolicy($request, $exception);
        }
        if (! $customer) {
            CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }
        $requestCustomerCookie = $request->cookie(config('customer_identity.session_cookie'));
        if ($requestCustomerCookie !== null) {
            $boundSession = $request->attributes->get('customerSession');
            if (! $boundSession || (int) $boundSession->customer_id !== (int) $customer->id) {
                CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
            }
        }

        try {
            $updated = DB::transaction(function () use ($customer, $principal, $request): array {
                $current = $this->policy->resolve($principal, allowLocalEmailMismatch: true,
                    session: $request->attributes->get('customerSession'), lock: true,
                    request: $request, lockSession: true);
                abort_unless($current && (int) $current->id === (int) $customer->id, 403);
                $owner = DB::table('customers')->where('email', $principal->email)->where('id', '<>', $current->id)->lockForUpdate()->first();
                abort_if($owner !== null, 409);
                $changed = $current->email !== $principal->email;
                if ($changed) {
                    DB::table('customers')->where('id', $current->id)->update([
                        'email' => $principal->email,
                        'version' => $current->version + 1,
                        'updated_at' => now(),
                    ]);
                    DB::table('customer_web_sessions')->where('customer_id', $current->id)->whereNull('revoked_at')
                        ->update(['revoked_at' => now()]);
                    $this->audit('customer.identity_synchronized', (int) $current->id, $request, []);
                }

                return [DB::table('customers')->where('id', $current->id)->first(), $changed];
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            throw $exception;
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() === 409) {
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            $this->failPolicy($request, $exception);
        }

        [$updated, $changed] = $updated;
        $response = CustomerIdentityResponse::success($request, $this->project($updated), 200, ['ETag' => $this->etag($updated)]);
        if ($changed && $request->attributes->get('customerSession')) {
            $response = $response->withCookie($this->cookie(config('customer_identity.session_cookie'), '', now()->subYear(), true));
            $response = $response->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $this->secret(), now()->addMinutes(10), false));
        }

        return $response;
    }

    /**
     * A visitor who filled a cart before signing in keeps it: the lines move to
     * the customer's cart inside the same request that establishes the session,
     * and the guest cookie is cleared so signing out later does not resurrect a
     * cart that has already been merged.
     */
    private function adoptGuestCart(Request $request, string $customerId, JsonResponse $response): JsonResponse
    {
        $token = GuestCartCookie::token($request);
        if ($token === null) {
            return $response;
        }
        $this->carts->mergeGuest(CartOwner::guest(GuestCartCookie::hash($token)), $customerId);

        return $response->withCookie(GuestCartCookie::forget());
    }

    private function principal(Request $request): FirebasePrincipal
    {
        $principal = $request->attributes->get('firebasePrincipal');
        abort_unless($principal instanceof FirebasePrincipal, 401);

        return $principal;
    }

    private function strictInput(Request $request, array $allowed): array
    {
        $raw = $request->getContent();
        try {
            $decoded = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR');
        }
        if (! $request->isJson() || ! $decoded instanceof \stdClass || $request->query->count() > 0
            || $this->hasDuplicateTopLevelKeys($raw)) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR');
        }
        $body = get_object_vars($decoded);
        if (array_diff(array_keys($body), $allowed) !== []) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR');
        }

        return $body;
    }

    private function hasDuplicateTopLevelKeys(string $json): bool
    {
        $length = strlen($json);
        $index = 0;
        $skipWhitespace = static function () use (&$index, $length, $json): void {
            while ($index < $length && str_contains(" \t\r\n", $json[$index])) {
                $index++;
            }
        };
        $readString = static function () use (&$index, $length, $json): ?string {
            $start = $index;
            if ($index >= $length || $json[$index] !== '"') {
                return null;
            }
            $index++;
            while ($index < $length) {
                if ($json[$index] === '\\') {
                    $index += 2;

                    continue;
                }
                if ($json[$index++] === '"') {
                    try {
                        return json_decode(substr($json, $start, $index - $start), true, 512, JSON_THROW_ON_ERROR);
                    } catch (\JsonException) {
                        return null;
                    }
                }
            }

            return null;
        };

        $skipWhitespace();
        if ($index >= $length || $json[$index++] !== '{') {
            return false;
        }
        $keys = [];
        $skipWhitespace();
        while ($index < $length && $json[$index] !== '}') {
            $key = $readString();
            if ($key === null) {
                return false;
            }
            if (isset($keys[$key])) {
                return true;
            }
            $keys[$key] = true;
            $skipWhitespace();
            if ($index >= $length || $json[$index++] !== ':') {
                return false;
            }
            $skipWhitespace();
            if ($index >= $length) {
                return false;
            }
            if ($json[$index] === '"') {
                if ($readString() === null) {
                    return false;
                }
            } elseif ($json[$index] === '{' || $json[$index] === '[') {
                $stack = [$json[$index] === '{' ? '}' : ']'];
                $index++;
                $inString = false;
                $escaped = false;
                while ($index < $length && $stack !== []) {
                    $character = $json[$index++];
                    if ($inString) {
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($character === '\\') {
                            $escaped = true;
                        } elseif ($character === '"') {
                            $inString = false;
                        }

                        continue;
                    }
                    if ($character === '"') {
                        $inString = true;
                    } elseif ($character === '{') {
                        $stack[] = '}';
                    } elseif ($character === '[') {
                        $stack[] = ']';
                    } elseif ($character === '}' || $character === ']') {
                        array_pop($stack);
                    }
                }
                if ($stack !== []) {
                    return false;
                }
            } else {
                while ($index < $length && $json[$index] !== ',' && $json[$index] !== '}') {
                    $index++;
                }
            }
            $skipWhitespace();
            if ($index < $length && $json[$index] === ',') {
                $index++;
                $skipWhitespace();

                continue;
            }
            break;
        }

        return false;
    }

    private function validateProfile(array $data, bool $registration): array
    {
        $rules = [
            'mobile' => [$registration ? 'required' : 'sometimes', 'string', 'max:20', 'regex:/\A(?:\+201[0125][0-9]{8}|01[0125][0-9]{8})\z/'],
            'display_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'locale' => ['sometimes', 'nullable', 'in:ar,en'],
        ];
        validator($data, $rules)->validate();
        if (array_key_exists('mobile', $data)) {
            $normalized = $this->normalizeEgyptianMobile($data['mobile']);
            if ($normalized === null) {
                CustomerIdentityResponse::fail(request(), 422, 'VALIDATION_ERROR', ['mobile' => [__('api.VALIDATION_ERROR')]]);
            }
            $data['mobile'] = $normalized;
        }

        return $data;
    }

    private function requireVerified(Request $request, FirebasePrincipal $principal): void
    {
        if (! $principal->emailVerified) {
            CustomerIdentityResponse::fail($request, 403, 'EMAIL_VERIFICATION_REQUIRED');
        }
    }

    private function assertTokenEmailCurrent(Request $request, FirebasePrincipal $principal): void
    {
        if ($principal->tokenEmail !== $principal->email) {
            CustomerIdentityResponse::fail($request, 409, 'IDENTITY_SYNC_REQUIRED');
        }
    }

    private function failPolicy(Request $request, HttpException $exception): never
    {
        $code = match ($exception->getStatusCode()) {
            409 => 'IDENTITY_SYNC_REQUIRED',
            403 => $exception->getMessage() === 'EMAIL_VERIFICATION_REQUIRED' ? 'EMAIL_VERIFICATION_REQUIRED' : 'FORBIDDEN',
            default => 'UNAUTHENTICATED',
        };
        CustomerIdentityResponse::fail($request, $exception->getStatusCode(), $code);
    }

    private function requireFresh(Request $request, FirebasePrincipal $principal): void
    {
        $now = now()->timestamp;
        if ($principal->authTime > $now + 30 || $now - $principal->authTime > (int) config('customer_identity.fresh_auth_seconds')) {
            CustomerIdentityResponse::fail($request, 403, 'REAUTHENTICATION_REQUIRED');
        }
    }

    private function limitRegistration(Request $request, FirebasePrincipal $principal): void
    {
        $this->limitIp($request, 'customer-register');
        $this->limitIdentity($request, $principal, 'customer-register', 10);
    }

    private function limitIdentity(Request $request, FirebasePrincipal $principal, string $operation, int $maximum): void
    {
        $identity = $principal->projectId."\0".$principal->uid."\0".$request->ip();
        $key = $operation.':'.hash_hmac('sha256', $identity, (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, $maximum)) {
            CustomerIdentityResponse::fail($request, 429, 'RATE_LIMIT_EXCEEDED', [], ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);
    }

    private function limitIp(Request $request, string $operation): void
    {
        $key = $operation.':ip:'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, 120)) {
            CustomerIdentityResponse::fail($request, 429, 'RATE_LIMIT_EXCEEDED', [], ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);
    }

    private function project(object $customer): array
    {
        return [
            'id' => $customer->public_id,
            'mobile' => $customer->mobile,
            'email' => $customer->email,
            'display_name' => $customer->display_name,
            'locale' => $customer->locale,
            'status' => $customer->status,
            'version' => (int) $customer->version,
        ];
    }

    private function etag(object $customer): string
    {
        return '"v'.$customer->version.'-'.$customer->public_id.'"';
    }

    private function webOriginAndCsrf(Request $request): bool
    {
        $origin = $request->header('Origin');
        $cookie = $request->cookie(config('customer_identity.csrf_cookie'));
        $header = $request->header('X-Customer-CSRF');

        return is_string($origin)
            && hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim($origin, '/'))
            && is_string($cookie) && is_string($header) && hash_equals($cookie, $header);
    }

    private function trustedSessionBootstrap(Request $request): bool
    {
        $origin = $request->header('Origin');
        if (is_string($origin) && hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim($origin, '/'))) {
            return true;
        }
        $referer = $request->header('Referer');

        return $request->header('Sec-Fetch-Site') === 'same-origin' && is_string($referer)
            && hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim((string) parse_url($referer, PHP_URL_SCHEME).'://'.parse_url($referer, PHP_URL_HOST).(parse_url($referer, PHP_URL_PORT) ? ':'.parse_url($referer, PHP_URL_PORT) : ''), '/'));
    }

    private function csrfBootstrapResponse(Request $request, string $csrf, bool $clearSession = false): Response
    {
        $response = $this->emptyNoStore()
            ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, now()->addMinutes(10), false));
        if ($clearSession) {
            $response = $response->withCookie($this->cookie(config('customer_identity.session_cookie'), '', now()->subYear(), true));
        }

        return $response;
    }

    private function emptyNoStore(): Response
    {
        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    private function cookie(string $name, string $value, \DateTimeInterface $expiresAt, bool $httpOnly): Cookie
    {
        return Cookie::create($name, $value, $expiresAt, '/', null,
            (bool) config('customer_identity.secure_cookies'), $httpOnly, false, 'lax');
    }

    private function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function normalizeEgyptianMobile(string $mobile): ?string
    {
        $value = preg_replace('/[\s()-]/', '', $mobile);
        if (is_string($value) && preg_match('/\A01[0125][0-9]{8}\z/', $value)) {
            return '+20'.substr($value, 1);
        }
        if (is_string($value) && preg_match('/\A\+201[0125][0-9]{8}\z/', $value)) {
            return $value;
        }

        return null;
    }

    private function audit(string $event, ?int $customerId, Request $request, array $metadata): void
    {
        if (! DB::getSchemaBuilder()->hasTable('audit_events')) {
            return;
        }
        DB::table('audit_events')->insert([
            'actor_type' => $customerId === null ? 'provider' : 'customer',
            'actor_customer_id' => $customerId,
            'event_type' => $event,
            'subject_type' => $customerId === null ? null : 'customer',
            'subject_id' => $customerId,
            'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }
}
