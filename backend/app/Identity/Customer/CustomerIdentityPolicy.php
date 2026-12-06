<?php

namespace App\Identity\Customer;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared current-provider and current-local authorization checks. */
final class CustomerIdentityPolicy
{
    public function resolve(
        FirebasePrincipal $principal,
        bool $allowLocalEmailMismatch = false,
        ?object $session = null,
        bool $lock = false,
        ?Request $request = null,
        bool $lockSession = false,
    ): ?object {
        $now = now()->timestamp;
        if ($principal->disabled) {
            abort(403, 'FORBIDDEN');
        }
        if (! $principal->emailVerified) {
            abort(403, 'EMAIL_VERIFICATION_REQUIRED');
        }
        if ($principal->tokenEmail !== $principal->email) {
            abort(409, 'IDENTITY_SYNC_REQUIRED');
        }
        if ($principal->authTime <= 0 || $principal->authTime > $now + 30
            || $principal->issuedAt <= 0 || $principal->issuedAt > $now + 30
            || $principal->authTime > $principal->issuedAt) {
            abort(401, 'UNAUTHENTICATED');
        }

        $query = DB::table('customers')
            ->where('firebase_project_id', $principal->projectId)
            ->where('firebase_uid', $principal->uid);
        if ($lock) {
            $query->lockForUpdate();
        }
        $customer = $query->first();
        if (! $customer) {
            return null;
        }
        if ($customer->status !== 'active') {
            abort(403, 'FORBIDDEN');
        }
        if (! $allowLocalEmailMismatch && mb_strtolower($customer->email) !== $principal->email) {
            abort(409, 'IDENTITY_SYNC_REQUIRED');
        }
        if ($session !== null && ((int) $session->customer_id !== (int) $customer->id
            || (int) $session->auth_version !== (int) $customer->auth_version)) {
            abort(401, 'UNAUTHENTICATED');
        }
        if ($session !== null && $lockSession) {
            $currentSessionQuery = DB::table('customer_web_sessions')
                ->where('handle_hash', $session->handle_hash)
                ->where('customer_id', $customer->id)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now());
            if ($lock) {
                $currentSessionQuery->lockForUpdate();
            }
            $currentSession = $currentSessionQuery->first();
            if (! $currentSession
                || (int) $currentSession->auth_version !== (int) $customer->auth_version) {
                abort(401, 'UNAUTHENTICATED');
            }
            if ($request !== null) {
                $cookie = $request->cookie(config('customer_identity.csrf_cookie'));
                $header = $request->header('X-Customer-CSRF');
                if (! is_string($cookie) || ! is_string($header)
                    || ! hash_equals($cookie, $header)
                    || ! hash_equals($currentSession->csrf_hash, hash('sha256', $cookie))) {
                    abort(403, 'CSRF_FAILED');
                }
            }
        }
        if ($this->beforeOrAtAuthCutoff($customer->auth_valid_after, $principal->authTime)) {
            abort(401, 'UNAUTHENTICATED');
        }

        return $customer;
    }

    public function beforeOrAtAuthCutoff(?string $cutoff, int $authTime): bool
    {
        if ($cutoff === null) {
            return false;
        }
        $instant = Carbon::parse($cutoff, 'UTC');

        // Firebase auth_time has whole-second precision. Authentication must
        // occur in a strictly later second than the local invalidation cutoff.
        return $authTime <= $instant->timestamp;
    }
}
