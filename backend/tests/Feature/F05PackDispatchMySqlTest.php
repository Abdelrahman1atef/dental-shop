<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Inventory\StockReservationService;
use App\Picking\PickCommandService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\MySqlSuiteTestCase;

/**
 * F05-API-007, 008 and 009: pack, validate, and dispatch that takes the units off the shelf.
 *
 * The dispatch tests are the point of this file: one proves the counters move exactly once, one proves that an ordinary
 * order handed over after its hold window still dispatches, and one proves that a hold the sweep released is refused
 * rather than consumed twice.
 */
final class F05PackDispatchMySqlTest extends MySqlSuiteTestCase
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

    public function test_pack_moves_the_pick_and_the_order_and_validate_records_the_reason(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 3]], $orderVersion);
        $pickId = $pick['body']['data']['id'];

        $packed = app(PickCommandService::class)->pack(['pick_id' => $pickId], $pick['etag'], (string) Str::uuid(),
            $this->ownerId, '');

        self::assertSame(200, $packed['status']);
        self::assertSame('packed', $packed['body']['data']['status']);
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'));

        $validated = app(PickCommandService::class)->validatePick(['pick_id' => $pickId, 'reason' => 'box checked',
            'evidence_id' => null], $packed['etag'], (string) Str::uuid(), $this->ownerId, '');

        self::assertSame(200, $validated['status']);
        self::assertSame('validated', $validated['body']['data']['status']);
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'),
            'The order stays packed: the approved order states have no validated, and the pick revision carries it.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'picking.pick_validated')->count());
    }

    public function test_a_pick_that_does_not_cover_its_hold_cannot_be_packed(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        // Two of the three units: the box would claim a completeness it does not have.
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 2]], $orderVersion);

        try {
            app(PickCommandService::class)->pack(['pick_id' => $pick['body']['data']['id']], $pick['etag'],
                (string) Str::uuid(), $this->ownerId, '');
            self::fail('A pick that leaves a unit of its hold behind must not pack.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame('picking', DB::table('picks')->where('id', $pick['body']['data']['id'])->value('status'));
    }

    public function test_dispatch_consumes_the_hold_and_takes_the_units_off_the_shelf(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [$pickId, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        $before = (int) DB::table('stock_balances')->where('sku_id', DB::table('reservations')->where('id', $reservationId)->value('sku_id'))->value('released_qty');

        $session = $this->adminSession($this->ownerId);
        $result = app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
            'carrier_reference' => 'AWB-1', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
            'evidence_id' => $this->staged($this->ownerId, $session)], $orderTag, (string) Str::uuid(), $this->ownerId,
            '', $session);

        self::assertSame(200, $result['status']);
        self::assertSame('aramex', $result['body']['data']['carrier_code']);
        self::assertSame('consumed', DB::table('reservations')->where('id', $reservationId)->value('status'));
        self::assertNotNull(DB::table('reservations')->where('id', $reservationId)->value('consumed_at'));
        $after = (int) DB::table('stock_balances')->where('sku_id', DB::table('reservations')->where('id', $reservationId)->value('sku_id'))->value('released_qty');
        self::assertSame($before - 3, $after, 'A dispatch that leaves the counter alone never took the units off the shelf.');
        self::assertSame(1, DB::table('stock_movements')->where('movement_type', 'dispatch_handover')->count());
        self::assertSame(-3, (int) DB::table('stock_movements')->where('movement_type', 'dispatch_handover')->value('released_delta'));
        self::assertSame('handed_to_carrier', DB::table('orders')->where('id', $orderId)->value('order_state'));
        self::assertSame('handed_over', DB::table('orders')->where('id', $orderId)->value('delivery_state'));
    }

    public function test_dispatch_after_the_hold_window_is_still_the_ordinary_case(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        // Paid at minute three, handed over at minute twenty: the hold window has passed and the reservation is still
        // `held`, because the sweep decides a lapse and nothing has swept it. Dispatch that read `expires_at` itself
        // would refuse the most ordinary handover there is.
        DB::table('reservations')->where('id', $reservationId)->update(['expires_at' => now()->subMinutes(5)]);

        $session = $this->adminSession($this->ownerId);
        $result = app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
            'carrier_reference' => 'AWB-2', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
            'evidence_id' => $this->staged($this->ownerId, $session)], $orderTag, (string) Str::uuid(), $this->ownerId,
            '', $session);

        self::assertSame(200, $result['status']);
        self::assertSame('consumed', DB::table('reservations')->where('id', $reservationId)->value('status'));
    }

    public function test_dispatch_of_a_hold_the_sweep_released_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        app(StockReservationService::class)->release($orderId);
        $session = $this->adminSession($this->ownerId);

        try {
            app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-3', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $this->staged($this->ownerId, $session)], $orderTag, (string) Str::uuid(),
                $this->ownerId, '', $session);
            self::fail('A released hold must not be consumed.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('HOLD_EXPIRED', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame(0, DB::table('stock_movements')->count());
    }

    public function test_a_partial_handover_is_refused_and_changes_nothing(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [$pickId, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        // The box is short: the pick says two where the hold says three. Pack would have refused this, so the state is
        // forced to reach the dispatch guard that exists for it - a handover that carries less than the order.
        DB::table('pick_pack_lines')->where('pick_id', $pickId)->update(['quantity' => 2]);
        $balanceBefore = (int) DB::table('stock_balances')->where('sku_id',
            DB::table('reservations')->where('id', $reservationId)->value('sku_id'))->value('released_qty');

        $session = $this->adminSession($this->ownerId);

        try {
            app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-PART', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $this->staged($this->ownerId, $session)], $orderTag, (string) Str::uuid(),
                $this->ownerId, '', $session);
            self::fail('A handover that carries less than the order must be refused.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame('INVALID_STATE_TRANSITION', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame('held', DB::table('reservations')->where('id', $reservationId)->value('status'));
        self::assertSame($balanceBefore, (int) DB::table('stock_balances')->where('sku_id',
            DB::table('reservations')->where('id', $reservationId)->value('sku_id'))->value('released_qty'));
    }

    public function test_dispatch_without_handover_evidence_is_refused_before_any_write(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        // A document that exists, is staged by this admin, and is not a handover: a product photo would otherwise be
        // attachable as the record that a box left the shop.
        $photo = (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'catalog/photo/'.Str::uuid(), 'sha256' => hash('sha256', 'photo'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => 'catalog_product_evidence',
            'original_name' => 'photo.png', 'provided_by_admin_id' => $this->ownerId, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);

        $session = $this->adminSession($this->ownerId);

        foreach ([$photo, '999999999'] as $bad) {
            try {
                app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                    'carrier_reference' => 'AWB-NOEV', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                    'evidence_id' => $bad], $orderTag, (string) Str::uuid(), $this->ownerId, '', $session);
                self::fail('Dispatch must not accept '.$bad.' as handover evidence.');
            } catch (HttpResponseException|HttpExceptionInterface $refusal) {
                self::assertInstanceOf(HttpResponseException::class, $refusal);
                self::assertSame(422, $refusal->getResponse()->getStatusCode());
                self::assertSame('VALIDATION_ERROR', $refusal->getResponse()->getData(true)['code'] ?? null);
            }
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame(0, DB::table('stock_movements')->count());
        self::assertSame('held', DB::table('reservations')->where('id', $reservationId)->value('status'));
    }

    public function test_a_handover_document_that_was_never_staged_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        $session = $this->adminSession($this->ownerId);
        // A document row with no stage behind it: nothing records that a person chose this paper in this session, and
        // the row alone is what a previous handover would have left behind.
        $documentOnly = $this->evidence($this->ownerId);

        try {
            app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-NOSTAGE', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $documentOnly], $orderTag, (string) Str::uuid(), $this->ownerId, '', $session);
            self::fail('A handover document with no live stage must not record a shipment.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(422, $refusal->getResponse()->getStatusCode());
            self::assertSame('VALIDATION_ERROR', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_one_handover_document_cannot_back_a_second_shipment(): void
    {
        $session = $this->adminSession($this->ownerId);
        [$firstOrder, $firstReservation, $firstVersion] = $this->order(3);
        [, $firstTag] = $this->packedAndValidated($firstOrder, $firstReservation, $firstVersion);
        $evidence = $this->staged($this->ownerId, $session);

        $first = app(PickCommandService::class)->dispatch(['order_id' => $firstOrder, 'carrier_code' => 'aramex',
            'carrier_reference' => 'AWB-ONE', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
            'evidence_id' => $evidence], $firstTag, (string) Str::uuid(), $this->ownerId, '', $session);
        self::assertSame(200, $first['status']);
        self::assertSame('consumed',
            DB::table('procurement_evidence_staging')->where('evidence_id', $evidence)->value('state'),
            'The stage has to be consumed by the handover that used it, or the same paper backs every shipment.');

        [$secondOrder, $secondReservation, $secondVersion] = $this->order(3);
        [, $secondTag] = $this->packedAndValidated($secondOrder, $secondReservation, $secondVersion);
        try {
            app(PickCommandService::class)->dispatch(['order_id' => $secondOrder, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-TWO', 'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $evidence], $secondTag, (string) Str::uuid(), $this->ownerId, '', $session);
            self::fail('A consumed handover document must not back a second shipment.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(422, $refusal->getResponse()->getStatusCode());
        }
        self::assertSame(1, DB::table('shipments')->count());
        self::assertSame('packed', DB::table('orders')->where('id', $secondOrder)->value('order_state'));
    }

    public function test_the_schema_refuses_two_shipments_on_one_handover_document(): void
    {
        // The layer under the command: a future consumer that forgets the stage check still cannot point two shipments
        // at one document, which is the shape the evidence table's other consumers already have.
        [$firstOrder] = $this->order(1);
        [$secondOrder] = $this->order(1);
        $evidence = $this->evidence($this->ownerId);
        $row = ['created_at' => now(), 'carrier_code' => 'aramex', 'carrier_reference' => 'AWB-UNIQUE',
            'handover_at' => now(), 'evidence_id' => $evidence, 'dispatched_by' => $this->ownerId];
        DB::table('shipments')->insert($row + ['order_id' => $firstOrder, 'operation_key' => 'F05-009:'.$firstOrder]);

        try {
            DB::table('shipments')->insert($row + ['order_id' => $secondOrder, 'operation_key' => 'F05-009:'.$secondOrder]);
            self::fail('Two shipments on one handover document must be refused by the schema.');
        } catch (QueryException $refusal) {
            self::assertStringContainsString('shipments_evidence_id_unique', (string) $refusal->getMessage());
        }
    }

    /**
     * The handle hash of a live session for this admin, as `admin_sessions` stores it.
     *
     * Named `adminSession` rather than `session`: Laravel's TestCase already has a public `session()`, and a private
     * method of that name is a fatal error at class load, which is how CI refused the previous commit.
     */
    private function adminSession(string $adminId): string
    {
        $handle = app(AdminIdentity::class)->secret();
        $hash = app(AdminIdentity::class)->digest('session', $handle);
        DB::table('admin_sessions')->insert(['handle_hash' => $hash, 'admin_user_id' => $adminId,
            'auth_version' => 1, 'stage' => 'active', 'issued_at' => now(), 'last_activity_at' => now(),
            'absolute_expires_at' => now()->addHours(8), 'mfa_verified_at' => now(), 'revoked_at' => null,
            'csrf_state' => Crypt::encryptString(app(AdminIdentity::class)->secret())]);

        return $hash;
    }

    /** A handover document with the live stage F14-API-034 leaves behind. */
    private function staged(string $adminId, string $sessionBinding, ?\DateTimeInterface $expiresAt = null): string
    {
        $id = $this->evidence($adminId);
        // The table requires `expires_at > created_at`, so a stage that is already expired is written as one that was
        // created before it lapsed rather than one that lapses in the past from now.
        $expiry = $expiresAt === null ? now()->addHour() : Carbon::parse($expiresAt);
        DB::table('procurement_evidence_staging')->insert(['created_at' => $expiry->copy()->subHour(), 'evidence_id' => $id,
            'handle_hash' => hash('sha256', 'handle-'.$id, true), 'actor_admin_id' => $adminId,
            'session_binding' => $sessionBinding, 'document_type' => 'dispatch_handover',
            'expires_at' => $expiry, 'state' => 'staged', 'consumed_at' => null]);

        return $id;
    }

    public function test_a_handover_document_staged_in_another_session_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        // Staged at one desk and presented from another session of the same admin. The stage is bound to the session
        // that made it, so a document chosen in one place cannot be handed over from somewhere else.
        $staging = $this->adminSession($this->ownerId);
        $presenting = $this->adminSession($this->ownerId);
        $evidence = $this->staged($this->ownerId, $staging);

        try {
            app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-OTHER-SESSION',
                'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $evidence], $orderTag, (string) Str::uuid(), $this->ownerId, '', $presenting);
            self::fail('A stage bound to another session must not record a shipment.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(422, $refusal->getResponse()->getStatusCode());
            self::assertSame('VALIDATION_ERROR', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame('staged',
            DB::table('procurement_evidence_staging')->where('evidence_id', $evidence)->value('state'),
            'A refused handover must not spend the stage it did not use.');
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_a_handover_document_whose_stage_expired_is_refused(): void
    {
        [$orderId, $reservationId, $orderVersion] = $this->order(3);
        [, $orderTag] = $this->packedAndValidated($orderId, $reservationId, $orderVersion);
        $session = $this->adminSession($this->ownerId);
        // The stage lapses with the session that made it: a document staged yesterday and handed over today is a
        // record nobody can tie to the person who chose it.
        $evidence = $this->staged($this->ownerId, $session, now()->subMinute());

        try {
            app(PickCommandService::class)->dispatch(['order_id' => $orderId, 'carrier_code' => 'aramex',
                'carrier_reference' => 'AWB-EXPIRED',
                'handover_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'evidence_id' => $evidence], $orderTag, (string) Str::uuid(), $this->ownerId, '', $session);
            self::fail('An expired stage must not record a shipment.');
        } catch (HttpResponseException|HttpExceptionInterface $refusal) {
            self::assertInstanceOf(HttpResponseException::class, $refusal);
            self::assertSame(422, $refusal->getResponse()->getStatusCode());
            self::assertSame('VALIDATION_ERROR', $refusal->getResponse()->getData(true)['code'] ?? null);
        }
        self::assertSame(0, DB::table('shipments')->count());
        self::assertSame('staged',
            DB::table('procurement_evidence_staging')->where('evidence_id', $evidence)->value('state'));
        self::assertSame('packed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    /** @return array{0: string, 1: string} the pick id and the order's current tag */
    private function packedAndValidated(string $orderId, string $reservationId, int $orderVersion): array
    {
        $pick = $this->create($orderId, [['reservation_id' => $reservationId, 'quantity' => 3]], $orderVersion);
        $pickId = $pick['body']['data']['id'];
        $packed = app(PickCommandService::class)->pack(['pick_id' => $pickId], $pick['etag'], (string) Str::uuid(),
            $this->ownerId, '');
        app(PickCommandService::class)->validatePick(['pick_id' => $pickId, 'reason' => 'checked', 'evidence_id' => null],
            $packed['etag'], (string) Str::uuid(), $this->ownerId, '');
        $version = (int) DB::table('orders')->where('id', $orderId)->value('version');

        return [$pickId, '"order-'.$orderId.'-v'.$version.'"'];
    }

    private function evidence(string $adminId): string
    {
        return (string) DB::table('document_evidence')->insertGetId(['created_at' => now(),
            'storage_key' => 'procurement/handover/'.Str::uuid(), 'sha256' => hash('sha256', 'handover'),
            'mime_type' => 'image/png', 'byte_size' => 8, 'document_type' => 'dispatch_handover',
            'original_name' => 'handover.png', 'provided_by_admin_id' => $adminId, 'provided_by_customer_id' => null,
            'source_label' => 'synthetic']);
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
