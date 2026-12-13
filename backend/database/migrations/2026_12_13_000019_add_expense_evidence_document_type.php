<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The proof behind a cost or an expense, as a named document type.
 *
 * `F11-API-006` and `F11-API-008` take an `evidence_id`, and a document type is only accepted where a CHECK names it.
 * Both CHECKs learn `expense_evidence` in the read-assert-write shape: a value added only to staging stages fine and
 * then fails when the document row is written. Naming the type is what lets the write refuse a product photo as the
 * receipt for money the shop spent.
 */
return new class extends Migration
{
    private const TYPE = 'expense_evidence';

    public function up(): void
    {
        // The same first step the picking migrations take: a rollback or a forward run on a database whose synthetic
        // admin identity is missing would otherwise fail in the middle, with the column already added.
        app(AdminIdentity::class)->ensureSynthetic();
        $this->rewrite('procurement_evidence_staging', 'distributor_terms', true);
        $this->rewrite('document_evidence', 'catalog_product_evidence', true);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // The foreign keys from `shipment_costs.evidence_id` and `operating_expenses.evidence_id` are what protect a
        // live receipt. This guard is about the type list: taking the value out while a document of that type exists
        // would leave rows the writes can no longer accept.
        if (DB::table('document_evidence')->where('document_type', self::TYPE)->exists()) {
            throw new LogicException('Expense evidence exists, which a rollback would strand.');
        }
        $this->rewrite('procurement_evidence_staging', 'distributor_terms', false);
        $this->rewrite('document_evidence', 'catalog_product_evidence', false);
    }

    /**
     * Add or remove one value from a CHECK's list, reading the live list first.
     *
     * The list is parsed out of the constraint rather than written out here, because a hardcoded list is how a value an
     * earlier feature depends on gets dropped by a later migration. What makes the rewrite safe is the assertion in the
     * middle: the types this feature's pipeline depends on must be in the clause, and the value being added must not be.
     */
    private function rewrite(string $table, string $probe, bool $add): void
    {
        // The constraint is found by the type its clause mentions, not by a name guessed here: the precedents that
        // extended this list named the constraint differently from migration to migration, and a name that does not
        // match is indistinguishable from a clause that is missing.
        $row = DB::selectOne('SELECT tc.CONSTRAINT_NAME AS name, cc.CHECK_CLAUSE AS clause
            FROM information_schema.TABLE_CONSTRAINTS tc
            JOIN information_schema.CHECK_CONSTRAINTS cc ON cc.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA
              AND cc.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
            WHERE tc.TABLE_SCHEMA = DATABASE() AND tc.TABLE_NAME = ? AND tc.CONSTRAINT_TYPE = \'CHECK\'
              AND cc.CHECK_CLAUSE LIKE ?', [$table, '%'.$probe.'%']);
        if ($row === null) {
            throw new LogicException('No document-type CHECK on '.$table.' mentions '.$probe.'.');
        }
        $constraint = (string) $row->name;
        $clause = (string) $row->clause;
        // The clause comes back as an expression, so its quotes can carry the escaping of one: unescape them before
        // reading the values out, and match the charset introducer MySQL writes in front of each one (`_utf8mb4'x'`).
        // Both shapes have to parse, because a migration that only understands one of them refuses itself on the other.
        $readable = str_replace(["\\'", '\\\\'], ["'", '\\'], $clause);
        // Every quoted literal, whatever it contains: a hyphenated or dotted type would not match the narrower pattern
        // below, and a value that quietly fails to parse is a value the rewrite deletes from the CHECK.
        $quoted = preg_match_all("/'([^']*)'/", $readable);
        preg_match_all("/'([^']+)'/", $readable, $matches);
        if (count($matches[1]) !== $quoted) {
            throw new LogicException('The '.$constraint.' clause has '.$quoted.' quoted values but '
                .count($matches[1]).' parsed as types: '.$clause);
        }
        $types = array_values(array_unique($matches[1]));
        // The clause has to be the document-type list this migration expects, or the rewrite would replace something
        // else. The probe is a type that has been in the list since it was created, not one a later feature added:
        // asserting on a newer type would make this migration fail whenever an earlier one changed the list.
        if ($clause === '' || ! in_array($probe, $types, true)) {
            throw new LogicException('The '.$constraint.' clause is not the document-type list this migration expects. Found ['
                .implode(',', $types).'] in: '.$clause);
        }
        if (in_array(self::TYPE, $types, true) === $add) {
            throw new LogicException('The '.$constraint.' clause already has the state this migration is trying to reach for '
                .self::TYPE.'.');
        }
        $types = $add ? [...$types, self::TYPE] : array_values(array_diff($types, [self::TYPE]));
        sort($types);
        DB::statement('ALTER TABLE `'.$table.'` DROP CHECK `'.$constraint.'`');
        DB::statement('ALTER TABLE `'.$table.'` ADD CONSTRAINT `'.$constraint.'` CHECK (document_type IN ('
            .implode(',', array_map(static fn (string $type): string => "'".$type."'", $types)).'))');
    }
};
