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
            // The id is explicit because the orders below name it: `items[].sku_id` is the SKU's generated key, so a
            // row inserted at a generated id would put a run-time value in the committed file.
            $sku = static function (int $id, string $code, string $publicId) use ($categoryId): string {
                DB::table('skus')->insert(['id' => $id, 'sku_code' => $code, 'public_id' => $publicId,
                    'category_id' => $categoryId, 'name_ar' => 'منتج', 'name_en' => 'Product',
                    'pack_variant' => 'box', 'tracking_mode' => 'batch', 'expiry_required' => 1,
                    'created_at' => now(), 'updated_at' => now()]);

                return (string) $id;
            };
            // The lot id is explicit for the same reason the SKU id is: a stock count line names it, and the count's
            // body carries `lot_id`, so a generated one would put a run-time value in the committed file.
            $lot = static function (int $id, string $skuId, string $code, bool $blocked, array $quantities): void {
                DB::table('lots')->insert(['id' => $id, 'created_at' => now(), 'updated_at' => now(),
                    'sku_id' => $skuId, 'internal_code' => $code, 'blocked' => $blocked ? 1 : 0, 'version' => 1]);
                DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(),
                    'lot_id' => $id, 'sku_id' => $skuId, 'version' => 1] + $quantities);
            };
            // BETA is inserted first, so the page's order by `sku_code` rather than by id is what the fixture pins.
            $lot(1, $sku(1, 'READINV-BETA', '01JQZ8N4R2BBBB0000000000BB'), 'READINV-BETA-L1', false,
                ['released_qty' => 0, 'quarantine_qty' => 7, 'blocked_qty' => 0, 'reserved_qty' => 0]);
            $alpha = $sku(2, 'READINV-ALPHA', '01JQZ8N4R2AAAA0000000000AA');
            $lot(2, $alpha, 'READINV-ALPHA-L1', false,
                ['released_qty' => 10, 'quarantine_qty' => 2, 'blocked_qty' => 0, 'reserved_qty' => 4]);
            // Lot 2 is the lot the posted adjustment below corrected, so its balance is seeded in the state that
            // posting left it in - released 7, version 2 - rather than being moved later. The stock read at :146 runs
            // before the adjustment block, so a balance moved after it would make the aggregate read disagree with
            // the lot read in the same fixture: 15 released in one shape and 12 in the other (#331).
            DB::table('stock_balances')->where('lot_id', 2)->update(['released_qty' => 7, 'version' => 2]);
            $lot(3, $alpha, 'READINV-ALPHA-L2', true,
                ['released_qty' => 5, 'quarantine_qty' => 0, 'blocked_qty' => 3, 'reserved_qty' => 0]);

            // `search` narrows the page to these two SKUs, so the fixture does not depend on what else the database
            // holds, and `per_page` keeps the page from changing shape if the default ever moves.
            $this->owner();
            // Both pages, whole bodies rather than the `data` array, because the envelope is what a consumer branches
            // on: `availableBySku()` pages this endpoint and stops on `has_more`, so a fixture that only ever recorded
            // `has_more: false` would stay green under a read that answered `false` while a second page existed - a
            // wrong number on the catalogue, not a decode failure (#287). `per_page=1` over the two rows above gives a
            // first page that must say `has_more: true` with `total: 2`, and a second that must say `false`.
            $stock = [];
            foreach ([1, 2] as $page) {
                $stock[] = $this->exchange(
                    'GET',
                    self::BASE.'/inventory/stock?search=READINV&per_page=1&page='.$page,
                )->assertOk()->json();
            }

            // The orders read is the only shape whose body carries database ids: `id`, `items[].sku_id`,
            // `reservations[].id`, `reservations[].order_line_id` and `pick.id` are all generated keys. So every row
            // below is inserted at an explicit id, which makes the committed file deterministic without pinning
            // anything after the fact. None of them is above the signed range, so no counter is moved (#281).
            //
            // Three orders, one legal state each: a fresh `created` order that offers the cancel and carries no tax,
            // no delivery fee and no payment rail; a `cancelled` order that was paid first, so it owes a refund and
            // offers no action; and a `packed` order standing on a hold with a pick behind it, which is the detail
            // shape with both of its optional parts present.
            $at = '2026-12-10 09:00:00.000000';
            // The storefront bodies above emptied `payment_options`, and an order's rail is a foreign key into it,
            // so the one rail these rows name is written back with the settlement class the migration gives it.
            DB::table('payment_options')->insert(['code' => 'instapay', 'settlement_class' => 'online',
                'name_ar' => 'إنستاباي', 'name_en' => 'InstaPay', 'destination' => '01022322742',
                'instructions' => 'Send the receipt', 'requires_destination' => 1, 'is_enabled' => 1,
                'sort_order' => 1, 'version' => 1, 'created_at' => $at, 'updated_at' => $at]);
            DB::table('customers')->insert(['id' => 1, 'public_id' => '01JQZ8N4R2CST000000000000T',
                'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'uid-read-inventory',
                'email' => 'read-inventory@example.test', 'mobile' => '201022322742', 'status' => 'active',
                'version' => 1, 'auth_version' => 1, 'created_at' => $at, 'updated_at' => $at]);
            foreach ([1, 2, 3] as $cartId) {
                DB::table('carts')->insert(['id' => $cartId, 'customer_id' => 1, 'state' => 'ordered',
                    'version' => 2, 'created_at' => $at, 'updated_at' => $at]);
            }
            $order = static function (array $row) use ($at): void {
                DB::table('orders')->insert($row + ['created_at' => $at, 'updated_at' => $at, 'customer_id' => 1,
                    'currency' => 'EGP', 'price_assent_hash' => str_repeat('a', 64), 'price_assented_at' => $at,
                    'current_revision' => 1]);
            };
            $order(['id' => 1, 'order_number' => 'READORD-A', 'public_id' => '01JQZ8N4R2RDA000000000000A', 'cart_id' => 1,
                'payment_method' => 'cod', 'payment_option_code' => null, 'order_state' => 'created',
                'payment_state' => 'unpaid', 'delivery_state' => 'not_dispatched', 'confirmed_at' => null,
                'self_cancel_until' => null, 'subtotal' => '200.00', 'discount_total' => '0.00',
                'tax_total' => null, 'delivery_fee' => null, 'grand_total' => '200.00', 'version' => 1,
                'refund_state' => 'none']);
            $order(['id' => 2, 'order_number' => 'READORD-B', 'public_id' => '01JQZ8N4R2RDB000000000000B', 'cart_id' => 2,
                'payment_method' => 'online', 'payment_option_code' => 'instapay', 'order_state' => 'cancelled',
                'payment_state' => 'paid', 'delivery_state' => 'not_dispatched',
                'confirmed_at' => '2026-12-11 10:00:00.000000', 'self_cancel_until' => '2026-12-11 10:30:00.000000',
                'subtotal' => '300.00', 'discount_total' => '10.00', 'tax_total' => '18.00',
                'delivery_fee' => '25.00', 'grand_total' => '333.00', 'version' => 2, 'refund_state' => 'owed']);
            $order(['id' => 3, 'order_number' => 'READORD-C', 'public_id' => '01JQZ8N4R2RDC000000000000C', 'cart_id' => 3,
                'payment_method' => 'cod', 'payment_option_code' => null, 'order_state' => 'packed',
                'payment_state' => 'paid', 'delivery_state' => 'not_dispatched',
                'confirmed_at' => '2026-12-12 10:00:00.000000', 'self_cancel_until' => '2026-12-12 10:30:00.000000',
                'subtotal' => '150.00', 'discount_total' => '0.00', 'tax_total' => '9.00',
                'delivery_fee' => '25.00', 'grand_total' => '184.00', 'version' => 3, 'refund_state' => 'none']);
            $line = static function (int $id, int $orderId, string $key, ?string $tax, string $total,
                int $quantity, string $at): void {
                DB::table('order_lines')->insert(['id' => $id, 'created_at' => $at, 'order_id' => $orderId,
                    'sku_id' => 1, 'line_key' => $key, 'revision' => 1, 'sku_code_snapshot' => 'READINV-SNAPSHOT',
                    'name_ar_snapshot' => 'منتج', 'name_en_snapshot' => 'Product', 'pack_snapshot' => 'box',
                    'quantity' => $quantity, 'unit_price' => '100.00', 'discount_amount' => '0.00',
                    'tax_amount' => $tax, 'line_total' => $total]);
            };
            $line(1, 1, 'READORD-A-1', null, '200.00', 2, $at);
            $line(2, 2, 'READORD-B-1', '9.00', '300.00', 3, $at);
            $line(3, 3, 'READORD-C-1', '9.00', '100.00', 1, $at);
            $line(4, 3, 'READORD-C-2', null, '50.00', 1, $at);
            $address = static function (int $id, int $orderId, ?string $label, ?string $notes): void {
                DB::table('order_addresses')->insert(['id' => $id, 'created_at' => '2026-12-10 09:00:00.000000',
                    'order_id' => $orderId, 'revision' => 1, 'recipient_name' => 'من عاطف',
                    'mobile' => '201022322742', 'street_details' => 'شارع الجمهورية 12', 'region_code' => 'DK',
                    'region_label' => $label, 'delivery_notes' => $notes]);
            };
            $address(1, 1, null, null);
            $address(2, 2, 'Dakahlia', 'اتصل قبل التوصيل');
            $address(3, 3, 'Dakahlia', null);
            DB::table('reservations')->insert(['id' => 1, 'created_at' => $at, 'updated_at' => $at,
                'order_id' => 3, 'order_line_id' => 3, 'sku_id' => 1, 'lot_id' => null, 'quantity' => 1,
                'status' => 'held', 'expires_at' => '2026-12-12 11:00:00.000000', 'operation_key' => 'read-inventory-hold']);
            DB::table('picks')->insert(['id' => 1, 'created_at' => $at, 'updated_at' => $at, 'order_id' => 3,
                'status' => 'packed', 'revision' => 1, 'version' => 1]);

            $orders = $this->exchange('GET', self::BASE.'/orders?search=READORD&per_page=10')
                ->assertOk()->json('data');
            self::assertIsArray($orders, 'The orders list did not answer the data array this shape is.');
            $orderDetail = [];
            foreach ([1, 3] as $orderId) {
                $orderDetail[] = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertOk()->json('data');
            }

            // The stock counts read, and the key comparison done by hand before pinning it: `CountProjection::summary()`
            // sends id, reference, counted_by, started_at, completed_at, status, version and items, which is exactly the
            // eight keys the panel's `count` schema declares, and `detail()` adds the seven `countLine` declares. No
            // undeclared field, unlike the orders shape (#293).
            //
            // `counted_by` is a foreign key into `admin_users`, and it appears in the body, so the user it names is
            // inserted at an explicit id rather than being the owner the reads sign in as: the owner's id is generated
            // and would put a run-time value in the committed file.
            DB::table('admin_users')->insert(['id' => 424242, 'username' => 'read-inventory-counter',
                'display_name' => 'Synthetic Count Counter', 'password_hash' => password_hash('synthetic', PASSWORD_ARGON2ID),
                'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => null,
                'created_at' => $at, 'updated_at' => $at]);
            // Two counts, one legal state each: an `open` one that has not been completed, whose single line has no
            // recount; and a `closed` one, whose completion moment is set because the table's own CHECK requires it,
            // with two lines, one of which carries a recount and one on a blocked bucket.
            DB::table('stock_counts')->insert(['id' => 1, 'created_at' => $at, 'updated_at' => $at,
                'reference' => 'READCNT-A', 'counted_by' => 424242, 'started_at' => '2026-12-13 08:00:00.000000',
                'completed_at' => null, 'status' => 'open', 'version' => 1]);
            DB::table('stock_counts')->insert(['id' => 2, 'created_at' => $at, 'updated_at' => $at,
                'reference' => 'READCNT-B', 'counted_by' => 424242, 'started_at' => '2026-12-13 09:00:00.000000',
                'completed_at' => '2026-12-13 10:00:00.000000', 'status' => 'closed', 'version' => 3]);
            DB::table('stock_count_lines')->insert(['id' => 1, 'created_at' => $at, 'stock_count_id' => 1,
                'lot_id' => 1, 'bucket' => 'released', 'system_qty' => 7, 'counted_qty' => 6,
                'recount_qty' => null, 'balance_version' => 1]);
            DB::table('stock_count_lines')->insert(['id' => 2, 'created_at' => $at, 'stock_count_id' => 2,
                'lot_id' => 2, 'bucket' => 'released', 'system_qty' => 10, 'counted_qty' => 8,
                'recount_qty' => 8, 'balance_version' => 1]);
            DB::table('stock_count_lines')->insert(['id' => 3, 'created_at' => $at, 'stock_count_id' => 2,
                'lot_id' => 3, 'bucket' => 'blocked', 'system_qty' => 3, 'counted_qty' => 3,
                'recount_qty' => null, 'balance_version' => 1]);

            // `stock_counts` is narrowed to the day the two rows below were started on. The earlier version of this
            // block listed the table unfiltered and leaned on an assumption that it held nothing else: no migration
            // seeds a count and every other test rolls back, so the assumption was true when it was written, and a
            // fixture produced from it cannot tell a filtered read from an unfiltered one. The filter states the
            // intent, so the assumption is gone rather than documented. Its `orderBy` is the read's own, and the
            // fixture carries whatever order it answers.
            // The count reads are not owner-only: `authorize()` narrows an owner to `OWNER_INVENTORY_READ`, which
            // names F06-API-001, 002, 003 and 025 and not the count operations, so an owner is refused here. A staff
            // account holding the count read code and the two operation codes is who the endpoint is for.
            $this->staff(['PERM-10', 'PERM-F06-COUNT-READ', 'F06-API-010', 'F06-API-011']);
            $counts = $this->exchange('GET', self::BASE.'/stock-counts?from=2026-12-13&to=2026-12-13&per_page=10')
                ->assertOk()->json('data');
            self::assertIsArray($counts, 'The stock counts list did not answer the data array this shape is.');
            $countDetail = [];
            foreach ([1, 2] as $countId) {
                $countDetail[] = $this->exchange('GET', self::BASE.'/stock-counts/'.$countId)->assertOk()->json('data');
            }

            // The landed cost read is a list with no detail endpoint beside it, so these two shapes are the whole
            // read: one page the panel's own request would ask for (`per_page=30`), and one narrowed by the only
            // filter the panel sends. The projection has two fields a happy row leaves empty, and both are where a
            // fixture of one row goes quiet. `original_allocation_id` is null on a first capture and set on a
            // correction. `amount` leaves a DECIMAL(18,6) column through a formatter that pads the fraction to two
            // digits and strips the zeros past them, so an integer, one fraction digit, six, the smallest non-zero
            // the schema allows and a negative correction all answer differently from the text the column stores.
            // All five cost types appear because the migration's CHECK is the enum's authority and the panel's
            // `costType` has to accept every value in it.
            //
            // The chain below is the cheapest receipt line this schema allows: a draft purchase order needs no
            // approval and no commitment evidence, and the landed cost read never looks at the order or the receipt,
            // only at the line. Every id is explicit because the body carries the line and the evidence, and a
            // generated one would put a run-time value in the committed file.
            DB::table('distributors')->insert(['id' => 730001, 'created_at' => $at, 'updated_at' => $at,
                'legal_name' => 'Read Inventory Distributor', 'status' => 'approved', 'version' => 1]);
            DB::table('purchase_orders')->insert(['id' => 730002, 'created_at' => $at, 'updated_at' => $at,
                'po_number' => 'READINV-PO', 'distributor_id' => 730001, 'status' => 'draft', 'created_by' => 424242,
                'currency' => 'EGP', 'version' => 1]);
            DB::table('purchase_order_lines')->insert(['id' => 730003, 'created_at' => $at, 'updated_at' => $at,
                'purchase_order_id' => 730002, 'sku_id' => 1, 'ordered_qty' => 15, 'unit_cost' => '100.000000']);
            // Two evidences: a cost names the document it came from, and two costs that came from different
            // documents are the ordinary case rather than a state to invent.
            foreach ([730010 => 'a', 730011 => 'b'] as $evidenceId => $salt) {
                DB::table('document_evidence')->insert(['id' => $evidenceId, 'created_at' => $at,
                    'storage_key' => 'evidence/read-inventory-'.$salt.'.pdf', 'sha256' => str_repeat($salt, 64),
                    'mime_type' => 'application/pdf', 'byte_size' => 2048, 'document_type' => 'receipt_source_document',
                    'provided_by_admin_id' => 424242]);
            }
            DB::table('goods_receipts')->insert(['id' => 730020, 'created_at' => $at, 'updated_at' => $at,
                'receipt_number' => 'READINV-GRN', 'purchase_order_id' => 730002, 'source_document_id' => 730010,
                'received_by' => 424242, 'received_at' => '2026-12-13 08:30:00.000000', 'status' => 'completed',
                'version' => 1]);
            DB::table('lots')->insert(['id' => 730030, 'created_at' => $at, 'updated_at' => $at, 'sku_id' => 1,
                'internal_code' => 'READINV-COST-L1', 'blocked' => 0, 'version' => 1]);
            DB::table('lots')->insert(['id' => 730031, 'created_at' => $at, 'updated_at' => $at, 'sku_id' => 1,
                'internal_code' => 'READINV-COST-L2', 'blocked' => 0, 'version' => 1]);
            DB::table('receipt_lines')->insert(['id' => 730040, 'created_at' => $at, 'updated_at' => $at,
                'goods_receipt_id' => 730020, 'po_line_id' => 730003, 'lot_id' => 730030, 'received_qty' => 10,
                'unit_cost' => '100.000000', 'accepted_qty' => 10, 'rejected_qty' => 0]);
            DB::table('receipt_lines')->insert(['id' => 730041, 'created_at' => $at, 'updated_at' => $at,
                'goods_receipt_id' => 730020, 'po_line_id' => 730003, 'lot_id' => 730031, 'received_qty' => 5,
                'unit_cost' => '100.000000', 'accepted_qty' => 5, 'rejected_qty' => 0]);
            $cost = static function (int $id, int $lineId, string $type, string $amount, string $basis, int $evidenceId,
                ?int $originalId) use ($at): void {
                DB::table('landed_cost_allocations')->insert(['id' => $id, 'created_at' => $at,
                    'receipt_line_id' => $lineId, 'original_allocation_id' => $originalId, 'cost_type' => $type,
                    'amount' => $amount, 'currency' => 'EGP', 'allocation_basis' => $basis, 'evidence_id' => $evidenceId,
                    'created_by' => 424242, 'operation_key' => 'F07-API-019:read-inventory-'.$id]);
            };
            $cost(730050, 730040, 'freight', '1250', 'per shipment', 730010, null);
            $cost(730051, 730040, 'customs', '1234.567890', 'per customs declaration', 730011, null);
            $cost(730052, 730041, 'handling', '12.5', 'per carton', 730010, null);
            $cost(730053, 730040, 'freight', '-1250', 'reversal of the freight invoice', 730011, 730050);
            $cost(730054, 730041, 'other', '0.01', 'bank charge', 730010, null);
            $cost(730055, 730041, 'insurance', '99.999999', 'annual policy premium', 730011, null);

            // The landed cost read is not owner-only either: `OWNER_INVENTORY_READ` names the F06 codes and not
            // F07-API-018, so an owner is refused and a staff account is who it is for. The role needs the operation
            // code as well as the permission code: `AdminIdentity` maps F07-API-018 to PERM-F07-LANDED-COST-READ and
            // the authorization reads the operation, so the permission alone is a 403 rather than a narrow answer.
            $this->staff(['PERM-10', 'PERM-F07-LANDED-COST-READ', 'F07-API-018']);
            $costs = $this->exchange('GET', self::BASE.'/landed-costs?per_page=30')->assertOk()->json('data');
            self::assertIsArray($costs, 'The landed cost list did not answer the data array this shape is.');
            $costsByLine = $this->exchange('GET', self::BASE.'/landed-costs?receipt_line_id=730040&per_page=30')
                ->assertOk()->json('data');
            self::assertIsArray($costsByLine, 'The filtered landed cost list did not answer the data array this shape is.');

            // The pick read: the list is the page a picker chooses from, and the detail carries the lines and the
            // exceptions, so both are pinned. Pick 1 already exists for order 3 and is `packed`; the second pick goes on
            // order 2 rather than order 1 because the order detail carries `pick` (AdminOrderProjection:98-109), so a
            // new pick on order 1 would move the committed `admin_orders_detail` body as a side effect of a picks
            // slice, and order 1 is the row that pins the null `pick`.
            //
            // What the two picks actually reach, rather than "every nullable": `packed_at` at both ends, `validated_at`
            // only null, `lot_id` null on two lines and set on one, `reversed_at` and `reversal_reason` both (null on
            // the allocated lines, set on the reversed one, and the table's CHECK ties `reversed_at` to the reversed
            // status so neither line is a state the schema could reach the other way), one pick with no exception and
            // one with an exception naming its line, and that exception's `pick_pack_line_id` only set.
            //
            // Two ends are missing, and they are not the same distance away. `validated_at` set needs a third pick,
            // which needs an order with no pick yet: `picks_order_unique` allows one pick per order, there are three
            // orders, and the free one is order 1, which is the row that pins the null `pick` in the committed orders
            // detail, so taking it would trade one uncovered branch for another. The exception's null
            // `pick_pack_line_id` is one row away instead: `pick_exceptions` has no uniqueness on `pick_id`,
            // `pick_pack_line_id` is nullable and the only unique key is `operation_key`, so a second exception on
            // pick 2 with its own `operation_key` covers that end and needs no third pick and no third order.
            DB::table('picks')->where('id', 1)->update(['status' => 'packed', 'revision' => 1, 'version' => 1,
                'packed_at' => '2026-12-11 09:00:00.000000', 'validated_at' => null]);
            DB::table('picks')->insert(['id' => 2, 'created_at' => '2026-12-11 14:30:00.000000',
                'updated_at' => '2026-12-11 15:05:00.000000', 'order_id' => 2, 'status' => 'exception',
                'revision' => 2, 'version' => 2, 'packed_at' => null, 'validated_at' => null]);
            $hold = static function (int $id, int $orderId, int $orderLineId, ?int $lotId, int $quantity,
                string $key) use ($at): void {
                DB::table('reservations')->insert(['id' => $id, 'created_at' => $at, 'updated_at' => $at,
                    'order_id' => $orderId, 'order_line_id' => $orderLineId, 'sku_id' => 1, 'lot_id' => $lotId,
                    'quantity' => $quantity, 'status' => 'held', 'operation_key' => $key]);
            };
            $hold(730120, 2, 2, null, 3, 'read-inventory-pick-hold-a');
            $hold(730121, 2, 2, 2, 2, 'read-inventory-pick-hold-b');
            DB::table('pick_pack_lines')->insert(['id' => 730101, 'created_at' => $at, 'updated_at' => $at,
                'pick_id' => 1, 'reservation_id' => 1, 'lot_id' => null, 'quantity' => 1, 'status' => 'allocated',
                'reversed_at' => null, 'reversal_reason' => null]);
            DB::table('pick_pack_lines')->insert(['id' => 730102, 'created_at' => '2026-12-11 14:35:00.000000',
                'updated_at' => '2026-12-11 15:00:00.000000', 'pick_id' => 2, 'reservation_id' => 730120,
                'lot_id' => null, 'quantity' => 3, 'status' => 'reversed',
                'reversed_at' => '2026-12-11 15:00:00.000000', 'reversal_reason' => 'wrong shelf, one unit short']);
            DB::table('pick_pack_lines')->insert(['id' => 730103, 'created_at' => '2026-12-11 14:35:00.000000',
                'updated_at' => '2026-12-11 14:35:00.000000', 'pick_id' => 2, 'reservation_id' => 730121,
                'lot_id' => 2, 'quantity' => 2, 'status' => 'allocated', 'reversed_at' => null,
                'reversal_reason' => null]);
            DB::table('pick_exceptions')->insert(['id' => 730110, 'created_at' => '2026-12-11 15:05:00.000000',
                'pick_id' => 2, 'pick_pack_line_id' => 730102, 'reservation_id' => 730120,
                'reason' => 'wrong shelf, one unit short', 'evidence_id' => null, 'recorded_by' => 424242,
                'operation_key' => 'F05-API-003:read-inventory-pick-exception']);

            // The pick reads are staff reads: the owner's `OWNER_INVENTORY_READ` does not name F05-API-001 or 002. The
            // role carries the operation codes as well as the permission, because the authorization reads the
            // operation and the permission alone is a 403.
            $this->staff(['PERM-10', 'PERM-F05-PICK-READ', 'F05-API-001', 'F05-API-002']);
            // The list is read unfiltered, and that is the endpoint rather than a choice: its allowlist is
            // `order_id`, `status`, `sort_by`, `sort_direction`, `page` and `per_page`, and neither `order_id` nor
            // `status` would select both rows. So this shape carries an assumption about the seed - that no other pick
            // exists - and the assumption is about the seed and not about the read, which is why the read does not grow
            // a date filter for it. The failure mode is a loud one: another row changes the page, and the byte
            // comparison below prints the difference rather than passing quietly.
            $picks = $this->exchange('GET', self::BASE.'/picks?per_page=30')->assertOk()->json('data');
            self::assertIsArray($picks, 'The picks list did not answer the data array this shape is.');
            $pickDetail = [];
            foreach ([1, 2] as $pickId) {
                $pickDetail[] = $this->exchange('GET', self::BASE.'/picks/'.$pickId)->assertOk()->json('data');
            }

            // The bundle reads: the list and the detail answer the same body, because the controller fetches the page's
            // lines and the detail fetches one bundle's, both through `BundleProjection::row`. Two bundles, each with
            // two lines, so the shape carries an `items` array rather than one element, and bundle A's lines are
            // inserted in the opposite order to the one the read answers: both reads order by `sku_id` and then `id`,
            // so the fixture shows the read's order rather than the insertion's. `version` 3 on bundle B is legal and
            // is the state a replaced composition leaves behind.
            //
            // No bundle here has an empty `items`, because the write path cannot produce one: `composition` requires
            // at least one item. The list's `status` filter accepts five values and only `draft` is writable, so a
            // filter for the other four answers an empty page and nothing about a decoder.
            DB::table('bundles')->insert(['id' => 730201, 'created_at' => $at, 'updated_at' => $at,
                'code' => 'READINV-BUNDLE-A', 'name_ar' => 'حزمة أ', 'name_en' => 'Read inventory bundle A',
                'status' => 'draft', 'version' => 1, 'created_by' => 424242]);
            DB::table('bundles')->insert(['id' => 730202, 'created_at' => $at, 'updated_at' => $at,
                'code' => 'READINV-BUNDLE-B', 'name_ar' => 'حزمة ب', 'name_en' => 'Read inventory bundle B',
                'status' => 'draft', 'version' => 3, 'created_by' => 424242]);
            DB::table('bundle_lines')->insert(['id' => 730211, 'created_at' => $at, 'updated_at' => $at,
                'bundle_id' => 730201, 'sku_id' => 2, 'quantity' => 3]);
            DB::table('bundle_lines')->insert(['id' => 730212, 'created_at' => $at, 'updated_at' => $at,
                'bundle_id' => 730201, 'sku_id' => 1, 'quantity' => 1]);
            DB::table('bundle_lines')->insert(['id' => 730213, 'created_at' => $at, 'updated_at' => $at,
                'bundle_id' => 730202, 'sku_id' => 1, 'quantity' => 5]);
            DB::table('bundle_lines')->insert(['id' => 730214, 'created_at' => $at, 'updated_at' => $at,
                'bundle_id' => 730202, 'sku_id' => 2, 'quantity' => 2]);

            // Staff again, with the operation codes beside the permission: the authorization reads the operation.
            $this->staff(['PERM-10', 'PERM-F10-BUNDLE-DRAFT-READ', 'F10-API-008', 'F10-API-009']);
            $bundles = $this->exchange('GET', self::BASE.'/bundles?per_page=30')->assertOk()->json('data');
            self::assertIsArray($bundles, 'The bundles list did not answer the data array this shape is.');
            $bundleDetail = [];
            foreach ([730201, 730202] as $bundleId) {
                $bundleDetail[] = $this->exchange('GET', self::BASE.'/bundles/'.$bundleId)->assertOk()->json('data');
            }

            // The SKU detail read (F02-API-012) is the biggest shape in this inventory and the only one with two
            // legitimate bodies from one URL: the media, the documents and `cost_basis` are each gated by their own
            // permission, so the same SKU answers with and without them. Both are pinned, because a conditional field
            // that only ever appears in a fixture is a field nobody has watched disappear.
            //
            // Its own category and SKU rather than the stock block's, because this body carries `category_id` and the
            // stock block's category id is generated, which would put a run-time value in the committed file.
            DB::table('categories')->insert(['id' => 730400, 'name_ar' => 'فئة القراءة', 'name_en' => 'Read inventory category',
                'parent_id' => null, 'active' => 1, 'version' => 1, 'created_at' => $at, 'updated_at' => $at]);
            DB::table('skus')->insert(['id' => 730401, 'created_at' => $at, 'updated_at' => $at,
                'sku_code' => 'READINV-SKU', 'public_id' => '01JQZ8N4R2SKV000000000000S', 'category_id' => 730400,
                'product_group_id' => null, 'name_ar' => 'منتج للقراءة', 'name_en' => 'Read inventory product',
                'description_ar' => 'وصف', 'description_en' => null, 'brand' => 'Read Brand', 'shade' => 'A2',
                'pack_variant' => 'box', 'pack_units' => 12, 'tracking_mode' => 'batch', 'expiry_required' => 1,
                'min_remaining_days' => 90, 'low_stock_threshold' => null, 'near_expiry_days' => 30,
                'publication_status' => 'draft', 'current_price' => '199.50', 'compare_at_price' => '249.00',
                'currency' => 'EGP', 'version' => 2]);
            // Two media rows whose sort order is the opposite of their ids, so the fixture shows the read's
            // `sort_order` ordering, and a third row that is unlinked: the read filters on `unlinked_at`, so a fixture
            // without one could not tell the filter from a plain select.
            DB::table('sku_media')->insert(['id' => 730301, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'storage_key' => 'media/read-inventory-second.png', 'alt_ar' => 'صورة',
                'alt_en' => 'Second image', 'sort_order' => 2, 'unlinked_at' => null]);
            DB::table('sku_media')->insert(['id' => 730302, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'storage_key' => 'media/read-inventory-first.png', 'alt_ar' => null,
                'alt_en' => null, 'sort_order' => 1, 'unlinked_at' => null]);
            DB::table('sku_media')->insert(['id' => 730303, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'storage_key' => 'media/read-inventory-unlinked.png', 'alt_ar' => null,
                'alt_en' => 'Unlinked', 'sort_order' => 3, 'unlinked_at' => $at]);
            foreach ([730310 => 'pdf', 730311 => 'png'] as $evidenceId => $kind) {
                DB::table('document_evidence')->insert(['id' => $evidenceId, 'created_at' => $at,
                    'storage_key' => 'evidence/read-inventory-sku-'.$kind,
                    'sha256' => str_repeat($kind === 'pdf' ? 'c' : 'd', 64),
                    'mime_type' => $kind === 'pdf' ? 'application/pdf' : 'image/png', 'byte_size' => 4096,
                    'document_type' => 'catalog_product_evidence', 'provided_by_admin_id' => 424242]);
            }
            // One document reviewed and one pending, so `reviewed_at` is pinned at both ends.
            DB::table('product_documents')->insert(['id' => 730320, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'document_id' => 730310, 'approval_state' => 'approved',
                'reviewed_by' => 424242, 'reviewed_at' => '2026-12-12 11:00:00.000000']);
            DB::table('product_documents')->insert(['id' => 730321, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'document_id' => 730311, 'approval_state' => 'pending',
                'reviewed_by' => null, 'reviewed_at' => null]);

            // Two option axes, inserted with the sort order opposite to their insertion, so `option_values` is
            // populated in both bodies and its order is the read's (`sort_order`, then `option_code`, then `id`).
            // `sku_option_values` is keyed by `sku_id` alone, so this is two inserts and no product group, lot,
            // receipt or price is involved.
            DB::table('sku_option_values')->insert(['id' => 730501, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                'value_ar' => 'وسط', 'value_en' => 'Medium', 'sort_order' => 2, 'version' => 1]);
            DB::table('sku_option_values')->insert(['id' => 730502, 'created_at' => $at, 'updated_at' => $at,
                'sku_id' => 730401, 'option_code' => 'shade', 'option_name_ar' => 'اللون', 'option_name_en' => 'Shade',
                'value_ar' => 'A2', 'value_en' => 'A2', 'sort_order' => 1, 'version' => 1]);

            // Two SKUs whose `cost_basis` is computable, because the SKU above pins the `null` end of it and a field
            // that only ever answers null is a field nobody has watched fill in. `ReceiptCostBasis::batch` needs a
            // lot with a stock balance, no active hold, `released_qty > reserved_qty`, a receipt line whose
            // purchase-order line names the same SKU, and the newest `receipt_pricing_costs.unit_cost` for that line.
            // One qualifying lot without a receipt line returns null for the whole basis, which is why the SKU above
            // answers null: it has no inventory behind it at all.
            //
            // `expiry_required` is 0 and `min_remaining_days` is null on both, so a lot with a null expiry passes
            // `LotShelfLife::allows` and the cost this body pins cannot move with the calendar. That is not only about
            // determinism: a date-dependent seed goes red in some later run, and the person who finds it has no way to
            // know the failure had nothing to do with cost basis. 730402 gets two lots at
            // 300.000000 and 100.000000, five sellable units each, so the answer is the weighted 200.000000 rather than
            // either lot's own cost, and 200.00 is above the 199.50 price, which is the only way `below_cost` is true.
            // 730403 gets one lot at 120.000000, under the price, so `below_cost` is false with a cost present.
            // The arithmetic, so a later reader does not have to redo it: 300000000 x 5 plus 100000000 x 5 is
            // 2000000000 millionths over 10 units, displayed 200.000000, and 199500000 x 10 is below it, so
            // `below_cost` is true; 120000000 x 3 over 3 displays 120.000000 and 199500000 x 3 is above it, so it is
            // false.
            foreach ([730402 => '01JQZ8N4R2SKV0000000000001', 730403 => '01JQZ8N4R2SKV0000000000002'] as $id => $publicId) {
                DB::table('skus')->insert(['id' => $id, 'created_at' => $at, 'updated_at' => $at,
                    'sku_code' => 'READINV-COST-'.($id === 730402 ? 'A' : 'B'), 'public_id' => $publicId,
                    'category_id' => 730400, 'product_group_id' => null, 'name_ar' => 'منتج التكلفة',
                    'name_en' => 'Read inventory cost product', 'description_ar' => 'وصف', 'description_en' => null,
                    'brand' => 'Read Brand', 'shade' => 'A2', 'pack_variant' => 'box', 'pack_units' => 12,
                    'tracking_mode' => 'batch', 'expiry_required' => 0, 'min_remaining_days' => null,
                    'low_stock_threshold' => null, 'near_expiry_days' => 30, 'publication_status' => 'draft',
                    'current_price' => '199.50', 'compare_at_price' => '249.00', 'currency' => 'EGP', 'version' => 1]);
            }
            // One purchase-order line per SKU, inserted once and not by the lot helper. `purchase_order_lines` has
            // `purchase_order_lines_po_sku_unique` on `(purchase_order_id, sku_id)` and `id` is its primary key, so a
            // helper that inserted the line on every call would collide on the second key the moment the first was
            // satisfied. The cost basis keys its cost per receipt line and uses the purchase-order line only as the
            // same-SKU guard, so two receipt lines on one line give two contributions rather than one.
            foreach ([730005 => ['730402', 11, '300.000000'], 730007 => ['730403', 3, '120.000000']] as $id => $line) {
                DB::table('purchase_order_lines')->insert(['id' => $id, 'created_at' => $at, 'updated_at' => $at,
                    'purchase_order_id' => 730002, 'sku_id' => $line[0], 'ordered_qty' => $line[1],
                    'unit_cost' => $line[2]]);
            }
            $costLot = static function (int $lotId, int $balanceId, string $skuId, int $poLineId, int $lineId,
                int $costId, string $code, int $released, int $reserved, string $cost) use ($at): void {
                DB::table('lots')->insert(['id' => $lotId, 'created_at' => $at, 'updated_at' => $at,
                    'sku_id' => $skuId, 'internal_code' => $code, 'blocked' => 0, 'version' => 1]);
                DB::table('stock_balances')->insert(['id' => $balanceId, 'created_at' => $at, 'updated_at' => $at,
                    'lot_id' => $lotId, 'sku_id' => $skuId, 'version' => 1, 'released_qty' => $released,
                    'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => $reserved]);
                DB::table('receipt_lines')->insert(['id' => $lineId, 'created_at' => $at, 'updated_at' => $at,
                    'goods_receipt_id' => 730020, 'po_line_id' => $poLineId, 'lot_id' => $lotId,
                    'received_qty' => $released, 'unit_cost' => $cost, 'accepted_qty' => $released, 'rejected_qty' => 0]);
                DB::table('receipt_pricing_costs')->insert(['id' => $costId, 'created_at' => $at,
                    'receipt_line_id' => $lineId, 'version' => 1, 'unit_cost' => $cost, 'evidence_id' => 730010,
                    'recorded_by' => 424242, 'reason' => 'the supplier invoice for '.$code]);
            };
            // These internal codes must not contain `READINV`. The `lot_options` shape is pinned from
            // `GET /inventory/lots?search=READINV`, and that read filters on `l.internal_code` or `l.manufacturer_lot`
            // only (`ReceivingReadController::lots`), never on `skus.sku_code`, so the internal code is the one field
            // that can pull these rows into it. It did: the first run of this seed answered six lots where the fixture
            // pins three, and the byte comparison named the three extra rows. Any lot added to this file faces the same
            // constraint.
            $costLot(730610, 730710, '730402', 730005, 730810, 730910, 'COSTBASIS-A1', 6, 1, '300.000000');
            $costLot(730611, 730711, '730402', 730005, 730811, 730911, 'COSTBASIS-A2', 5, 0, '100.000000');
            $costLot(730612, 730712, '730403', 730007, 730812, 730912, 'COSTBASIS-B1', 3, 0, '120.000000');

            // The same URL, twice, from one session, with the owner role's own code list changed in between.
            //
            // The catalog reads are owner-only: `read()` calls `currentOwnerPermission`, which requires the
            // `admin_owner_bootstrap` marker and the `owner` role assignment and then reads the operation code out of
            // that role's `permission_codes`. A staff account holding the codes is refused - the first run of this
            // block was a 403 for exactly that reason - so the two bodies are the owner with every code and the same
            // owner with the four gates removed.
            $this->ownerAgain();
            // `data` on a single resource is an associative array, so `assertIsArray` cannot tell this body from a list:
            // the check is a key the object must carry, and its message says what it actually tests.
            $skuFull = $this->exchange('GET', self::BASE.'/skus/01JQZ8N4R2SKV000000000000S')->assertOk()->json('data');
            self::assertSame('01JQZ8N4R2SKV000000000000S', $skuFull['id'] ?? null,
                'The SKU detail did not answer the SKU it was asked for.');
            // The two cost-bearing SKUs are read here, while the owner still holds every gate: `cost_basis` is added
            // only for a caller holding `PERM-F02-CATALOG-PRICE` and `F02-API-031` together, and the narrowing below
            // takes both away. Reading them after it would pin their absence instead of their content.
            $skuCost = [];
            foreach (['01JQZ8N4R2SKV0000000000001', '01JQZ8N4R2SKV0000000000002'] as $costPublicId) {
                $skuCost[] = $this->exchange('GET', self::BASE.'/skus/'.$costPublicId)->assertOk()->json('data');
            }
            $gates = ['F02-API-026', 'F14-API-023', 'PERM-F02-CATALOG-PRICE', 'F02-API-031'];
            $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                true, flags: JSON_THROW_ON_ERROR);
            // Canonicalizing, because `array_intersect` keeps `$codes`' order: `assertSame` would compare the gates in
            // the order the owner role happens to list them and fail with a message about a missing gate while all four
            // are held.
            self::assertEqualsCanonicalizing($gates, array_values(array_intersect($codes, $gates)),
                'A bootstrapped owner must hold every gate this shape narrows, or the two bodies would not differ.');
            DB::table('admin_roles')->where('code', 'owner')->update([
                'permission_codes' => json_encode(array_values(array_diff($codes, $gates)), JSON_THROW_ON_ERROR),
                'version' => 2]);
            $skuNarrow = $this->exchange('GET', self::BASE.'/skus/01JQZ8N4R2SKV000000000000S')->assertOk()->json('data');
            self::assertSame('01JQZ8N4R2SKV000000000000S', $skuNarrow['id'] ?? null,
                'The narrow SKU detail did not answer the SKU it was asked for.');

            // The stock adjustments read and the lot options read, which are two different access models in one
            // block. Both are F06, so both go through `PurchasingAuthorization::authorize`; the owner is narrowed to
            // `OWNER_INVENTORY_READ`, which names 001, 002, 003 and 025 but not 016 or 017, so the owner reaches the
            // lots read and is refused the adjustments one. A staff role holding the operation codes and their
            // permissions reaches both, which is what this role is.
            //
            // The adjustment rows cover three of the five statuses, and the three that need no other table: `pending`
            // has no checker, `rejected` and `disputed` need one. `posted` requires an approval id, a movement id and a
            // checker id together, so it needs an approval and a stock movement - its own chain, and left to its own
            // slice rather than doubled here. One delta is negative because the column is signed and a downward
            // correction is the ordinary case. `active_marker` is unique per count line, so one active row per line is
            // the most this schema allows and is what the three rows are.
            // 730999 rather than the next id after the counts block's 424242: that insert moves AUTO_INCREMENT to
            // 424243, so a generated staff account earlier in this test already holds it and an explicit insert there
            // is a duplicate inside the same transaction.
            //
            // The counter is read and asserted rather than assumed. A duplicate-key error names the id that collided
            // and not which insert moved the counter past it, and this is the third collision of its class in this
            // series. The read is the same counter MySQL hands the next generated id from, so an explicit id below it
            // is a collision waiting for the next builder rather than a value that happens to be free today.
            $checkerId = 730999;
            $nextUserId = (int) DB::selectOne(
                'SELECT AUTO_INCREMENT AS next_id FROM information_schema.TABLES'
                .' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['admin_users'],
            )->next_id;
            self::assertLessThan($checkerId, $nextUserId, sprintf(
                'admin_users AUTO_INCREMENT is already %d, so an explicit id of %d would be a duplicate key rather'
                .' than a fresh row: pick an id above the counter, not the next number after a fixed one.',
                $nextUserId, $checkerId));
            DB::table('admin_users')->insert(['id' => $checkerId, 'username' => 'read-inventory-checker',
                'display_name' => 'Synthetic Read Inventory Checker',
                'password_hash' => password_hash('synthetic', PASSWORD_ARGON2ID), 'status' => 'active', 'version' => 1,
                'auth_version' => 1, 'mfa_initialized_at' => null, 'created_at' => $at, 'updated_at' => $at]);
            $adjustment = static function (int $id, int $lineId, int $delta, string $status, ?int $checker,
                string $reason, int $sourceQty) use ($at): void {
                DB::table('stock_adjustments')->insert(['id' => $id, 'created_at' => $at, 'updated_at' => $at,
                    'count_line_id' => $lineId, 'source_recount_event_id' => null, 'source_revision_no' => 1,
                    'source_observed_qty' => $sourceQty, 'source_balance_version' => 1,
                    'source_movement_head_id' => null, 'reconciled_observed_qty' => $sourceQty + $delta,
                    'request_bucket_qty' => $sourceQty, 'request_balance_version' => 1,
                    'request_movement_head_id' => null, 'subject_hash' => str_repeat('e', 64),
                    'quantity_delta' => $delta, 'requested_by' => 424242, 'checker_id' => $checker,
                    'approval_id' => null, 'movement_id' => null, 'status' => $status, 'reason' => $reason,
                    'version' => 1]);
            };
            $adjustment(730701, 1, -2, 'pending', null, 'two units missing on the shelf', 6);
            $adjustment(730702, 2, 3, 'rejected', $checkerId, 'the recount found them', 8);
            $adjustment(730703, 3, -1, 'disputed', $checkerId, 'the bucket count disagrees', 3);

            // The `posted` row, which is the only state where `approval_id` and `movement_id` carry a value: the
            // migration's CHECK requires both of them plus a checker when the status is `posted`, so every other row
            // answers null for both fields and their non-null branch is pinned by nothing until this one exists. The
            // chain is an approval and a stock movement, which is why the three rows above stop at the statuses that
            // need neither.
            //
            // It sits on count line 2, whose `rejected` row is inactive: `stock_adjustments_active_unique` allows one
            // active row per line, `stock_adjustments_posted_unique` one posted row, and `stock_adjustments_movement_unique`
            // one adjustment per movement. A rejected attempt followed by a posted correction is therefore the shape
            // the keys allow, and the movement below belongs to this row alone.
            DB::table('approvals')->insert(['id' => 730810, 'created_at' => $at, 'subject_type' => 'stock_adjustment',
                'subject_id' => 730704, 'subject_version' => 1, 'subject_hash' => str_repeat('f', 64),
                'decision' => 'approved', 'approver_id' => $checkerId, 'requested_by' => 424242, 'reason' => null,
                'decided_at' => '2026-12-13 09:15:00.000000', 'operation_key' => 'READINV-APPROVAL-730704',
                'evidence_id' => null]);
            // `count_adjustment`, not `count_correction`: that is what the posting service writes for this movement
            // (`CountCommandService.php:343`), and the seeded row is supposed to be one the service could have
            // produced (#331).
            DB::table('stock_movements')->insert(['id' => 730820, 'created_at' => $at, 'lot_id' => 2,
                'sku_id' => $alpha, 'movement_type' => 'count_adjustment', 'released_delta' => -3,
                'quarantine_delta' => 0, 'blocked_delta' => 0, 'source_type' => 'stock_adjustment',
                'source_id' => 730704, 'operation_key' => 'READINV-MOVEMENT-730704', 'actor_admin_id' => 424242,
                'occurred_at' => '2026-12-13 09:20:00.000000', 'reason' => 'the posted count correction']);
            // The figures are the ones the service's own arithmetic produces, not a set that merely passes the CHECK.
            // The request was taken against a bucket of 10 - lot 2's `released_qty`, and the count line's `system_qty`
            // - the reconciliation accepted 7 observed, so the delta is -3, and the posting left the balance at 7 with
            // its version moved on. `version` 2 because posting is the second write to this row. #331 records the
            // earlier shape: request 8 against a balance of 10, reconciled 5 for a delta of -3, `version` 1 on a
            // posted row, and a movement type the service never writes.
            DB::table('stock_adjustments')->insert(['id' => 730704, 'created_at' => $at, 'updated_at' => $at,
                'count_line_id' => 2, 'source_recount_event_id' => null, 'source_revision_no' => 1,
                'source_observed_qty' => 8, 'source_balance_version' => 1, 'source_movement_head_id' => null,
                'reconciled_observed_qty' => 7, 'request_bucket_qty' => 10, 'request_balance_version' => 1,
                'request_movement_head_id' => null, 'subject_hash' => str_repeat('e', 64),
                'quantity_delta' => -3, 'requested_by' => 424242, 'checker_id' => $checkerId,
                'approval_id' => 730810, 'movement_id' => 730820, 'status' => 'posted',
                'reason' => 'the recount found them and the shelf agrees', 'version' => 2]);
            // The posting's effect on the balance is seeded above, before the first read, so every shape in this
            // fixture sees the same world; the movement and this row are the record of it.

            // The lot options read answers the counts block's three lots, and its body carries `stock.id`, which is a
            // generated key. The three balance rows are given explicit ids so the committed file holds no run-time
            // value; nothing references a balance id, so the update is safe inside the transaction.
            foreach ([1 => 730601, 2 => 730602, 3 => 730603] as $lotId => $balanceId) {
                DB::table('stock_balances')->where('lot_id', $lotId)->update(['id' => $balanceId]);
            }

            $this->staff(['PERM-10', 'PERM-08', 'PERM-F06-COUNT-READ', 'F06-API-001', 'F06-API-016', 'F06-API-017']);
            $adjustments = $this->exchange('GET', self::BASE.'/stock-adjustments?per_page=10')->assertOk()->json('data');
            self::assertIsArray($adjustments, 'The stock adjustments list did not answer the data array this shape is.');
            $adjustmentDetail = [];
            foreach ([730701, 730702, 730703, 730704] as $adjustmentId) {
                $adjustmentDetail[] = $this->exchange('GET', self::BASE.'/stock-adjustments/'.$adjustmentId)
                    ->assertOk()->json('data');
            }
            // `search` narrows the page to the three lots this inventory seeds, so the shape does not depend on what
            // else the database holds.
            $lots = $this->exchange('GET', self::BASE.'/inventory/lots?search=READINV&per_page=10')
                ->assertOk()->json('data');
            self::assertIsArray($lots, 'The lot options read did not answer the data array this shape is.');

            $inventory = [
                'tax_setting' => [TaxSettingProjection::row($tax)],
                'storefront_text' => [$withOptions, $withoutOptions],
                'delivery_coverage' => [$shippedCoverage, $closedCoverage, $emptyCoverage],
                'stock' => $stock,
                'admin_orders' => $orders,
                'admin_orders_detail' => $orderDetail,
                'stock_counts' => $counts,
                'stock_count_detail' => $countDetail,
                'landed_costs' => $costs,
                'landed_costs_by_line' => $costsByLine,
                'picks' => $picks,
                'picks_detail' => $pickDetail,
                'bundles' => $bundles,
                'bundles_detail' => $bundleDetail,
                'sku_detail' => [$skuFull, ...$skuCost, $skuNarrow],
                'stock_adjustments' => $adjustments,
                'stock_adjustment_detail' => $adjustmentDetail,
                'lot_options' => $lots,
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
        $this->signIn($username);
    }

    /**
     * Sign in as an account that already exists, using the factor it already carries.
     *
     * `bootstrap()` refuses a second owner, so a block that needs the owner's own session after a staff read signs the
     * same owner in again rather than provisioning another one.
     */
    private function signIn(string $username): void
    {
        $userId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        // The active factor, newest first, so an account with a retired row signs in with the one that is current
        // rather than with whichever row the database happens to return.
        $factor = DB::table('auth_factors')->where('admin_user_id', $userId)->where('factor_type', 'totp')
            ->where('enrollment_state', 'active')->orderByDesc('id');
        $secret = base64_decode(Crypt::decryptString((string) (clone $factor)->value('secret_ciphertext')));
        // A step can be accepted once. `owner()` already spent this window's step, so the row is moved back one, which
        // is the state a sign-in in the next window would find.
        $factor->update(['last_accepted_step' => intdiv(now()->timestamp, 30) - 1]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    /** The owner's session, when it already exists. */
    private function ownerAgain(): void
    {
        $this->signIn((string) DB::table('admin_users')->where('id',
            DB::table('admin_owner_bootstrap')->value('owner_id'))->value('username'));
    }

    /**
     * A staff account holding the given permission codes, signed in with MFA.
     *
     * The count reads are reachable by a role carrying `PERM-F06-COUNT-READ` and the operation code, and not by the
     * owner, whose F06 grants are the inventory reads only. The account is a fresh row each time, so nothing it writes
     * outlives the test's transaction.
     *
     * @param  list<string>  $permissions
     */
    private function staff(array $permissions): void
    {
        $now = now();
        $username = 'read-inventory-staff-'.Str::lower(Str::random(8));
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
            'display_name' => 'Synthetic Read Inventory Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-read-inventory-'.Str::lower(Str::random(6)),
            'name' => 'Synthetic Read Inventory Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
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
