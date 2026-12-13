<?php

use App\Identity\AdminIdentity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * What dispatch needs in the schema: a handover document type, and the moment a hold was consumed.
 *
 * `F05-API-009` takes an `evidence_id`, and a document type is only accepted where a CHECK names it. Two CHECKs name
 * document types and both have to learn `dispatch_handover`: a value added only to staging stages fine and then fails
 * when the document row is written, which is the failure `2026_12_10_000001` exists to prevent.
 *
 * `reservations` carries `committed_at` and `released_at` but no `consumed_at`, so a consumed hold would record its
 * moment nowhere. The column is nullable and follows the two that are already there.
 */
return new class extends Migration
{
    private const TYPE = 'dispatch_handover';

    public function up(): void
    {
        // The same first step the picking migrations take: a rollback or a forward run on a database whose synthetic
        // admin identity is missing would otherwise fail in the middle, with the columns already added.
        app(AdminIdentity::class)->ensureSynthetic();
        DB::statement('ALTER TABLE payment_options ADD COLUMN link VARCHAR(500) NULL DEFAULT NULL AFTER instructions');
        DB::statement('ALTER TABLE payment_options ADD COLUMN qr_evidence_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER link');
        DB::statement('ALTER TABLE payment_options ADD CONSTRAINT payment_options_qr_foreign '
            .'FOREIGN KEY (qr_evidence_id) REFERENCES document_evidence(id) ON DELETE RESTRICT');

        DB::statement('ALTER TABLE reservations ADD COLUMN consumed_at DATETIME(6) NULL DEFAULT NULL AFTER released_at');

        $this->rewrite('procurement_evidence_staging', 'distributor_terms', true);
        $this->rewrite('document_evidence', 'catalog_product_evidence', true);
    }

    public function down(): void
    {
        app(AdminIdentity::class)->ensureSynthetic();
        // Both columns are guarded, not just the one with the foreign key. A link an owner typed is his own words, and
        // dropping the column would delete them with no record: the same refusal `2026_12_13_000007` makes for the
        // address column, for the same reason.
        if (DB::table('reservations')->whereNotNull('consumed_at')->exists()) {
            throw new LogicException('A hold has been consumed, and dropping the column would lose when.');
        }
        $this->rewrite('procurement_evidence_staging', 'distributor_terms', false);
        $this->rewrite('document_evidence', 'catalog_product_evidence', false);
        DB::statement('ALTER TABLE reservations DROP COLUMN consumed_at');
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
