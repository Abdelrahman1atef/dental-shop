<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Inventory\StockReservationService;
use App\Picking\PickCommandService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

/**
 * F05-API-003: creating a pick from an order's holds.
 *
 * The refusals are the point of the endpoint, so each test supplies the input that has to be refused: an order that
 * already has a pick, a quantity above the hold, and a reservation that belongs to a different order. The happy path
 * asserts the order's state and version move with the pick, because a pick that leaves the order confirmed would let a
 * second pick be created for it.
 */
final class F05PickMySqlTest extends TestCase
{
    private const PASSWORD = 'Synthetic picking owner phrase 2026';

    private string $customerId = '';

    private string $ownerId = '';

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
        app(AdminIdentity::class)->bootstrap('pick-'.Str::lower(Str::random(8)), 'Synthetic Picking Owner', self::PASSWORD);
        $this->ownerId = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        $uid = 'uid-'.Str::random(12);
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(), 'firebase_project_id' => 'synthetic-project',
            'firebase_uid' => $uid, 'email' => Str::lower(Str::random(10)).'@example.test', 'mobile' => '01022322742',
            'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $this->customerId = (string) DB::table('customers')->where('firebase_uid', $uid)->value('id');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_pick_allocates_the_holds_and_moves_the_order_into_picking(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);

        $result = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);

        self::assertSame(201, $result['status']);
        self::assertSame('picking', $result['body']['data']['status']);
        self::assertSame(2, $result['body']['data']['lines'][0]['quantity']);
        self::assertSame('allocated', $result['body']['data']['lines'][0]['status']);
        $order = DB::table('orders')->where('id', $orderId)->first();
        self::assertSame('picking', $order->order_state, 'A pick that leaves the order confirmed lets a second one in.');
        self::assertSame($orderVersion + 1, (int) $order->version);
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.pick_created')->count());
        self::assertSame('completed', DB::table('idempotency_records')->where('operation', 'F05-API-003')->value('state'));
    }

    public function test_a_second_pick_for_one_order_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion);

        // The order is `picking` now, so the version the caller holds is stale as well; the refusal is the state, and
        // the assertion is that no second pick row exists.
        $this->refused($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion + 1,
            'INVALID_STATE_TRANSITION');
        self::assertSame(1, DB::table('picks')->where('order_id', $orderId)->count());
    }

    public function test_a_quantity_above_the_hold_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);

        $this->refused($orderId, [['reservation_id' => $reservationId, 'quantity' => 4]], $orderVersion,
            'ALLOCATION_EXCEEDED');
        self::assertSame(0, DB::table('picks')->where('order_id', $orderId)->count());
        self::assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_another_orders_reservation_reads_as_absent(): void
    {
        [$orderId, , $orderVersion] = $this->order(3);
        [, $foreignReservation] = $this->order(3);

        $this->refused($orderId, [['reservation_id' => $foreignReservation, 'quantity' => 1]], $orderVersion, null, 404);
        self::assertSame(0, DB::table('picks')->where('order_id', $orderId)->count());
    }

    public function test_a_released_hold_cannot_be_picked(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        app(StockReservationService::class)->release($orderId);

        $this->refused($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion,
            'HOLD_EXPIRED');
    }

    public function test_the_same_idempotency_key_replays_instead_of_creating_a_second_pick(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $key = (string) Str::uuid();

        $first = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion, $key);
        $second = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion, $key);

        self::assertSame($first['body']['data']['id'], $second['body']['data']['id']);
        self::assertSame(1, DB::table('picks')->where('order_id', $orderId)->count());
    }

    public function test_a_second_request_with_the_same_key_while_one_is_running_is_not_a_state_conflict(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $key = (string) Str::uuid();
        // The state a request that is still running leaves behind: the record exists and is not completed yet. The
        // answer has to be "your other request is still running", not the state conflict a hand-rolled check gives,
        // because the order is confirmed and the caller would be told the wrong thing about why it was refused.
        // The hash is the guard's own, computed the same way it computes it, so this row is a genuine in-flight record
        // for this request rather than a row that only looks like one.
        $hash = hash('sha256', json_encode(['F05-API-003', ['input' => ['order_id' => $orderId,
            'items' => [['reservation_id' => $reservationId, 'quantity' => 1]]],
            'etag' => '"order-'.$orderId.'-v'.$orderVersion.'"']], JSON_THROW_ON_ERROR));
        DB::table('idempotency_records')->insert(['actor_scope' => 'admin:'.$this->ownerId, 'operation' => 'F05-API-003',
            'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing',
            'created_at' => now(), 'updated_at' => now()]);

        $this->refused($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion,
            'REQUEST_IN_PROGRESS', 409, $key);
        self::assertSame(0, DB::table('picks')->where('order_id', $orderId)->count());
    }

    /**
     * @param  list<array{reservation_id: string, quantity: int}>  $items
     * @return array{body: array, status: int, etag: string, location: string}
     */
    private function create(string $orderId, array $items, int $orderVersion, ?string $key = null): array
    {
        return app(PickCommandService::class)->create(['order_id' => $orderId, 'items' => $items],
            '"order-'.$orderId.'-v'.$orderVersion.'"', $key ?? (string) Str::uuid(), $this->ownerId, '');
    }

    /** @param list<array{reservation_id: string, quantity: int}> $items */
    private function refused(string $orderId, array $items, int $orderVersion, ?string $code, int $status = 409,
        ?string $key = null): void
    {
        try {
            $this->create($orderId, $items, $orderVersion, $key);
            self::fail('The request was expected to be refused with '.($code ?? (string) $status).'.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            // A coded refusal answers with the S02 envelope; a plain 404 from `abort_unless` carries no code, which is
            // why the code is only asserted where one was named.
            if ($refusal instanceof HttpResponseException) {
                self::assertSame($status, $refusal->getResponse()->getStatusCode());
                if ($code !== null) {
                    self::assertSame($code, $refusal->getResponse()->getData(true)['code'] ?? null);
                }
            } else {
                self::assertSame($status, $refusal->getStatusCode());
                self::assertNull($code, 'A plain HTTP exception carries no error code to assert.');
            }
        }
    }

    /** @return array{0: string, 1: string, 2: int} order id, reservation id and the order version a caller holds */
    private function order(int $quantity): array
    {
        $now = Carbon::now();
        // Ids are read back by a value this fixture just wrote rather than taken from `insertGetId`, because a nested
        // transaction with a schema probe inside it can leave the connection's last-insert id unusable, and a fixture
        // that depends on it fails in a way that looks like a product bug.
        $categoryName = 'Category-'.Str::upper(Str::random(10));
        DB::table('categories')->insert(['name_ar' => 'تصنيف', 'name_en' => $categoryName,
            'active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $categoryId = (string) DB::table('categories')->where('name_en', $categoryName)->value('id');
        $skuCode = 'SKU-'.Str::upper(Str::random(8));
        DB::table('skus')->insert(['category_id' => $categoryId, 'sku_code' => $skuCode,
            'public_id' => (string) Str::ulid(), 'name_ar' => 'منتج', 'name_en' => 'Product',
            'pack_variant' => 'box', 'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => 'published', 'current_price' => '100.00', 'currency' => 'EGP', 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $sku = (string) DB::table('skus')->where('sku_code', $skuCode)->value('id');
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $sku,
            'lot_id' => null, 'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 0,
            'version' => 1]);
        DB::table('carts')->insert(['created_at' => $now, 'updated_at' => $now,
            'customer_id' => $this->customerId, 'state' => 'ordered', 'version' => 1]);
        $cartId = (string) DB::table('carts')->where('customer_id', $this->customerId)->orderByDesc('id')->value('id');
        $orderNumber = 'ORD-'.strtoupper((string) Str::ulid());
        DB::table('orders')->insert(['created_at' => $now, 'updated_at' => $now, 'order_number' => $orderNumber,
            'public_id' => (string) Str::ulid(), 'customer_id' => $this->customerId, 'cart_id' => $cartId,
            'payment_method' => 'online', 'order_state' => 'confirmed', 'payment_state' => 'paid',
            'delivery_state' => 'not_dispatched', 'subtotal' => '200.00', 'discount_total' => '0.00',
            'grand_total' => '200.00', 'currency' => 'EGP', 'price_assent_hash' => hash('sha256', 'synthetic'),
            'price_assented_at' => $now, 'current_revision' => 1, 'version' => 1]);
        $orderId = (string) DB::table('orders')->where('order_number', $orderNumber)->value('id');
        $lineKey = (string) Str::ulid();
        DB::table('order_lines')->insert(['created_at' => $now, 'order_id' => $orderId, 'sku_id' => $sku,
            'line_key' => $lineKey, 'revision' => 1, 'sku_code_snapshot' => 'SKU', 'name_ar_snapshot' => 'منتج',
            'name_en_snapshot' => 'Product', 'pack_snapshot' => 'box', 'quantity' => $quantity,
            'unit_price' => '100.00', 'discount_amount' => '0.00', 'line_total' => '200.00']);
        $lineId = (string) DB::table('order_lines')->where('line_key', $lineKey)->value('id');
        app(StockReservationService::class)->reserve($orderId, [
            ['order_line_id' => $lineId, 'sku_id' => $sku, 'quantity' => $quantity],
        ], $now->copy()->addMinutes(15)->toDateTimeString());
        $reservationId = (string) DB::table('reservations')->where('order_id', $orderId)->value('id');

        return [$orderId, $reservationId, 1];
    }
}
