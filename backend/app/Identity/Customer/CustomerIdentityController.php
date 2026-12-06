<?php

namespace App\Identity\Customer;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CustomerIdentityController
{
    private const array PROFILE_FIELDS = ['mobile', 'display_name', 'locale'];

    public function __construct(private readonly CustomerFirebaseAuth $firebase) {}

    public function csrfCookie(Request $request): JsonResponse
    {
        $this->limitIp($request, 'customer-csrf');
        if ($request->headers->has('Origin')
            && ! hash_equals(rtrim((string) config('customer_identity.web_origin'), '/'), rtrim((string) $request->header('Origin'), '/'))) {
            CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }
        $csrf = $this->secret();

        return response()->noContent()
            ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, 10, false));
    }

    public function register(Request $request): JsonResponse
    {
        $principal = $this->principal($request);
        $this->requireVerified($request, $principal);
        $data = $this->strictInput($request, self::PROFILE_FIELDS);
        $data = $this->validateProfile($data, true);
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || ! Str::isUuid($key)) {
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
            [$customer, $created] = DB::transaction(function () use ($principal, $data, $key, $hash, $email, $request): array {
                $replay = DB::table('customer_identity_idempotency')
                    ->where('firebase_project_id', $principal->projectId)->where('firebase_uid', $principal->uid)
                    ->where('operation', 'F01-API-001')->where('request_key', strtolower($key))->lockForUpdate()->first();
                if ($replay) {
                    abort_unless(hash_equals($replay->request_hash, $hash), 409);
                    $customer = DB::table('customers')->where('id', $replay->customer_id)->first();
                    abort_unless($customer && $customer->status === 'active', 403);

                    return [$customer, false];
                }

                $identity = DB::table('customers')->where('firebase_project_id', $principal->projectId)
                    ->where('firebase_uid', $principal->uid)->lockForUpdate()->first();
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

                DB::table('customer_identity_idempotency')->insert([
                    'firebase_project_id' => $principal->projectId,
                    'firebase_uid' => $principal->uid,
                    'operation' => 'F01-API-001',
                    'request_key' => strtolower($key),
                    'request_hash' => $hash,
                    'customer_id' => $customerId,
                    'created_at' => now(),
                ]);

                return [$customer, ! $identity];
            }, 3);
        } catch (QueryException $exception) {
            if (! in_array((int) ($exception->errorInfo[1] ?? 0), [1062], true)) {
                throw $exception;
            }
            $recovered = DB::transaction(function () use ($principal, $data, $key, $hash): ?array {
                $replay = DB::table('customer_identity_idempotency')->where('firebase_project_id', $principal->projectId)
                    ->where('firebase_uid', $principal->uid)->where('operation', 'F01-API-001')
                    ->where('request_key', strtolower($key))->lockForUpdate()->first();
                if ($replay) {
                    if (! hash_equals($replay->request_hash, $hash)) {
                        return null;
                    }
                    $customer = DB::table('customers')->where('id', $replay->customer_id)->first();

                    return $customer && $customer->status === 'active' ? [$customer, false] : null;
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
                    'created_at' => now(),
                ]);

                return [$customer, false];
            }, 3);
            if ($recovered === null) {
                $this->audit('customer.identity_conflict', null, $request, ['provider' => $principal->provider]);
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            [$customer, $created] = $recovered;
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

        return CustomerIdentityResponse::success($request, $this->project($customer), $created ? 201 : 200, ['ETag' => $this->etag($customer)]);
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
        $customer = $this->customerForIdentity($request, $principal);
        if (! $customer) {
            CustomerIdentityResponse::fail($request, 409, 'PROFILE_REQUIRED');
        }
        if ($customer->status !== 'active') {
            CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }
        if ($customer->email !== $principal->email || $principal->tokenEmail !== $principal->email) {
            CustomerIdentityResponse::fail($request, 409, 'IDENTITY_SYNC_REQUIRED');
        }
        if ($this->beforeAuthCutoff($customer->auth_valid_after, $principal->authTime)) {
            CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }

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
        $createdAt = now();
        $expiresAt = $createdAt->copy()->addSeconds((int) config('customer_identity.session_lifetime_seconds'));
        DB::table('customer_web_sessions')->insert([
            'handle_hash' => hash('sha256', $handle),
            'customer_id' => $customer->id,
            'firebase_session_cookie_ciphertext' => Crypt::encryptString($firebaseCookie),
            'csrf_hash' => hash('sha256', $csrf),
            'auth_version' => $customer->auth_version,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'revoked_at' => null,
        ]);
        $this->audit('customer.web_session_created', (int) $customer->id, $request, []);

        return CustomerIdentityResponse::success($request, ['user' => $this->project($customer)])
            ->header('ETag', $this->etag($customer))
            ->withCookie($this->cookie(config('customer_identity.session_cookie'), $handle, 7, true))
            ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), $csrf, 7, false));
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
            ->withCookie($this->cookie(config('customer_identity.session_cookie'), '', -1, true))
            ->withCookie($this->cookie(config('customer_identity.csrf_cookie'), '', -1, false));
    }

    public function me(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $this->limitIdentity($request, $this->principal($request), 'customer-profile-update', 20);

        return CustomerIdentityResponse::success($request, $this->project($customer), 200, ['ETag' => $this->etag($customer)]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $data = $this->strictInput($request, self::PROFILE_FIELDS);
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
            $updated = DB::transaction(function () use ($customer, $data, $ifMatch): object {
                $current = DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first();
                abort_unless($current && $current->status === 'active', 403);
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
            CustomerIdentityResponse::fail($request, $exception->getStatusCode(), $exception->getStatusCode() === 412 ? 'VERSION_CONFLICT' : 'FORBIDDEN');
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
        $customer = $this->customerForIdentity($request, $principal);
        if (! $customer) {
            CustomerIdentityResponse::fail($request, 401, 'UNAUTHENTICATED');
        }
        if ($customer->status !== 'active') {
            CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
        }
        $requestCustomerCookie = $request->cookie(config('customer_identity.session_cookie'));
        if ($requestCustomerCookie !== null) {
            $boundSession = $request->attributes->get('customerSession');
            if (! $boundSession || (int) $boundSession->customer_id !== (int) $customer->id) {
                CustomerIdentityResponse::fail($request, 403, 'FORBIDDEN');
            }
        }

        try {
            $updated = DB::transaction(function () use ($customer, $principal, $request): object {
                $current = DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first();
                abort_unless($current && $current->status === 'active', 403);
                $owner = DB::table('customers')->where('email', $principal->email)->where('id', '<>', $current->id)->lockForUpdate()->first();
                abort_if($owner !== null, 409);
                if ($current->email !== $principal->email) {
                    DB::table('customers')->where('id', $current->id)->update([
                        'email' => $principal->email,
                        'version' => $current->version + 1,
                        'updated_at' => now(),
                    ]);
                    DB::table('customer_web_sessions')->where('customer_id', $current->id)->whereNull('revoked_at')
                        ->update(['revoked_at' => now()]);
                    $this->audit('customer.identity_synchronized', (int) $current->id, $request, []);
                }

                return DB::table('customers')->where('id', $current->id)->first();
            }, 3);
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                CustomerIdentityResponse::fail($request, 409, 'IDENTITY_CONFLICT');
            }
            throw $exception;
        } catch (HttpException $exception) {
            CustomerIdentityResponse::fail($request, $exception->getStatusCode(), $exception->getStatusCode() === 409 ? 'IDENTITY_CONFLICT' : 'FORBIDDEN');
        }

        return CustomerIdentityResponse::success($request, $this->project($updated), 200, ['ETag' => $this->etag($updated)]);
    }

    private function principal(Request $request): FirebasePrincipal
    {
        $principal = $request->attributes->get('firebasePrincipal');
        abort_unless($principal instanceof FirebasePrincipal, 401);

        return $principal;
    }

    private function strictInput(Request $request, array $allowed): array
    {
        $body = $request->json()->all();
        if (! is_array($body) || array_diff(array_keys($body), $allowed) !== []) {
            CustomerIdentityResponse::fail($request, 422, 'VALIDATION_ERROR');
        }

        return $body;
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

    private function customerForIdentity(Request $request, FirebasePrincipal $principal): ?object
    {
        return DB::table('customers')->where('firebase_project_id', $principal->projectId)
            ->where('firebase_uid', $principal->uid)->first();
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

    private function cookie(string $name, string $value, int $minutes, bool $httpOnly)
    {
        return cookie($name, $value, $minutes, '/', null, (bool) config('customer_identity.secure_cookies'), $httpOnly, false, 'lax');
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

    private function beforeAuthCutoff(?string $cutoff, int $authTime): bool
    {
        if ($cutoff === null) {
            return false;
        }
        $instant = Carbon::parse($cutoff, 'UTC');

        return $authTime < $instant->timestamp + ((int) $instant->format('u') > 0 ? 1 : 0);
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
