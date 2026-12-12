<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sequence 5: bundle drafts (F10-API-008..011).
 *
 * A bundle is a composition of SKUs. Nothing here can hold a price, a
 * discount, a target or a rule: DEP-032 and DG-04 own those decisions, so the
 * only status this table admits is the draft the slice can actually write.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['bundles'], 'Bundle', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE bundles (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              code VARCHAR(60) COLLATE utf8mb4_0900_as_ci NOT NULL,
              name_ar VARCHAR(180) NOT NULL,
              name_en VARCHAR(180) NOT NULL,
              status VARCHAR(20) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              created_by BIGINT UNSIGNED NOT NULL,
              UNIQUE KEY bundles_code_unique (code),
              KEY bundles_status_id (status,id),
              FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (code = TRIM(code) AND code <> ''),
              CHECK (name_ar = TRIM(name_ar) AND name_ar <> ''),
              CHECK (name_en = TRIM(name_en) AND name_en <> ''),
              CHECK (status IN ('draft')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE bundle_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              bundle_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              quantity INT UNSIGNED NOT NULL,
              UNIQUE KEY bundle_lines_bundle_sku (bundle_id,sku_id),
              KEY bundle_lines_sku (sku_id),
              FOREIGN KEY (bundle_id) REFERENCES bundles(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              CHECK (quantity > 0)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        if (Schema::hasTable('bundles') && DB::table('bundles')->exists()) {
            throw new LogicException('Bundle drafts prevent destructive rollback.');
        }
        Schema::dropIfExists('bundle_lines');
        Schema::dropIfExists('bundles');
    }
};
