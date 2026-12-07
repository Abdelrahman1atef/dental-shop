<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();

        DB::statement(<<<'SQL'
            CREATE TABLE categories (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              parent_id BIGINT UNSIGNED NULL,
              name_ar VARCHAR(180) NOT NULL,
              name_en VARCHAR(180) NOT NULL,
              regulatory_class VARCHAR(80) NULL,
              active BOOLEAN NOT NULL DEFAULT FALSE,
              version INT UNSIGNED NOT NULL DEFAULT 1 CHECK (version >= 1),
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              KEY categories_parent_active (parent_id,active),
              FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE RESTRICT,
              CHECK (CHAR_LENGTH(name_ar) BETWEEN 1 AND 180),
              CHECK (CHAR_LENGTH(name_en) BETWEEN 1 AND 180),
              CHECK (active IN (0,1))
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE skus (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              sku_code VARCHAR(80) COLLATE utf8mb4_0900_as_ci NOT NULL,
              public_id CHAR(26) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              category_id BIGINT UNSIGNED NOT NULL,
              name_ar VARCHAR(255) NOT NULL,
              name_en VARCHAR(255) NOT NULL,
              description_ar TEXT NULL,
              description_en TEXT NULL,
              brand VARCHAR(120) NULL,
              shade VARCHAR(80) NULL,
              pack_variant VARCHAR(180) NOT NULL,
              pack_units INT UNSIGNED NULL,
              tracking_mode VARCHAR(40) NOT NULL CHECK (tracking_mode IN ('batch','untracked')),
              expiry_required BOOLEAN NOT NULL,
              min_remaining_days INT UNSIGNED NULL,
              low_stock_threshold INT UNSIGNED NULL,
              near_expiry_days INT UNSIGNED NULL,
              publication_status VARCHAR(40) NOT NULL DEFAULT 'draft' CHECK (publication_status IN ('draft','review','published','disabled')),
              current_price DECIMAL(14,2) NULL,
              currency CHAR(3) NOT NULL DEFAULT 'EGP' CHECK (currency = 'EGP'),
              version INT UNSIGNED NOT NULL DEFAULT 1 CHECK (version >= 1),
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY skus_code_unique (sku_code),
              UNIQUE KEY skus_public_id_unique (public_id),
              KEY skus_category_status_id (category_id,publication_status,id),
              FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
              CHECK (CHAR_LENGTH(sku_code) BETWEEN 1 AND 80),
              CHECK (sku_code = TRIM(sku_code)),
              CHECK (CHAR_LENGTH(name_ar) BETWEEN 1 AND 255),
              CHECK (CHAR_LENGTH(name_en) BETWEEN 1 AND 255),
              CHECK (description_ar IS NULL OR CHAR_LENGTH(description_ar) <= 4000),
              CHECK (description_en IS NULL OR CHAR_LENGTH(description_en) <= 4000),
              CHECK (brand IS NULL OR CHAR_LENGTH(brand) <= 120),
              CHECK (shade IS NULL OR CHAR_LENGTH(shade) <= 80),
              CHECK (CHAR_LENGTH(pack_variant) BETWEEN 1 AND 180),
              CHECK (pack_units IS NULL OR pack_units > 0),
              CHECK (current_price IS NULL OR current_price >= 0),
              CHECK (expiry_required IN (0,1)),
              CHECK (tracking_mode = 'batch' OR (expiry_required = FALSE AND min_remaining_days IS NULL AND near_expiry_days IS NULL))
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE idempotency_records (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              actor_scope VARCHAR(100) NOT NULL,
              operation VARCHAR(80) NOT NULL,
              request_key VARCHAR(120) NOT NULL,
              request_hash CHAR(64) CHARACTER SET ascii NOT NULL,
              state VARCHAR(40) NOT NULL CHECK (state IN ('processing','completed')),
              result_type VARCHAR(40) NULL,
              result_id BIGINT UNSIGNED NULL,
              response_status INT UNSIGNED NULL,
              safe_result JSON NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY idempotency_scope_operation_key (actor_scope,operation,request_key)
            ) ENGINE=InnoDB
            SQL);

        DB::transaction(function (): void {
            $observed = DB::table('admin_owner_bootstrap')->first();
            if (! $observed) {
                return;
            }
            $user = DB::table('admin_users')->where('id', $observed->owner_id)->lockForUpdate()->first();
            if (! $user || $user->status !== 'active') {
                return;
            }
            $owner = DB::table('admin_owner_bootstrap')->where('marker', 1)->lockForUpdate()->first();
            if (! $owner || (string) $owner->owner_id !== (string) $user->id) {
                return;
            }
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            if (! $role || ! DB::table('admin_role_assignments')->where('admin_user_id', $user->id)
                ->where('role_id', $role->id)->whereNull('revoked_at')->lockForUpdate()->exists()) {
                return;
            }
            $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($codes)) {
                return;
            }
            $added = array_values(array_diff(array_map(
                static fn (int $operation): string => sprintf('F02-API-%03d', $operation), range(7, 14),
            ), $codes));
            $next = array_values(array_unique(array_merge($codes, $added)));
            if ($added !== []) {
                DB::table('admin_roles')->where('id', $role->id)->update([
                    'permission_codes' => json_encode($next, JSON_THROW_ON_ERROR), 'version' => DB::raw('version + 1'), 'updated_at' => now(),
                ]);
                DB::table('admin_users')->where('id', $user->id)->increment('auth_version', 1, ['updated_at' => now()]);
                DB::table('admin_sessions')->where('admin_user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
                DB::table('audit_events')->insert([
                    'actor_type' => 'system', 'actor_admin_id' => null, 'subject_type' => 'admin', 'subject_id' => (string) $user->id,
                    'event_type' => 'catalog.grants_seeded', 'safe_metadata' => json_encode(['operations' => $added], JSON_THROW_ON_ERROR),
                    'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid(),
                ]);
            }
        });
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        DB::transaction(function (): void {
            $observed = DB::table('admin_owner_bootstrap')->first();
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
            $next = array_values(array_diff($codes, array_map(
                static fn (int $operation): string => sprintf('F02-API-%03d', $operation), range(7, 14),
            )));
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
                'event_type' => 'catalog.grants_removed', 'safe_metadata' => json_encode(['operations' => array_values(array_diff($codes, $next))], JSON_THROW_ON_ERROR),
                'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid(),
            ]);
        });
        foreach (['idempotency_records', 'skus', 'categories'] as $table) {
            DB::statement('DROP TABLE IF EXISTS `'.$table.'`');
        }
    }
};
