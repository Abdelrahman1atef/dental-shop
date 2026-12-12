<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Product variants: a product with options, and one SKU per combination.
 *
 * Declared in `docs/development/F02_PRODUCT_VARIANTS_DELTA_PROPOSED.md`, on the
 * owner's decision of 2026-12-12 22:54. The SKU stays the sellable unit: cart,
 * order, stock and reservation are untouched, and a product only groups the SKUs
 * that are the same thing in different options.
 *
 * `skus.product_group_id` is nullable on purpose. Null means "this SKU is its
 * own product", which is every SKU that existed before this migration, so no
 * backfill is needed and nothing that already sells changes shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['products', 'sku_option_values'], 'Product variants', basename(__FILE__, '.php'));
        abort_if(Schema::hasColumn('skus', 'product_group_id'), 409, 'The variant grouping already exists.');

        DB::statement(<<<'SQL'
            CREATE TABLE products (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              category_id BIGINT UNSIGNED NOT NULL,
              name_ar VARCHAR(255) NOT NULL,
              name_en VARCHAR(255) NOT NULL,
              description_ar TEXT NULL,
              description_en TEXT NULL,
              brand VARCHAR(120) NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              KEY products_category_id (category_id,id),
              FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
              CHECK (CHAR_LENGTH(name_ar) BETWEEN 1 AND 255),
              CHECK (CHAR_LENGTH(name_en) BETWEEN 1 AND 255),
              CHECK (brand IS NULL OR CHAR_LENGTH(brand) <= 120),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement('ALTER TABLE skus ADD COLUMN product_group_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER category_id');
        DB::statement('ALTER TABLE skus ADD KEY skus_product_group (product_group_id,publication_status,id)');
        DB::statement('ALTER TABLE skus ADD CONSTRAINT skus_product_group_foreign
            FOREIGN KEY (product_group_id) REFERENCES products(id) ON DELETE RESTRICT');

        DB::statement(<<<'SQL'
            CREATE TABLE sku_option_values (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              option_code VARCHAR(40) NOT NULL,
              option_name_ar VARCHAR(80) NOT NULL,
              option_name_en VARCHAR(80) NOT NULL,
              value_ar VARCHAR(80) NOT NULL,
              value_en VARCHAR(80) NOT NULL,
              sort_order INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY one_value_per_axis (sku_id,option_code),
              KEY sku_option_values_axis (option_code,value_en),
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE CASCADE,
              CHECK (option_code = TRIM(option_code)),
              CHECK (CHAR_LENGTH(option_code) BETWEEN 1 AND 40),
              CHECK (CHAR_LENGTH(value_ar) BETWEEN 1 AND 80),
              CHECK (CHAR_LENGTH(value_en) BETWEEN 1 AND 80),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // Nothing is dropped while a SKU still points at a product: that is his
        // catalogue, and the delta's reversal is a deliberate act, not a rollback
        // that quietly ungroups it.
        abort_if(DB::table('skus')->whereNotNull('product_group_id')->exists(), 409,
            'SKUs are grouped into products, so rollback would ungroup his catalogue.');
        Schema::dropIfExists('sku_option_values');
        if (Schema::hasColumn('skus', 'product_group_id')) {
            DB::statement('ALTER TABLE skus DROP FOREIGN KEY skus_product_group_foreign');
            DB::statement('ALTER TABLE skus DROP KEY skus_product_group');
            DB::statement('ALTER TABLE skus DROP COLUMN product_group_id');
        }
        Schema::dropIfExists('products');
    }
};
