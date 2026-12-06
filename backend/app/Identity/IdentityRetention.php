<?php

namespace App\Identity;

use Illuminate\Support\Facades\DB;

final class IdentityRetention
{
    public function __construct(private readonly AdminIdentity $identity) {}

    public function purge(): void
    {
        $this->identity->ensureSynthetic();
        $now = now();
        $attempts = ['identity.login_attempt', 'identity.mfa_attempt'];
        $lifecycle = ['identity.owner_provisioned', 'identity.staff_created', 'identity.staff_activated', 'identity.staff_disabled',
            'identity.mfa_enrolled', 'identity.password_changed', 'identity.recovery_started', 'identity.recovery_codes_rotated',
            'identity.activation_issued', 'identity.activation_revoked', 'identity.staff_recovery_issued', 'identity.staff_recovery_revoked',
            'identity.activation_attempt', 'identity.recovery_attempt', 'identity.password_change_attempt',
            'identity.security_operation_denied'];

        DB::transaction(function () use ($attempts, $lifecycle, $now): void {
            $events = DB::table('audit_events')->where(function ($query) use ($attempts, $lifecycle, $now): void {
                $query->where(fn ($q) => $q->whereIn('event_type', $attempts)
                    ->where('occurred_at', '<=', $now->copy()->subDays(config('admin_identity.retention_attempt_days'))))
                    ->orWhere(fn ($q) => $q->whereIn('event_type', $lifecycle)
                        ->where('occurred_at', '<=', $now->copy()->subMonthsNoOverflow(config('admin_identity.retention_lifecycle_months'))));
            })->orderBy('id')->limit(500)->lockForUpdate()->pluck('id');
            foreach ($events as $event) {
                $holds = DB::table('identity_audit_holds')->where('audit_event_id', $event);
                if ($holds->lockForUpdate()->get()->contains(fn ($hold) => $hold->released_at === null)) {
                    continue;
                }
                $holds->whereNotNull('released_at')->delete();
                DB::table('audit_events')->where('id', $event)->delete();
            }
            DB::table('admin_sessions')->where(fn ($q) => $q->where('absolute_expires_at', '<=', $now)
                ->orWhereNotNull('revoked_at')
                ->orWhere('last_activity_at', '<=', $now->copy()->subSeconds(config('admin_identity.idle'))))->delete();
            DB::table('admin_security_proofs')->where(fn ($q) => $q->where('expires_at', '<=', $now)
                ->orWhereNotNull('revoked_at')->orWhereNotNull('consumed_at'))->delete();
            DB::table('auth_factors')->where('enrollment_state', 'pending')->where('enrollment_expires_at', '<=', $now)->delete();
        }, 3);
    }
}
