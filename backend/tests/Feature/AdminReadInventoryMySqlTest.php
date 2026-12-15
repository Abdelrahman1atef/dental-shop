<?php

namespace Tests\Feature;

use App\Settings\TaxSettingProjection;
use Illuminate\Support\Facades\DB;
use Tests\MySqlSuiteTestCase;

/**
 * The half of the admin read inventory that needs a seeded connection.
 *
 * `export_admin_read_inventory.php` covers the reads whose body is a pure function of a row, and it runs in the job
 * that has PHP and no MySQL. The reads below answer from rows the database holds, so their representative bodies can
 * only be produced here, against the seeded profile, and this case is where the committed file is checked: the
 * assertion compares the seeded server's own projection output to `admin-web/src/test/adminReadInventorySeeded.json`,
 * byte for byte, and the run happens in `Laravel (MySQL 8.4) - identity and money` because that is the job with a
 * seeded connection.
 *
 * The bodies are the seeded ones, not rows written for the test, because the defects this inventory exists to catch
 * came from a seed: the tax setting ships with an empty label on purpose, and a fixture built from a freshly written
 * row would have carried a filled one and passed.
 */
final class AdminReadInventoryMySqlTest extends MySqlSuiteTestCase
{
    public function test_the_seeded_read_shapes_are_the_committed_inventory(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        DB::beginTransaction();

        try {
            // The seed writes `updated_at` as the moment it ran, which is a different value on every run, so the
            // fixture would never match itself twice. The moment is pinned here and nothing else about the row is
            // touched: the empty label and the null rate and note are the seed's, and they are the reason this shape
            // is first.
            DB::table('admin_settings')->where('key', 'tax')->update(['updated_at' => '2026-12-15 09:00:00']);
            $tax = DB::table('admin_settings')->where('key', 'tax')->first();
            self::assertNotNull($tax, 'The seeded profile must carry the tax setting this inventory exports.');

            $inventory = [
                'tax_setting' => [TaxSettingProjection::row($tax)],
            ];
            $generated = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            $committed = @file_get_contents(base_path('../admin-web/src/test/adminReadInventorySeeded.json'));

            // The expected value in this message is the file to commit when the shape legitimately changes: the
            // assertion prints both, so regenerating is copying rather than hand-editing a fixture.
            self::assertSame($committed, $generated,
                'The committed seeded inventory is not what the seeded server answers.');
        } finally {
            DB::rollBack();
        }
    }
}
