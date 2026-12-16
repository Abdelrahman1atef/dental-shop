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

    /** @var list<string> */
    private const STATUSES_BEFORE = ['pending', 'approved', 'rejected', 'posted', 'disputed'];

    /** @var list<string> */
    private const ACTIVE_BEFORE = ['pending', 'approved', 'disputed'];

    private const CONSTRAINT = 'stock_adjustments_status';

    public function up(): void
    {
        // Refused before anything is dropped: a row carrying the value would make the narrower CHECK fail halfway
        // through, and a row in that state is a fact worth stopping on rather than reclassifying.
        abort_if(DB::table('stock_adjustments')->where('status', 'approved')->exists(), 409);

        // Found by the value being removed, because the constraint that lists it has an auto-generated name.
        $this->replaceStatusCheck(self::findByValue('approved'), self::STATUSES);
        $this->regenerateActiveMarker(self::ACTIVE);
    }

    public function down(): void
    {
        // Found by name, not by value: after `up()` nothing on this table mentions `approved` any more, so a search
        // for it would find nothing and the rollback would fail on a null row. The constraint this migration adds has
        // a name of its own, which is what makes the way back findable.
        $this->replaceStatusCheck(self::findByName(self::CONSTRAINT), self::STATUSES_BEFORE);
        // Widening, so every row that satisfies the narrower definitions satisfies these too and the rollback is safe
        // with rows present.
        $this->regenerateActiveMarker(self::ACTIVE_BEFORE);
    }

    private static function findByValue(string $value): object
    {
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE ?", ['stock_adjustments', '%'.$value.'%']);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', (string) $row->CONSTRAINT_NAME), 500);

        return $row;
    }

    private static function findByName(string $name): object
    {
        $row = DB::selectOne("SELECT tc.CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS tc WHERE tc.TABLE_SCHEMA=DATABASE() AND tc.TABLE_NAME=? AND tc.CONSTRAINT_TYPE='CHECK' AND tc.CONSTRAINT_NAME=?", ['stock_adjustments', $name]);
        abort_unless($row && preg_match('/\A[A-Za-z0-9_]+\z/', (string) $row->CONSTRAINT_NAME), 500);

        return $row;
    }

    /**
     * @param object $row the constraint to replace
     * @param list<string> $statuses the values it should allow
     */
    private function replaceStatusCheck(object $row, array $statuses): void
    {
        $clause = strtolower((string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('CONSTRAINT_NAME', $row->CONSTRAINT_NAME)
            ->value('CHECK_CLAUSE'));
        // Asserted on value tokens and on the absence of other columns' names, never on an identifier: MySQL prints a
        // stored CHECK clause with the same quoting as SHOW CREATE TABLE, and `status` is a keyword, so a clause
        // containing "status in" may well be rendered with a backtick between the two words.
        abort_unless(str_contains($clause, 'pending') && str_contains($clause, 'rejected')
            && str_contains($clause, 'posted') && str_contains($clause, 'disputed')
            && ! str_contains($clause, 'checker_id') && ! str_contains($clause, 'quantity_delta')
            && ! str_contains($clause, 'subject_hash') && ! str_contains($clause, 'source_revision_no'), 409);

        $list = implode(',', array_map(static fn (string $status): string => "'".$status."'", $statuses));
        DB::statement("ALTER TABLE stock_adjustments DROP CHECK `{$row->CONSTRAINT_NAME}`, ADD CONSTRAINT ".self::CONSTRAINT." CHECK (status IN ({$list}))");
    }

    /** @param list<string> $active */
    private function regenerateActiveMarker(array $active): void
    {
        $list = implode(',', array_map(static fn (string $status): string => "'".$status."'", $active));
        DB::statement("ALTER TABLE stock_adjustments MODIFY COLUMN active_marker INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status IN ({$list}) THEN 1 ELSE NULL END) STORED");
    }
};
