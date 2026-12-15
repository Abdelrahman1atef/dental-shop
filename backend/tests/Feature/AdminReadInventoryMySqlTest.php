<?php

namespace Tests\Feature;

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

            // The shipped seed has no payment option and no storefront content at all, so these rows are seeded here:
            // a default payment option is a product decision and not something a test should ship. What comes out is
            // therefore the projection over representative rows rather than over shipped defaults, and it is worth
            // its cost because it exercises the query and the join the panel depends on, which the pure-projection
            // inventory cannot reach.
            $now = now();
            DB::table('payment_options')->insert([
                // No link: the state that made every admin read fail its own contract, because the key was omitted
                // rather than sent as null.
                ['code' => 'instapay', 'settlement_class' => 'online', 'name_ar' => 'انستاباي', 'name_en' => 'InstaPay', 'destination' => null,
                    'instructions' => null, 'link' => null, 'requires_destination' => false, 'is_enabled' => true,
                    'sort_order' => 1, 'version' => 1, 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now],
                // Disabled, and one that requires a destination with one filled: the admin document carries both, and
                // a screen that hid them would be editing a row it could not see.
                ['code' => 'wallet', 'settlement_class' => 'online', 'name_ar' => 'محفظة', 'name_en' => 'Wallet', 'destination' => '01022322742',
                    'instructions' => 'Send the receipt', 'link' => 'https://example.test/pay',
                    'requires_destination' => true, 'is_enabled' => false, 'sort_order' => 2, 'version' => 1,
                    'updated_by' => null, 'created_at' => $now, 'updated_at' => $now],
            ]);
            DB::table('storefront_texts')->insert(['key' => 'refund_policy', 'body' => 'Seven days, unopened.',
                'version' => 1, 'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('storefront_content')->insert(['locale' => 'ar', 'hero_title' => 'KelanCare',
                'hero_subtitle' => '', 'hero_cta_label' => 'Shop', 'topbar_phone' => '', 'topbar_hours' => '',
                'topbar_notice' => '', 'footer_note' => '', 'footer_address' => '', 'version' => 1,
                'updated_by' => null, 'created_at' => $now, 'updated_at' => $now]);

            $withOptions = StorefrontTextProjection::admin('ar');

            // The empty list is a legal state the public branch already handles and the admin branch has never been
            // tested with: "no payment option yet" is the shape most easily confused with "the read returned nothing",
            // and the stored content goes with it, so the second body carries the nulls as well as the empty list.
            DB::table('payment_options')->delete();
            DB::table('storefront_content')->where('locale', 'ar')->delete();
            $withoutOptions = StorefrontTextProjection::admin('ar');

            $inventory = [
                'tax_setting' => [TaxSettingProjection::row($tax)],
                'storefront_text' => [$withOptions, $withoutOptions],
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
            DB::rollBack();
        }
    }
}
