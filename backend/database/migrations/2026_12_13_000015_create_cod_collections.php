<?php

use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the courier brought back: the cash-on-delivery collection record.
 *
 * The design row is `F08-API-006`. A COD order is paid in cash at the door, and the shop's record of that is not an
 * inference from a shipment being delivered - it is a person saying how much was collected, when, and against which
 * handover, with the courier's receipt attached. So the table carries the gross amount, the moment of collection, the
 * contract due date for remittance and the evidence, and it is unique per shipment: one handover collects once.
 *
 * `status` exists because a collection can be disputed after it is recorded, but this slice only writes `collected`.
 * The other two values are declared so the column does not have to change when the dispute path lands.
 *
 * Nothing here infers company cash: the row is what the courier reported, and the settlement that turns it into money in
 * the bank is a different table that does not exist yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        SchemaGuard::assertAbsent(['cod_collections'], 'F08', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE cod_collections (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              shipment_id BIGINT UNSIGNED NOT NULL,
              gross_collected DECIMAL(12,2) NOT NULL,
              collected_at DATETIME(6) NOT NULL,
              remittance_due_at DATETIME(6) NULL DEFAULT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              status VARCHAR(20) NOT NULL CHECK (status IN ('pending','collected','disputed')),
              recorded_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY cod_collections_shipment_unique (shipment_id),
              UNIQUE KEY cod_collections_operation_unique (operation_key),
              KEY cod_collections_status_collected (status,collected_at),
              FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (gross_collected > 0),
              CHECK (remittance_due_at IS NULL OR remittance_due_at >= collected_at)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        // A recorded collection is somebody's statement about money that changed hands, and dropping the table would
        // delete it with no record anywhere else: the shipment says the box left, not what came back.
        if (DB::table('cod_collections')->exists()) {
            throw new LogicException('A COD collection is recorded, which a destructive rollback would delete.');
        }
        Schema::dropIfExists('cod_collections');
    }
};
