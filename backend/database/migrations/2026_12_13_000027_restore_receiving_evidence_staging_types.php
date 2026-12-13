<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        $row = DB::selectOne('SELECT tc.CONSTRAINT_NAME AS name, cc.CHECK_CLAUSE AS clause
            FROM information_schema.TABLE_CONSTRAINTS tc
            JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
              AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
            WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = ? AND tc.CONSTRAINT_TYPE = \'CHECK\'
              AND cc.CHECK_CLAUSE LIKE ?', ['procurement_evidence_staging', '%distributor_terms%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', $row->name) === 1, 500);
        $clause = str_replace(["\\'", '\\\\'], ["'", '\\'], (string) $row->clause);
        preg_match_all("/'([^']*)'/", $clause, $matches);
        $types = $matches[1];
        abort_unless(in_array('distributor_terms', $types, true) && in_array('landed_cost_document', $types, true)
            && collect($types)->every(static fn (string $type): bool => preg_match('/\A[a-z_]+\z/', $type) === 1), 500);
        // F07 copied the earlier allowlist without the three F06 types. Keep every
        // type currently present, including types introduced since that migration.
        $next = array_values(array_unique([...$types, 'receipt_source_document', 'qc_inspection_record', 'lot_hold_reason']));
        if ($types === $next) {
            return;
        }
        DB::statement('ALTER TABLE `procurement_evidence_staging` DROP CHECK `'.$row->name.'`, ADD CONSTRAINT `'.$row->name.'` CHECK (document_type IN ('
            .implode(',', array_map(static fn (string $type): string => "'".$type."'", $next)).'))');
    }

    public function down(): void
    {
        // Restoration is forward-only. Reintroducing the old CHECK would strand
        // evidence created after the repair and break an already-approved path.
        app(AdminIdentity::class)->ensureSynthetic();
    }
};
