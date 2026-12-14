<?php

namespace Tests;

use Illuminate\Support\Facades\DB;

/**
 * Base case for the MySQL suites (MySqlIdentity and MySqlCatalog).
 *
 * Both suites run sequentially in one process against one MySQL database, and many of their
 * assertions count a whole table - ProcurementQuotesMySqlTest:1881 asserts that `skus` holds
 * exactly one row. Nothing isolates one file's rows from the next file's count, so a row one
 * test leaves behind fails a later file's assertion and reads like a product failure in a test
 * that did nothing wrong. It also passes on a rerun whenever the offending row happens not to be
 * written that time, which is how a real regression could hide behind "probably a flake".
 *
 * This case makes a leak fail where it happens instead: the row count of every table in the
 * schema is taken before a test runs and compared after it, so the failure names the test that
 * left the row rather than the test that noticed it. The list of tables comes from the schema,
 * not from a hand-kept literal, so a table added by a later migration is watched without anyone
 * remembering to add it.
 *
 * Four tables are the exception, and it matters: `admin_sessions`, `audit_events`,
 * `idempotency_records` and `identity_audit_holds` are cleared before the after-count is taken,
 * so their delta is erased rather than reported. They are the tables that produced almost every
 * delta when this guard was first pointed at the whole schema, because the application appends to
 * them on any request at all - see the paragraph below for why they are handled here and not in
 * each file. A leak into one of those four is not caught by the count; what it would break in a
 * later file is a row whose subject or actor no longer exists, and that is not checked here.
 *
 * The comparison also runs at the start of the next test, against the counts the previous test
 * ended with. PHPUnit does not call tearDown() when setUp() throws, so a leak written by a setUp
 * that then failed would otherwise be invisible until it tripped somebody else's assertion.
 *
 * Those four are cleared centrally rather than left to each file because the application appends
 * to them on any request at all - a CSRF cookie mints a transport-stage session whose
 * admin_user_id is NULL, and every mutating call writes an audit row and an idempotency receipt -
 * so no cleanup keyed on the owner a test created can reach all of them, and thirty-odd files each
 * growing their own predicate is how a cleanup starts eating rows it did not write. They go by the
 * window the test occupied: the highest id at the start, and for `admin_sessions`, which has no
 * numeric id, the set of session handles that existed before the test ran. `identity_audit_holds`
 * goes first because it holds a foreign key into `audit_events`.
 *
 * What this cannot see: a swap. One row deleted and a different row inserted leaves every count
 * the same, and the guard says nothing. It proves nothing was added, not that nothing was taken -
 * which is the reason the cleanups in this suite are keyed on the ids, prefixes or owners a test
 * created rather than on a broad predicate that could take another test's rows with it.
 *
 * Test hygiene only; no product rule lives here.
 */
abstract class MySqlSuiteTestCase extends TestCase
{
    /**
     * Tables the application appends to as a side effect of any request, with the key the window
     * is taken on. Cleared in this order: the holds first, because they hold a foreign key into
     * `audit_events`.
     *
     * The window is only safe because this suite runs in one process, sequentially: phpunit.xml
     * fixes the file order and ci-backend.yml runs `php artisan test --testsuite=...` with no
     * `--parallel`. Under parallel workers the "rows past the high-water mark" rule becomes a
     * delete across workers, and this constant is the first thing to revisit if that ever changes.
     *
     * @var array<string, string>
     */
    private const WINDOWED_TABLES = [
        'identity_audit_holds' => 'id',
        'audit_events' => 'id',
        'idempotency_records' => 'id',
    ];

    /** @var array<string, int>|null */
    private ?array $countsBefore = null;

    /** @var array<string, int> highest key per windowed table, taken in setUp */
    private array $windowStart = [];

    /** @var list<string> the sessions that existed before this test, as hex, for the table with no numeric id */
    private array $sessionsBefore = [];

    /** @var array<string, int>|null the counts the last test ended with */
    private static ?array $countsAfterLastTest = null;

    /** @var array<string, int> the high-water marks the last test started from */
    private static array $windowStartOfLastTest = [];

    /** @var list<string> the session handles that existed before the last test */
    private static array $sessionsOfLastTest = [];

    /** The test that ended with those counts, for the message when the next one starts wrong. */
    private static ?string $lastTestName = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! $this->guardApplies()) {
            self::$countsAfterLastTest = null;
            self::$lastTestName = null;

            return;
        }

        $now = $this->rowCounts();
        $previous = self::$countsAfterLastTest;
        $previousName = self::$lastTestName;
        self::$countsAfterLastTest = null;
        self::$lastTestName = null;

        if ($previous !== null && $now !== $previous) {
            // The throw comes from setUp, so tearDown never runs for this test and the rows the
            // previous one left would otherwise poison every file after it. The run is red either
            // way; clearing them keeps the rest of it meaningful.
            $this->clearSideEffects(self::$windowStartOfLastTest, self::$sessionsOfLastTest);
            $this->fail($this->betweenTestsMessage((string) $previousName, $previous, $now));
        }

        $this->countsBefore = $now;
        $this->windowStart = $this->highestKeys();
        $this->sessionsBefore = DB::table('admin_sessions')->selectRaw('hex(handle_hash) as h')->pluck('h')->all();
    }

    protected function tearDown(): void
    {
        $before = $this->countsBefore;
        $this->countsBefore = null;

        try {
            if ($before !== null && $this->guardApplies()) {
                $this->clearSideEffects($this->windowStart, $this->sessionsBefore);

                $after = $this->rowCounts();
                self::$countsAfterLastTest = $after;
                self::$lastTestName = static::class.'::'.$this->name();
                self::$windowStartOfLastTest = $this->windowStart;
                self::$sessionsOfLastTest = $this->sessionsBefore;

                if ($after !== $before) {
                    $this->fail($this->leakMessage($before, $after));
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    /**
     * The same profile flag the suite files gate themselves on. Keyed on the flag rather than on a
     * database name so a rename in CI cannot quietly switch the guard off.
     */
    private function guardApplies(): bool
    {
        // The environment check is the belt that survives a database rename: no development or
        // production run carries APP_ENV=testing, and the rows cleared below are deleted, not
        // restored, so this must never be true anywhere but a test run.
        return isset($this->app)
            && getenv('DENTAL_MYSQL_TEST') === '1'
            && app()->environment('testing')
            && DB::getDriverName() === 'mysql';
    }

    /**
     * The row count of every base table in the schema under test.
     *
     * @return array<string, int>
     */
    private function rowCounts(): array
    {
        $tables = array_column(DB::select(
            'select table_name as name from information_schema.tables '
            .'where table_schema = database() and table_type = ? order by table_name',
            ['BASE TABLE']
        ), 'name');

        $counts = [];
        foreach ($tables as $table) {
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }

    /** @return array<string, int> */
    private function highestKeys(): array
    {
        $keys = [];
        foreach (self::WINDOWED_TABLES as $table => $column) {
            $keys[$table] = (int) (DB::table($table)->max($column) ?? 0);
        }

        return $keys;
    }

    /**
     * Remove the rows the application wrote on a test's behalf, by the window that test occupied.
     *
     * @param  array<string, int>  $windowStart  highest key per windowed table when the test began
     * @param  list<string>  $sessionsBefore  session handles that existed when the test began
     */
    private function clearSideEffects(array $windowStart, array $sessionsBefore): void
    {
        foreach (self::WINDOWED_TABLES as $table => $column) {
            DB::table($table)->where($column, '>', $windowStart[$table] ?? 0)->delete();
        }

        // admin_sessions is keyed by a binary handle hash rather than a numeric id, so its window is
        // the set of handles that existed before this test: anything else in the table was minted
        // while it ran. Compared as hex so the binary key never has to survive a binding.
        if ($sessionsBefore === []) {
            DB::table('admin_sessions')->delete();
        } else {
            DB::table('admin_sessions')->whereRaw(
                'hex(handle_hash) not in ('.implode(',', array_fill(0, count($sessionsBefore), '?')).')',
                $sessionsBefore
            )->delete();
        }
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function leakMessage(array $before, array $after): string
    {
        return 'This test changed the row count of the database it shares with the rest of the suite:'
            ."\n  ".implode("\n  ", $this->delta($before, $after))
            ."\nEvery test here must leave the database as it found it, because later files count "
            .'these tables whole. Delete the rows this test wrote - keyed on the ids, prefixes or '
            .'owner it created - rather than loosening the count another test relies on.';
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     */
    private function betweenTestsMessage(string $previousTest, array $before, array $after): string
    {
        return "The database changed between the end of {$previousTest} and the start of "
            .static::class.'::'.$this->name().':'
            ."\n  ".implode("\n  ", $this->delta($before, $after))
            ."\nThat is what a setUp() that throws leaves behind: PHPUnit does not call tearDown() "
            .'after it, so the rows it wrote are never cleaned. The message names the test before '
            .'this one; check that its setUp() and its cleanup agree.';
    }

    /**
     * @param  array<string, int>  $before
     * @param  array<string, int>  $after
     * @return list<string>
     */
    private function delta(array $before, array $after): array
    {
        $lines = [];
        foreach ($after as $table => $count) {
            $was = $before[$table] ?? null;
            if ($was !== $count) {
                $lines[] = $was === null
                    ? sprintf('%s: did not exist before, %d after', $table, $count)
                    : sprintf('%s: %d before, %d after', $table, $was, $count);
            }
        }
        foreach ($before as $table => $count) {
            if (! array_key_exists($table, $after)) {
                $lines[] = sprintf('%s: %d before, table gone after', $table, $count);
            }
        }

        return $lines === [] ? ['no table changed'] : $lines;
    }
}
