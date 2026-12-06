<?php

namespace App\Identity;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

final class AdminIdentity
{
    public const COOKIE = '__Host-dental-admin';

    public const CSRF = '__Host-dental-admin-csrf';

    public function ensureSynthetic(): void
    {
        abort_unless(app()->environment('testing') && config('admin_identity.enabled')
            && DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'dental_shop_test'
            && config('database.connections.mysql.host') === '127.0.0.1'
            && (int) config('database.connections.mysql.port') === 3308
            && ! config('database.connections.mysql.url'), 404);
    }

    public function secret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function digest(string $purpose, string $value): string
    {
        $key = (string) config('app.key');
        abort_if($key === '', 503);

        return hash_hmac('sha256', $purpose."\0".$value, $key, true);
    }

    public function password(string $password): string
    {
        $length = mb_strlen($password);
        $blocked = file(config_path('admin-password-blocklist.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($length < 15 || $length > 128 || str_contains($password, "\0")
            || in_array(mb_strtolower($password), $blocked ?: [], true)) {
            throw ValidationException::withMessages(['password' => ['Choose a different password of 15–128 characters.']]);
        }

        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public function validPassword(?stdClass $user, string $password): bool
    {
        // An Argon2id sentinel keeps unknown-account verification on the same algorithm.
        $hash = $user?->password_hash ?? '$argon2id$v=19$m=65536,t=4,p=1$YS9KbTZPbUE2S3FHWjlMXw$NLhpFI7FLGkqHuBagqfjcsO6NKh3zaOgmiYd9db6V6w';
        $matches = password_verify($password, $hash);

        return $matches && $user?->status === 'active' && $user->password_hash !== null;
    }

    public function owner(stdClass $user): bool
    {
        return DB::table('admin_owner_bootstrap')->where('owner_id', $user->id)->exists()
            && DB::table('admin_role_assignments as a')->join('admin_roles as r', 'r.id', '=', 'a.role_id')
                ->where('a.admin_user_id', $user->id)->whereNull('a.revoked_at')->where('r.code', 'owner')->exists();
    }

    public function ownerPermission(stdClass $user, string $permission): bool
    {
        return $this->owner($user) && DB::table('admin_roles')->where('code', 'owner')
            ->whereJsonContains('permission_codes', $permission)->exists();
    }

    public function bootstrap(string $username, string $name, string $password): void
    {
        $this->ensureSynthetic();
        if (trim($username) !== $username || trim($name) === '' || mb_strlen($name) > 150
            || ! preg_match('/\A[a-zA-Z0-9_.-]{1,120}\z/', $username)) {
            throw ValidationException::withMessages(['username' => ['Invalid username or display name.']]);
        }
        $hash = $this->password($password);
        DB::transaction(function () use ($username, $name, $hash): void {
            abort_if(DB::table('admin_owner_bootstrap')->exists()
                || DB::table('admin_roles')->where('code', 'owner')->exists(), 409);
            $timestamps = ['created_at' => now(), 'updated_at' => now()];
            $id = DB::table('admin_users')->insertGetId($timestamps + [
                'username' => $username, 'display_name' => $name, 'status' => 'active', 'password_hash' => $hash,
            ]);
            DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $id, 'created_at' => now()]);
            $role = DB::table('admin_roles')->insertGetId($timestamps + [
                'code' => 'owner', 'name' => 'Owner', 'permission_codes' => json_encode(['PERM-21', 'PERM-20']),
            ]);
            DB::table('admin_role_assignments')->insert($timestamps + [
                'admin_user_id' => $id, 'role_id' => $role, 'assigned_by' => $id, 'assigned_at' => now(),
            ]);
            $this->audit('owner_provisioned', null, (string) $id);
        });
    }

    public function audit(string $event, ?stdClass $actor, ?string $subject, ?Request $request = null, string $outcome = 'success', ?string $reason = null): void
    {
        DB::table('audit_events')->insert([
            'actor_type' => $actor ? 'admin' : 'system', 'actor_admin_id' => $actor?->id,
            'subject_type' => 'admin', 'subject_id' => $subject, 'event_type' => 'identity.'.$event,
            'safe_metadata' => json_encode(['outcome' => $outcome, 'reason_code' => $reason]),
            'occurred_at' => now(), 'created_at' => now(),
            'correlation_id' => $request?->attributes->get('requestId') ?? Str::uuid()->toString(),
        ]);
    }

    public function limit(Request $request, string $purpose, string $identity): void
    {
        $ip = (string) $request->ip();
        foreach (["$purpose|$ip" => 30, "$purpose|$ip|".mb_strtolower($identity) => 5] as $context => $maximum) {
            $key = bin2hex($this->digest('rate-limit', $context));
            if (RateLimiter::tooManyAttempts($key, $maximum)) {
                abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
            }
            RateLimiter::hit($key, 60);
        }
    }

    public function session(Request $request, bool $lock = false): ?stdClass
    {
        abort_if($request->headers->has('Authorization'), 401);
        if ($request->isMethodSafe()) {
            $origin = $request->headers->get('Origin');
            abort_if(($origin !== null && $origin !== config('admin_identity.origin'))
                || $request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        }
        $cookie = $request->cookie(self::COOKIE);
        if (! is_string($cookie) || ! preg_match('/\A[A-Za-z0-9_-]{43}\z/', $cookie)) {
            return null;
        }
        $session = DB::table('admin_sessions')->where('handle_hash', $this->digest('session', $cookie))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $session || $session->revoked_at || Carbon::parse($session->absolute_expires_at)->lte(now())
            || Carbon::parse($session->last_activity_at)->addSeconds(config('admin_identity.idle'))->lte(now())) {
            return null;
        }

        return $session;
    }

    public function user(stdClass $session, bool $lock = false): stdClass
    {
        abort_if($session->stage === 'transport', 401);
        $user = DB::table('admin_users')->where('id', $session->admin_user_id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($user && $user->status === 'active' && $user->password_hash !== null
            && (string) $user->auth_version === (string) $session->auth_version, 401);

        return $user;
    }

    public function csrf(Request $request, stdClass $session): void
    {
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        $provided = $request->headers->get('X-Admin-CSRF');
        abort_unless(is_string($provided) && hash_equals(Crypt::decryptString($session->csrf_state), $provided), 419);
    }

    public function newSession(?stdClass $user, string $stage, ?stdClass $previous = null, bool $verified = false): array
    {
        $handle = $this->secret();
        $csrf = $this->secret();
        $issued = now();
        $expires = $stage === 'active' || $stage === 'mfa_required'
            ? $issued->copy()->addSeconds(config('admin_identity.absolute'))
            : $issued->copy()->addSeconds(config('admin_identity.restricted'));
        if ($verified && $previous) {
            $issued = Carbon::parse($previous->issued_at);
            $expires = Carbon::parse($previous->absolute_expires_at);
        }
        DB::table('admin_sessions')->insert([
            'handle_hash' => $this->digest('session', $handle),
            'admin_user_id' => $user?->id, 'auth_version' => $user?->auth_version,
            'stage' => $stage, 'issued_at' => $issued, 'last_activity_at' => now(),
            'absolute_expires_at' => $expires, 'mfa_verified_at' => $verified ? now() : null,
            'csrf_state' => Crypt::encryptString($csrf),
        ]);
        if ($previous) {
            DB::table('admin_sessions')->where('handle_hash', $previous->handle_hash)->update(['revoked_at' => now()]);
        }

        return [$handle, $csrf];
    }

    public function proof(stdClass $session, string $limit = 'mfa'): bool
    {
        return $session->stage === 'active' && $session->mfa_verified_at
            && Carbon::parse($session->mfa_verified_at)->addSeconds(config("admin_identity.$limit"))->gt(now());
    }

    public function requireOwner(stdClass $user, stdClass $session, bool $fresh = true, string $permission = 'PERM-21'): void
    {
        abort_unless($this->ownerPermission($user, $permission), 403);
        if (! $this->proof($session, $fresh ? 'fresh' : 'mfa')) {
            $this->mfaRequired();
        }
    }

    public function mfaRequired(): never
    {
        throw new HttpResponseException(response()->json([
            'status' => false, 'message' => 'MFA verification required.', 'code' => 'MFA_REQUIRED', 'data' => null,
        ], 403));
    }

    public function projection(stdClass $user): array
    {
        $codes = DB::table('admin_role_assignments as a')->join('admin_roles as r', 'r.id', '=', 'a.role_id')
            ->where('a.admin_user_id', $user->id)->whereNull('a.revoked_at')->orderBy('r.code')->pluck('r.code')->all();

        return ['id' => (string) $user->id, 'username' => $user->username, 'display_name' => $user->display_name,
            'status' => $user->status, 'version' => (int) $user->version, 'role_codes' => $codes];
    }

    public function sessionProjection(stdClass $user, stdClass $session): array
    {
        $owner = $this->owner($user);
        $required = $owner || $user->mfa_initialized_at !== null;
        $verified = $this->proof($session);
        $permitted = $this->ownerPermission($user, 'PERM-21') && $this->proof($session, 'fresh');
        $stage = $session->stage === 'active' && $required && ! $verified ? 'mfa_required' : $session->stage;

        return ['user' => $this->projection($user), 'mfa_required' => $required, 'mfa_verified' => $verified,
            'stage' => $stage, 'owner_security_access' => ['staff_onboarding' => $permitted,
                'staff_recovery' => $permitted, 'staff_security_management' => $permitted]];
    }

    public function revokeAccess(stdClass $user): void
    {
        DB::table('admin_users')->where('id', $user->id)->increment('auth_version', 1, ['updated_at' => now()]);
        DB::table('admin_sessions')->where('admin_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function issue(stdClass $user, string $purpose, ?int $lifetime, ?stdClass $actor = null, ?string $reason = null): array
    {
        $this->currentProof($user, $purpose)->update(['revoked_at' => now()]);
        $code = $this->secret();
        $expiry = $lifetime === null ? null : now()->addSeconds($lifetime);
        DB::table('admin_security_proofs')->insert([
            'admin_user_id' => $user->id, 'purpose' => $purpose, 'secret_hash' => $this->digest($purpose, $code),
            'issued_by' => $actor?->id, 'reason_code' => $reason, 'issued_at' => now(), 'expires_at' => $expiry,
        ]);

        return [$code, $expiry?->toISOString()];
    }

    public function currentProof(stdClass $user, string $purpose): Builder
    {
        return DB::table('admin_security_proofs')->where('admin_user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('revoked_at')->whereNull('consumed_at');
    }

    public function consume(stdClass $user, string $purpose, string $code): void
    {
        $proof = $this->currentProof($user, $purpose)->lockForUpdate()->first();
        abort_unless($proof && (! $proof->expires_at || Carbon::parse($proof->expires_at)->gt(now()))
            && hash_equals($proof->secret_hash, $this->digest($purpose, $code)), 401);
        DB::table('admin_security_proofs')->where('id', $proof->id)->update(['consumed_at' => now()]);
    }
}
