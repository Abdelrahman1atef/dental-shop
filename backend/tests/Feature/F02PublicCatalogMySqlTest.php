<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The public catalogue: what a visitor sees before they have an account.
 *
 * These routes carry no customer session, so the tests that matter are the ones
 * about what a stranger may see: a published SKU and an active category, and
 * nothing else. An unpublished SKU answers 404 on its own detail rather than
 * 403, because a visitor has no business learning that it exists.
 */
final class F02PublicCatalogMySqlTest extends TestCase
{
    private const BASE = '/api/v1/catalog';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['cache.default' => 'array']);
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

    public function test_an_unpriced_sku_is_visible_but_not_buyable(): void
    {
        $category = $this->category('Bundles', true);
        $this->sku($category, ['name_en' => 'No price yet', 'current_price' => null]);

        $row = $this->getJson(self::BASE.'/skus')->assertOk()->json('data.0');
        self::assertFalse($row['is_purchasable']);
        self::assertSame('ineligible', $row['eligibility_status']);
    }

    public function test_an_unpublished_sku_is_a_404_on_its_own_detail(): void
    {
        $category = $this->category('Hidden', true);
        $draft = $this->sku($category, ['publication_status' => 'draft']);

        $this->getJson(self::BASE.'/skus/'.$draft)->assertStatus(404);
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

    private function category(string $name, bool $active): string
    {
        return (string) DB::table('categories')->insertGetId(['parent_id' => null, 'name_ar' => $name,
            'name_en' => $name, 'regulatory_class' => null, 'active' => $active, 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function sku(string $categoryId, array $overrides = []): string
    {
        $name = $overrides['name_en'] ?? 'Synthetic item';

        return (string) DB::table('skus')->insertGetId($overrides + ['sku_code' => 'SKU-'.strtoupper(bin2hex(random_bytes(4))),
            'public_id' => (string) Str::ulid(), 'category_id' => $categoryId,
            'name_ar' => $name, 'name_en' => $name, 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'box', 'pack_units' => null,
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => null, 'near_expiry_days' => null,
            'publication_status' => 'published', 'current_price' => '185.00', 'currency' => 'EGP',
            'version' => 1, 'seed_batch' => 'test-batch', 'created_at' => now(), 'updated_at' => now()]);
    }
}
