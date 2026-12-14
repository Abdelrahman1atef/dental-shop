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
use Tests\MySqlSuiteTestCase;

/**
 * F05-API-003: creating a pick from an order's holds.
 *
 * The refusals are the point of the endpoint, so each test supplies the input that has to be refused: an order that
 * already has a pick, a quantity above the hold, and a reservation that belongs to a different order. The happy path
 * asserts the order's state and version move with the pick, because a pick that leaves the order confirmed would let a
 * second pick be created for it.
 */
final class F05PickMySqlTest extends MySqlSuiteTestCase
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

    public function test_an_exception_pauses_the_pick_and_a_reversal_lifts_it(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        $lineId = $pick['body']['data']['lines'][0]['pick_pack_line_id'];

        $paused = app(PickCommandService::class)->recordException(['pick_id' => $pickId, 'reservation_id' => $reservationId,
            'reason' => 'short lot', 'evidence_id' => null], $pick['etag'], (string) Str::uuid(), $this->ownerId, '');

        self::assertSame(200, $paused['status']);
        self::assertSame('exception', $paused['body']['data']['status']);
        self::assertSame('short lot', $paused['body']['data']['exceptions'][0]['reason']);
        self::assertSame(1, DB::table('picks')->where('id', $pickId)->where('status', 'exception')->count());

        // Giving up the line removes the thing the exception was about, so the pause has nothing left to hold and the
        // pick returns to `picking`. A pick stuck in `exception` with nothing to fix is a pick nobody can finish.
        $lifted = app(PickCommandService::class)->reverse(['pick_id' => $pickId, 'pick_pack_line_id' => $lineId,
            'reason' => 'wrong lot', 'evidence_id' => null], $paused['etag'], (string) Str::uuid(), $this->ownerId, '');

        self::assertSame(200, $lifted['status']);
        self::assertSame('picking', $lifted['body']['data']['status']);
        self::assertSame('reversed', $lifted['body']['data']['lines'][0]['status']);
        self::assertSame('wrong lot', DB::table('pick_pack_lines')->where('id', $lineId)->value('reversal_reason'));
        self::assertSame(1, DB::table('pick_reversals')->where('pick_pack_line_id', $lineId)->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.line_reversed')->count());
    }

    public function test_a_second_allocation_replaces_the_first_and_is_measured_against_the_hold(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 1]], $orderVersion);
        $pickId = $pick['body']['data']['id'];

        // One unit of the three is allocated. A replacement for all three is a replacement, not an addition: the
        // generated effective key allows one allocated line per reservation, so the ceiling is the hold itself. A check
        // that added what was already allocated would refuse this, which is the mistake the reviewer retracted.
        $replaced = app(PickCommandService::class)->allocate(['pick_id' => $pickId,
            'items' => [['reservation_id' => $reservationId, 'quantity' => 3]]], $pick['etag'],
            (string) Str::uuid(), $this->ownerId, '');

        self::assertSame(200, $replaced['status']);
        $effective = array_values(array_filter($replaced['body']['data']['lines'],
            static fn (array $line): bool => $line['status'] === 'allocated'));
        self::assertCount(1, $effective);
        self::assertSame(3, $effective[0]['quantity']);
        self::assertSame(1, DB::table('pick_pack_lines')->where('pick_id', $pickId)->where('status', 'allocated')->count());

        // Above the hold it is refused, and the refusal names the quantity rather than a duplicate key.
        try {
            app(PickCommandService::class)->allocate(['pick_id' => $pickId,
                'items' => [['reservation_id' => $reservationId, 'quantity' => 4]]], $replaced['etag'],
                (string) Str::uuid(), $this->ownerId, '');
            self::fail('An allocation above the hold must be refused.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(409, $refusal->getResponse()->getStatusCode());
            self::assertSame('ALLOCATION_EXCEEDED', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(3, (int) DB::table('pick_pack_lines')->where('pick_id', $pickId)
            ->where('status', 'allocated')->value('quantity'));
    }

    public function test_a_second_exception_on_one_line_is_refused_by_the_key(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        $lineId = $pick['body']['data']['lines'][0]['pick_pack_line_id'];
        $first = app(PickCommandService::class)->recordException(['pick_id' => $pickId,
            'reservation_id' => $reservationId, 'reason' => 'short lot', 'evidence_id' => null], $pick['etag'],
            (string) Str::uuid(), $this->ownerId, '');

        // The key is built from the line, so the second attempt collides instead of quietly inserting a second row. A
        // random UUID would have made the unique index unfirable and this guard decoration.
        try {
            app(PickCommandService::class)->recordException(['pick_id' => $pickId,
                'reservation_id' => $reservationId, 'reason' => 'short lot again', 'evidence_id' => null],
                $first['etag'], (string) Str::uuid(), $this->ownerId, '');
            self::fail('A second exception on the same line must be refused.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(409, $refusal->getResponse()->getStatusCode());
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(1, DB::table('pick_exceptions')->where('pick_pack_line_id', $lineId)->count());
    }

    public function test_an_unknown_evidence_id_is_a_validation_refusal(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);

        // A foreign key would answer this with a 500 for what is a missing input. It is a validation refusal with the
        // S02 envelope, which is what the design document's refusal table names for a missing or unstaged evidence id.
        try {
            app(PickCommandService::class)->recordException(['pick_id' => $pick['body']['data']['id'],
                'reservation_id' => $reservationId, 'reason' => 'short lot', 'evidence_id' => '999999999'],
                $pick['etag'], (string) Str::uuid(), $this->ownerId, '');
            self::fail('An unknown evidence id must not reach the foreign key.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(422, $refusal->getResponse()->getStatusCode());
            self::assertSame('VALIDATION_ERROR', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('pick_exceptions')->count());
    }

    public function test_an_exception_on_a_handed_over_pick_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        DB::table('picks')->where('id', $pickId)->update(['status' => 'validated', 'validated_at' => now()]);
        $etag = '"v'.DB::table('picks')->where('id', $pickId)->value('version').'-pick-'.$pickId.'-v1"';

        // Without this guard the pick would say `exception` while still carrying `validated_at`, and a reversal would
        // then carry it back to `picking`: a handed-over order being picked again.
        try {
            app(PickCommandService::class)->recordException(['pick_id' => $pickId, 'reservation_id' => $reservationId,
                'reason' => 'found later', 'evidence_id' => null], $etag, (string) Str::uuid(), $this->ownerId, '');
            self::fail('A handed-over pick must not be pausable.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('pick_exceptions')->count());
        self::assertSame('validated', DB::table('picks')->where('id', $pickId)->value('status'));
    }

    public function test_a_reversal_after_handover_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        $lineId = $pick['body']['data']['lines'][0]['pick_pack_line_id'];
        // The state a validated pick is in: the order has left the shop, so a line cannot be given back. The version is
        // read back rather than assumed, because the create already moved it once.
        DB::table('picks')->where('id', $pickId)->update(['status' => 'validated']);
        $etag = '"v'.DB::table('picks')->where('id', $pickId)->value('version').'-pick-'.$pickId.'-v1"';

        try {
            app(PickCommandService::class)->reverse(['pick_id' => $pickId, 'pick_pack_line_id' => $lineId,
                'reason' => 'too late', 'evidence_id' => null], $etag, (string) Str::uuid(), $this->ownerId, '');
            self::fail('A reversal after validation must be refused.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame('allocated', DB::table('pick_pack_lines')->where('id', $lineId)->value('status'));
        self::assertSame(0, DB::table('pick_reversals')->count());
    }

    /**
     * @param  list<array{reservation_id: string, quantity: int}>  $items
     * @return array{body: array, status: int, etag: string, location: string}
     */
    public function test_a_pick_paused_after_packing_can_be_packed_again(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 3]], $orderVersion);
        $pickId = $pick['body']['data']['id'];

        $packed = app(PickCommandService::class)->pack(['pick_id' => $pickId], $pick['etag'],
            (string) Str::uuid(), $this->ownerId, '');
        self::assertSame(200, $packed['status']);
        self::assertSame('packed', $packed['body']['data']['status']);
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'));

        // A problem recorded on a packed pick pauses it and leaves the order packed. Without the widened guard the
        // order could never be packed again: never packed, never validated, never dispatched.
        $paused = app(PickCommandService::class)->recordException(['pick_id' => $pickId, 'reservation_id' => $reservationId,
            'reason' => 'box damaged', 'evidence_id' => null], $packed['etag'], (string) Str::uuid(), $this->ownerId, '');
        self::assertSame('exception', $paused['body']['data']['status']);
        $lifted = app(PickCommandService::class)->reverse(['pick_id' => $pickId,
            'pick_pack_line_id' => $pick['body']['data']['lines'][0]['pick_pack_line_id'], 'reason' => 'wrong box',
            'evidence_id' => null], $paused['etag'], (string) Str::uuid(), $this->ownerId, '');
        self::assertSame('picking', $lifted['body']['data']['status']);

        $reallocated = app(PickCommandService::class)->allocate(['pick_id' => $pickId,
            'items' => [['reservation_id' => $reservationId, 'quantity' => 3]]], $lifted['etag'],
            (string) Str::uuid(), $this->ownerId, '');
        $again = app(PickCommandService::class)->pack(['pick_id' => $pickId], $reallocated['etag'],
            (string) Str::uuid(), $this->ownerId, '');

        self::assertSame(200, $again['status']);
        self::assertSame('packed', $again['body']['data']['status']);
        self::assertSame(2, DB::table('audit_events')->where('event_type', 'picking.pick_packed')->count());
    }

    public function test_pack_refuses_every_order_state_that_is_not_picking_or_packed(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 3]], $orderVersion);
        $pickId = $pick['body']['data']['id'];

        // The pick is complete, so only the order's state can refuse it. These are every value of the schema's enum
        // except the two the guard accepts, which is what stops a future widening of that list from passing quietly.
        $refused = ['created', 'awaiting_payment', 'confirmed', 'handed_to_carrier', 'delivered', 'cancelled',
            'return_to_sender', 'return_in_progress', 'closed', 'exception'];
        foreach ($refused as $state) {
            DB::table('orders')->where('id', $orderId)->update(['order_state' => $state]);
            try {
                app(PickCommandService::class)->pack(['pick_id' => $pickId], $pick['etag'],
                    (string) Str::uuid(), $this->ownerId, '');
                self::fail('An order in '.$state.' must not pack.');
            } catch (HttpResponseException|HttpExceptionInterface $refusal) {
                self::assertInstanceOf(HttpResponseException::class, $refusal, $state);
                self::assertSame(409, $refusal->getResponse()->getStatusCode(), $state);
                self::assertSame('INVALID_STATE_TRANSITION',
                    $refusal->getResponse()->getData(true)['code'] ?? null, $state);
            }
        }
        // Nothing was written by any of them: the pick is where it started.
        self::assertSame('picking', DB::table('picks')->where('id', $pickId)->value('status'));
        self::assertSame(0, DB::table('audit_events')->where('event_type', 'picking.pick_packed')->count());
    }

    public function test_validation_refuses_a_packed_pick_whose_line_was_given_up(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 3]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        $packed = app(PickCommandService::class)->pack(['pick_id' => $pickId], $pick['etag'],
            (string) Str::uuid(), $this->ownerId, '');
        $givenUp = app(PickCommandService::class)->reverse(['pick_id' => $pickId,
            'pick_pack_line_id' => $pick['body']['data']['lines'][0]['pick_pack_line_id'], 'reason' => 'wrong box',
            'evidence_id' => null], $packed['etag'], (string) Str::uuid(), $this->ownerId, '');
        self::assertSame('packed', $givenUp['body']['data']['status']);

        // A packed pick that has since lost its allocation is not complete, and validating it would hand dispatch a
        // pick whose quantities do not match its holds.
        try {
            app(PickCommandService::class)->validatePick(['pick_id' => $pickId, 'reason' => 'checked',
                'evidence_id' => null], $givenUp['etag'], (string) Str::uuid(), $this->ownerId, '');
            self::fail('A packed pick without its allocation must not validate.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame('packed', DB::table('picks')->where('id', $pickId)->value('status'));
    }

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
