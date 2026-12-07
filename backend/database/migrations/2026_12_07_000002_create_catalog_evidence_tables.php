<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const GRANTS = ['F02-API-018', 'F02-API-020', 'F02-API-021', 'F02-API-026',
        'F14-API-022', 'F14-API-023', 'F14-API-024'];

    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();

        DB::statement(<<<'SQL'
            CREATE TABLE document_evidence (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              storage_key VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              mime_type VARCHAR(100) NOT NULL,
              byte_size BIGINT UNSIGNED NOT NULL,
              document_type VARCHAR(60) NOT NULL,
              original_name VARCHAR(255) NULL,
              provided_by_admin_id BIGINT UNSIGNED NULL,
              provided_by_customer_id BIGINT UNSIGNED NULL,
              source_label VARCHAR(180) NULL,
              UNIQUE KEY document_evidence_storage_key_unique (storage_key),
              KEY document_evidence_sha256 (sha256),
              FOREIGN KEY (provided_by_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (provided_by_customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
              CHECK (byte_size > 0)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE product_documents (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              document_id BIGINT UNSIGNED NOT NULL,
              approval_state VARCHAR(40) NOT NULL CHECK (approval_state IN ('pending','approved','rejected')),
              reviewed_by BIGINT UNSIGNED NULL,
              reviewed_at DATETIME(6) NULL,
              UNIQUE KEY product_documents_sku_document_unique (sku_id,document_id),
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (reviewed_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE sku_media (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              storage_key VARCHAR(500) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              alt_ar VARCHAR(255) NULL,
              alt_en VARCHAR(255) NULL,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              unlinked_at DATETIME(6) NULL,
              UNIQUE KEY sku_media_storage_key_unique (storage_key),
              KEY sku_media_sku_order (sku_id,sort_order,id),
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              CHECK (sort_order >= 0)
            ) ENGINE=InnoDB
            SQL);

        $this->seedOwnerGrants();
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (['sku_media', 'product_documents', 'document_evidence'] as $table) {
            if (DB::table($table)->exists()) {
                throw new LogicException('Catalog evidence history prevents a destructive rollback.');
            }
        }

        $this->removeOwnerGrants();
        foreach (['sku_media', 'product_documents', 'document_evidence'] as $table) {
            DB::statement('DROP TABLE `'.$table.'`');
        }
    }

    private function seedOwnerGrants(): void
    {
        DB::transaction(function (): void {
            $observed = DB::table('admin_owner_bootstrap')->where('marker', 1)->first();
            if (! $observed) {
                return;
            }
            $user = DB::table('admin_users')->where('id', $observed->owner_id)->lockForUpdate()->first();
            $owner = DB::table('admin_owner_bootstrap')->where('marker', 1)->lockForUpdate()->first();
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            if (! $user || $user->status !== 'active' || ! $owner || (string) $owner->owner_id !== (string) $user->id || ! $role) {
                return;
            }
            $assignment = DB::table('admin_role_assignments')->where('admin_user_id', $user->id)
                ->where('role_id', $role->id)->whereNull('revoked_at')->lockForUpdate()->first();
            if (! $assignment) {
                return;
            }
            $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($codes)) {
                return;
            }
            $added = array_values(array_diff(self::GRANTS, $codes));
            if ($added === []) {
                return;
            }
            DB::table('admin_roles')->where('id', $role->id)->update([
                'permission_codes' => json_encode(array_values(array_unique(array_merge($codes, $added))), JSON_THROW_ON_ERROR),
                'version' => DB::raw('version + 1'), 'updated_at' => now(),
            ]);
            DB::table('admin_users')->where('id', $user->id)->increment('auth_version', 1, ['updated_at' => now()]);
            DB::table('admin_sessions')->where('admin_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('audit_events')->insert([
                'actor_type' => 'system', 'actor_admin_id' => null, 'subject_type' => 'admin', 'subject_id' => (string) $user->id,
                'event_type' => 'catalog.evidence_grants_seeded', 'safe_metadata' => json_encode(['operations' => $added], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid(),
            ]);
        });
    }

    private function removeOwnerGrants(): void
    {
        DB::transaction(function (): void {
            $observed = DB::table('admin_owner_bootstrap')->where('marker', 1)->first();
            if (! $observed) {
                return;
            }
            $user = DB::table('admin_users')->where('id', $observed->owner_id)->lockForUpdate()->first();
            $owner = DB::table('admin_owner_bootstrap')->where('marker', 1)->lockForUpdate()->first();
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            if (! $user || ! $owner || (string) $owner->owner_id !== (string) $user->id || ! $role) {
                return;
            }
            $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($codes)) {
                return;
            }
            $next = array_values(array_diff($codes, self::GRANTS));
            if ($next === $codes) {
                return;
            }
            DB::table('admin_roles')->where('id', $role->id)->update([
                'permission_codes' => json_encode($next, JSON_THROW_ON_ERROR), 'version' => DB::raw('version + 1'), 'updated_at' => now(),
            ]);
            DB::table('admin_users')->where('id', $user->id)->increment('auth_version', 1, ['updated_at' => now()]);
            DB::table('admin_sessions')->where('admin_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('audit_events')->insert([
                'actor_type' => 'system', 'actor_admin_id' => null, 'subject_type' => 'admin', 'subject_id' => (string) $user->id,
                'event_type' => 'catalog.evidence_grants_removed', 'safe_metadata' => json_encode(['operations' => array_values(array_diff($codes, $next))], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid(),
            ]);
        });
    }
};
