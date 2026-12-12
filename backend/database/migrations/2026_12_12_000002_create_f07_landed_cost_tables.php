<?php

use App\Identity\AdminIdentity;
use App\Support\SchemaGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * F06 Stage 4: landed cost capture.
 *
 * This slice records a cost a human transcribed from a document. It derives
 * nothing: no allocation formula, no posting, no margin and no price. DEP-013
 * keeps all of that behind an owner decision.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        SchemaGuard::assertAbsent(['landed_cost_allocations'], 'Landed cost', basename(__FILE__, '.php'));

        DB::statement(<<<'SQL'
            CREATE TABLE landed_cost_allocations (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              receipt_line_id BIGINT UNSIGNED NOT NULL,
              original_allocation_id BIGINT UNSIGNED NULL,
              cost_type VARCHAR(40) NOT NULL,
              amount DECIMAL(18,6) NOT NULL,
              currency CHAR(3) NOT NULL,
              allocation_basis VARCHAR(120) NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              created_by BIGINT UNSIGNED NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              UNIQUE KEY landed_cost_operation_key (operation_key),
              UNIQUE KEY landed_cost_original_unique (original_allocation_id),
              UNIQUE KEY landed_cost_id_line (id,receipt_line_id),
              KEY landed_cost_line (receipt_line_id,id),
              FOREIGN KEY (original_allocation_id,receipt_line_id) REFERENCES landed_cost_allocations(id,receipt_line_id) ON DELETE RESTRICT,
              FOREIGN KEY (receipt_line_id) REFERENCES receipt_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (original_allocation_id) REFERENCES landed_cost_allocations(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (cost_type IN ('freight','customs','handling','insurance','other')),
              CHECK (amount <> 0),
              CHECK (currency = 'EGP'),
              CHECK (allocation_basis <> '')
            ) ENGINE=InnoDB
            SQL);

        // A landed-cost row must point at a document of its own type. The staging type
        // list is a closed CHECK, so the new value is added the same way po_commitment was.
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['procurement_evidence_staging', '%po_commitment%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', $row->CONSTRAINT_NAME), 500);
        $clause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $row->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        abort_unless(str_contains($clause, 'po_commitment') && ! str_contains($clause, 'landed_cost_document'), 409);
        DB::statement("ALTER TABLE procurement_evidence_staging DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','landed_cost_document'))");

        // document_evidence carries its own closed type list; a landed-cost document
        // has to be admissible there before it can be staged.
        $evidence = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['document_evidence', '%receipt_source_document%']);
        abort_unless($evidence && preg_match('/\A[A-Za-z0-9_]+\z/', $evidence->CONSTRAINT_NAME), 409);
        $evidenceClause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $evidence->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        abort_unless(str_contains($evidenceClause, 'receipt_source_document') && ! str_contains($evidenceClause, 'landed_cost_document'), 409);
        DB::statement("ALTER TABLE document_evidence DROP CHECK `{$evidence->CONSTRAINT_NAME}`, ADD CONSTRAINT document_evidence_type_check CHECK (document_type IN ('catalog_product_evidence','distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason','landed_cost_document'))");
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        abort_if(DB::table('procurement_evidence_staging')->where('document_type', 'landed_cost_document')->exists(),
            409, 'Landed cost evidence prevents destructive rollback.');
        if (Schema::hasTable('landed_cost_allocations') && DB::table('landed_cost_allocations')->exists()) {
            throw new LogicException('Landed cost history prevents destructive rollback.');
        }
        Schema::dropIfExists('landed_cost_allocations');
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['procurement_evidence_staging', '%landed_cost_document%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', $row->CONSTRAINT_NAME), 409);
        DB::statement("ALTER TABLE procurement_evidence_staging DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment'))");
        $evidence = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['document_evidence', '%landed_cost_document%']);
        abort_unless($evidence && preg_match('/\A[A-Za-z0-9_]+\z/', $evidence->CONSTRAINT_NAME), 409);
        DB::statement("ALTER TABLE document_evidence DROP CHECK `{$evidence->CONSTRAINT_NAME}`, ADD CONSTRAINT document_evidence_type_check CHECK (document_type IN ('catalog_product_evidence','distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment','receipt_source_document','qc_inspection_record','lot_hold_reason'))");
    }
};
