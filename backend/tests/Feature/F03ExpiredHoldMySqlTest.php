<?php

namespace Tests\Feature;

use App\Inventory\StockReservationService;
use App\Orders\ExpiredHoldRelease;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The sweep that lets a hold lapse, against the isolated MySQL profile.
 *
 * The rule is DR-F06-DEPLETION-001: a window that has passed is not an expired hold. It releases only when the window
 * has passed, nothing is paid and nothing claims to be, and no verification is pending. Everything here is about the
 * difference between those two sentences.
 */
final class F03ExpiredHoldMySqlTest extends MySqlCatalogSuiteTestCase
{
    private string $customerId = '';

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
        $this->customerId = (string) DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'uid-'.Str::random(12),
            'email' => Str::lower(Str::random(10)).'@example.test', 'mobile' => '01022322742',
            'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_an_unpaid_hold_past_its_window_is_released_and_the_order_is_left_alone(): void
    {
        [$orderId] = $this->order('unpaid', expiresInMinutes: -1);

        $result = app(ExpiredHoldRelease::class)->run();

        self::assertSame(1, $result['released']);
        self::assertSame(0, $result['held']);
        self::assertSame('released', DB::table('reservations')->where('order_id', $orderId)->value('status'));
        self::assertSame(0, (int) DB::table('stock_balances')->where('sku_id', $this->sku)->value('reserved_qty'));
        // Still awaiting payment and still cancellable: the sweep releases stock, it does not decide the order.
        $order = DB::table('orders')->where('id', $orderId)->first();
        self::assertSame('created', $order->order_state);
        self::assertSame('unpaid', $order->payment_state);
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.hold_expired')->count());
    }

    public function test_a_hold_with_a_claim_waiting_for_the_owner_keeps_its_stock(): void
    {
        // The buyer has paid and the shop has not looked yet. Releasing this would sell an item twice.
        [$orderId] = $this->order('unpaid', expiresInMinutes: -1);
        DB::table('order_payment_proofs')->insert(['created_at' => now(), 'order_id' => $orderId,
            'storage_key' => 'proofs/'.Str::random(20).'.png', 'sha256' => hash('sha256', 'synthetic'),
            'mime_type' => 'image/png', 'byte_size' => 68, 'original_name' => 'receipt.png',
            'uploaded_by_customer_id' => $this->customerId]);

        $result = app(ExpiredHoldRelease::class)->run();

        self::assertSame(0, $result['released']);
        self::assertSame(1, $result['held']);
        self::assertSame('held', DB::table('reservations')->where('order_id', $orderId)->value('status'));
        self::assertSame(0, DB::table('audit_events')->where('event_type', 'orders.hold_expired')->count());
    }

    public function test_a_paid_order_keeps_its_stock_past_the_window(): void
    {
        [$orderId] = $this->order('paid', expiresInMinutes: -1);

        $result = app(ExpiredHoldRelease::class)->run();

        self::assertSame(0, $result['released']);
        self::assertSame('held', DB::table('reservations')->where('order_id', $orderId)->value('status'));
    }

    public function test_a_hold_inside_its_window_is_untouched(): void
    {
        [$orderId] = $this->order('unpaid', expiresInMinutes: 5);

        $result = app(ExpiredHoldRelease::class)->run();

        self::assertSame(0, $result['released']);
        self::assertSame(0, $result['held']);
        self::assertSame('held', DB::table('reservations')->where('order_id', $orderId)->value('status'));
    }

    private string $sku = '';

    /** @return array{0:string,1:string} order id and reservation id */
    private function order(string $paymentState, int $expiresInMinutes): array
    {
        $now = Carbon::now();
        $categoryId = (string) DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->sku = (string) DB::table('skus')->insertGetId(['category_id' => $categoryId,
            'sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'publication_status' => 'published', 'current_price' => '100.00',
            'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $this->sku,
            'lot_id' => null, 'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 0,
            'version' => 1]);
        $cartId = (string) DB::table('carts')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'customer_id' => $this->customerId, 'state' => 'ordered', 'version' => 1]);
        $orderId = (string) DB::table('orders')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'order_number' => 'ORD-'.strtoupper((string) Str::ulid()), 'public_id' => (string) Str::ulid(),
            'customer_id' => $this->customerId, 'cart_id' => $cartId, 'payment_method' => 'online',
            'order_state' => 'created',
            'payment_state' => $paymentState, 'delivery_state' => 'not_dispatched', 'subtotal' => '200.00',
            'discount_total' => '0.00', 'grand_total' => '200.00', 'currency' => 'EGP',
            'price_assent_hash' => hash('sha256', 'synthetic'), 'price_assented_at' => $now,
            'current_revision' => 1, 'version' => 1]);
        $lineId = (string) DB::table('order_lines')->insertGetId(['created_at' => $now, 'order_id' => $orderId,
            'sku_id' => $this->sku, 'line_key' => (string) Str::ulid(), 'revision' => 1,
            'sku_code_snapshot' => 'SKU', 'name_ar_snapshot' => 'منتج', 'name_en_snapshot' => 'Product',
            'pack_snapshot' => 'box', 'quantity' => 2, 'unit_price' => '100.00', 'discount_amount' => '0.00',
            'line_total' => '200.00']);

        app(StockReservationService::class)->reserve($orderId, [
            ['order_line_id' => $lineId, 'sku_id' => $this->sku, 'quantity' => 2],
        ], $now->copy()->addMinutes($expiresInMinutes)->toDateTimeString());
        $reservationId = (string) DB::table('reservations')->where('order_id', $orderId)->value('id');

        return [$orderId, $reservationId];
    }
}
