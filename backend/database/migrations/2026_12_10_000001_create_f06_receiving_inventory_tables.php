<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const F06_TYPES = ['receipt_source_document', 'qc_inspection_record', 'lot_hold_reason'];

    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (['goods_receipts', 'lots', 'receipt_lines', 'stock_balances', 'stock_movements', 'qc_records',
            'lot_hold_events', 'lot_active_holds'] as $table) {
            abort_if(Schema::hasTable($table), 409, 'F06 schema fingerprint mismatch.');
        }

        $stagingCheck = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME='procurement_evidence_staging' AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE '%distributor_terms%'");
        abort_unless($stagingCheck && preg_match('/\\A[A-Za-z0-9_]+\\z/', $stagingCheck->CONSTRAINT_NAME), 409);
        $stagingClause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $stagingCheck->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        abort_unless(str_contains($stagingClause, 'po_commitment') && ! str_contains($stagingClause, 'receipt_source_document'), 409);
        DB::statement("ALTER TABLE procurement_evidence_staging DROP CHECK `{$stagingCheck->CONSTRAINT_NAME}`, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason'))");
        DB::statement("ALTER TABLE document_evidence ADD CONSTRAINT document_evidence_type_check CHECK (document_type IN ('catalog_product_evidence','distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason'))");

        DB::statement(<<<'SQL'
            CREATE TABLE goods_receipts (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              receipt_number VARCHAR(50) NOT NULL,
              purchase_order_id BIGINT UNSIGNED NOT NULL,
              source_document_id BIGINT UNSIGNED NOT NULL,
              received_by BIGINT UNSIGNED NOT NULL,
              received_at DATETIME(6) NOT NULL,
              status VARCHAR(40) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY goods_receipts_number_unique (receipt_number),
              UNIQUE KEY goods_receipts_source_document_unique (source_document_id),
              KEY goods_receipts_po_received (purchase_order_id,received_at,id),
              FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (source_document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (received_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (status IN ('draft','received','qc_pending','completed','disputed')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE lots (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              internal_code VARCHAR(80) NOT NULL,
              manufacturer_lot VARCHAR(100) NULL,
              expiry_date DATE NULL,
              manufactured_date DATE NULL,
              blocked BOOLEAN NOT NULL DEFAULT 0,
              block_reason VARCHAR(500) NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY lots_internal_code_unique (internal_code),
              UNIQUE KEY lots_id_sku_unique (id,sku_id),
              KEY lots_sku_block_expiry (sku_id,blocked,expiry_date,id),
              KEY lots_sku_manufacturer (sku_id,manufacturer_lot),
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              CHECK (version >= 1),
              CHECK (blocked IN (0,1))
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE receipt_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              goods_receipt_id BIGINT UNSIGNED NOT NULL,
              po_line_id BIGINT UNSIGNED NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              received_qty INT UNSIGNED NOT NULL,
              unit_cost DECIMAL(18,6) NOT NULL,
              accepted_qty INT UNSIGNED NOT NULL DEFAULT 0,
              rejected_qty INT UNSIGNED NOT NULL DEFAULT 0,
              UNIQUE KEY receipt_lines_lot_unique (lot_id),
              KEY receipt_lines_receipt_id (goods_receipt_id,id),
              KEY receipt_lines_po_line_id (po_line_id,id),
              FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts(id) ON DELETE RESTRICT,
              FOREIGN KEY (po_line_id) REFERENCES purchase_order_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              CHECK (received_qty > 0),
              CHECK (accepted_qty + rejected_qty <= received_qty),
              CHECK (unit_cost >= 0)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE stock_balances (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              released_qty INT UNSIGNED NOT NULL DEFAULT 0,
              quarantine_qty INT UNSIGNED NOT NULL DEFAULT 0,
              blocked_qty INT UNSIGNED NOT NULL DEFAULT 0,
              reserved_qty INT UNSIGNED NOT NULL DEFAULT 0,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              UNIQUE KEY stock_balances_lot_unique (lot_id),
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              CHECK (version >= 1),
              CHECK (reserved_qty <= released_qty)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE stock_movements (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              lot_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              movement_type VARCHAR(40) NOT NULL,
              released_delta BIGINT NOT NULL DEFAULT 0,
              quarantine_delta BIGINT NOT NULL DEFAULT 0,
              blocked_delta BIGINT NOT NULL DEFAULT 0,
              source_type VARCHAR(40) NOT NULL,
              source_id BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              actor_admin_id BIGINT UNSIGNED NULL,
              occurred_at DATETIME(6) NOT NULL,
              reason VARCHAR(500) NULL,
              UNIQUE KEY stock_movements_operation_key_unique (operation_key),
              KEY stock_movements_lot_time (lot_id,occurred_at,id),
              KEY stock_movements_sku_time (sku_id,occurred_at,id),
              KEY stock_movements_source (source_type,source_id),
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (released_delta <> 0 OR quarantine_delta <> 0 OR blocked_delta <> 0)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE qc_records (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              receipt_line_id BIGINT UNSIGNED NULL,
              return_line_id BIGINT UNSIGNED NULL,
              quantity INT UNSIGNED NOT NULL,
              result VARCHAR(40) NOT NULL,
              reason VARCHAR(500) NULL,
              inspected_by BIGINT UNSIGNED NOT NULL,
              inspected_at DATETIME(6) NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL,
              UNIQUE KEY qc_records_operation_key_unique (operation_key),
              UNIQUE KEY qc_records_evidence_id_unique (evidence_id),
              KEY qc_records_receipt_line (receipt_line_id,id),
              FOREIGN KEY (receipt_line_id) REFERENCES receipt_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (inspected_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (quantity > 0),
              CHECK (result IN ('release','reject','block')),
              CHECK (receipt_line_id IS NOT NULL AND return_line_id IS NULL)
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE lot_hold_events (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              lot_id BIGINT UNSIGNED NOT NULL,
              source_qc_record_id BIGINT UNSIGNED NOT NULL,
              goods_receipt_id BIGINT UNSIGNED NOT NULL,
              scope ENUM('lot','consignment') NOT NULL,
              action ENUM('block','unblock') NOT NULL,
              target_action ENUM('block','unblock') NULL,
              target_hold_event_id BIGINT UNSIGNED NULL,
              reason VARCHAR(500) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL,
              actor_admin_id BIGINT UNSIGNED NOT NULL,
              lot_version INT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              created_at DATETIME(6) NOT NULL,
              UNIQUE KEY lot_hold_events_operation_key_unique (operation_key),
              UNIQUE KEY lot_hold_events_target_key (id,action,lot_id,source_qc_record_id,goods_receipt_id,scope),
              UNIQUE KEY lot_hold_events_unblock_once_unique (target_hold_event_id,action),
              UNIQUE KEY lot_hold_events_evidence_id_unique (evidence_id),
              KEY lot_hold_events_lot_time_index (lot_id,created_at,id),
              KEY lot_hold_events_source_index (source_qc_record_id,lot_id,id),
              KEY lot_hold_events_target_lookup (target_hold_event_id,target_action,lot_id,source_qc_record_id,goods_receipt_id,scope),
              CONSTRAINT lot_hold_events_lot_fk FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              FOREIGN KEY (source_qc_record_id) REFERENCES qc_records(id) ON DELETE RESTRICT,
              FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CONSTRAINT lot_hold_events_target_fk FOREIGN KEY (target_hold_event_id,target_action,lot_id,source_qc_record_id,goods_receipt_id,scope)
                REFERENCES lot_hold_events(id,action,lot_id,source_qc_record_id,goods_receipt_id,scope) ON DELETE RESTRICT,
              CHECK (lot_version >= 1),
              CHECK ((action='block' AND target_hold_event_id IS NULL AND target_action IS NULL)
                OR (action='unblock' AND target_hold_event_id IS NOT NULL AND target_action='block'))
            ) ENGINE=InnoDB
            SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE lot_active_holds (
              hold_event_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
              action ENUM('block','unblock') NOT NULL DEFAULT 'block',
              lot_id BIGINT UNSIGNED NOT NULL,
              source_qc_record_id BIGINT UNSIGNED NOT NULL,
              goods_receipt_id BIGINT UNSIGNED NOT NULL,
              scope ENUM('lot','consignment') NOT NULL,
              created_at DATETIME(6) NOT NULL,
              UNIQUE KEY lot_active_holds_one_reason_unique (lot_id,source_qc_record_id),
              KEY lot_active_holds_source (source_qc_record_id,lot_id),
              FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE RESTRICT,
              FOREIGN KEY (source_qc_record_id) REFERENCES qc_records(id) ON DELETE RESTRICT,
              FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts(id) ON DELETE RESTRICT,
              CONSTRAINT lot_active_holds_event_fk FOREIGN KEY (hold_event_id,action,lot_id,source_qc_record_id,goods_receipt_id,scope)
                REFERENCES lot_hold_events(id,action,lot_id,source_qc_record_id,goods_receipt_id,scope) ON DELETE RESTRICT,
              CHECK (action='block')
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('document_evidence')->whereIn('document_type', self::F06_TYPES)->exists(), 409,
            'F06 typed evidence prevents destructive rollback.');
        abort_if(DB::table('procurement_evidence_staging')->whereIn('document_type', self::F06_TYPES)->exists(), 409,
            'F06 evidence staging history prevents destructive rollback.');
        foreach (['lot_active_holds', 'lot_hold_events', 'qc_records', 'stock_movements', 'stock_balances', 'receipt_lines', 'goods_receipts'] as $table) {
            if (Schema::hasTable($table)) {
                abort_if(DB::table($table)->exists(), 409, 'F06 history prevents destructive rollback.');
            }
        }
        if (Schema::hasTable('lots')) {
            abort_if(DB::table('lots')->exists(), 409, 'F06 lot history prevents destructive rollback.');
        }
        DB::statement('ALTER TABLE procurement_evidence_staging DROP CHECK procurement_staging_type_check, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN (\'distributor_terms\',\'quote_terms\',\'quote_quality\',\'po_line_source\',\'po_owner_decision\',\'po_commitment\'))');
        DB::statement('ALTER TABLE document_evidence DROP CHECK document_evidence_type_check');
        foreach (['lot_active_holds', 'lot_hold_events', 'qc_records', 'stock_movements', 'stock_balances', 'receipt_lines', 'goods_receipts', 'lots'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
