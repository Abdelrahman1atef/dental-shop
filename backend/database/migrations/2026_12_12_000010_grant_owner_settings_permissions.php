<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The settings the owner writes himself: the storefront text, the delivery areas
 * and the tax rate (F14-API-037 to 042).
 *
 * A freshly provisioned owner gets them from AdminIdentity::bootstrap(). This
 * grants them to an owner that already exists. Without them the write endpoints
 * are owner-only *and* require a code no role holds, so nobody can call them at
 * all: the storefront text, the governorates he delivers to and the tax rate
 * would have no way to be set.
 */
return new class extends Migration
{
    private const GRANTS = ['PERM-F03-DELIVERY-READ', 'PERM-F03-DELIVERY-WRITE', 'F14-API-039', 'F14-API-040',
        'PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-041', 'F14-API-042',
        'PERM-F14-TAX-SETTING-READ', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-037', 'F14-API-038'];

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
                'event_type' => $direction === 'add' ? 'settings.grants_seeded' : 'settings.grants_removed',
                'safe_metadata' => json_encode(['operations' => self::GRANTS], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        }, 3);
    }
};
