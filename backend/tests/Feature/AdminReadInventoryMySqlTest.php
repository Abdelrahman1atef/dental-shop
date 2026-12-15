<?php

namespace Tests\Feature;

use App\Settings\DeliveryCoverageProjection;
use App\Settings\StorefrontTextProjection;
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

            // The seed already ships the storefront: three payment options (instapay and vodafone_cash disabled and
            // needing a destination, cash_on_delivery on and needing none, all with no link because the column came
            // later) and the refund row with an empty body. So this is the shipped storefront rather than a
            // hand-built one, with one row filled in so the body also carries the state where a destination is
            // required and present, which the seed alone cannot show.
            DB::table('payment_options')->where('code', 'instapay')->update([
                'destination' => '01022322742', 'instructions' => 'Send the receipt',
                'link' => 'https://example.test/pay', 'is_enabled' => true, 'version' => 2, 'updated_at' => now(),
            ]);

            $withOptions = StorefrontTextProjection::admin('ar');

            // The empty list is a legal state the public branch already handles and the admin branch has never been
            // tested with: "no payment option yet" is the shape most easily confused with "the read returned nothing",
            // and the stored content goes with it, so the second body carries the nulls as well as the empty list.
            DB::table('payment_options')->delete();
            DB::table('storefront_content')->where('locale', 'ar')->delete();
            $withoutOptions = StorefrontTextProjection::admin('ar');

            // Delivery coverage ships as one open country with two open regions. The admin read is the other side
            // of the customer's rule: a closed place is absent for the buyer and must still be visible to the person
            // who closed it, so the second body closes the country and one region and the third removes the tree.
            $shippedCoverage = ['countries' => DeliveryCoverageProjection::tree()];
            DB::table('delivery_countries')->where('code', 'EG')->update(['is_open' => false, 'version' => 2]);
            DB::table('delivery_regions')->where('code', 'C')->update(['is_open' => false, 'version' => 2]);
            $closedCoverage = ['countries' => DeliveryCoverageProjection::tree()];
            DB::table('delivery_regions')->delete();
            DB::table('delivery_countries')->delete();
            $emptyCoverage = ['countries' => DeliveryCoverageProjection::tree()];

            $inventory = [
                'tax_setting' => [TaxSettingProjection::row($tax)],
                'storefront_text' => [$withOptions, $withoutOptions],
                'delivery_coverage' => [$shippedCoverage, $closedCoverage, $emptyCoverage],
            ];
            $generated = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            $path = base_path('../admin-web/src/test/adminReadInventorySeeded.json');
            $committed = @file_get_contents($path);
            // A deleted fixture would otherwise fail as "not what the seeded server answers" with `false` on the left,
            // which reads as a server mismatch rather than as a missing file.
            self::assertNotFalse($committed, 'The committed seeded inventory is missing at '.$path.'.');

            // The expected value in this message is the file to commit when the shape legitimately changes: the
            // assertion prints both, so regenerating is copying rather than hand-editing a fixture.
            self::assertSame($committed, $generated,
                'The committed seeded inventory is not what the seeded server answers.');
        } finally {
            // The pin above is an UPDATE and the leak guard compares row counts, which an UPDATE leaves identical, so
            // this rollback is the only thing keeping the pinned moment from reaching the next test in the suite.
            DB::rollBack();
        }
    }
}
