<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        abort_unless(app()->environment('testing') && config('admin_identity.enabled')
            && DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'dental_shop_test'
            && config('database.connections.mysql.host') === '127.0.0.1'
            && config('database.connections.mysql.database') === 'dental_shop_test'
            && config('database.connections.mysql.username') === 'dental_test'
            && config('database.connections.mysql.password') === 'synthetic-local-test'
            && (int) config('database.connections.mysql.port') === (int) env('DENTAL_MYSQL_TEST_PORT', 3308)
            && ! config('admin_identity.owner_preview') && ! config('database.connections.mysql.url'), 404);

        foreach (['approvals', 'purchase_orders', 'purchase_order_lines', 'purchase_order_revisions', 'purchase_order_line_evidence_history'] as $table) {
            abort_if(Schema::hasTable($table), 409, 'PO schema fingerprint mismatch.');
        }

        DB::statement(<<<'SQL'
            CREATE TABLE approvals (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              subject_type VARCHAR(40) NOT NULL,
              subject_id BIGINT UNSIGNED NOT NULL,
              subject_version INT UNSIGNED NOT NULL,
              subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              decision VARCHAR(40) NOT NULL,
              approver_id BIGINT UNSIGNED NOT NULL,
              requested_by BIGINT UNSIGNED NULL,
              reason VARCHAR(500) NULL,
              decided_at DATETIME(6) NOT NULL,
              operation_key VARCHAR(120) NOT NULL,
              evidence_id BIGINT UNSIGNED NULL,
              UNIQUE KEY approvals_operation_key_unique (operation_key),
              KEY approvals_subject_version (subject_type,subject_id,subject_version),
              KEY approvals_evidence_id (evidence_id),
              FOREIGN KEY (approver_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (requested_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (subject_version >= 1),
              CHECK (decision IN ('approved','rejected'))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE purchase_orders (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              po_number VARCHAR(50) NOT NULL,
              distributor_id BIGINT UNSIGNED NOT NULL,
              status VARCHAR(40) NOT NULL,
              owner_approval_id BIGINT UNSIGNED NULL,
              committed_at DATETIME(6) NULL,
              created_by BIGINT UNSIGNED NOT NULL,
              currency CHAR(3) NOT NULL DEFAULT 'EGP',
              version INT UNSIGNED NOT NULL DEFAULT 1,
              owner_authored BOOLEAN NOT NULL DEFAULT 0,
              commitment_evidence_id BIGINT UNSIGNED NULL,
              UNIQUE KEY purchase_orders_po_number_unique (po_number),
              KEY purchase_orders_distributor_status (distributor_id,status),
              KEY purchase_orders_approval_id (owner_approval_id),
              KEY purchase_orders_commitment_evidence_id (commitment_evidence_id),
              FOREIGN KEY (distributor_id) REFERENCES distributors(id) ON DELETE RESTRICT,
              FOREIGN KEY (owner_approval_id) REFERENCES approvals(id) ON DELETE RESTRICT,
              FOREIGN KEY (created_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              FOREIGN KEY (commitment_evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (status IN ('draft','submitted','approved','committed','partially_received','received','cancelled')),
              CHECK (currency = 'EGP'), CHECK (version >= 1), CHECK (owner_authored IN (0,1)),
              CHECK ((committed_at IS NULL AND commitment_evidence_id IS NULL) OR (committed_at IS NOT NULL AND commitment_evidence_id IS NOT NULL)),
              CHECK (status NOT IN ('approved','committed','partially_received','received') OR owner_approval_id IS NOT NULL),
              CHECK (status NOT IN ('committed','partially_received','received') OR (committed_at IS NOT NULL AND commitment_evidence_id IS NOT NULL))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE purchase_order_lines (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              purchase_order_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              ordered_qty INT UNSIGNED NOT NULL,
              unit_cost DECIMAL(18,6) NOT NULL,
              distributor_quote_id BIGINT UNSIGNED NULL,
              source_document_id BIGINT UNSIGNED NULL,
              UNIQUE KEY purchase_order_lines_po_sku_unique (purchase_order_id,sku_id),
              KEY purchase_order_lines_sku (sku_id),
              KEY purchase_order_lines_quote (distributor_quote_id),
              KEY purchase_order_lines_source (source_document_id),
              FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (distributor_quote_id) REFERENCES distributor_quotes(id) ON DELETE RESTRICT,
              FOREIGN KEY (source_document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (ordered_qty > 0), CHECK (unit_cost >= 0)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE purchase_order_revisions (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              purchase_order_id BIGINT UNSIGNED NOT NULL,
              revision_no INT UNSIGNED NOT NULL,
              submitted_by BIGINT UNSIGNED NOT NULL,
              canonical_content LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
              content_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              UNIQUE KEY po_revision_number (purchase_order_id,revision_no),
              KEY po_revision_hash (purchase_order_id,content_hash),
              KEY po_revision_submitter (submitted_by,created_at),
              FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (submitted_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (revision_no >= 1), CHECK (JSON_VALID(canonical_content))
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE purchase_order_line_evidence_history (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              purchase_order_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              evidence_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
              bound_by BIGINT UNSIGNED NOT NULL,
              bound_at DATETIME(6) NOT NULL,
              UNIQUE KEY po_line_evidence_once (purchase_order_id,sku_id,evidence_id),
              KEY po_line_evidence_history (purchase_order_id,sku_id,id),
              KEY po_line_evidence_document (evidence_id),
              FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (bound_by) REFERENCES admin_users(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        abort_unless(app()->environment('testing') && config('admin_identity.enabled')
            && DB::getDriverName() === 'mysql' && DB::getDatabaseName() === 'dental_shop_test'
            && config('database.connections.mysql.host') === '127.0.0.1'
            && config('database.connections.mysql.database') === 'dental_shop_test'
            && config('database.connections.mysql.username') === 'dental_test'
            && config('database.connections.mysql.password') === 'synthetic-local-test'
            && (int) config('database.connections.mysql.port') === (int) env('DENTAL_MYSQL_TEST_PORT', 3308)
            && ! config('admin_identity.owner_preview') && ! config('database.connections.mysql.url'), 404);
        foreach (['approvals', 'purchase_orders', 'purchase_order_lines', 'purchase_order_revisions', 'purchase_order_line_evidence_history'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new LogicException('PO or shared approval history prevents destructive rollback.');
            }
        }
        Schema::dropIfExists('purchase_order_line_evidence_history');
        Schema::dropIfExists('purchase_order_revisions');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('approvals');
    }
};
