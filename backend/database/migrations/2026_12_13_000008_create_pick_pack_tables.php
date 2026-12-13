<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The physical side of a sale: what was picked, what was packed, and what left the shop.
 *
 * The design is docs/development/F05_PICK_PACK_DISPATCH_PROPOSED.md. A pick is the record of choosing stock for an
 * order's holds; a pick_pack_line is one reservation's allocation, and the generated effective key is what stops a
 * second effective allocation for the same reservation, because MySQL has no partial index. Shipments is the record of
 * the handover itself, which is the moment `F05-API-009` consumes the holds.
 *
 * `orders.seed_batch` is the declared delta the same document records: a seeded demo order has to be distinguishable
 * from a real sale in the owner's orders list, and `orders` had no column for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The same guard every other preview-only tool calls, here because this migration's rows are demo stock and
        // pick history: it refuses anything but the isolated test database or the dedicated owner-preview one.
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['picks', 'pick_pack_lines', 'pick_exceptions', 'pick_reversals', 'shipments'],
            'F05', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE picks (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              status VARCHAR(20) NOT NULL CHECK (status IN ('picking','exception','packed','validated')),
              revision INT UNSIGNED NOT NULL DEFAULT 1,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              packed_at DATETIME(6) NULL DEFAULT NULL,
              validated_at DATETIME(6) NULL DEFAULT NULL,
              UNIQUE KEY picks_order_unique (order_id),
              KEY picks_status_id (status,id),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              CHECK (version >= 1),
              CHECK (revision >= 1)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE pick_pack_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              pick_id BIGINT UNSIGNED NOT NULL,
              reservation_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NULL DEFAULT NULL,
              quantity INT UNSIGNED NOT NULL,
              status VARCHAR(20) NOT NULL CHECK (status IN ('allocated','reversed')),
              reversed_at DATETIME(6) NULL DEFAULT NULL,
              reversal_reason VARCHAR(500) NULL DEFAULT NULL,
              effective_reservation_id BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(status = 'allocated', reservation_id, NULL)) STORED,
              UNIQUE KEY pick_pack_lines_effective_unique (pick_id,effective_reservation_id),
              KEY pick_pack_lines_reservation (reservation_id,id),
              FOREIGN KEY (pick_id) REFERENCES picks(id) ON DELETE RESTRICT,
              FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              CHECK (quantity > 0),
              CHECK ((status = 'reversed') = (reversed_at IS NOT NULL))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE pick_exceptions (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              pick_id BIGINT UNSIGNED NOT NULL,
              pick_pack_line_id BIGINT UNSIGNED NULL DEFAULT NULL,
              reservation_id BIGINT UNSIGNED NOT NULL,
              reason VARCHAR(500) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL DEFAULT NULL,
              recorded_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY pick_exceptions_operation_unique (operation_key),
              KEY pick_exceptions_pick (pick_id,id),
              FOREIGN KEY (pick_id) REFERENCES picks(id) ON DELETE RESTRICT,
              FOREIGN KEY (pick_pack_line_id) REFERENCES pick_pack_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE pick_reversals (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              pick_pack_line_id BIGINT UNSIGNED NOT NULL,
              reason VARCHAR(500) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL DEFAULT NULL,
              recorded_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY pick_reversals_operation_unique (operation_key),
              KEY pick_reversals_line (pick_pack_line_id,id),
              FOREIGN KEY (pick_pack_line_id) REFERENCES pick_pack_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE shipments (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              order_id BIGINT UNSIGNED NOT NULL,
              carrier_code VARCHAR(60) NOT NULL,
              carrier_reference VARCHAR(150) NOT NULL,
              handover_at DATETIME(6) NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              dispatched_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY shipments_order_unique (order_id),
              UNIQUE KEY shipments_operation_unique (operation_key),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (dispatched_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);

        // The declared delta: a seeded demo order carries the marker its seed batch wrote, and a real order leaves it
        // null, so the owner's list can say which rows are the demo catalogue rather than a sale.
        DB::statement('ALTER TABLE orders ADD COLUMN seed_batch VARCHAR(60) NULL DEFAULT NULL AFTER order_number');
    }

    public function down(): void
    {
        foreach (['shipments', 'pick_reversals', 'pick_exceptions', 'pick_pack_lines', 'picks'] as $table) {
            if (DB::table($table)->exists()) {
                throw new LogicException('Pick, pack and shipment history prevents a destructive rollback.');
            }
        }
        // The marker is the only thing that tells a seeded demo order from a real one. Dropping the column would turn
        // every demo order into a sale in his list, which is not something a rollback may do quietly.
        if (DB::table('orders')->whereNotNull('seed_batch')->exists()) {
            throw new LogicException('A seeded demo order prevents dropping its marker.');
        }
        DB::statement('ALTER TABLE orders DROP COLUMN seed_batch');
        DB::statement('DROP TABLE `shipments`');
        DB::statement('DROP TABLE `pick_reversals`');
        DB::statement('DROP TABLE `pick_exceptions`');
        DB::statement('DROP TABLE `pick_pack_lines`');
        DB::statement('DROP TABLE `picks`');
    }
};
