<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Holds, and the aggregate stock row an untracked SKU needs to have one.
 *
 * The delta is declared in docs/development/F06_SALE_DEPLETION_PROPOSED.md: S01 describes stock_balances as one row
 * per lot and reservations with a lot, which cannot express an SKU the shop counts without lots. Both columns become
 * nullable and both tables gain `sku_id`, so a tracked SKU keeps one row per lot and an untracked SKU has exactly one.
 * S01 stays baseline evidence and is not edited.
 *
 * The hold's window lives on `reservations.expires_at`, which S01 already defines: fifteen minutes for an online
 * order per DR-GAP14-COD-001, and nothing for cash, which reserves at confirmation with no timer. No order column
 * carries a second deadline.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stock_balances ADD COLUMN sku_id BIGINT UNSIGNED NULL AFTER id');
        DB::statement('UPDATE stock_balances INNER JOIN lots ON lots.id = stock_balances.lot_id '
            .'SET stock_balances.sku_id = lots.sku_id');
        DB::statement('ALTER TABLE stock_balances MODIFY sku_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE stock_balances MODIFY lot_id BIGINT UNSIGNED NULL');
        // `UNIQUE (sku_id, lot_id)` would allow two aggregate rows for one SKU, because MySQL treats NULLs as
        // distinct. The generated key makes the pair comparable, so the database refuses the second row itself.
        DB::statement('ALTER TABLE stock_balances ADD COLUMN lot_key BIGINT UNSIGNED '
            .'GENERATED ALWAYS AS (COALESCE(lot_id, 0)) STORED');
        DB::statement('ALTER TABLE stock_balances ADD UNIQUE KEY stock_balances_sku_lot_unique (sku_id,lot_key)');
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_sku_foreign '
            .'FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT');

        DB::statement(<<<'SQL'
            CREATE TABLE reservations (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              order_line_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NULL DEFAULT NULL,
              quantity INT UNSIGNED NOT NULL,
              status VARCHAR(40) NOT NULL CHECK (status IN ('held','committed','consumed','released','exception')),
              expires_at DATETIME(6) NULL DEFAULT NULL,
              committed_at DATETIME(6) NULL DEFAULT NULL,
              released_at DATETIME(6) NULL DEFAULT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY reservations_operation_key_unique (operation_key),
              KEY reservations_status_expiry (status,expires_at,id),
              KEY reservations_sku_status (sku_id,status),
              KEY reservations_order_status (order_id,status),
              KEY reservations_line_status (order_line_id,status),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (order_line_id) REFERENCES order_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              CHECK (quantity > 0)
            ) ENGINE=InnoDB
            SQL);

    }

    public function down(): void
    {
        if (DB::table('reservations')->exists()) {
            throw new LogicException('Reservation history prevents a destructive rollback.');
        }
        DB::statement('DROP TABLE `reservations`');
        DB::statement('ALTER TABLE stock_balances DROP FOREIGN KEY stock_balances_sku_foreign');
        DB::statement('ALTER TABLE stock_balances DROP INDEX stock_balances_sku_lot_unique');
        DB::statement('ALTER TABLE stock_balances MODIFY lot_id BIGINT UNSIGNED NOT NULL');
        DB::statement('ALTER TABLE stock_balances DROP COLUMN lot_key');
        DB::statement('ALTER TABLE stock_balances DROP COLUMN sku_id');
    }
};
