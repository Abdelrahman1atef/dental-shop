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
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['procurement_evidence_staging', '%distributor_terms%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', $row->CONSTRAINT_NAME), 500);
        $clause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $row->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        abort_unless(str_contains($clause, 'distributor_terms') && str_contains($clause, 'quote_terms')
            && str_contains($clause, 'quote_quality') && ! str_contains($clause, 'po_line_source')
            && ! str_contains($clause, 'po_owner_decision') && ! str_contains($clause, 'po_commitment'), 409);
        abort_if(DB::table('procurement_evidence_staging')->whereIn('document_type', ['po_line_source', 'po_owner_decision', 'po_commitment'])->exists(), 409);
        DB::statement("ALTER TABLE procurement_evidence_staging DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality','po_line_source','po_owner_decision','po_commitment'))");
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
        abort_if(DB::table('procurement_evidence_staging')->whereIn('document_type', ['po_line_source', 'po_owner_decision', 'po_commitment'])->exists(), 409);
        foreach (['purchase_order_line_evidence_history', 'purchase_order_revisions', 'purchase_order_lines', 'purchase_orders', 'approvals'] as $table) {
            abort_if(Schema::hasTable($table) && DB::table($table)->exists(), 409);
        }
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['procurement_evidence_staging', '%po_line_source%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', $row->CONSTRAINT_NAME), 409);
        $clause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $row->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        abort_unless(str_contains($clause, 'distributor_terms') && str_contains($clause, 'quote_terms')
            && str_contains($clause, 'quote_quality') && str_contains($clause, 'po_line_source')
            && str_contains($clause, 'po_owner_decision') && str_contains($clause, 'po_commitment'), 409);
        DB::statement("ALTER TABLE procurement_evidence_staging DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT procurement_staging_type_check CHECK (document_type IN ('distributor_terms','quote_terms','quote_quality'))");
    }
};
