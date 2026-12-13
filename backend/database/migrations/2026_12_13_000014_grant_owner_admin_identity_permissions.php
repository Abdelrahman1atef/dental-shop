<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The admin identity surface, for an owner provisioned before it was reachable.
 *
 * These routes existed only inside the test runner until this slice, so an owner provisioned before it holds none of
 * their operation ids, and once the surface is reachable the panel would answer 403 to the one person who may use it.
 *
 * The three pre-authentication operations - `F14-API-001` login, `F14-API-028` activate and `F14-API-031` recovery -
 * are deliberately absent: they run before there is an admin identity to grant anything to, and the contract flags them
 * public, so no grant is owed for them.
 */
return new class extends Migration
{
    // The same constant bootstrap() merges, so a new install and an existing owner cannot drift.
    private const GRANTS = AdminIdentity::ADMIN_IDENTITY;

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
                'event_type' => $direction === 'add' ? 'identity.grants_seeded' : 'identity.grants_removed',
                'safe_metadata' => json_encode(['operations' => self::GRANTS], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        });
    }
};
