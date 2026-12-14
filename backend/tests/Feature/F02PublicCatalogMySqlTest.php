<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PublicCatalogProjection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The public catalogue: what a visitor sees before they have an account.
 *
 * These routes carry no customer session, so the tests that matter are the ones
 * about what a stranger may see: a published SKU and an active category, and
 * nothing else. An unpublished SKU answers 404 on its own detail rather than
 * 403, because a visitor has no business learning that it exists.
 */
final class F02PublicCatalogMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/catalog';

    private const CUSTOMER_COOKIE = '__Host-dental-customer-test';

    /** A 1x1 PNG, written to the private disk under a key the storage guard accepts. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AF/1wAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['cache.default' => 'array',
            // The public routes read this cookie when it is present; naming it
            // here keeps the signed-in case independent of the environment.
            'customer_identity.session_cookie' => self::CUSTOMER_COOKIE]);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_visitor_sees_published_skus_and_their_price(): void
    {
        $category = $this->category('Dental consumables', true);
        $buyable = $this->sku($category, ['name_ar' => 'جوانتي نيتريل', 'name_en' => 'Nitrile gloves',
            'current_price' => '185.00', 'seed_batch' => 'test-batch']);
        $this->sku($category, ['name_ar' => 'مسودة', 'name_en' => 'A draft', 'publication_status' => 'draft']);

        $response = $this->getJson(self::BASE.'/skus')->assertOk();
        self::assertSame(1, $response->json('pagination.total'));
        $row = $response->json('data.0');
        self::assertSame((string) $buyable, $row['id']);
        self::assertSame('185.00', $row['current_price']);
        self::assertTrue($row['is_purchasable']);
        self::assertTrue($row['in_stock']);
        // A visitor with no account is told what an account would give them,
        // not refused.
        self::assertSame('sign_in_required', $row['eligibility_status']);
        self::assertSame([], $row['images']);
    }

    public function test_an_unpriced_sku_is_not_listed_at_all(): void
    {
        // Flipped: this used to assert the row was visible and merely not buyable. The listing and the facets
        // now agree by construction, so a published row with no price is not offered rather than offered and
        // refused, and a buyer never opens a product they cannot buy.
        $category = $this->category('Bundles', true);
        $this->sku($category, ['name_en' => 'No price yet', 'current_price' => null]);

        self::assertSame(0, $this->getJson(self::BASE.'/skus')->assertOk()->json('pagination.total'));
        self::assertSame(0, $this->getJson(self::BASE.'/products')->assertOk()->json('pagination.total'));
        $facets = $this->getJson(self::BASE.'/facets')->assertOk()->json('data');
        self::assertSame(0, collect($facets['categories'])->firstWhere('id', $category)['sku_count']);
    }

    public function test_an_unpublished_sku_is_a_404_on_its_own_detail(): void
    {
        $category = $this->category('Hidden', true);
        $draft = $this->sku($category, ['publication_status' => 'draft']);

        $this->getJson(self::BASE.'/skus/'.$draft)->assertStatus(404);
    }

    public function test_the_public_axes_are_ordered_by_sort_order_then_code(): void
    {
        $category = $this->category('Ordered axes', true);
        $sku = $this->sku($category, ['name_en' => 'Composite with axes', 'current_price' => '240.00']);
        // Insertion order disagrees with the code order and with the sort order,
        // so a projection leaning on id or on insertion order cannot pass this.
        $this->optionAt($sku, 'shade', 2, 'A2');
        $this->optionAt($sku, 'size', 1, 'Large');
        $this->optionAt($sku, 'colour', 1, 'Amber');
        $this->optionAt($sku, 'pack', 0, 'Box of 4');

        $row = $this->getJson(self::BASE.'/skus/'.$sku)->assertOk()->json('data');

        self::assertSame(['pack', 'colour', 'size', 'shade'], array_column($row['option_values'], 'option_code'),
            'Axes come back in sort_order, with a tie broken by the axis code.');
        self::assertSame([0, 1, 1, 2], array_column($row['option_values'], 'sort_order'));
    }

    public function test_a_sku_pushed_past_twenty_axes_is_a_503_here_too(): void
    {
        $category = $this->category('Over the axis bound', true);
        $sku = $this->sku($category, ['name_en' => 'Over the bound', 'current_price' => '240.00']);
        for ($index = 0; $index < 21; $index++) {
            $this->optionAt($sku, sprintf('axis-%02d', $index), $index, 'Value');
        }

        $this->getJson(self::BASE.'/skus/'.$sku)->assertStatus(503);
    }

    public function test_a_published_sku_carries_its_version_as_an_etag(): void
    {
        $category = $this->category('Visible', true);
        $id = $this->sku($category, []);

        $response = $this->getJson(self::BASE.'/skus/'.$id)->assertOk()->assertHeader('ETag');
        self::assertSame('sign_in_required', $response->json('data.eligibility_status'));
    }

    public function test_filters_and_sorting_and_an_escaped_search(): void
    {
        $first = $this->category('First', true);
        $second = $this->category('Second', true);
        $this->sku($first, ['name_en' => 'Cheap gloves', 'current_price' => '10.00']);
        $this->sku($first, ['name_en' => 'Dear gloves', 'current_price' => '90.00']);
        $this->sku($second, ['name_en' => 'Mask 50%', 'current_price' => '5.00']);

        $filtered = $this->getJson(self::BASE.'/skus?category_id='.$first)->assertOk();
        self::assertSame(2, $filtered->json('pagination.total'));

        $sorted = $this->getJson(self::BASE.'/skus?sort_by=current_price')->assertOk();
        self::assertSame('5.00', $sorted->json('data.0.current_price'));

        // "%" is a character a buyer types, not a wildcard: it must not match
        // everything else in the catalogue.
        $searched = $this->getJson(self::BASE.'/skus?search='.rawurlencode('50%'))->assertOk();
        self::assertSame(1, $searched->json('pagination.total'));
        self::assertSame('Mask 50%', $searched->json('data.0.name_en'));

        $this->getJson(self::BASE.'/skus?sort_by=sku_code')->assertStatus(422);
        $this->getJson(self::BASE.'/skus?unknown=1')->assertStatus(400);
    }

    public function test_the_code_filter_is_an_identity_check_not_a_search(): void
    {
        // Quick order asks whether a code exists. `search` is a LIKE over the names, the brand and the code,
        // so a short code matches every product that carries it and the exact row can sit on a later page:
        // the panel then tells the buyer no such item exists for a code that does. The code filter is an
        // equality, and this test is built so the search answer and the code answer disagree.
        $category = $this->category('Codes', true);
        $this->sku($category, ['sku_code' => 'A2', 'name_en' => 'Composite A2']);
        $this->sku($category, ['sku_code' => 'CMP-A2', 'name_en' => 'Composite syringe A2']);
        $this->sku($category, ['sku_code' => 'CMP-A25', 'name_en' => 'Composite syringe A25']);

        $searched = $this->getJson(self::BASE.'/skus?search=A2')->assertOk();
        self::assertSame(3, $searched->json('pagination.total'), 'search matches all three, which is why it cannot answer for a code');

        $exact = $this->getJson(self::BASE.'/skus?code=A2')->assertOk();
        self::assertSame(1, $exact->json('pagination.total'));
        self::assertSame('A2', $exact->json('data.0.sku_code'));

        // A code is typed by hand, so the match is case-insensitive and still an identity.
        $lower = $this->getJson(self::BASE.'/skus?code=a2')->assertOk();
        self::assertSame(1, $lower->json('pagination.total'));
        self::assertSame('A2', $lower->json('data.0.sku_code'));

        // A code nobody carries is an empty page, not a refusal: the panel shows "no such item" from the total.
        $missing = $this->getJson(self::BASE.'/skus?code=NOPE-1')->assertOk();
        self::assertSame(0, $missing->json('pagination.total'));
        self::assertSame([], $missing->json('data'));

        // An empty code is the absence of the filter, and a code longer than the column is refused.
        self::assertSame(3, $this->getJson(self::BASE.'/skus?code=')->assertOk()->json('pagination.total'));
        $this->getJson(self::BASE.'/skus?code='.str_repeat('A', 81))->assertStatus(422);

        // `product_group_id` was in the approved row and is not a filter this endpoint accepts: the row now
        // matches the code, so the refusal is what the contract says rather than a surprise beside it.
        $this->getJson(self::BASE.'/skus?product_group_id=1')->assertStatus(400);
    }

    public function test_only_active_categories_are_public(): void
    {
        $this->category('Shown', true);
        $this->category('Hidden', false);

        $response = $this->getJson(self::BASE.'/categories')->assertOk();
        self::assertSame(1, $response->json('pagination.total'));
        self::assertSame('Shown', $response->json('data.0.name_en'));
        self::assertTrue($response->json('data.0.active'));
    }

    public function test_pagination_is_honest_about_totals(): void
    {
        $category = $this->category('Paged', true);
        foreach (range(1, 3) as $index) {
            $this->sku($category, ['name_en' => 'Item '.$index]);
        }

        $first = $this->getJson(self::BASE.'/skus?per_page=2')->assertOk();
        self::assertCount(2, $first->json('data'));
        self::assertSame(3, $first->json('pagination.total'));
        self::assertTrue($first->json('pagination.has_more'));
        self::assertSame(2, $first->json('pagination.last_page'));

        $second = $this->getJson(self::BASE.'/skus?per_page=2&page=2')->assertOk();
        self::assertCount(1, $second->json('data'));
        self::assertFalse($second->json('pagination.has_more'));
    }

    public function test_the_in_stock_filter_narrows_the_whole_set_not_one_page_of_it(): void
    {
        $category = $this->category('Stock', true);
        foreach (range(1, 25) as $index) {
            $this->sku($category, ['name_en' => 'Untracked '.$index]);
        }
        // A batch SKU with no stock at all: published, priced, seeded, but not
        // in stock, so it is the only row the "not in stock" filter should keep.
        $this->sku($category, ['name_en' => 'Out of stock', 'tracking_mode' => 'batch']);

        $inStock = $this->getJson(self::BASE.'/skus?in_stock=true&per_page=25')->assertOk();
        self::assertCount(25, $inStock->json('data'));
        self::assertSame(25, $inStock->json('pagination.total'), 'total counts the matches, not every published SKU');
        self::assertSame(1, $inStock->json('pagination.last_page'));
        self::assertFalse($inStock->json('pagination.has_more'));

        $out = $this->getJson(self::BASE.'/skus?in_stock=false')->assertOk();
        self::assertSame(1, $out->json('pagination.total'));
        self::assertSame('Out of stock', $out->json('data.0.name_en'));
        self::assertFalse($out->json('data.0.in_stock'));
    }

    public function test_a_batch_sku_is_in_stock_only_with_released_stock_left(): void
    {
        $category = $this->category('Batch', true);
        $available = $this->sku($category, ['name_en' => 'Has stock', 'tracking_mode' => 'batch']);
        $reserved = $this->sku($category, ['name_en' => 'All reserved', 'tracking_mode' => 'batch']);
        $this->lot($available, ['released' => 5, 'reserved' => 2]);
        $this->lot($reserved, ['released' => 2, 'reserved' => 2]);

        $rows = collect($this->getJson(self::BASE.'/skus?per_page=100')->assertOk()->json('data'))
            ->keyBy('id');
        self::assertTrue($rows[(string) $available]['in_stock']);
        self::assertFalse($rows[(string) $reserved]['in_stock']);
        // The SQL filter and the per-row projection must agree about each SKU.
        $filtered = collect($this->getJson(self::BASE.'/skus?in_stock=true&per_page=100')->assertOk()->json('data'))
            ->keyBy('id');
        self::assertTrue($filtered->has((string) $available));
        self::assertFalse($filtered->has((string) $reserved));
    }

    public function test_the_filter_and_the_row_agree_when_a_sku_has_two_lots(): void
    {
        $category = $this->category('Two lots', true);
        $mixed = $this->sku($category, ['name_en' => 'Two lots', 'tracking_mode' => 'batch']);
        // One lot with stock and one without: the sum is positive, so the SKU is
        // in stock, and both answers must say so.
        $this->lot($mixed, ['released' => 3, 'reserved' => 0]);
        $this->lot($mixed, ['released' => 2, 'reserved' => 2]);
        // Two lots that net to nothing: out of stock by the sum, and the filter
        // must exclude it rather than finding one positive lot.
        $empty = $this->sku($category, ['name_en' => 'Nets to nothing', 'tracking_mode' => 'batch']);
        $this->lot($empty, ['released' => 2, 'reserved' => 2]);
        $this->lot($empty, ['released' => 0, 'reserved' => 0]);

        $rows = collect($this->getJson(self::BASE.'/skus?per_page=100')->assertOk()->json('data'))->keyBy('id');
        $filtered = collect($this->getJson(self::BASE.'/skus?in_stock=true&per_page=100')->assertOk()->json('data'))
            ->keyBy('id');

        self::assertTrue($rows[(string) $mixed]['in_stock']);
        self::assertTrue($filtered->has((string) $mixed));
        self::assertFalse($rows[(string) $empty]['in_stock']);
        self::assertFalse($filtered->has((string) $empty), 'the row and the filter must never disagree');
    }

    public function test_a_batch_sku_with_no_balance_row_reports_unknown(): void
    {
        $category = $this->category('Unreadable', true);
        $sku = $this->sku($category, ['name_en' => 'No balance', 'tracking_mode' => 'batch']);
        // A lot with no stock_balances row: the stock state cannot be read at
        // all, which is the one case that is neither yes nor no.
        DB::table('lots')->insert(['sku_id' => $sku, 'internal_code' => 'LOT-'.strtoupper(bin2hex(random_bytes(3))),
            'manufacturer_lot' => null, 'expiry_date' => null, 'manufactured_date' => null, 'blocked' => false,
            'block_reason' => null, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $row = $this->getJson(self::BASE.'/skus/'.$sku)->assertOk()->json('data');
        self::assertSame('unknown', $row['eligibility_status']);
        self::assertFalse($row['in_stock']);
    }

    public function test_a_signed_in_customer_is_told_they_can_buy(): void
    {
        $category = $this->category('Signed in', true);
        $id = $this->sku($category, []);

        // Through HTTP a visitor with no session is the guest case.
        $guest = $this->getJson(self::BASE.'/skus/'.$id)->assertOk()->json('data.eligibility_status');
        self::assertSame('sign_in_required', $guest);

        // The signed-in branch is the projection's own answer, so it is asserted
        // where it lives: the same row, read as a customer.
        $row = DB::table('skus')->where('id', $id)->first();
        self::assertSame('eligible', PublicCatalogProjection::sku($row, true)['eligibility_status']);
        self::assertSame('sign_in_required', PublicCatalogProjection::sku($row, false)['eligibility_status']);
    }

    public function test_compare_at_is_display_only_and_not_a_group_wide_claim(): void
    {
        $category = $this->category('Synthetic discounts', true);
        $product = $this->product($category, 'Synthetic single SKU');
        $id = $this->sku($category, ['product_group_id' => $product, 'current_price' => '100.00', 'compare_at_price' => '120.00']);
        $this->getJson(self::BASE.'/products/'.$product)->assertOk()->assertJsonPath('data.price_from', '100.00')
            ->assertJsonPath('data.compare_at_price', '120.00')->assertJsonPath('data.variants.0.compare_at_price', '120.00');
        foreach (['100.00', '99.00', null] as $notDiscount) {
            DB::table('skus')->where('id', $id)->update(['compare_at_price' => $notDiscount]);
            $this->getJson(self::BASE.'/skus/'.$id)->assertOk()->assertJsonPath('data.compare_at_price', null);
        }
        DB::table('skus')->where('id', $id)->update(['compare_at_price' => '120.00']);
        $this->sku($category, ['product_group_id' => $product, 'current_price' => '125.00']);
        $this->getJson(self::BASE.'/products/'.$product)->assertOk()->assertJsonPath('data.compare_at_price', null)
            ->assertJsonPath('data.variants.0.compare_at_price', '120.00');
    }

    public function test_per_page_follows_the_contract_ceiling(): void
    {
        $category = $this->category('Paged ceiling', true);
        $this->sku($category, []);

        self::assertSame(20, $this->getJson(self::BASE.'/skus')->assertOk()->json('pagination.per_page'));
        self::assertSame(100, $this->getJson(self::BASE.'/skus?per_page=100')->assertOk()->json('pagination.per_page'));
        // Above the ceiling the answer is clamped, and the response says what it
        // actually served, so a caller can page correctly from it.
        // Above the ceiling is refused, the same as every admin list, so a
        // caller never pages from a number it did not ask for.
        $this->getJson(self::BASE.'/skus?per_page=101')->assertStatus(422);
        $this->getJson(self::BASE.'/skus?per_page=0')->assertStatus(422);
    }

    public function test_a_product_lists_its_variants_and_derives_its_own_answers(): void
    {
        $category = $this->category('Gloves', true);
        $product = $this->product($category, 'Nitrile gloves');
        $small = $this->sku($category, ['name_en' => 'Gloves S', 'current_price' => '175.00',
            'product_group_id' => $product]);
        $large = $this->sku($category, ['name_en' => 'Gloves L', 'current_price' => '195.00',
            'product_group_id' => $product]);
        $this->option($small, 'size', 'S');
        $this->option($large, 'size', 'L');

        $card = $this->getJson(self::BASE.'/products')->assertOk()->json('data.0');
        self::assertSame('Nitrile gloves', $card['name_en']);
        self::assertSame(2, $card['variant_count']);
        self::assertSame('175.00', $card['price_from']);
        self::assertSame('195.00', $card['price_to']);
        self::assertTrue($card['is_purchasable']);
        self::assertTrue($card['in_stock']);
        self::assertSame('sign_in_required', $card['eligibility_status']);
        self::assertArrayNotHasKey('variants', $card, 'the grid is one card per product');

        $detail = $this->getJson(self::BASE.'/products/'.$product)->assertOk()->assertHeader('ETag')->json('data');
        self::assertCount(2, $detail['variants']);
        self::assertSame('S', $detail['variants'][0]['option_values'][0]['value_en']);
        self::assertSame('size', $detail['variants'][0]['option_values'][0]['option_code']);
    }

    public function test_the_grid_sorts_by_price_and_by_name(): void
    {
        $category = $this->category('Sorted', true);
        // The dear product is created first, so id order, price order and name
        // order all disagree: no assertion below can pass on the default sort.
        $apple = $this->product($category, 'Apple dear');
        $zebra = $this->product($category, 'Zebra cheap');
        $middle = $this->product($category, 'Middle unpriced');
        $this->sku($category, ['name_en' => 'Zebra variant', 'current_price' => '20.00', 'product_group_id' => $zebra]);
        $this->sku($category, ['name_en' => 'Apple variant', 'current_price' => '300.00', 'product_group_id' => $apple]);
        // Flipped: this product used to be on the grid and sorted last because it has no price_from. The grid
        // now shares the facets' population, so a product with nothing priced is not offered at all, and the
        // ordering assertions below are about the two that can be bought.
        $this->sku($category, ['name_en' => 'Middle variant', 'current_price' => null, 'product_group_id' => $middle]);

        $byPrice = $this->getJson(self::BASE.'/products?sort_by=price_from')->assertOk()->json('data');
        self::assertSame(['Zebra cheap', 'Apple dear'], array_column($byPrice, 'name_en'));

        $byName = $this->getJson(self::BASE.'/products?sort_by=name_en')->assertOk()->json('data');
        self::assertSame(['Apple dear', 'Zebra cheap'], array_column($byName, 'name_en'));

        $byId = $this->getJson(self::BASE.'/products')->assertOk()->json('data');
        self::assertSame(['Apple dear', 'Zebra cheap'], array_column($byId, 'name_en'));
        self::assertSame(2, $this->getJson(self::BASE.'/products')->assertOk()->json('pagination.total'));

        $this->getJson(self::BASE.'/products?sort_by=price_from_desc')->assertStatus(422);
    }

    public function test_a_product_whose_variants_are_all_unpublished_is_a_404(): void
    {
        $category = $this->category('Hidden product', true);
        $product = $this->product($category, 'Hidden product');
        $this->sku($category, ['publication_status' => 'draft', 'product_group_id' => $product]);

        $this->getJson(self::BASE.'/products/'.$product)->assertStatus(404);
        self::assertSame(0, $this->getJson(self::BASE.'/products')->assertOk()->json('pagination.total'));
    }

    private function category(string $name, bool $active): string
    {
        return (string) DB::table('categories')->insertGetId(['parent_id' => null, 'name_ar' => $name,
            'name_en' => $name, 'regulatory_class' => null, 'active' => $active, 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function product(string $categoryId, string $name): string
    {
        return (string) DB::table('products')->insertGetId(['category_id' => $categoryId, 'name_ar' => $name,
            'name_en' => $name, 'description_ar' => null, 'description_en' => null, 'brand' => null,
            'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function option(string $skuId, string $code, string $value): void
    {
        DB::table('sku_option_values')->insert(['sku_id' => $skuId, 'option_code' => $code,
            'option_name_ar' => $code, 'option_name_en' => $code, 'value_ar' => $value, 'value_en' => $value,
            'sort_order' => 0, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function optionAt(string $skuId, string $code, int $sortOrder, string $value): void
    {
        DB::table('sku_option_values')->insert(['sku_id' => $skuId, 'option_code' => $code,
            'option_name_ar' => $code, 'option_name_en' => $code, 'value_ar' => $value, 'value_en' => $value,
            'sort_order' => $sortOrder, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function lot(string $skuId, array $overrides = []): void
    {
        $lotId = DB::table('lots')->insertGetId(['sku_id' => $skuId,
            'internal_code' => 'LOT-'.strtoupper(bin2hex(random_bytes(3))), 'manufacturer_lot' => null,
            'expiry_date' => null, 'manufactured_date' => null, 'blocked' => false, 'block_reason' => null,
            'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('stock_balances')->insert(['lot_id' => $lotId, 'sku_id' => $skuId,
            'released_qty' => $overrides['released'] ?? 0, 'quarantine_qty' => 0, 'blocked_qty' => 0,
            'reserved_qty' => $overrides['reserved'] ?? 0, 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function sku(string $categoryId, array $overrides = []): string
    {
        $name = $overrides['name_en'] ?? 'Synthetic item';
        // An untracked SKU's stock is its one aggregate balance row, so a fixture that means "in stock" has to write
        // one: the catalogue no longer reads a price as stock. `released` and `reserved` are fixture knobs, not SKU
        // columns, so they are taken out before the insert.
        $released = $overrides['released'] ?? 10;
        $reserved = $overrides['reserved'] ?? 0;
        unset($overrides['released'], $overrides['reserved']);
        $id = (string) DB::table('skus')->insertGetId($overrides + ['sku_code' => 'SKU-'.strtoupper(bin2hex(random_bytes(4))),
            'public_id' => (string) Str::ulid(), 'category_id' => $categoryId,
            'name_ar' => $name, 'name_en' => $name, 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'box', 'pack_units' => null,
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => null, 'near_expiry_days' => null,
            'publication_status' => 'published', 'current_price' => '185.00', 'currency' => 'EGP',
            'version' => 1, 'seed_batch' => 'test-batch', 'created_at' => now(), 'updated_at' => now()]);
        if (($overrides['tracking_mode'] ?? 'untracked') !== 'batch') {
            DB::table('stock_balances')->insert(['lot_id' => null, 'sku_id' => $id, 'released_qty' => $released,
                'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => $reserved, 'version' => 1,
                'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_the_facets_count_only_what_the_shop_can_sell(): void
    {
        $category = $this->category('Consumables', true);
        $empty = $this->category('Empty speciality', true);
        $gloves = $this->product($category, 'Gloves');
        // One published and priced, one published with no price, one draft: only the first two rules count.
        $this->sku($category, ['name_en' => 'Gloves A', 'product_group_id' => $gloves,
            'pack_variant' => 'علبة 100 / box of 100']);
        $this->sku($category, ['name_en' => 'Gloves A2', 'product_group_id' => $gloves,
            'pack_variant' => 'علبة 100 / box of 100']);
        $this->sku($category, ['name_en' => 'Gloves B', 'product_group_id' => $gloves, 'current_price' => null]);
        $this->sku($category, ['name_en' => 'Gloves C', 'product_group_id' => $gloves,
            'publication_status' => 'draft']);
        $masks = $this->product($category, 'Masks');
        $this->sku($category, ['name_en' => 'Masks A', 'product_group_id' => $masks,
            'pack_variant' => 'علبة 50 / box of 50']);

        $data = $this->getJson(self::BASE.'/facets')->assertOk()->json('data');
        $row = collect($data['categories'])->firstWhere('id', $category);
        self::assertSame(3, $row['sku_count']);
        self::assertSame(2, $row['product_count']);
        // A speciality that exists and sells nothing says zero rather than disappearing.
        self::assertSame(0, collect($data['categories'])->firstWhere('id', $empty)['sku_count']);
        self::assertSame(0, collect($data['categories'])->firstWhere('id', $empty)['product_count']);
        // The facet is the same set the filter accepts, ordered by how much of the shop is in it.
        self::assertSame([
            ['pack_variant' => 'علبة 100 / box of 100', 'sku_count' => 2],
            ['pack_variant' => 'علبة 50 / box of 50', 'sku_count' => 1],
        ], $data['packs']);
    }

    public function test_a_sku_with_no_product_group_counts_as_its_own_product(): void
    {
        // count(distinct product_group_id) drops a NULL without saying so, which would count codes the grid
        // cannot reach.
        $category = $this->category('Loose codes', true);
        $this->sku($category, ['name_en' => 'Loose A', 'product_group_id' => null]);
        $this->sku($category, ['name_en' => 'Loose B', 'product_group_id' => null]);

        $facets = $this->getJson(self::BASE.'/facets')->assertOk()->json('data');
        $row = collect($facets['categories'])->firstWhere('id', $category);
        self::assertSame(2, $row['sku_count']);
        self::assertSame(2, $row['product_count']);
    }

    public function test_the_listing_filters_by_pack_before_the_page_is_cut(): void
    {
        $category = $this->category('Packs filter', true);
        $this->sku($category, ['name_en' => 'Box of 100', 'pack_variant' => 'علبة 100 / box of 100']);
        $this->sku($category, ['name_en' => 'Box of 50', 'pack_variant' => 'علبة 50 / box of 50']);

        $rows = $this->getJson(self::BASE.'/skus?pack_variant='.rawurlencode('علبة 50 / box of 50'))->assertOk();
        // The total describes the filtered set, which is what makes this a filter rather than a view of
        // the page in hand.
        self::assertSame(1, $rows->json('pagination.total'));
        self::assertSame('Box of 50', $rows->json('data.0.name_en'));
        self::assertSame(0, $this->getJson(self::BASE.'/skus?pack_variant=nobody-sells-this')
            ->assertOk()->json('pagination.total'));
        $this->getJson(self::BASE.'/skus?pack_variant='.str_repeat('a', 181))->assertStatus(422);
    }

    public function test_a_product_carries_the_pack_lines_of_its_published_variants(): void
    {
        $category = $this->category('Packs', true);
        $product = $this->product($category, 'Composite');
        $this->sku($category, ['name_en' => 'Composite A', 'product_group_id' => $product,
            'pack_variant' => 'علبة 100 / box of 100', 'current_price' => '240.00']);
        $this->sku($category, ['name_en' => 'Composite B', 'product_group_id' => $product,
            'pack_variant' => 'علبة 50 / box of 50', 'current_price' => '140.00']);
        $this->sku($category, ['name_en' => 'Composite C', 'product_group_id' => $product,
            'pack_variant' => 'علبة 50 / box of 50', 'current_price' => '140.00']);
        $this->sku($category, ['name_en' => 'Hidden pack', 'product_group_id' => $product,
            'pack_variant' => 'علبة 20 / box of 20', 'publication_status' => 'draft']);

        // The card prints these: both packs, each once, and never the draft variant's.
        $card = $this->getJson(self::BASE.'/products')->assertOk()->json('data.0');
        self::assertSame(['علبة 100 / box of 100', 'علبة 50 / box of 50'], $card['pack_variants']);
        $detail = $this->getJson(self::BASE.'/products/'.$product)->assertOk()->json('data');
        self::assertSame($card['pack_variants'], $detail['pack_variants']);
    }

    public function test_a_published_sku_serves_its_images_and_the_lowest_sort_order_comes_first(): void
    {
        $category = $this->category('Photographed', true);
        $sku = $this->sku($category, ['name_en' => 'Composite', 'current_price' => '240.00']);
        // Insertion order disagrees with sort_order, so a projection leaning on the id cannot pass.
        $late = $this->storedImage($sku, 5, 'second photo');
        $first = $this->storedImage($sku, 1, 'first photo');

        $row = $this->getJson(self::BASE.'/skus/'.$sku)->assertOk()->json('data');
        self::assertSame([$first, $late], array_column($row['images'], 'id'));
        self::assertSame(1, $row['images'][0]['sort_order']);
        self::assertSame('first photo', $row['images'][0]['alt_en']);
        // The exact form the client accepts: a path rooted at the site. A storage key or a
        // scheme-relative path is dropped there without an error, so the form is the assertion.
        self::assertSame('/api/v1/catalog/skus/'.$sku.'/images/'.$first, $row['images'][0]['url']);

        $image = $this->get(self::BASE.'/skus/'.$sku.'/images/'.$first)
            ->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'max-age=300, public')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertNotEmpty($image->getContent());
        $etag = (string) $image->headers->get('ETag');
        self::assertNotSame('', $etag);
        $this->get(self::BASE.'/skus/'.$sku.'/images/'.$first, ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_a_stored_object_that_is_not_an_image_is_not_served(): void
    {
        $category = $this->category('Not pictures', true);
        $sku = $this->sku($category, ['name_en' => 'Broken photo']);
        $media = $this->storedImage($sku, 0, 'broken');
        // The key says .png and the row is a legitimate published image; the bytes are text, which is
        // what a corrupt or hostile object looks like once it is past the upload rules.
        Storage::disk('catalog_private')->put(
            (string) DB::table('sku_media')->where('id', $media)->value('storage_key'),
            'not an image at all');

        $this->get(self::BASE.'/skus/'.$sku.'/images/'.$media)->assertStatus(503);
    }

    public function test_the_image_of_an_unpublished_sku_is_a_404(): void
    {
        $category = $this->category('Hidden pictures', true);
        $draft = $this->sku($category, ['publication_status' => 'draft']);
        $draftImage = $this->storedImage($draft, 0, 'draft photo');
        $disabled = $this->sku($category, ['publication_status' => 'disabled']);
        $disabledImage = $this->storedImage($disabled, 0, 'disabled photo');
        $published = $this->sku($category, ['name_en' => 'Live']);
        $unlinked = $this->storedImage($published, 0, 'removed photo');
        DB::table('sku_media')->where('id', $unlinked)->update(['unlinked_at' => now()]);

        $this->get(self::BASE.'/skus/'.$draft.'/images/'.$draftImage)->assertStatus(404);
        $this->get(self::BASE.'/skus/'.$disabled.'/images/'.$disabledImage)->assertStatus(404);
        $this->get(self::BASE.'/skus/'.$published.'/images/'.$unlinked)->assertStatus(404);
        // A published SKU's image path is not a way to read another SKU's picture.
        $this->get(self::BASE.'/skus/'.$published.'/images/'.$draftImage)->assertStatus(404);
        // And the projection does not advertise what the route refuses: the draft is not a SKU
        // a visitor can see at all.
        $this->getJson(self::BASE.'/skus/'.$draft)->assertStatus(404);
    }

    public function test_a_product_shows_the_images_of_its_published_variants_only(): void
    {
        $category = $this->category('Grouped', true);
        $product = $this->product($category, 'Cement');
        $live = $this->sku($category, ['name_en' => 'Cement A', 'product_group_id' => $product,
            'current_price' => '90.00']);
        $hidden = $this->sku($category, ['name_en' => 'Cement B', 'product_group_id' => $product,
            'publication_status' => 'draft']);
        $liveImage = $this->storedImage($live, 0, 'live photo');
        $hiddenImage = $this->storedImage($hidden, 0, 'hidden photo');

        $card = $this->getJson(self::BASE.'/products')->assertOk()->json('data.0');
        self::assertSame([$liveImage], array_column($card['images'], 'id'));
        self::assertSame('/api/v1/catalog/skus/'.$live.'/images/'.$liveImage, $card['images'][0]['url']);

        $detail = $this->getJson(self::BASE.'/products/'.$product)->assertOk()->json('data');
        self::assertSame([$liveImage], array_column($detail['images'], 'id'));
        self::assertNotContains($hiddenImage, array_column($detail['images'], 'id'));
    }

    private function storedImage(string $skuId, int $sortOrder, string $alt): string
    {
        config(['filesystems.disks.catalog_private.root' => storage_path('framework/testing/catalog-public-media')]);
        Storage::forgetDisk('catalog_private');
        // The profile marker is written into an empty root, so it has to be bound before the first
        // object lands there; a root with a file in it and no marker is refused as unbound (503).
        app(CatalogPrivateStorage::class)->bindProfile();
        $key = 'media/'.Str::random(48).'.png';
        Storage::disk('catalog_private')->put($key, base64_decode(self::PNG));

        return (string) DB::table('sku_media')->insertGetId(['sku_id' => $skuId, 'storage_key' => $key,
            'alt_ar' => null, 'alt_en' => $alt, 'sort_order' => $sortOrder,
            'created_at' => now(), 'updated_at' => now()]);
    }
}
