<?php

namespace Tests\Feature;

use App\Catalog\PreviewCatalog;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The preview catalogue, and the rule it must not bypass.
 *
 * A SKU is only purchasable when it carries `seed_batch`, is published and has a
 * price. These tests run the seeder against the isolated MySQL profile twice, so
 * the second run proves the seed is idempotent, and they check the purchasability
 * predicate on every row it wrote.
 */
final class F02PreviewCatalogMySqlTest extends TestCase
{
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

    public function test_the_seed_writes_a_purchasable_catalogue(): void
    {
        $created = app(PreviewCatalog::class)->seed();

        self::assertSame(1, $created['categories']);
        self::assertGreaterThan(0, $created['skus']);

        $skus = DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)->get();
        self::assertCount($created['skus'], $skus);
        foreach ($skus as $sku) {
            self::assertSame('published', $sku->publication_status, $sku->sku_code.' must be published');
            self::assertNotNull($sku->current_price, $sku->sku_code.' must carry a price');
            // A published, purchasable row at 0.00 is a free product in the shop, and the seed used to
            // produce one whenever a combination carried no price on any axis. The seed now stops
            // instead, and this is the assertion that notices if a spec ever reintroduces a zero.
            self::assertGreaterThan(0.0, (float) $sku->current_price, $sku->sku_code.' must cost something');
            self::assertSame('EGP', $sku->currency);
            self::assertNotNull($sku->seed_batch, $sku->sku_code.' must carry the seed marker, or it is not purchasable');
        }
    }

    public function test_the_seed_shows_every_variant_case(): void
    {
        app(PreviewCatalog::class)->seed();

        // Four products, and the four cases a screen has to handle: sizes,
        // colours, both, and neither.
        self::assertSame(4, DB::table('products')->count());
        $counts = DB::table('skus')->whereNotNull('product_group_id')
            ->selectRaw('product_group_id, COUNT(*) AS variants')->groupBy('product_group_id')
            ->pluck('variants', 'product_group_id')->sort()->values()->all();
        self::assertSame([1, 3, 3, 4], $counts);

        // Every grouped SKU carries one option row per axis, and the axis names
        // come back with it.
        foreach (DB::table('skus')->whereNotNull('product_group_id')->pluck('id') as $skuId) {
            $axes = DB::table('sku_option_values')->where('sku_id', $skuId)->pluck('option_code')->sort()->values()->all();
            self::assertContains(count($axes), [0, 1, 2], 'a SKU has at most one value per axis');
            self::assertSame(count($axes), count(array_unique($axes)));
        }
        // Both option kinds exist, and at least one SKU carries two axes, which
        // is the "sizes and colours" case the product page has to render.
        self::assertSame(['colour', 'size'], DB::table('sku_option_values')->distinct()
            ->orderBy('option_code')->pluck('option_code')->all());
        $twoAxes = DB::table('sku_option_values')->selectRaw('sku_id')->groupBy('sku_id')
            ->havingRaw('COUNT(*) = 2')->get();
        self::assertNotEmpty($twoAxes);
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $first = app(PreviewCatalog::class)->seed();
        $second = app(PreviewCatalog::class)->seed();

        self::assertSame(0, $second['categories']);
        self::assertSame(0, $second['skus']);
        self::assertSame($first['skus'], $second['existing']);
        self::assertSame($first['skus'], DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)->count());
        self::assertSame(1, DB::table('categories')->where('name_en', 'Dental consumables')->count());
    }

    public function test_every_seeded_sku_belongs_to_the_seeded_category(): void
    {
        app(PreviewCatalog::class)->seed();

        $categoryId = DB::table('categories')->where('name_en', 'Dental consumables')->value('id');
        self::assertNotNull($categoryId);
        self::assertSame(0, DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)
            ->where('category_id', '!=', $categoryId)->count());
        self::assertSame(0, DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)
            ->whereNull('current_price')->count());
    }
}
