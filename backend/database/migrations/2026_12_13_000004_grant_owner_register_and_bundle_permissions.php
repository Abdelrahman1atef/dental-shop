<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The distributor register and the bundle drafts, for the owner.
 *
 * These are the two admin surfaces a shipped screen calls today and whose codes nothing granted, so
 * every one of them refused the owner with 403 while the suite stayed green: the feature tests write
 * the codes into the role themselves. Seeded under the rule that the owner is granted only what is
 * meant for the owner: the quote, purchase-order, approval and procurement-evidence operations stay
 * ungranted because no shipped screen calls them yet, and the F06 inventory operations stay with the
 * preview staff roles that carry them.
 *
 * The source permissions have to travel with the operation codes: currentPurchasingGrant requires the
 * operation code and at least one of its mapped source permissions in the same role row, so a
 * migration that granted only the operation would still refuse.
 */
return new class extends Migration
{
    private const GRANTS = [
        // The distributor register: reading it and maintaining the terms.
        'PERM-05', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004',
        // The bundle drafts: two reads and two writes, each with its own source permission.
        'PERM-F10-BUNDLE-DRAFT-READ', 'F10-API-008', 'F10-API-009',
        'PERM-F10-BUNDLE-DRAFT-WRITE', 'F10-API-010', 'F10-API-011',
    ];

    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        $this->apply('add');
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        $this->apply('remove');
    }

    private function apply(string $direction): void
    {
        $bootstrap = DB::table('admin_owner_bootstrap')->where('marker', 1)->first();
        if ($bootstrap === null) {
            return;
        }
        DB::transaction(function () use ($bootstrap, $direction): void {
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            if ($role === null) {
                return;
            }
            $assignment = DB::table('admin_role_assignments')->where('admin_user_id', $bootstrap->owner_id)
                ->where('role_id', $role->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if ($assignment === null) {
                return;
            }
            $codes = json_decode((string) $role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($codes)) {
                return;
            }
            $next = $direction === 'add'
                ? array_values(array_unique(array_merge($codes, self::GRANTS)))
                : array_values(array_diff($codes, self::GRANTS));
            if ($next === $codes) {
                return;
            }
            DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($next, JSON_THROW_ON_ERROR),
                'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            DB::table('admin_users')->where('id', $bootstrap->owner_id)->increment('auth_version', 1, ['updated_at' => now()]);
            DB::table('admin_sessions')->where('admin_user_id', $bootstrap->owner_id)->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            DB::table('audit_events')->insert(['actor_type' => 'system', 'actor_admin_id' => null,
                'subject_type' => 'admin', 'subject_id' => (string) $bootstrap->owner_id,
                'event_type' => $direction === 'add' ? 'owner_grants.seeded' : 'owner_grants.removed',
                'safe_metadata' => json_encode(['operations' => self::GRANTS], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        }, 3);
    }
};
