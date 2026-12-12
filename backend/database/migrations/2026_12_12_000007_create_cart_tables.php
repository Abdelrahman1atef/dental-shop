<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The cart (F03-API-001 to 004) and the marker that makes a seeded SKU knowable.
 *
 * One active cart per customer, held under a customer lock. A line carries the
 * price the buyer actually saw in `last_seen_unit_price`, which is what BR-011
 * and FR-ORD-007 are about: a price that changed under them needs their assent
 * before the order confirms, so the cart has to remember what they saw.
 *
 * `skus.seed_batch` is a declared schema delta: without it "a SKU that came from
 * the seed" would collapse into "a SKU that has a price", and any later priced
 * SKU would become buyable with no publication decision. The purchasability rule
 * reads it together with publication_status and current_price.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['carts'], 'Cart', basename(__FILE__, '.php'));
        abort_if(Schema::hasColumn('skus', 'seed_batch'), 409, 'Seed marker already present.');

        DB::statement('ALTER TABLE skus ADD COLUMN seed_batch VARCHAR(40) NULL DEFAULT NULL AFTER publication_status');

        DB::statement(<<<'SQL'
            CREATE TABLE carts (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              customer_id BIGINT UNSIGNED NOT NULL,
              state VARCHAR(20) NOT NULL DEFAULT 'active',
              version INT UNSIGNED NOT NULL DEFAULT 1,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              active_marker TINYINT GENERATED ALWAYS AS (IF(state = 'active', 1, NULL)) STORED,
              UNIQUE KEY one_active_cart (customer_id, active_marker),
              FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
              CHECK (state IN ('active', 'ordered', 'abandoned')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE cart_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              cart_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              quantity INT UNSIGNED NOT NULL,
              last_seen_unit_price DECIMAL(14,2) NULL DEFAULT NULL,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              UNIQUE KEY one_line_per_sku (cart_id, sku_id),
              FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              CHECK (quantity >= 1)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('cart_lines')->exists(), 409, 'A cart holds lines, so rollback would destroy a buyer cart.');
        Schema::dropIfExists('cart_lines');
        Schema::dropIfExists('carts');
        if (Schema::hasColumn('skus', 'seed_batch')) {
            DB::statement('ALTER TABLE skus DROP COLUMN seed_batch');
        }
    }
};
