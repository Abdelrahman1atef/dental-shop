<?php

use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The two cost records the reports are built from: what delivery actually cost, and what running the shop costs.
 *
 * `F11-API-005/006` record a shipment cost against one handover, with the amount either known or explicitly unknown and
 * the evidence attached when it is known. `F11-API-007/008` record an operating expense, classified fixed, variable or
 * unclassified, optionally against one order.
 *
 * Both are append-only: a correction is another row that names what it corrects, never an edit of a figure somebody
 * already reported. That is why neither carries a version column.
 *
 * Each table has two keys with two jobs. `operation_key` records which request wrote the row, so it carries ids and the
 * request's own idempotency key and never the text an admin typed: the column is ascii, and a cost type written in
 * Arabic would fail the insert instead of recording the cost. The uniqueness of the fact itself is a separate unique
 * index on the columns that identify it - (shipment_id, cost_type) and (expense_type, incurred_on) - which compares under
 * the column's collation, so the same expense typed in another case is the same expense.
 *
 * `F11-API-006` names a `delivery_attempt_id`, and there is no delivery-attempts table in this schema - `F05-API-013`
 * is not built. The column is deliberately absent rather than a nullable integer with no foreign key: a column that
 * points at nothing is a column somebody will fill with a number that means nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaGuard::assertAbsent(['shipment_costs', 'operating_expenses'], 'F11', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE shipment_costs (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              shipment_id BIGINT UNSIGNED NOT NULL,
              cost_type VARCHAR(40) NOT NULL,
              amount DECIMAL(14,2) NULL DEFAULT NULL,
              evidence_id BIGINT UNSIGNED NULL DEFAULT NULL,
              recorded_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY shipment_costs_operation_unique (operation_key),
              UNIQUE KEY shipment_costs_shipment_type (shipment_id,cost_type),
              KEY shipment_costs_shipment (shipment_id,id),
              FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (amount IS NULL OR amount >= 0),
              CHECK (amount IS NULL OR evidence_id IS NOT NULL)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE operating_expenses (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              expense_type VARCHAR(40) NOT NULL,
              classification VARCHAR(20) NOT NULL CHECK (classification IN ('fixed','variable','unclassified')),
              order_id BIGINT UNSIGNED NULL DEFAULT NULL,
              amount DECIMAL(14,2) NOT NULL,
              incurred_on DATE NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              recorded_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY operating_expenses_operation_unique (operation_key),
              UNIQUE KEY operating_expenses_type_day (expense_type,incurred_on),
              KEY operating_expenses_incurred (incurred_on,id),
              FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (amount > 0)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        // Both tables are the only record of money the shop spent. A rollback that deleted them would take figures
        // somebody reported and leave nothing behind to say they existed.
        if (DB::table('shipment_costs')->exists() || DB::table('operating_expenses')->exists()) {
            throw new LogicException('Costs or expenses are recorded, which a destructive rollback would delete.');
        }
        DB::statement('DROP TABLE operating_expenses');
        DB::statement('DROP TABLE shipment_costs');
    }
};
