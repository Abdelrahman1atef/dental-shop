<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Picking commands, for an owner that was provisioned before they existed.
 *
 * F05-API-004, 005 and 006: the exception, the reversal and the re-allocation. The read and create paths came with
 * 000009; these three arrived with the slice that implements them, so an owner who installed in between holds the
 * earlier ones and none of these, and the routes would answer 403 to the only person who may call them.
 *
 * The codes are the operation ids `AdminIdentity::PICKING` carries, which is what the operation rows' `PERM-13`
 * denotes in this codebase. `bootstrap()` merges the same constant for a fresh install, so the two paths cannot drift.
 */
return new class extends Migration
{
    // Only what this slice added: an owner who already ran 000009 holds the first three, and a rollback of this
    // migration must not take them away.
    private const GRANTS = ['F05-API-004', 'F05-API-005', 'F05-API-006'];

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
                'event_type' => $direction === 'add' ? 'picking.command_grants_seeded' : 'picking.command_grants_removed',
                'safe_metadata' => json_encode(['operations' => self::GRANTS], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        }, 3);
    }
};
