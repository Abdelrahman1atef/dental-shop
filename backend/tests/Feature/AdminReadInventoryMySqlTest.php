<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Settings\DeliveryCoverageProjection;
use App\Settings\StorefrontTextProjection;
use App\Settings\TaxSettingProjection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
 *
 * The stock read is the exception, and it is here for the reason the settings shapes are not enough: its body comes
 * from a query rather than from one row, so it is the shape that covers the page that feeds the projection. The seed
 * ships no stock, so its rows are built here, and the read is pinned through the endpoint rather than through the
 * projection because the page query lives in the controller.
 */
final class AdminReadInventoryMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic read inventory phrase 2026';

    /** @var array<string, string> */
    private array $cookies = [];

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

            // The stock read is the one shape here whose body comes from the query rather than from a single row: the
            // page is the distinct SKUs that have a lot, and the projection sums each SKU's lots. The two rows below
            // are legal but unusual shapes a fixture of one happy SKU would miss: a SKU whose second lot is blocked,
            // so its quantities are still summed and its available is zero while its physical is not, and a SKU whose
            // whole receipt is still quarantined, so its available is zero while its physical is seven.
            // Every id below is read back from the row rather than taken from `insertGetId`. Another suite inserts a
            // category at an explicit id above the signed range and AUTO_INCREMENT is not rolled back with its
            // transaction, so the next generated category id saturates in `insertGetId`'s cast and every SKU insert
            // then fails the foreign key. `F14OwnerSettingsGrantMySqlTest::category()` carries the same note; the
            // first run of this test walked into it anyway.
            $categoryName = 'Read inventory '.strtoupper(bin2hex(random_bytes(4)));
            DB::table('categories')->insert(['name_ar' => 'فئة', 'name_en' => $categoryName, 'parent_id' => null,
                'active' => 1, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $categoryId = (string) DB::table('categories')->where('name_en', $categoryName)->value('id');
            // The public id is fixed rather than generated, because it is the row's `sku_id` in the fixture: a random
            // one would make the committed file match itself exactly once. The values are 26 characters of the
            // alphabet the panel's schema accepts, and the transaction rolls the rows back after each run.
            $sku = static function (string $code, string $publicId) use ($categoryId): string {
                DB::table('skus')->insert(['sku_code' => $code, 'public_id' => $publicId,
                    'category_id' => $categoryId, 'name_ar' => 'منتج', 'name_en' => 'Product',
                    'pack_variant' => 'box', 'tracking_mode' => 'batch', 'expiry_required' => 1,
                    'created_at' => now(), 'updated_at' => now()]);

                return (string) DB::table('skus')->where('public_id', $publicId)->value('id');
            };
            $lot = static function (string $skuId, string $code, bool $blocked, array $quantities): void {
                DB::table('lots')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => $skuId,
                    'internal_code' => $code, 'blocked' => $blocked ? 1 : 0, 'version' => 1]);
                $lotId = (string) DB::table('lots')->where('internal_code', $code)->value('id');
                DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(),
                    'lot_id' => $lotId, 'sku_id' => $skuId, 'version' => 1] + $quantities);
            };
            // BETA is inserted first, so the page's order by `sku_code` rather than by id is what the fixture pins.
            $lot($sku('READINV-BETA', '01JQZ8N4R2BBBB0000000000BB'), 'READINV-BETA-L1', false,
                ['released_qty' => 0, 'quarantine_qty' => 7, 'blocked_qty' => 0, 'reserved_qty' => 0]);
            $alpha = $sku('READINV-ALPHA', '01JQZ8N4R2AAAA0000000000AA');
            $lot($alpha, 'READINV-ALPHA-L1', false,
                ['released_qty' => 10, 'quarantine_qty' => 2, 'blocked_qty' => 0, 'reserved_qty' => 4]);
            $lot($alpha, 'READINV-ALPHA-L2', true,
                ['released_qty' => 5, 'quarantine_qty' => 0, 'blocked_qty' => 3, 'reserved_qty' => 0]);

            // `search` narrows the page to these two SKUs, so the fixture does not depend on what else the database
            // holds, and `per_page` keeps the page from changing shape if the default ever moves.
            $this->owner();
            $stock = $this->exchange('GET', self::BASE.'/inventory/stock?search=READINV&per_page=10')
                ->assertOk()->json('data');
            self::assertIsArray($stock, 'The stock read did not answer the data array this shape is.');

            $inventory = [
                'tax_setting' => [TaxSettingProjection::row($tax)],
                'storefront_text' => [$withOptions, $withoutOptions],
                'delivery_coverage' => [$shippedCoverage, $closedCoverage, $emptyCoverage],
                'stock' => $stock,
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

    /**
     * A freshly bootstrapped owner, signed in with MFA.
     *
     * F06-API-025 is owner-only: the authorization path narrows an owner to `OWNER_INVENTORY_READ`, so a staff account
     * with the same code is refused and only the owner's own session reaches the read.
     */
    private function owner(): void
    {
        $now = now();
        $username = 'read-inventory-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic Read Inventory Owner', self::PASSWORD);
        $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp',
            'enrollment_state' => 'active', 'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
