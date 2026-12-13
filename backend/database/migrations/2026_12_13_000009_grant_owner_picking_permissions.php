<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Picking, packing and dispatch, for the owner.
 *
 * F05-API-001 through 003, the read and create paths for a pick. They are the owner's own act, like publishing, so no
 * other role carries them, and an owner provisioned before these operations existed holds none of them.
 *
 * `AdminIdentity::PICKING` is the one list: `bootstrap()` merges it for a fresh install and this migration applies the
 * same constant to an owner that already exists, so the two paths cannot drift. The codes it carries are
 * `PERM-F05-PICK-READ` and `PERM-F05-PICK-WRITE`, which is what the operation rows' `PERM-13` denotes in this codebase.
 */
return new class extends Migration
{
    // The same constant bootstrap() merges, so a new install and an existing owner cannot drift.
    private const GRANTS = AdminIdentity::PICKING;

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
                'event_type' => $direction === 'add' ? 'picking.grants_seeded' : 'picking.grants_removed',
                'safe_metadata' => json_encode(['operations' => self::GRANTS], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        }, 3);
    }
};
