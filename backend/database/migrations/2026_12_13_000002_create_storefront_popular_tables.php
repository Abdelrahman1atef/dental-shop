<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "most ordered" row's source: a mode, and the list he curates when the mode is manual.
 *
 * Shop-wide, not per locale: a row of products is not language-specific, and storing it per locale would let
 * the Arabic tab and the English tab disagree about what is popular. One row for the mode, one row per picked
 * SKU, with the order in the database so the write path cannot produce a list the read cannot reproduce.
 *
 * A picked SKU that is later unpublished, sold out or deleted keeps its row: the list is his, and a curated
 * order that silently loses entries is worse than one that shows him which entry needs attention. That is why
 * the code is snapshotted here and the foreign key nulls on delete instead of cascading: a cascade would erase
 * the entry the moment the SKU went, which is exactly the silent edit this table exists to prevent.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['storefront_popular', 'storefront_popular_skus'], 'Storefront popular row', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE storefront_popular (
              id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
              mode VARCHAR(6) NOT NULL DEFAULT 'auto',
              version INT UNSIGNED NOT NULL DEFAULT 1,
              updated_by BIGINT UNSIGNED NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              FOREIGN KEY (updated_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (id = 1),
              CHECK (mode IN ('auto', 'manual')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE storefront_popular_skus (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              sort_order INT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NULL,
              sku_code VARCHAR(80) NOT NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY storefront_popular_order (sort_order),
              UNIQUE KEY storefront_popular_sku (sku_id),
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE SET NULL,
              CHECK (sort_order < 12)
            ) ENGINE=InnoDB
            SQL);

        DB::table('storefront_popular')->insert(['id' => 1, 'mode' => 'auto', 'version' => 1,
            'updated_by' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS storefront_popular_skus');
        DB::statement('DROP TABLE IF EXISTS storefront_popular');
    }
};
