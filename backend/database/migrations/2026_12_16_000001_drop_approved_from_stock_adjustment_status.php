<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * `approved` comes out of `stock_adjustments.status`.
 *
 * The service writes four statuses and never that one: `pending` when the adjustment is requested, `disputed` when
 * the approver's recount disagrees, `posted` when it agrees and the balance moves, `rejected` when it is refused.
 * The value survived in two places in the schema, the status CHECK and the generated `active_marker`, which treated
 * it as an active status that would take a count line's only active slot. Both move here, because leaving either one
 * listing the value keeps a state nothing produces.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const STATUSES = ['pending', 'rejected', 'posted', 'disputed'];

    /** @var list<string> */
    private const ACTIVE = ['pending', 'disputed'];

    public function up(): void
    {
        // Refused before anything is dropped: a row carrying the value would make the narrower CHECK fail halfway
        // through, and a row in that state is a fact worth stopping on rather than reclassifying.
        abort_if(DB::table('stock_adjustments')->where('status', 'approved')->exists(), 409);

        $this->replaceStatusCheck(self::STATUSES);
        $this->regenerateActiveMarker(self::ACTIVE);
    }

    public function down(): void
    {
        // Widening, so every row that satisfies the narrower definitions satisfies these too and the rollback is safe
        // with rows present.
        $this->replaceStatusCheck(['pending', 'approved', 'rejected', 'posted', 'disputed']);
        $this->regenerateActiveMarker(['pending', 'approved', 'disputed']);
    }

    /** @param list<string> $statuses */
    private function replaceStatusCheck(array $statuses): void
    {
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['stock_adjustments', '%approved%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', (string) $row->CONSTRAINT_NAME), 500);
        $clause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $row->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        // The clause that mentions `approved` on this table is the status list and nothing else, so a different
        // constraint matching the search means the schema moved under this migration.
        abort_unless(str_contains($clause, 'status in'), 409);

        $list = implode(',', array_map(static fn (string $status): string => "'".$status."'", $statuses));
        DB::statement("ALTER TABLE stock_adjustments DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT stock_adjustments_status CHECK (status IN ({$list}))");
    }

    /** @param list<string> $active */
    private function regenerateActiveMarker(array $active): void
    {
        $list = implode(',', array_map(static fn (string $status): string => "'".$status."'", $active));
        DB::statement("ALTER TABLE stock_adjustments MODIFY COLUMN active_marker INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status IN ({$list}) THEN 1 ELSE NULL END) STORED");
    }
};
