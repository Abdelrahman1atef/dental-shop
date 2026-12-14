<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PreviewCatalog;
use App\Catalog\PreviewProductImage;
use Illuminate\Support\Facades\DB;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The preview catalogue, and the rule it must not bypass.
 *
 * A SKU is only purchasable when it carries `seed_batch`, is published and has a
 * price. These tests run the seeder against the isolated MySQL profile twice, so
 * the second run proves the seed is idempotent, and they check the purchasability
 * predicate on every row it wrote.
 */
final class F02PreviewCatalogMySqlTest extends MySqlCatalogSuiteTestCase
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

        // Eight categories, pinned: the seed opens one per part of the trade it shows, and a seed that
        // quietly grew or lost a category would be a different shop than the one this test describes.
        self::assertSame(8, $created['categories']);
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

        // A couple of dozen products, and the four cases a screen has to handle: sizes, colours, both, and
        // neither. The shapes are asserted rather than the exact list, so adding a product to the seed does
        // not fail this test while losing one of the four cases does.
        self::assertGreaterThanOrEqual(20, DB::table('products')->count());
        $counts = DB::table('skus')->whereNotNull('product_group_id')
            ->selectRaw('product_group_id, COUNT(*) AS variants')->groupBy('product_group_id')
            ->pluck('variants', 'product_group_id')->all();
        foreach ([1, 3, 4] as $shape) {
            self::assertContains($shape, array_map('intval', $counts), 'the seed lost its '.$shape.'-variant case');
        }

        // Every grouped SKU carries one option row per axis, and the axis names
        // come back with it.
        foreach (DB::table('skus')->whereNotNull('product_group_id')->pluck('id') as $skuId) {
            $axes = DB::table('sku_option_values')->where('sku_id', $skuId)->pluck('option_code')->sort()->values()->all();
            self::assertContains(count($axes), [0, 1, 2], 'a SKU has at most one value per axis');
            self::assertSame(count($axes), count(array_unique($axes)));
        }
        // Sizes and colours both exist, and at least one SKU carries two axes, which is the "sizes and
        // colours" case the product page has to render. Other axis kinds are allowed: the catalogue also
        // sells by length and by type, and this test is about the two the screens branch on.
        $codes = DB::table('sku_option_values')->distinct()->pluck('option_code')->all();
        self::assertContains('size', $codes);
        self::assertContains('colour', $codes);
        $twoAxes = DB::table('sku_option_values')->selectRaw('sku_id')->groupBy('sku_id')
            ->havingRaw('COUNT(*) = 2')->get();
        self::assertNotEmpty($twoAxes);
    }

    public function test_every_seeded_product_carries_a_placeholder_picture_that_is_really_an_image(): void
    {
        $created = app(PreviewCatalog::class)->seed();
        self::assertGreaterThanOrEqual(20, $created['images']);

        // Every product, not every SKU: the product page collects the images of its published variants, so a
        // product with one picture on one variant is a product with a picture.
        $products = DB::table('products')->pluck('id');
        foreach ($products as $productId) {
            $images = DB::table('sku_media')->join('skus', 'skus.id', '=', 'sku_media.sku_id')
                ->where('skus.product_group_id', (string) $productId)->whereNull('sku_media.unlinked_at')
                ->pluck('sku_media.storage_key');
            self::assertGreaterThan(0, $images->count(), 'product '.$productId.' has no picture');
            foreach ($images as $key) {
                // The key has to be one the storage layer will serve: a seeded row that points at a file the
                // public route refuses is worse than no row, because the screen shows a broken picture.
                self::assertMatchesRegularExpression('~^media/[A-Za-z0-9]{48}\.png$~', (string) $key);
                [$bytes, $mime] = app(CatalogPrivateStorage::class)->openImage((string) $key);
                self::assertSame('image/png', $mime);
                $size = getimagesizefromstring($bytes);
                self::assertIsArray($size);
                self::assertSame(PreviewProductImage::SIZE, $size[0]);
            }
        }

        // One product carries a gallery, because a product page with a second picture is a case the screen
        // has to render and the seed is the only place it can come from.
        self::assertGreaterThanOrEqual(1, DB::table('sku_media')->selectRaw('sku_id')->groupBy('sku_id')
            ->havingRaw('COUNT(*) > 1')->get()->count(), 'no SKU carries a gallery, so the gallery case is not seeded');
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $first = app(PreviewCatalog::class)->seed();
        $second = app(PreviewCatalog::class)->seed();

        self::assertSame(0, $second['categories']);
        self::assertSame(0, $second['skus']);
        self::assertSame(0, $second['images'], 'a second run must not add a picture to a sku that has one');
        self::assertSame(0, $second['stock_rows'], 'a second run must not reset a stock level the owner changed');
        self::assertSame($first['images'], DB::table('sku_media')->count());
        self::assertSame($first['skus'], $second['existing']);
        self::assertSame($first['skus'], DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)->count());
        self::assertSame(1, DB::table('categories')->where('name_en', 'Dental consumables')->count());
    }

    public function test_every_seeded_sku_belongs_to_the_seeded_category(): void
    {
        app(PreviewCatalog::class)->seed();

        // Every seeded SKU sits in one of the categories the seed opened, and the seed is the only thing
        // that put it there: a SKU in a category nobody seeded would be a product the owner would have to
        // hunt for.
        $seeded = ['Dental consumables', 'Restorative materials', 'Endodontics', 'Impression materials',
            'Infection control', 'Anesthesia', 'Orthodontics', 'Instruments and burs'];
        $ids = DB::table('categories')->whereIn('name_en', $seeded)->pluck('id')->all();
        self::assertCount(count($seeded), $ids);
        self::assertSame(0, DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)
            ->whereNotIn('category_id', $ids)->count());
        self::assertSame(0, DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)
            ->whereNull('current_price')->count());
    }
}
