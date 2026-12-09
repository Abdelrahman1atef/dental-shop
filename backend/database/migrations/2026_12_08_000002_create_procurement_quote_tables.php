<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();

        DB::statement(<<<'SQL'
            CREATE TABLE distributor_quotes (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              distributor_id BIGINT UNSIGNED NOT NULL,
              sku_id BIGINT UNSIGNED NOT NULL,
              unit_cost DECIMAL(18,6) NOT NULL,
              currency CHAR(3) NOT NULL DEFAULT 'EGP',
              quote_date DATE NOT NULL,
              valid_until DATE NULL,
              terms_document_id BIGINT UNSIGNED NULL,
              quality_document_id BIGINT UNSIGNED NULL,
              pack_basis VARCHAR(180) NOT NULL,
              KEY distributor_quotes_sku_date_distributor (sku_id,quote_date,distributor_id),
              FOREIGN KEY (distributor_id) REFERENCES distributors(id) ON DELETE RESTRICT,
              FOREIGN KEY (sku_id) REFERENCES skus(id) ON DELETE RESTRICT,
              FOREIGN KEY (terms_document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (quality_document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (unit_cost >= 0),
              CHECK (currency = 'EGP'),
              CHECK (CHAR_LENGTH(pack_basis) BETWEEN 1 AND 180)
            ) ENGINE=InnoDB
            SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE procurement_evidence_staging (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              handle_hash BINARY(32) NOT NULL,
              actor_admin_id BIGINT UNSIGNED NOT NULL,
              session_binding BINARY(32) NOT NULL,
              document_type VARCHAR(60) NOT NULL,
              expires_at DATETIME(6) NOT NULL,
              state VARCHAR(20) NOT NULL,
              consumed_at DATETIME(6) NULL,
              UNIQUE KEY procurement_staging_evidence_unique (evidence_id),
              UNIQUE KEY procurement_staging_handle_unique (handle_hash),
              KEY procurement_staging_actor_session (actor_admin_id,session_binding,state,id),
              KEY procurement_staging_state_expiry (state,expires_at,id),
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (actor_admin_id) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality')),
              CHECK (expires_at > created_at),
              CHECK ((state = 'staged' AND consumed_at IS NULL) OR (state = 'consumed' AND consumed_at IS NOT NULL))
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        foreach (['procurement_evidence_staging', 'distributor_quotes'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (DB::table($table)->exists()) {
                throw new LogicException('Procurement evidence and quote history prevent destructive rollback.');
            }
        }
        Schema::dropIfExists('procurement_evidence_staging');
        Schema::dropIfExists('distributor_quotes');
    }
};
