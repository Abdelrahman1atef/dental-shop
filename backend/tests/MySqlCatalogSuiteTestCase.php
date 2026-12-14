<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

/**
 * Base case for the MySqlCatalog suite.
 *
 * That suite runs sequentially in one process against one MySQL database, and many of its
 * assertions count a whole table - ProcurementQuotesMySqlTest:1881 asserts that `skus` holds
 * exactly one row. Nothing isolates one file's rows from the next file's count, so a row one
 * test leaves behind fails a later file's assertion and reads like a product failure in a test
 * that did nothing wrong. It also passes on a rerun whenever the offending row happens not to be
 * written that time, which is how a real regression could hide behind "probably a flake".
 *
 * This case makes a leak fail where it happens instead: the tables those counts read are
 * snapshotted before the test runs and compared after it, so the failure names the test that
 * left the row rather than the test that noticed it. Test hygiene only; no product rule lives
 * here.
 */
abstract class MySqlCatalogSuiteTestCase extends TestCase
{
    /**
     * The tables the suite's whole-table counts read. A row left in any of them can flip another
     * file's assertion, so each one is watched.
     *
     * @var list<string>
     */
    private const COUNTED_TABLES = [
        'categories',
        'skus',
        'lots',
        'stock_balances',
        'document_evidence',
        'product_documents',
    ];

    /** @var array<string, int>|null */
    private ?array $countedRowsBefore = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->countedRowsBefore = $this->countedRows();
    }

    protected function tearDown(): void
    {
        $before = $this->countedRowsBefore;
        $this->countedRowsBefore = null;
        $after = $this->countedRows();

        try {
            if ($before !== null && $after !== null && $before !== $after) {
                $this->fail($this->leakMessage($before, $after));
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * The counts, or null on any profile where this suite's schema is not the one under test.
     *
     * The suite's own files skip themselves outside the isolated MySQL profile, and a skipped
     * test still reaches tearDown, so a null here is what keeps this check out of the SQLite run
     * and out of any database that is not the suite's own.
     *
     * @return array<string, int>|null
     */
    private function countedRows(): ?array
    {
        if (! isset($this->app)
            || DB::getDriverName() !== 'mysql'
            || DB::getDatabaseName() !== 'dental_shop_test') {
            return null;
        }

        $counts = [];
        foreach (self::COUNTED_TABLES as $table) {
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function leakMessage(array $before, array $after): string
    {
        $lines = [];
        foreach ($before as $table => $count) {
            if ($after[$table] !== $count) {
                $lines[] = sprintf('%s: %d before, %d after', $table, $count, $after[$table]);
            }
        }

        return "This test changed the row count of a table the rest of the suite counts whole:\n  "
            .implode("\n  ", $lines)
            ."\nEvery test in this suite must leave the database as it found it, because the next "
            ."file's assertions count these tables. Delete the rows this test wrote - keyed on the "
            ."ids, prefixes or owner it created - rather than loosening another test's count.";
    }
}
