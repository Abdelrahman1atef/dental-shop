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
            CREATE TABLE distributors (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              created_at DATETIME(6) NOT NULL,
              updated_at DATETIME(6) NOT NULL,
              legal_name VARCHAR(255) NOT NULL,
              contact_details VARCHAR(255) NULL,
              terms_document_id BIGINT UNSIGNED NULL,
              status VARCHAR(40) NOT NULL,
              version INT UNSIGNED NOT NULL DEFAULT 1,
              KEY distributors_terms_document_id (terms_document_id),
              FOREIGN KEY (terms_document_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              CHECK (CHAR_LENGTH(legal_name) BETWEEN 1 AND 255),
              CHECK (legal_name = TRIM(legal_name)),
              CHECK (contact_details IS NULL OR CHAR_LENGTH(contact_details) <= 255),
              CHECK (status IN ('pending','approved','disabled')),
              CHECK (version >= 1)
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        if (! Schema::hasTable('distributors')) {
            return;
        }
        if (DB::table('distributors')->exists()) {
            throw new LogicException('Distributor facts are historical records; destructive rollback is not allowed.');
        }

        Schema::drop('distributors');
    }
};
