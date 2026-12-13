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
        DB::statement('ALTER TABLE skus ADD compare_at_price DECIMAL(14,2) NULL, ADD CONSTRAINT sku_compare_at_nonnegative CHECK (compare_at_price >= 0)');
        DB::statement(<<<'SQL'
            CREATE TABLE receipt_pricing_costs (
              id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              receipt_line_id BIGINT UNSIGNED NOT NULL,
              version INT UNSIGNED NOT NULL,
              unit_cost DECIMAL(18,6) NOT NULL,
              evidence_id BIGINT UNSIGNED NOT NULL,
              recorded_by BIGINT UNSIGNED NOT NULL,
              reason VARCHAR(200) NOT NULL,
              created_at DATETIME(6) NOT NULL,
              UNIQUE KEY receipt_pricing_costs_line_version (receipt_line_id,version),
              FOREIGN KEY (receipt_line_id) REFERENCES receipt_lines(id) ON DELETE RESTRICT,
              FOREIGN KEY (evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT,
              FOREIGN KEY (recorded_by) REFERENCES admin_users(id) ON DELETE RESTRICT,
              CHECK (unit_cost >= 0 AND version >= 1 AND reason <> '')
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        if (DB::table('receipt_pricing_costs')->exists() || DB::table('skus')->whereNotNull('compare_at_price')->exists()) {
            throw new LogicException('Catalogue pricing history prevents a destructive rollback.');
        }
        Schema::drop('receipt_pricing_costs');
        DB::statement('ALTER TABLE skus DROP CHECK sku_compare_at_nonnegative, DROP COLUMN compare_at_price');
    }
};
