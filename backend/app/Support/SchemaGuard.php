<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The refusal a migration raises when the tables it is about to create already
 * exist.
 *
 * The condition is real: creating them again would fail halfway through, and
 * MySQL does not roll DDL back, so a half-applied schema is what you get. What
 * was wrong was the message. "Schema fingerprint mismatch" sent the reader
 * looking for a type or collation difference that was never checked, when the
 * answer is simply that a table is already there, usually from an attempt that
 * died before its migration row was written.
 *
 * So the refusal names the tables it found and the two honest ways out: reset a
 * database whose contents are disposable, or inspect the difference on one that
 * is not.
 */
final class SchemaGuard
{
    /**
     * @param  list<string>  $tables
     * @param  string  $migration  the caller's own file name, so the count is exact
     */
    public static function assertAbsent(array $tables, string $feature, string $migration): void
    {
        $present = array_values(array_filter($tables, static fn (string $table): bool => Schema::hasTable($table)));
        if ($present === []) {
            return;
        }
        $database = (string) DB::getDatabaseName();
        $rows = (string) DB::table('migrations')->where('migration', $migration)->count();

        abort(409, sprintf(
            '%s cannot run: %s already exists in %s. Nothing was changed. This is usually a previous '
            .'attempt that created some tables and stopped before its migration row was written '
            .'(the `migrations` row for %s is %s). If the database holds only disposable data, recreate it '
            .'and migrate again; if it holds anything you want to keep, compare the existing tables with '
            .'the migration before touching them.',
            $feature, implode(', ', $present), $database, $migration, $rows === '0' ? 'absent' : 'present',
        ));
    }
}
