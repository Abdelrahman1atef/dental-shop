<?php

namespace App\Identity;

use App\Support\DevLogin;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class AdminIdentityController
{
    public function __construct(private readonly AdminIdentity $identity) {}

    /**
     * The one-click local sign-in: the seeded owner, an active session, no password and no MFA step.
     *
     * Two locks, and the outer one decides: the route is only registered when the app runs in `testing`, so a local
     * run has no admin dev-login at all; the handler's own gate then also refuses outside local or testing, and
     * refuses whenever the flag is off. The handler check is the one a second call site inherits, which is why it
     * exists as well as the registration.
     */
    public function devLogin(Request $request): JsonResponse
    {
        DevLogin::assertEnabled('admin_identity');
        $this->identity->ensureReachable();
        DevLogin::assertSameOrigin($request, 'admin_identity');
        $ownerId = DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        abort_if($ownerId === null, 404, 'No seeded owner exists yet. Run identity:bootstrap-owner first.');
        $user = DB::table('admin_users')->where('id', $ownerId)->first();
        abort_if($user === null, 404);
        $values = DB::transaction(function () use ($user): array {
            $values = $this->identity->newSession($user, 'active', null, true);
            DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
                'actor_admin_id' => (string) $user->id, 'event_type' => 'identity.dev_login',
                'subject_type' => 'admin', 'subject_id' => (string) $user->id,
                'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(),
                'safe_metadata' => json_encode(['area' => 'admin'], JSON_THROW_ON_ERROR)]);

            return $values;
        }, 3);

        return $this->cookies($this->ok(['username' => (string) $user->username]), $values);
    }

    public function transport(Request $request): Response
    {
        $this->identity->ensureReachable();
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 403);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $session = $this->identity->session($request);
        $cookies = $session !== null
            ? [$request->cookie(AdminIdentity::COOKIE), Crypt::decryptString($session->csrf_state)]
            : $this->identity->newSession(null, 'transport');

        return $this->cookies(response()->noContent()->header('Cache-Control', 'no-store'), $cookies);
    }

    public function login(Request $request): Response
    {
        // No synthetic-environment guard and no owner precondition: this is the operation that exists before there is an
        // owner, so asking either question here would make the panel impossible to sign in to on a fresh deployment.
        $data = $this->input($request, ['username' => 'required|string|max:120', 'password' => 'present|string|max:128']);
        $this->identity->limit($request, 'login', $data['username']);
        $result = DB::transaction(function () use ($request, $data): ?array {
            $session = $this->transportSession($request);
            $user = $this->byUsername($data['username']);
            if (! $this->identity->validPassword($user, $data['password'])) {

                return null;
            }
            $factor = $this->activeFactor($user);
            $requires = $this->identity->owner($user) || $user->mfa_initialized_at !== null;
            abort_if($requires && $user->mfa_initialized_at !== null && ! $factor, 401);
            $stage = ! $requires ? 'active' : ($factor ? 'mfa_required' : 'enrollment_required');
            $cookies = $this->identity->newSession($user, $stage, $session);
            DB::table('admin_users')->where('id', $user->id)->update(['last_login_at' => now()]);
            $this->identity->audit('login_attempt', $user, (string) $user->id, $request);
            $next = DB::table('admin_sessions')->where('handle_hash', $this->identity->digest('session', $cookies[0]))->first();

            return [$this->identity->sessionProjection($user, $next), $cookies];
        }, 3);
        abort_if($result === null, 401);

        return $this->cookies($this->ok($result[0]), $result[1]);
    }

    public function me(Request $request): Response
    {
        $this->identity->ensureReachable();
        abort_if($request->query() !== [] || $request->getContent() !== '', 400);
        $session = $this->identity->session($request);
        abort_unless($session, 401);

        return $this->ok($this->identity->sessionProjection($this->identity->user($session), $session));
    }

    public function logout(Request $request): Response
    {
        return $this->command($request, function ($session) use ($request): Response {
            $this->input($request, []);
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->update(['revoked_at' => now()]);

            return $this->clearCookies($this->ok(['revoked' => true]));
        });
    }

    public function startEnrollment(Request $request): Response
    {
        return $this->command($request, function ($session, $user) use ($request): Response {
            $this->input($request, []);
            $this->requireEnrollment($session, $user);
            DB::table('auth_factors')->where('admin_user_id', $user->id)->where('enrollment_state', 'pending')
                ->update(['enrollment_state' => 'revoked', 'secret_ciphertext' => null, 'revoked_at' => now(), 'updated_at' => now()]);
            $seed = random_bytes(20);
            DB::table('auth_factors')->insert([
                'admin_user_id' => $user->id, 'factor_type' => 'totp', 'enrollment_state' => 'pending',
                'secret_ciphertext' => Crypt::encryptString(base64_encode($seed)),
                'enrollment_binding' => $session->handle_hash, 'enrollment_expires_at' => $session->absolute_expires_at,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $uri = 'otpauth://totp/'.rawurlencode('Dental Shop:'.$user->username).'?secret='.$this->base32($seed)
                .'&issuer=Dental%20Shop&algorithm=SHA1&digits=6&period=30';

            return $this->ok(['provisioning_uri' => $uri, 'expires_at' => Carbon::parse($session->absolute_expires_at)->toISOString()]);
        });
    }

    public function enrollment(Request $request): Response
    {
        $this->identity->ensureReachable();
        $this->identity->limit($request, 'enrollment', '');

        return $this->command($request, function ($session, $user) use ($request): Response {
            $data = $this->input($request, ['proof' => 'required|string|regex:/\A[0-9]{6}\z/']);
            $this->requireEnrollment($session, $user);
            $factor = DB::table('auth_factors')->where('admin_user_id', $user->id)->where('enrollment_state', 'pending')
                ->where('enrollment_binding', $session->handle_hash)->lockForUpdate()->first();
            abort_unless($factor && Carbon::parse($factor->enrollment_expires_at)->gt(now()), 401);
            $step = $this->totpStep($factor, $data['proof']);
            if ($step === null) {
                return $this->mfaFailure();
            }
            DB::table('auth_factors')->where('id', $factor->id)->update([
                'enrollment_state' => 'active', 'last_accepted_step' => $step, 'verified_at' => now(),
                'updated_at' => now(), 'enrollment_binding' => null, 'enrollment_expires_at' => null,
            ]);
            DB::table('admin_users')->where('id', $user->id)->update(['mfa_initialized_at' => $user->mfa_initialized_at ?? now()]);
            $this->identity->revokeAccess($user);
            $codes = $this->recoveryCodes($user);
            $this->identity->audit('mfa_enrolled', $user, (string) $user->id, $request);

            return $this->clearCookies($this->ok(['mfa_verified' => false] + $codes));
        });
    }

    public function challenge(Request $request): Response
    {
        return $this->command($request, function ($session, $user) use ($request): Response {
            $this->input($request, []);
            abort_unless(in_array($session->stage, ['active', 'mfa_required'], true) && $this->activeFactor($user), 403);
            $this->identity->limit($request, 'mfa-challenge', (string) $user->id);
            $this->identity->currentProof($user, 'totp_challenge')->update(['revoked_at' => now()]);
            $expires = now()->addSeconds(config('admin_identity.challenge'))->min(Carbon::parse($session->absolute_expires_at));
            $id = DB::table('admin_security_proofs')->insertGetId([
                'admin_user_id' => $user->id, 'purpose' => 'totp_challenge', 'auth_version' => $user->auth_version,
                'session_binding' => $session->handle_hash, 'issued_at' => now(), 'expires_at' => $expires,
            ]);

            return $this->ok(['challenge_id' => (string) $id, 'expires_at' => $expires->toISOString(), 'method' => 'totp']);
        });
    }

    public function verify(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        $this->identity->limit($request, 'mfa-verify', (string) ($this->identity->session($request)?->admin_user_id ?? 'unknown'));

        return $this->command($request, function ($session, $user) use ($request, $id): Response {
            $data = $this->input($request, ['proof' => 'required|string|regex:/\A[0-9]{6}\z/']);
            $challenge = $this->identity->currentProof($user, 'totp_challenge')->where('id', $this->id($id))
                ->where('auth_version', $user->auth_version)->where('session_binding', $session->handle_hash)
                ->lockForUpdate()->first();
            $factor = $this->activeFactor($user);
            abort_unless($challenge && $factor && Carbon::parse($challenge->expires_at)->gt(now()), 401);
            $step = $this->totpStep($factor, $data['proof']);
            if ($step === null) {
                return $this->mfaFailure();
            }
            DB::table('admin_security_proofs')->where('id', $challenge->id)->update(['consumed_at' => now()]);
            DB::table('auth_factors')->where('id', $factor->id)->update(['last_accepted_step' => $step, 'updated_at' => now()]);
            $cookies = $this->identity->newSession($user, 'active', $session, true);
            $this->identity->audit('mfa_attempt', $user, (string) $user->id, $request);

            return $this->cookies($this->ok(['mfa_verified' => true]), $cookies);
        });
    }

    public function activate(Request $request): Response
    {
        $this->identity->ensureReachable();
        $data = $this->input($request, ['username' => 'required|string|max:120',
            'activation_code' => $this->codeRule(), 'password' => 'present|string|max:128']);
        $this->identity->limit($request, 'activation', $data['username']);

        return DB::transaction(function () use ($request, $data): Response {
            $this->transportSession($request);
            $user = $this->byUsername($data['username']);
            abort_unless($user && $user->status === 'active' && $user->password_hash === null, 401);
            $this->identity->consume($user, 'activation', $data['activation_code']);
            DB::table('admin_users')->where('id', $user->id)->increment('version', 1, [
                'password_hash' => $this->identity->password($data['password']), 'updated_at' => now(),
            ]);
            $this->identity->audit('staff_activated', $user, (string) $user->id, $request);

            return $this->ok(['activated' => true]);
        }, 3);
    }

    public function recover(Request $request): Response
    {
        $this->identity->ensureReachable();
        $data = $this->input($request, ['username' => 'required|string|max:120', 'password' => 'present|string|max:128',
            'method' => 'required|in:recovery_code,owner_emergency,staff_recovery', 'code' => $this->codeRule()]);
        $this->identity->limit($request, 'recovery', $data['username']);

        return DB::transaction(function () use ($request, $data): Response {
            $session = $this->transportSession($request);
            $user = $this->byUsername($data['username']);
            abort_unless($this->identity->validPassword($user, $data['password']) && $user->mfa_initialized_at !== null, 401);
            $owner = $this->identity->owner($user);
            abort_if(($owner && $data['method'] === 'staff_recovery') || (! $owner && $data['method'] === 'owner_emergency'), 401);
            $this->identity->consume($user, $data['method'], $data['code']);
            DB::table('auth_factors')->where('admin_user_id', $user->id)->whereIn('enrollment_state', ['active', 'pending'])->update([
                'enrollment_state' => 'revoked', 'secret_ciphertext' => null, 'revoked_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_security_proofs')->where('admin_user_id', $user->id)->whereNull('consumed_at')->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            $this->identity->revokeAccess($user);
            $expires = now()->addSeconds(config('admin_identity.restricted'));
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->update([
                'admin_user_id' => $user->id, 'auth_version' => $user->auth_version + 1, 'stage' => 'recovery_enrollment',
                'issued_at' => now(), 'last_activity_at' => now(), 'absolute_expires_at' => $expires,
            ]);
            $this->identity->audit('recovery_started', $user, (string) $user->id, $request, reason: $data['method']);

            return $this->ok(['stage' => 'recovery_enrollment', 'expires_at' => $expires->toISOString()]);
        }, 3);
    }

    public function changePassword(Request $request): Response
    {
        return $this->command($request, function ($session, $user) use ($request): Response {
            $data = $this->input($request, ['current_password' => 'present|string|max:128', 'new_password' => 'present|string|max:128']);
            abort_unless($session->stage === 'active' || $session->stage === 'mfa_required', 403);
            if (($this->identity->owner($user) || $user->mfa_initialized_at) && ! $this->identity->proof($session, 'fresh')) {
                $this->identity->mfaRequired();
            }
            abort_unless($this->identity->validPassword($user, $data['current_password']), 401);
            DB::table('admin_users')->where('id', $user->id)->increment('version', 1, [
                'password_hash' => $this->identity->password($data['new_password']), 'updated_at' => now(),
            ]);
            $this->identity->revokeAccess($user);
            $this->identity->audit('password_changed', $user, (string) $user->id, $request);

            return $this->clearCookies($this->ok(['changed' => true]));
        });
    }

    public function createStaff(Request $request): Response
    {
        return $this->command($request, function ($session, $owner) use ($request): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-21');
            $data = $this->input($request, ['username' => 'required|string|max:120|regex:/\A[a-zA-Z0-9_.-]+\z/',
                'display_name' => 'required|string|max:150']);

            return $this->idempotent($request, $owner, 'create-staff', $data, 201, function () use ($data, $owner, $request): array {
                if (DB::table('admin_users')->where('username', $data['username'])->exists()) {
                    $this->conflict('INVALID_STATE_TRANSITION');
                }
                $id = (string) DB::table('admin_users')->insertGetId($data + [
                    'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $staff = $this->staff($id, true);
                // The account's own role is created with it and starts empty: DEP-018 gives nobody a
                // permission by default, and F14-API-044 is how the owner adds what the job needs.
                $this->identity->createPersonalRole($staff, $owner);
                [$code, $expiry] = $this->identity->issue($staff, 'activation', config('admin_identity.activation'), $owner);
                $this->identity->audit('staff_created', $owner, $id, $request);

                return ['user' => $this->identity->projection($staff), 'activation_code' => $code, 'expires_at' => $expiry];
            });
        });
    }

    public function staffList(Request $request): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-21');
        $this->countInteractiveRead($session);
        $data = $this->input($request, [
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
            'status' => 'sometimes|in:active,disabled', 'search' => 'sometimes|string|max:100',
            'sort_by' => 'sometimes|in:id,username',
        ]);
        $query = DB::table('admin_users')->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['search']), fn ($q) => $q->where('username', 'like', '%'.$data['search'].'%'))
            ->orderBy($data['sort_by'] ?? 'id')->orderBy('id');
        $page = $query->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        return $this->paginated($page, fn ($staff) => $this->staffProjection($staff));
    }

    public function staffDetail(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-21');
        $this->countInteractiveRead($session);
        $staff = $this->staff($id);

        return $this->ok($this->staffProjection($staff))->header('ETag', $this->etag($staff, $owner));
    }

    public function updateStaffName(Request $request, string $id): Response
    {
        return $this->command($request, function ($session, $owner) use ($request, $id): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-21');
            abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-010'), 403);
            abort_if($request->headers->has('Idempotency-Key'), 400);
            $data = $this->input($request, ['display_name' => 'sometimes|string|max:150']);
            if (array_key_exists('display_name', $data)) {
                // The client trims, but this endpoint is the contract: a blank name is not a name, and the
                // stored value is the trimmed one so a rename that only adds spaces is not a change.
                $data['display_name'] = trim($data['display_name']);
                if ($data['display_name'] === '') {
                    throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
                }
            }
            $staff = $this->staff($id, true);
            $this->precondition($request, $staff, $owner);
            if (isset($data['display_name']) && $staff->display_name !== $data['display_name']) {
                DB::table('admin_users')->where('id', $staff->id)->increment('version', 1,
                    ['display_name' => $data['display_name'], 'updated_at' => now()]);
                $this->identity->audit('staff_display_name_updated', $owner, (string) $staff->id, $request);
                $staff = $this->staff($id);
            }

            return $this->ok($this->identity->projection($staff))->header('ETag', $this->etag($staff, $owner));
        });
    }

    public function roleList(Request $request): Response
    {
        return DB::transaction(function () use ($request): Response {
            $this->identity->ensureReachable();
            [$owner, $session] = $this->reader($request);
            $this->identity->requireOwner($owner, $session, false, 'PERM-21');
            abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-012'), 403);
            $this->countInteractiveRead($session);
            $data = $this->input($request, [
                'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
                'sort_by' => 'sometimes|in:id,code',
            ]);
            $page = DB::table('admin_roles')->orderBy($data['sort_by'] ?? 'id')->orderBy('id')
                ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

            return $this->paginated($page, fn ($row): array => $this->roleProjection($row));
        }, 3);
    }

    /**
     * The owner grants a role the permission codes it needs, and nothing else.
     *
     * F14-API-044. Codes are checked by shape and stored as given: a well-formed code this build does not
     * read is inert, because the session projection honours only the codes it already reads and a second
     * list of "valid" codes here would drift from it. The owner's own role is refused with its own 409,
     * since 403 on this surface already means the caller lacks the grant.
     */
    public function updateRole(Request $request, string $id): Response
    {
        return $this->command($request, function ($session, $owner) use ($request, $id): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-21');
            abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-044'), 403);
            $data = $this->input($request, [
                // `present`, not `required`: the contract is `string[]0`, and revoking every code is a
                // legitimate write that Laravel's `required` would refuse as an empty value.
                'permission_codes' => 'present|array',
                'permission_codes.*' => ['string', 'regex:/\A(?:PERM-[A-Za-z0-9-]{1,60}|F[0-9]{2}-API-[0-9]{3})\z/'],
                'reason' => 'required|string|max:500',
            ]);
            $data['reason'] = trim($data['reason']);
            if ($data['reason'] === '') {
                throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
            }
            $role = $this->role($id, true);
            if ($role->code === 'owner') {
                $this->conflict('OWNER_ROLE_IMMUTABLE');
            }

            // The precondition is checked inside the replay, not before it: a retry of a write that already
            // succeeded carries the tag that write replaced, and answering 412 would turn a safe retry into a
            // failure. A key that has a recorded result answers from that record; only a new request is held
            // to the tag.
            return $this->roleReplay($request, $owner, 'F14-API-044:'.$role->id, $data,
                fn () => $this->rolePrecondition($request, $role),
                function () use ($owner, $role, $data, $request, $id): array {
                    $before = array_values(json_decode((string) $role->permission_codes, true, flags: JSON_THROW_ON_ERROR));
                    $after = array_values($data['permission_codes']);
                    // The set is what a grant means, so the same codes in another order are not a change:
                    // nothing to bump, nobody to sign out, and no audit row for a write that wrote nothing.
                    if (self::codeSet($before) !== self::codeSet($after)) {
                        DB::table('admin_roles')->where('id', $role->id)->update([
                            'permission_codes' => json_encode($after, JSON_THROW_ON_ERROR),
                            'version' => DB::raw('version + 1'), 'updated_at' => now()]);
                        // A grant or a revocation takes effect now, not at the next sign-in.
                        $this->revokeRoleHolders((string) $role->id);
                        $this->auditRoleUpdate($owner, (string) $role->id, $before, $after, $data['reason'], $request);
                    }

                    return [$this->role($id), 200];
                });
        });
    }

    public function issueActivation(Request $request, string $id): Response
    {
        return $this->staffProof($request, $id, 'activation', true);
    }

    public function revokeActivation(Request $request, string $id): Response
    {
        return $this->staffProof($request, $id, 'activation', false);
    }

    public function issueRecovery(Request $request, string $id): Response
    {
        return $this->staffProof($request, $id, 'staff_recovery', true);
    }

    public function revokeRecovery(Request $request, string $id): Response
    {
        return $this->staffProof($request, $id, 'staff_recovery', false);
    }

    public function disable(Request $request, string $id): Response
    {
        return $this->command($request, function ($session, $owner) use ($request, $id): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-21');
            $data = $this->input($request, ['reason' => 'required|string|max:500']);

            return $this->idempotent($request, $owner, 'disable:'.$id, $data, 200, function () use ($request, $owner, $id): array {
                $staff = $this->staff($id, true);
                $this->precondition($request, $staff, $owner);
                if ($this->identity->owner($staff) || $staff->status !== 'active') {
                    $this->conflict('INVALID_STATE_TRANSITION');
                }
                DB::table('admin_users')->where('id', $id)->increment('version', 1, ['status' => 'disabled', 'updated_at' => now()]);
                DB::table('admin_security_proofs')->where('admin_user_id', $id)->whereNull('revoked_at')->whereNull('consumed_at')
                    ->update(['revoked_at' => now()]);
                DB::table('auth_factors')->where('admin_user_id', $id)->whereIn('enrollment_state', ['active', 'pending'])
                    ->update(['enrollment_state' => 'revoked', 'secret_ciphertext' => null, 'revoked_at' => now(), 'updated_at' => now()]);
                $this->identity->revokeAccess($staff);
                $this->identity->audit('staff_disabled', $owner, $id, $request);

                return $this->identity->projection($this->staff($id));
            }, $id);
        });
    }

    public function securityReviewList(Request $request): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-20');
        abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-018'), 403);
        $this->countInteractiveRead($session);
        $data = $this->input($request, [
            'from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d',
            'status' => 'sometimes|in:open,completed,escalated', 'sort_by' => 'sometimes|in:id,review_date',
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        $query = DB::table('security_reviews')->where('reviewer_id', $owner->id)
            ->when(isset($data['from']), fn ($q) => $q->where('review_date', '>=', $data['from']))
            ->when(isset($data['to']), fn ($q) => $q->where('review_date', '<=', $data['to']))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']));
        $page = $query->orderBy($data['sort_by'] ?? 'review_date')->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        $events = $this->suspiciousEvents($page->items());

        return $this->paginated($page, fn (stdClass $row): array => $this->securityReviewProjection($row, $events));
    }

    public function securityReviewDetail(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-20');
        abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-019'), 403);
        $this->countInteractiveRead($session);

        $review = $this->securityReview($id, $owner);

        return $this->ok($this->securityReviewProjection($review))->header('ETag', $this->securityReviewEtag($review));
    }

    public function createSecurityReview(Request $request): Response
    {
        return $this->command($request, function ($session, $owner) use ($request): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-20');
            abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-020'), 403);
            $data = $this->input($request, ['review_date' => 'required|date_format:Y-m-d',
                'notes' => 'sometimes|nullable|string|max:5000',
                'suspicious_event_id' => ['sometimes', 'nullable', 'string', 'regex:/\A[1-9][0-9]{0,19}\z/']]);
            $event = $data['suspicious_event_id'] ?? null;
            if ($event !== null) {
                abort_unless(DB::table('audit_events')->where('id', $this->id($event))->exists(), 422);
            }

            return $this->securityReviewReplay($request, $owner, 'F14-API-020', $data,
                function () use ($owner, $data, $event, $request): array {
                    // The unique key is (reviewer, review_date): the same day is the same review, so a repeat
                    // returns it as 200, and a different body for a day already recorded is a conflict rather
                    // than a second review.
                    $existing = DB::table('security_reviews')->where('reviewer_id', $owner->id)
                        ->where('review_date', $data['review_date'])->first();
                    if ($existing) {
                        if ($existing->notes !== ($data['notes'] ?? null)
                            || (string) $existing->suspicious_event_id !== (string) $event) {
                            $this->conflict('INVALID_STATE_TRANSITION');
                        }

                        return [$existing, 200];
                    }
                    $id = (string) DB::table('security_reviews')->insertGetId(['reviewer_id' => $owner->id,
                        'review_date' => $data['review_date'], 'status' => 'open', 'notes' => $data['notes'] ?? null,
                        'suspicious_event_id' => $event, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $this->auditSecurityReview('security.review_opened', $owner, $id, $request);

                    return [$this->securityReview($id, $owner), 201];
                });
        });
    }

    public function completeSecurityReview(Request $request, string $id): Response
    {
        return $this->command($request, function ($session, $owner) use ($request, $id): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-20');
            abort_unless($this->identity->currentOwnerPermission($owner, 'F14-API-021'), 403);
            $data = $this->input($request, ['notes' => 'sometimes|nullable|string|max:5000']);
            $this->securityReviewPrecondition($request, $this->securityReview($id, $owner, true));

            return $this->securityReviewReplay($request, $owner, 'F14-API-021:'.$id, $data,
                function () use ($owner, $data, $request, $id): array {
                    $review = $this->securityReview($id, $owner, true);
                    $notes = array_key_exists('notes', $data) ? $data['notes'] : $review->notes;
                    if ($review->status !== 'open') {
                        // Completing a finished review again is the same review when nothing changed, and a
                        // conflict when it would rewrite what was recorded.
                        if ($review->notes === $notes) {
                            return [$review, 200];
                        }
                        $this->conflict('INVALID_STATE_TRANSITION');
                    }
                    // A review that carries a suspicious event is escalated, never closed as completed: DEP-038
                    // says the owner hears about it, and F14-API-021 says an unresolved event is escalated.
                    $escalated = $review->suspicious_event_id !== null;
                    $changes = ['status' => $escalated ? 'escalated' : 'completed', 'notes' => $notes,
                        'completed_at' => now(), 'updated_at' => now(), 'version' => DB::raw('version + 1')];
                    if ($escalated) {
                        $changes['escalated_at'] = now();
                        $changes['escalation_target_admin_id'] = $owner->id;
                        // Recorded and waiting: F13 has no transport yet, so nothing has left the building.
                        $changes['escalation_delivery_state'] = 'queued';
                    }
                    DB::table('security_reviews')->where('id', $review->id)->update($changes);
                    $this->auditSecurityReview($escalated ? 'security.review_escalated' : 'security.review_completed',
                        $owner, (string) $review->id, $request);

                    return [$this->securityReview($id, $owner), 200];
                });
        });
    }

    /**
     * Replays a security review write from its Idempotency-Key, the same way the other admin commands do.
     *
     * The effect returns the review and the status it deserves: 201 for a review this call created, 200 for one
     * that already existed. A replay returns the recorded status and body, so a retry cannot mint a second
     * review or re-complete one.
     */
    private function securityReviewReplay(Request $request, stdClass $owner, string $operation, array $input,
        callable $effect): Response
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
        ksort($input);
        $hash = hash('sha256', json_encode([$input, $request->header('If-Match')], JSON_THROW_ON_ERROR));
        $scope = 'admin:'.$owner->id;
        $stored = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', strtolower($key))->lockForUpdate()->first();
        if ($stored) {
            if (! hash_equals($stored->request_hash, $hash)) {
                $this->conflict('IDEMPOTENCY_CONFLICT');
            }
            if ($stored->state !== 'completed') {
                // The same named code as the role writer uses: a bare 409 renders as INTERNAL_ERROR.
                $this->conflict('REQUEST_IN_PROGRESS');
            }

            return $this->ok(json_decode((string) $stored->safe_result, true, flags: JSON_THROW_ON_ERROR),
                (int) $stored->response_status);
        }
        [$review, $status] = $effect();
        $projection = $this->securityReviewProjection($review);
        DB::table('idempotency_records')->insert(['actor_scope' => $scope, 'operation' => $operation,
            'request_key' => strtolower($key), 'request_hash' => $hash, 'state' => 'completed',
            'result_type' => 'security_review', 'result_id' => (int) $review->id, 'response_status' => $status,
            'safe_result' => json_encode($projection, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

        return $this->ok($projection, $status);
    }

    public function rotateRecovery(Request $request): Response
    {
        return $this->command($request, function ($session, $user) use ($request): Response {
            $data = $this->input($request, ['current_password' => 'present|string|max:128']);
            abort_unless($this->activeFactor($user), 403);
            if (! $this->identity->proof($session, 'fresh')) {
                $this->identity->mfaRequired();
            }
            abort_unless($this->identity->validPassword($user, $data['current_password']), 401);

            return $this->idempotent($request, $user, 'rotate-recovery', [], 200, function () use ($user, $request): array {
                $codes = $this->recoveryCodes($user);
                $this->identity->audit('recovery_codes_rotated', $user, (string) $user->id, $request);

                return $codes;
            });
        });
    }

    public function auditList(Request $request): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-20');
        $this->countInteractiveRead($session);
        $data = $this->input($request, [
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100',
            'event_type' => 'sometimes|string|max:80', 'actor_admin_id' => 'sometimes|string',
            'subject_type' => 'sometimes|in:admin', 'subject_id' => 'sometimes|string',
            'from' => 'sometimes|date_format:Y-m-d', 'to' => 'sometimes|date_format:Y-m-d',
            'sort_by' => 'sometimes|in:id,occurred_at',
        ]);
        $query = DB::table('audit_events')->where('event_type', 'like', 'identity.%');
        foreach (['event_type', 'actor_admin_id', 'subject_type', 'subject_id'] as $field) {
            if (isset($data[$field])) {
                $query->where($field, in_array($field, ['actor_admin_id', 'subject_id'], true) ? $this->id($data[$field]) : $data[$field]);
            }
        }
        if (isset($data['from'])) {
            $query->where('occurred_at', '>=', $data['from']);
        }
        if (isset($data['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($data['to'])->addDay());
        }
        $page = $query->orderBy($data['sort_by'] ?? 'occurred_at', 'desc')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20), page: (int) ($data['page'] ?? 1));

        return $this->paginated($page, $this->auditProjection(...));
    }

    public function auditDetail(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        [$owner, $session] = $this->reader($request);
        $this->identity->requireOwner($owner, $session, false, 'PERM-20');
        $this->countInteractiveRead($session);
        $event = DB::table('audit_events')->where('event_type', 'like', 'identity.%')->where('id', $this->id($id))->first();
        abort_unless($event, 404);

        return $this->ok($this->auditProjection($event));
    }

    private function staffProof(Request $request, string $id, string $purpose, bool $issue): Response
    {
        return $this->command($request, function ($session, $owner) use ($request, $id, $purpose, $issue): Response {
            $this->identity->requireOwner($owner, $session, true, 'PERM-21');
            $data = $this->input($request, $issue && $purpose === 'staff_recovery'
                ? ['reason_code' => 'required|in:PHONE_AND_CODE_LOST'] : []);
            $action = function () use ($request, $owner, $id, $purpose, $issue, $data): array {
                $staff = $this->staff($id, true);
                $this->precondition($request, $staff, $owner);
                abort_if($this->identity->owner($staff) || $staff->status !== 'active'
                    || ($purpose === 'activation') !== ($staff->password_hash === null)
                    || ($purpose === 'staff_recovery' && $staff->mfa_initialized_at === null), 403);
                if ($issue) {
                    [$code, $expiry] = $this->identity->issue($staff, $purpose, config("admin_identity.$purpose"), $owner, $data['reason_code'] ?? null);
                    $result = [($purpose === 'activation' ? 'activation_code' : 'recovery_code') => $code, 'expires_at' => $expiry];
                } else {
                    $result = ['revoked' => $this->identity->currentProof($staff, $purpose)->update(['revoked_at' => now()]) > 0];
                }
                DB::table('admin_users')->where('id', $id)->increment('version', 1, ['updated_at' => now()]);
                $this->identity->audit($purpose.($issue ? '_issued' : '_revoked'), $owner, $id, $request,
                    reason: $data['reason_code'] ?? null);

                return $result;
            };
            if ($issue) {
                return $this->idempotent($request, $owner, "$purpose:$id", $data, 200, $action, $id);
            }

            return $this->ok($action())->header('ETag', $this->etag($this->staff($id), $owner));
        });
    }

    private function idempotent(Request $request, stdClass $actor, string $operation, array $input, int $status, callable $effect, ?string $staffId = null): Response
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
        ksort($input);
        $hash = hash('sha256', json_encode([$input, $request->header('If-Match')], JSON_THROW_ON_ERROR));
        $query = DB::table('admin_identity_replays')->where('actor_id', $actor->id)->where('operation', $operation)
            ->where('request_key', strtolower($key));
        $recovery = $request->headers->all('X-Idempotency-Recovery');
        abort_unless($recovery === [] || $recovery === ['1'], 400);
        $stored = $query->first();
        abort_if($recovery !== [] && ! $stored, 404);
        if ($stored) {
            if (! hash_equals($stored->request_hash, $hash)) {
                $this->conflict('IDEMPOTENCY_CONFLICT');
            }
            $data = json_decode($stored->safe_result, true, flags: JSON_THROW_ON_ERROR);
            $savedEtag = $data['_etag'] ?? null;
            unset($data['_etag']);
            if ($staffId !== null && str_starts_with($operation, 'disable:')) {
                $data = $this->identity->projection($this->staff($staffId));
            } elseif (isset($data['user_id'])) {
                $data['user'] = $this->identity->projection($this->staff($data['user_id']));
                unset($data['user_id']);
            }
        } else {
            $data = $effect();
            $safe = $data;
            $savedEtag = $staffId === null ? null : $this->etag($this->staff($staffId), $actor);
            if ($savedEtag !== null) {
                $safe['_etag'] = $savedEtag;
            }
            if ($staffId !== null && str_starts_with($operation, 'disable:')) {
                $safe = ['_etag' => $savedEtag, 'user_id' => $staffId];
            } elseif (isset($safe['user'])) {
                $safe['user_id'] = $safe['user']['id'];
                unset($safe['user']);
            }
            foreach (['activation_code', 'recovery_code', 'emergency_code', 'expires_at'] as $field) {
                if (array_key_exists($field, $safe)) {
                    $safe[$field] = null;
                }
            }
            DB::table('admin_identity_replays')->insert([
                'actor_id' => $actor->id, 'operation' => $operation, 'request_key' => strtolower($key),
                'request_hash' => $hash, 'safe_result' => json_encode($safe, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
        }
        $response = $this->ok($data, $status);
        if ($staffId !== null) {
            // A replayed entity is projected from current authorized state. A
            // historical issuance receipt instead keeps its original validator.
            $etag = $stored && array_key_exists('id', $data)
                ? $this->etag($this->staff($staffId), $actor)
                : $savedEtag;
            if ($etag !== null) {
                $response->header('ETag', $etag);
            }
        }

        return $response;
    }

    private function securityReview(string $id, stdClass $owner, bool $lock = false): stdClass
    {
        $review = DB::table('security_reviews')->where('id', $this->id($id))->where('reviewer_id', $owner->id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($review, 404);

        return $review;
    }

    private function securityReviewPrecondition(Request $request, stdClass $review): void
    {
        $header = $request->header('If-Match');
        abort_unless(is_string($header), 428);
        abort_unless(count($request->headers->all('If-Match')) === 1
            && hash_equals($this->securityReviewEtag($review), $header), 412);
    }

    private function securityReviewEtag(stdClass $review): string
    {
        return '"v'.$review->version.'-'.substr(hash('sha256',
            json_encode($this->securityReviewProjection($review), JSON_THROW_ON_ERROR)), 0, 24).'"';
    }

    private function securityReviewProjection(stdClass $review, array $events = []): array
    {
        $eventId = $review->suspicious_event_id === null ? null : (string) $review->suspicious_event_id;

        return ['id' => (string) $review->id, 'reviewer_id' => (string) $review->reviewer_id,
            'version' => (int) $review->version,
            'review_date' => (string) $review->review_date, 'status' => $review->status, 'notes' => $review->notes,
            'suspicious_event_id' => $eventId,
            // The id alone is a number he cannot read. What a notification would carry is the event's type
            // and when it happened, so the record carries them beside the id, which stays where it was.
            'suspicious_event' => $eventId === null ? null : ($events[$eventId] ?? $this->suspiciousEvent($eventId)),
            'escalation' => $review->status === 'escalated' ? [
                'target_admin_id' => (string) $review->escalation_target_admin_id,
                // Queued means recorded and waiting: F13 has no transport yet, so nothing has been delivered.
                'delivery_state' => $review->escalation_delivery_state,
            ] : null,
            'escalated_at' => $review->escalated_at === null ? null : Carbon::parse($review->escalated_at)->toISOString(),
            'completed_at' => $review->completed_at === null ? null : Carbon::parse($review->completed_at)->toISOString(),
            'created_at' => Carbon::parse($review->created_at)->toISOString()];
    }

    /**
     * The events the reviews on one page point at, read in a single query rather than once per row.
     *
     * @param  iterable<int,stdClass>  $reviews
     * @return array<string,array{id:string,event_type:string,occurred_at:string}>
     */
    private function suspiciousEvents(iterable $reviews): array
    {
        $ids = [];
        foreach ($reviews as $review) {
            if ($review->suspicious_event_id !== null) {
                $ids[] = $review->suspicious_event_id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $events = [];
        foreach (DB::table('audit_events')->whereIn('id', $ids)->get(['id', 'event_type', 'occurred_at']) as $event) {
            $events[(string) $event->id] = ['id' => (string) $event->id,
                'event_type' => (string) $event->event_type,
                'occurred_at' => Carbon::parse($event->occurred_at)->toISOString()];
        }

        return $events;
    }

    /** @return array{id:string,event_type:string,occurred_at:string}|null */
    private function suspiciousEvent(string $id): ?array
    {
        $event = DB::table('audit_events')->where('id', $this->id($id))->first(['id', 'event_type', 'occurred_at']);
        if ($event === null) {
            return null;
        }

        return ['id' => (string) $event->id, 'event_type' => (string) $event->event_type,
            'occurred_at' => Carbon::parse($event->occurred_at)->toISOString()];
    }

    private function auditSecurityReview(string $event, stdClass $actor, string $reviewId, Request $request): void
    {
        DB::table('audit_events')->insert(['actor_type' => 'admin', 'actor_admin_id' => $actor->id,
            'subject_type' => 'security_review', 'subject_id' => $reviewId, 'event_type' => $event,
            'safe_metadata' => json_encode(['outcome' => 'success'], JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(),
            'correlation_id' => $request->attributes->get('requestId') ?? Str::uuid()->toString()]);
    }

    /**
     * Replays a role write from its Idempotency-Key, the same way the other admin commands do.
     *
     * The operation is scoped to the role, so one key cannot answer for a write against another role. A
     * replay answers with the recorded body and the tag that body carries, so a retry cannot grant a second
     * time and cannot hand back a validator the recorded result does not match. The caller's guard runs only
     * when there is no record to replay, because a retry carries the tag its first attempt replaced.
     */
    private function roleReplay(Request $request, stdClass $owner, string $operation, array $input,
        callable $guard, callable $effect): Response
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
        ksort($input);
        $hash = hash('sha256', json_encode([$input, $request->header('If-Match')], JSON_THROW_ON_ERROR));
        $scope = 'admin:'.$owner->id;
        $stored = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', strtolower($key))->lockForUpdate()->first();
        if ($stored) {
            if (! hash_equals($stored->request_hash, $hash)) {
                $this->conflict('IDEMPOTENCY_CONFLICT');
            }
            if ($stored->state !== 'completed') {
                // A named code, not a bare 409: the renderer has no case for 409 and would answer
                // INTERNAL_ERROR for a refusal the contract states.
                $this->conflict('REQUEST_IN_PROGRESS');
            }
            $recorded = json_decode((string) $stored->safe_result, true, flags: JSON_THROW_ON_ERROR);

            return $this->ok($recorded, (int) $stored->response_status)->header('ETag', $this->roleTag($recorded));
        }
        $guard();
        [$role, $status] = $effect();
        $projection = $this->roleProjection($role);
        DB::table('idempotency_records')->insert(['actor_scope' => $scope, 'operation' => $operation,
            'request_key' => strtolower($key), 'request_hash' => $hash, 'state' => 'completed',
            'result_type' => 'admin_role', 'result_id' => (int) $role->id, 'response_status' => $status,
            'safe_result' => json_encode($projection, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

        return $this->ok($projection, $status)->header('ETag', $this->roleTag($projection));
    }

    /**
     * Revokes every account the role is assigned to, so the change is already in force.
     *
     * The owner role never reaches here, because it is refused above, so this can only advance a staff
     * account's `auth_version` and end its sessions.
     */
    private function revokeRoleHolders(string $roleId): void
    {
        $holders = DB::table('admin_role_assignments')->where('role_id', $roleId)->whereNull('revoked_at')
            ->pluck('admin_user_id');
        foreach ($holders as $holderId) {
            $holder = DB::table('admin_users')->where('id', $holderId)->lockForUpdate()->first();
            if ($holder) {
                $this->identity->revokeAccess($holder);
            }
        }
    }

    private function auditRoleUpdate(stdClass $actor, string $roleId, array $before, array $after, string $reason,
        Request $request): void
    {
        DB::table('audit_events')->insert(['actor_type' => 'admin', 'actor_admin_id' => $actor->id,
            'subject_type' => 'admin_role', 'subject_id' => $roleId,
            'event_type' => 'identity.role_permission_codes_updated',
            'safe_metadata' => json_encode(['outcome' => 'success', 'reason' => $reason,
                'before' => $before, 'after' => $after], JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(),
            'correlation_id' => $request->attributes->get('requestId') ?? Str::uuid()->toString()]);
    }

    /**
     * A list of permission codes as the set it is: deduplicated and ordered, for comparison only.
     *
     * The stored list keeps the order the owner sent, because that is what "stored as given" means; this is
     * what decides whether sending it again would change anything.
     *
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function codeSet(array $codes): array
    {
        $codes = array_values(array_unique($codes));
        sort($codes);

        return $codes;
    }

    private function role(string $id, bool $lock = false): stdClass
    {
        $role = DB::table('admin_roles')->where('id', $this->id($id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($role, 404);

        return $role;
    }

    private function roleProjection(stdClass $role): array
    {
        return ['id' => (string) $role->id, 'code' => $role->code, 'name' => $role->name,
            'permission_codes' => array_values(json_decode((string) $role->permission_codes, true, flags: JSON_THROW_ON_ERROR)),
            'version' => (int) $role->version];
    }

    /**
     * The tag of a role: its version and its code, both of which `GET /admin/roles` already states.
     *
     * That list is the only role read this contract has, so a content hash would be a validator no client
     * could obtain, and a write guarded by one could never be made. The version is what changes on every
     * write, which is what the precondition is for.
     */
    private function roleTag(array $projection): string
    {
        return '"v'.$projection['version'].'-'.$projection['code'].'"';
    }

    private function roleEtag(stdClass $role): string
    {
        return $this->roleTag($this->roleProjection($role));
    }

    private function rolePrecondition(Request $request, stdClass $role): void
    {
        $header = $request->header('If-Match');
        abort_unless(is_string($header), 428);
        abort_unless(count($request->headers->all('If-Match')) === 1
            && hash_equals($this->roleEtag($role), $header), 412);
    }

    private function staff(string $id, bool $lock = false): stdClass
    {
        $staff = DB::table('admin_users')->where('id', $this->id($id))
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_unless($staff, 404);

        return $staff;
    }

    private function staffProjection(stdClass $staff): array
    {
        return $this->identity->projection($staff) + [
            'activation_pending' => $staff->password_hash === null,
            'activation_code_issued' => $this->identity->currentProof($staff, 'activation')
                ->where('expires_at', '>', now())->exists(),
            'recovery_authorization_issued' => $this->identity->currentProof($staff, 'staff_recovery')
                ->where('expires_at', '>', now())->exists(),
        ];
    }

    private function etag(stdClass $staff, stdClass $owner): string
    {
        $variant = hash('sha256', json_encode([
            'staff-detail', (string) $owner->id, app()->getLocale(), $this->staffProjection($staff),
        ], JSON_THROW_ON_ERROR));

        return '"v'.$staff->version.'-'.$variant.'"';
    }

    private function precondition(Request $request, stdClass $staff, stdClass $owner): void
    {
        $header = $request->header('If-Match');
        abort_unless(is_string($header), 428);
        abort_unless(count($request->headers->all('If-Match')) === 1
            && preg_match('/\A"v[1-9][0-9]*-[^\x00-\x20"\x7f]+"\z/', $header), 412);
        abort_unless(hash_equals($this->etag($staff, $owner), $header), 412);
    }

    private function countInteractiveRead(stdClass $session): void
    {
        DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')
            ->update(['last_activity_at' => now()]);
    }

    private function reader(Request $request): array
    {
        $session = $this->identity->session($request);
        abort_unless($session, 401);

        $user = $this->identity->user($session);
        $request->attributes->set('adminAuditActor', $user);

        return [$user, $session];
    }

    private function auditProjection(stdClass $event): array
    {
        $safe = json_decode($event->safe_metadata ?? '{}', true);

        return ['id' => (string) $event->id, 'actor_admin_id' => $event->actor_admin_id === null ? null : (string) $event->actor_admin_id,
            'event_type' => $event->event_type, 'subject_id' => $event->subject_id === null ? null : (string) $event->subject_id,
            'occurred_at' => Carbon::parse($event->occurred_at)->toISOString(), 'correlation_id' => $event->correlation_id,
            'outcome' => $safe['outcome'] ?? 'success', 'reason_code' => $safe['reason_code'] ?? null];
    }

    private function paginated($page, callable $projection): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => array_map($projection, $page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'total' => $page->total(), 'has_more' => $page->hasMorePages()]])->header('Cache-Control', 'no-store');
    }

    private function command(Request $request, callable $handle): Response
    {
        $this->identity->ensureReachable();

        return DB::transaction(function () use ($request, $handle): Response {
            $current = $this->identity->session($request);
            abort_unless($current, 401);
            $this->identity->csrf($request, $current);
            $user = $this->identity->user($current, true);
            $request->attributes->set('adminAuditActor', $user);
            $session = $this->identity->session($request, true);
            abort_unless($session && (string) $session->auth_version === (string) $user->auth_version, 401);
            $response = $handle($session, $user);
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')
                ->update(['last_activity_at' => now()]);

            return $response;
        }, 3);
    }

    private function transportSession(Request $request): stdClass
    {
        $session = $this->identity->session($request, true);
        abort_unless($session && $session->stage === 'transport', 401);
        $this->identity->csrf($request, $session);

        return $session;
    }

    private function byUsername(string $username): ?stdClass
    {
        return DB::table('admin_users')->where('username', $username)->lockForUpdate()->first();
    }

    private function requireEnrollment(stdClass $session, stdClass $user): void
    {
        abort_unless($session->stage === 'recovery_enrollment'
            || ($session->stage === 'enrollment_required' && $user->mfa_initialized_at === null), 403);
        abort_if($this->activeFactor($user) !== null, 403);
    }

    private function activeFactor(stdClass $user): ?stdClass
    {
        return DB::table('auth_factors')->where('admin_user_id', $user->id)->where('enrollment_state', 'active')->first();
    }

    private function recoveryCodes(stdClass $user): array
    {
        return [
            'recovery_code' => $this->identity->issue($user, 'recovery_code', null)[0],
            'emergency_code' => $this->identity->owner($user) ? $this->identity->issue($user, 'owner_emergency', null)[0] : null,
        ];
    }

    private function totpStep(stdClass $factor, string $proof): ?int
    {
        $seed = base64_decode(Crypt::decryptString($factor->secret_ciphertext), true);
        $current = intdiv(now()->timestamp, 30);
        foreach ([$current, $current - 1, $current + 1] as $step) {
            if ($factor->last_accepted_step !== null && $step <= (int) $factor->last_accepted_step) {
                continue;
            }
            if (hash_equals(AdminIdentity::totpForStep($seed, $step), $proof)) {
                return $step;
            }
        }

        return null;
    }

    private function base32(string $raw): string
    {
        $bits = implode('', array_map(fn ($byte) => sprintf('%08b', ord($byte)), str_split($raw)));
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

        return implode('', array_map(fn ($part) => $alphabet[bindec(str_pad($part, 5, '0'))], str_split($bits, 5)));
    }

    private function mfaFailure(): JsonResponse
    {

        return response()->json(['status' => false, 'message' => __('api.UNAUTHENTICATED'), 'code' => 'UNAUTHENTICATED', 'data' => null], 401)
            ->header('Cache-Control', 'no-store');
    }

    private function input(Request $request, array $rules): array
    {
        $data = IdentityInput::read($request);
        if (array_diff(array_keys($data), array_keys($rules)) !== []) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }

        return validator($data, $rules)->validate();
    }

    private function codeRule(): string
    {
        return 'required|string|regex:/\A[A-Za-z0-9_-]{43}\z/';
    }

    private function id(string $id): string
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $id)
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0), 404);

        return $id;
    }

    private function conflict(string $code): never
    {
        throw new HttpResponseException(response()->json([
            'status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null,
        ], 409)->header('Cache-Control', 'no-store'));
    }

    private function ok(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data], $status)
            ->header('Cache-Control', 'no-store');
    }

    private function cookies(Response $response, array $values): Response
    {
        $response->headers->setCookie(Cookie::create(AdminIdentity::COOKIE, $values[0], secure: true));
        $response->headers->setCookie(Cookie::create(AdminIdentity::CSRF, $values[1], secure: true, httpOnly: false));

        return $response;
    }

    private function clearCookies(Response $response): Response
    {
        $response->headers->setCookie(Cookie::create(AdminIdentity::COOKIE, '', expire: 1, secure: true));
        $response->headers->setCookie(Cookie::create(AdminIdentity::CSRF, '', expire: 1, secure: true, httpOnly: false));

        return $response;
    }
}
