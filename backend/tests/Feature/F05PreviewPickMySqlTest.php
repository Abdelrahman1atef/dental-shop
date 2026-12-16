<?php

namespace Tests\Feature;

use App\Catalog\PreviewCatalog;
use App\Identity\AdminIdentity;
use App\Picking\PreviewPick;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\MySqlSuiteTestCase;

/**
 * #271: the preview pick the admin capture photographs.
 *
 * The seed exists so the picking screen can be photographed with a pick on it, and the thing it must not do is
 * write a pick the API would refuse. The pick is created through `PickCommandService`, so these tests pin the state
 * that call leaves behind - the order's state, the lines, the holds - rather than the rows this class inserts, and
 * the audit event is what proves the seed went through the same door the admin surface uses.
 */
final class F05PreviewPickMySqlTest extends MySqlSuiteTestCase
{
    private const PASSWORD = 'Synthetic preview pick owner phrase 2026';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        app(AdminIdentity::class)->bootstrap('preview-pick-'.Str::lower(Str::random(8)),
            'Synthetic Preview Pick Owner', self::PASSWORD);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_seed_writes_a_confirmed_order_and_the_pick_the_service_makes(): void
    {
        $this->catalogue(2);

        $result = app(PreviewPick::class)->seed();

        self::assertTrue($result['created']);
        $order = DB::table('orders')->where('id', $result['order_id'])->first();
        self::assertSame(PreviewPick::SEED_BATCH, $order->seed_batch);
        // The pick moved the order out of `confirmed`, which is the only state PickCommandService accepts.
        self::assertSame('picking', $order->order_state);
        self::assertSame('cod', $order->payment_method);
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.pick_created')->count());

        $pick = DB::table('picks')->where('id', $result['pick_id'])->first();
        self::assertNotNull($pick);
        self::assertSame('picking', $pick->status);
        self::assertSame((string) $order->id, (string) $pick->order_id);

        // Two lines carrying different quantities: the detail view's unit list is what the frame exists to show.
        $lines = DB::table('pick_pack_lines')->where('pick_id', $pick->id)->orderByDesc('quantity')->get();
        self::assertSame([2, 1], $lines->map(fn (object $line): int => (int) $line->quantity)->all());
        self::assertSame(['allocated', 'allocated'],
            $lines->map(fn (object $line): string => (string) $line->status)->all());

        // A confirmed cash order holds its stock with no timer (DR-GAP14-COD-001): a window on an order already
        // being picked would be a deadline nothing is waiting for.
        $holds = DB::table('reservations')->where('order_id', $order->id)->orderBy('id')->get();
        self::assertCount(2, $holds);
        self::assertSame([null, null], $holds->map(fn (object $hold): mixed => $hold->expires_at)->all());
        self::assertSame(['held', 'held'], $holds->map(fn (object $hold): string => (string) $hold->status)->all());
    }

    public function test_a_second_run_adds_nothing(): void
    {
        $this->catalogue(2);

        $first = app(PreviewPick::class)->seed();
        $second = app(PreviewPick::class)->seed();

        self::assertFalse($second['created']);
        self::assertSame($first['order_id'], $second['order_id']);
        self::assertSame($first['pick_id'], $second['pick_id']);
        self::assertSame(1, DB::table('orders')->where('seed_batch', PreviewPick::SEED_BATCH)->count());
        self::assertSame(1, DB::table('picks')->count());
        self::assertSame(2, DB::table('reservations')->count());
    }

    public function test_it_refuses_instead_of_writing_an_order_it_cannot_pick(): void
    {
        // No catalogue: the SKUs it would sell are not there, and an order without them is a row the picking screen
        // would read as a sale that never happened.
        try {
            app(PreviewPick::class)->seed();
            self::fail('The seed wrote an order with nothing to pick.');
        } catch (RuntimeException $error) {
            self::assertSame('The preview catalogue has nothing to pick: run catalog:seed-preview first.',
                $error->getMessage());
        }

        self::assertSame(0, DB::table('orders')->count());
        self::assertSame(0, DB::table('carts')->count());
    }

    /**
     * The catalogue the seed reads: published SKUs carrying the preview batch, each with an aggregate stock row.
     *
     * Written here rather than by running the real catalogue seed, because what the pick seed depends on is exactly
     * these two facts - a seeded published SKU, and units on the shelf - and a fixture that ran the whole catalogue
     * would be asserting the catalogue's contents through the pick.
     */
    private function catalogue(int $count): void
    {
        $now = Carbon::now();
        $categoryName = 'Preview-'.Str::upper(Str::random(8));
        DB::table('categories')->insert(['name_ar' => 'تصنيف', 'name_en' => $categoryName, 'active' => true,
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $categoryId = (string) DB::table('categories')->where('name_en', $categoryName)->value('id');

        for ($index = 0; $index < $count; $index++) {
            $code = 'GLV-PREVIEW-'.$index;
            DB::table('skus')->insert(['category_id' => $categoryId, 'sku_code' => $code,
                'public_id' => (string) Str::ulid(), 'name_ar' => 'منتج', 'name_en' => 'Preview product '.$index,
                'pack_variant' => 'box', 'tracking_mode' => 'untracked', 'expiry_required' => false,
                'publication_status' => 'published', 'seed_batch' => PreviewCatalog::SEED_BATCH,
                'current_price' => '100.00', 'currency' => 'EGP', 'version' => 1,
                'created_at' => $now, 'updated_at' => $now]);
            $skuId = (string) DB::table('skus')->where('sku_code', $code)->value('id');
            DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $skuId,
                'lot_id' => null, 'released_qty' => 5, 'quarantine_qty' => 0, 'blocked_qty' => 0,
                'reserved_qty' => 0, 'version' => 1]);
        }
    }
}
