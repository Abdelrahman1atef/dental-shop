<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlSuiteTestCase;

/**
 * The owner's order reads (F04-API-010/011) against the isolated MySQL 8.4
 * profile.
 *
 * These are reads only: the list filters on the axes the index row names, and the
 * detail carries the version as an ETag so a later command can be guarded.
 */
final class F04AdminOrderMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic order admin phrase 2026';

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('o', 32)), 'cache.default' => 'array']);
        Storage::fake('catalog_private');
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_owner_lists_orders_and_reads_one(): void
    {
        $first = $this->order();
        $this->order('created', 'pending', 'online');
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $list = $this->exchange('GET', self::BASE.'/orders')->assertOk();
        self::assertCount(2, $list->json('data'));
        self::assertSame(2, $list->json('pagination.total'));

        $detail = $this->exchange('GET', self::BASE.'/orders/'.$first)->assertOk();
        self::assertSame('confirmed', $detail->json('data.order_state'));
        self::assertSame('unpaid', $detail->json('data.payment_state'));
        self::assertSame('not_dispatched', $detail->json('data.delivery_state'));
        self::assertSame('none', $detail->json('data.refund_state'));
        // A confirmed order is one the owner may cancel, so the projection offers it
        // (DR-F04-CANCEL-001); the command accepts exactly this predicate.
        self::assertSame(['cancel'], $detail->json('data.allowed_actions'));
        self::assertSame(2, $detail->json('data.items.0.quantity'));
        self::assertSame('DK', $detail->json('data.address.region_code'));
        self::assertSame('"order-'.$first.'-v1"', $detail->headers->get('ETag'));
    }

    public function test_the_list_filters_by_the_axes_the_row_names(): void
    {
        $this->order();
        $this->order('created', 'pending', 'online');
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $confirmed = $this->exchange('GET', self::BASE.'/orders?order_state=confirmed')->assertOk();
        self::assertCount(1, $confirmed->json('data'));
        self::assertSame('confirmed', $confirmed->json('data.0.order_state'));

        $online = $this->exchange('GET', self::BASE.'/orders?payment_state=pending')->assertOk();
        self::assertCount(1, $online->json('data'));

        $this->exchange('GET', self::BASE.'/orders?order_state=collected')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/orders?unknown=1')->assertStatus(400);
    }

    public function test_a_short_reference_is_generated_and_the_value_it_replaced_still_resolves(): void
    {
        $first = $this->order();
        // The value a customer may be holding: ORD- and the full 26-character ULID, not a short fixture. A
        // column narrowed below thirty characters, or a truncated copy, fails here.
        $legacy = 'ORD-'.Str::ulid();
        DB::table('orders')->where('id', $first)->update(['order_number' => $legacy]);
        $public = (string) DB::table('orders')->where('id', $first)->value('public_id');
        $second = $this->order();
        self::assertTrue(Schema::hasColumn('orders', 'legacy_order_number'),
            'The test database must be migrated with 2026_12_13_000032 before this case can prove the backfill.');

        // The column exists once migrations have run, so this runs the backfill itself rather than DDL
        // inside the case's transaction, which MySQL would commit under it.
        $migration = require database_path('migrations/2026_12_13_000032_shorten_order_references.php');
        $migration->up();

        $row = DB::table('orders')->where('id', $first)->first();
        self::assertMatchesRegularExpression('/\AORD-[2-9A-HJKMNP-TV-Z]{6}\z/', (string) $row->order_number);
        self::assertSame($legacy, (string) $row->legacy_order_number, 'The value it replaced must come back whole.');
        self::assertSame(30, strlen((string) $row->legacy_order_number));
        $other = (string) DB::table('orders')->where('id', $second)->value('order_number');
        self::assertMatchesRegularExpression('/\AORD-[2-9A-HJKMNP-TV-Z]{6}\z/', $other);
        self::assertNotSame((string) $row->order_number, $other, 'Two orders must never share a reference.');
        // The unique key is what makes the collision check a guarantee rather than a hope.
        $nonUnique = collect(DB::select('SHOW INDEX FROM orders'))->where('Key_name', 'orders_order_number_unique')
            ->pluck('Non_unique')->unique()->values()->all();
        self::assertSame([0], $nonUnique);

        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);
        foreach (['the short reference' => (string) $row->order_number, 'the value it replaced' => $legacy,
            'the ULID that stays the internal key' => $public] as $label => $term) {
            $found = $this->exchange('GET', self::BASE.'/orders?search='.urlencode($term))->assertOk();
            self::assertSame([$first], array_column($found->json('data'), 'id'), $label.' must find the order.');
        }
        // A term nothing holds finds nothing, rather than falling through to the whole list.
        self::assertSame([], array_column($this->exchange('GET', self::BASE.'/orders?search=ORD-ZZZZZZ')
            ->assertOk()->json('data'), 'id'));
    }

    public function test_an_unknown_order_is_a_404(): void
    {
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $this->exchange('GET', self::BASE.'/orders/999999999')->assertStatus(404);
    }

    public function test_a_staff_account_without_the_permission_is_refused(): void
    {
        $this->order();
        $this->login(['PERM-F14-TAX-SETTING-READ'], false);

        $this->exchange('GET', self::BASE.'/orders')->assertStatus(403);
    }

    public function test_confirming_a_transfer_order_makes_it_real(): void
    {
        $orderId = $this->order('created', 'pending', 'online');
        $this->login($this->ownerGrants(), true);

        $confirmed = $this->command('/orders/'.$orderId.'/confirm', (string) Str::uuid())->assertOk();

        self::assertSame('confirmed', $confirmed->json('data.order_state'));
        self::assertNotNull($confirmed->json('data.confirmed_at'));
        self::assertSame(2, $confirmed->json('data.version'));
        // Confirming a transfer order is the verification of the money, so the payment
        // state has to say paid; otherwise it reads pending for the life of the order
        // (DR-F04-CANCEL-001).
        self::assertSame('paid', $confirmed->json('data.payment_state'));
        self::assertSame('paid', DB::table('orders')->where('id', $orderId)->value('payment_state'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.confirmed')
            ->where('subject_id', $orderId)->count());
    }

    public function test_confirming_a_cash_order_leaves_the_payment_unpaid(): void
    {
        // The money arrives at the door, so confirming the order cannot claim it did.
        $orderId = $this->order('created', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $confirmed = $this->command('/orders/'.$orderId.'/confirm', (string) Str::uuid())->assertOk();

        self::assertSame('confirmed', $confirmed->json('data.order_state'));
        self::assertSame('unpaid', $confirmed->json('data.payment_state'));
        self::assertSame('unpaid', DB::table('orders')->where('id', $orderId)->value('payment_state'));
    }

    public function test_confirming_twice_with_a_new_key_is_refused(): void
    {
        $orderId = $this->order('created', 'pending', 'online');
        $this->login($this->ownerGrants(), true);
        $this->command('/orders/'.$orderId.'/confirm', (string) Str::uuid())->assertOk();

        $this->command('/orders/'.$orderId.'/confirm', (string) Str::uuid())
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    }

    public function test_a_replayed_confirm_returns_the_same_order(): void
    {
        $orderId = $this->order('created', 'pending', 'online');
        $this->login($this->ownerGrants(), true);
        $key = (string) Str::uuid();

        $first = $this->command('/orders/'.$orderId.'/confirm', $key)->assertOk();
        $replay = $this->command('/orders/'.$orderId.'/confirm', $key)->assertOk();

        // The replay payload comes back through a JSON column, which reorders keys,
        // so the values are compared rather than their order.
        self::assertEquals($first->json('data'), $replay->json('data'));
        self::assertSame(2, DB::table('orders')->where('id', $orderId)->value('version'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.confirmed')->count());
    }

    public function test_recording_the_cash_moves_payment_state_and_no_order_state(): void
    {
        $orderId = $this->order();
        $this->login($this->ownerGrants(), true);

        $collected = $this->command('/orders/'.$orderId.'/mark-collected', (string) Str::uuid())->assertOk();

        self::assertSame('paid', $collected->json('data.payment_state'));
        self::assertSame('confirmed', $collected->json('data.order_state'),
            'There is no collected order state, and recording cash does not invent one.');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.cash_collected')->count());
    }

    public function test_cash_cannot_be_recorded_on_a_transfer_order(): void
    {
        $orderId = $this->order('confirmed', 'pending', 'online');
        $this->login($this->ownerGrants(), true);

        $this->command('/orders/'.$orderId.'/mark-collected', (string) Str::uuid())
            ->assertStatus(409)->assertJsonPath('code', 'NOT_CASH_ON_DELIVERY');
        self::assertSame('pending', DB::table('orders')->where('id', $orderId)->value('payment_state'));
    }

    public function test_cash_already_recorded_is_refused(): void
    {
        $orderId = $this->order();
        $this->login($this->ownerGrants(), true);
        $this->command('/orders/'.$orderId.'/mark-collected', (string) Str::uuid())->assertOk();

        $this->command('/orders/'.$orderId.'/mark-collected', (string) Str::uuid())
            ->assertStatus(409)->assertJsonPath('code', 'PAYMENT_ALREADY_RECORDED');
    }

    public function test_the_owner_reads_the_stored_screenshot(): void
    {
        $orderId = $this->order('created', 'pending', 'online');
        Storage::disk('catalog_private')->put('payment-proofs/synthetic.png', 'the screenshot bytes');
        DB::table('order_payment_proofs')->insert(['created_at' => now(), 'order_id' => $orderId,
            'storage_key' => 'payment-proofs/synthetic.png', 'sha256' => hash('sha256', 'the screenshot bytes'),
            'mime_type' => 'image/png', 'byte_size' => 20, 'original_name' => 'receipt.png',
            'uploaded_by_customer_id' => DB::table('orders')->where('id', $orderId)->value('customer_id')]);
        $this->login($this->ownerGrants(), true);

        $read = $this->exchange('GET', self::BASE.'/orders/'.$orderId.'/payment-proof/content')->assertOk();
        self::assertSame('image/png', $read->headers->get('Content-Type'));
        self::assertSame('the screenshot bytes', $read->getContent());

        $other = $this->order('created', 'pending', 'online');
        $this->exchange('GET', self::BASE.'/orders/'.$other.'/payment-proof/content')->assertStatus(404);
    }

    public function test_a_staff_account_with_the_codes_but_not_the_owner_marker_is_refused(): void
    {
        $orderId = $this->order('created', 'pending', 'online');
        $this->login($this->ownerGrants(), false);

        $this->command('/orders/'.$orderId.'/confirm', (string) Str::uuid())->assertStatus(403);
        self::assertSame('created', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_cancelling_an_unverified_order_is_free_and_terminal(): void
    {
        // A cash order at confirmed holds no money, so nothing is reversed and no refund is owed
        // (DR-F04-CANCEL-001 rule 1).
        $orderId = $this->order('confirmed', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $cancelled = $this->cancel($orderId, 1, 'buyer changed their mind')->assertOk();

        self::assertSame('cancelled', $cancelled->json('data.order_state'));
        // S02 line 335 declares AdminOrder for this operation, and AdminOrder carries customer_id
        // where the customer Order does not, so the shape is asserted rather than assumed.
        self::assertNotNull($cancelled->json('data.customer_id'));
        self::assertSame('none', $cancelled->json('data.refund_state'));
        self::assertNull(DB::table('orders')->where('id', $orderId)->value('refund_owed_amount'));
        self::assertSame(2, $cancelled->json('data.version'));
        $metadata = json_decode((string) DB::table('audit_events')->where('event_type', 'orders.cancelled')
            ->where('subject_id', $orderId)->value('safe_metadata'), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($metadata['stock_released']);
        self::assertSame('none', $metadata['refund_state']);
        self::assertSame('buyer changed their mind', $metadata['reason']);
    }

    public function test_cancelling_a_verified_transfer_records_the_refund_it_owes(): void
    {
        // The money is in his hands, so the cancel is his call and the order records the debt
        // rather than moving money (DR-F04-CANCEL-001 rule 2).
        $orderId = $this->order('confirmed', 'paid', 'online');
        $this->login($this->ownerGrants(), true);

        $cancelled = $this->cancel($orderId, 1, 'out of stock after payment')->assertOk();

        self::assertSame('cancelled', $cancelled->json('data.order_state'));
        self::assertSame('owed', $cancelled->json('data.refund_state'));
        self::assertSame('owed', DB::table('orders')->where('id', $orderId)->value('refund_state'));
        self::assertSame('200.00', DB::table('orders')->where('id', $orderId)->value('refund_owed_amount'));
    }

    public function test_a_cancelled_order_cannot_be_cancelled_again(): void
    {
        $orderId = $this->order('confirmed', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);
        $this->cancel($orderId, 1, 'first')->assertOk();

        $this->cancel($orderId, 2, 'second')->assertStatus(409)
            ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    }

    public function test_an_order_past_confirmation_is_not_cancelled_but_returned(): void
    {
        // picking and later belong to the refusal and return path, not to cancellation.
        $orderId = $this->order('picking', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $this->cancel($orderId, 1, 'too late')->assertStatus(409)
            ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertSame('picking', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_a_stale_tag_is_refused_with_a_version_conflict(): void
    {
        $orderId = $this->order('confirmed', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $this->cancel($orderId, 7, 'stale')->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        self::assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_a_tag_for_another_order_is_refused(): void
    {
        $orderId = $this->order('confirmed', 'unpaid', 'cod');
        $other = $this->order('confirmed', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $this->exchange('POST', self::BASE.'/orders/'.$orderId.'/cancel', ['reason' => 'wrong tag'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"order-'.$other.'-v1"'])
            ->assertStatus(400);
        self::assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    public function test_a_cancel_without_a_reason_is_refused(): void
    {
        $orderId = $this->order('confirmed', 'unpaid', 'cod');
        $this->login($this->ownerGrants(), true);

        $this->command('/orders/'.$orderId.'/cancel', (string) Str::uuid())->assertStatus(428);
        $this->exchange('POST', self::BASE.'/orders/'.$orderId.'/cancel', ['reason' => '   '],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"order-'.$orderId.'-v1"'])
            ->assertStatus(422);
        self::assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_state'));
    }

    private function cancel(string $orderId, int $version, string $reason): TestResponse
    {
        return $this->exchange('POST', self::BASE.'/orders/'.$orderId.'/cancel', ['reason' => $reason],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"order-'.$orderId.'-v'.$version.'"']);
    }

    #[Group('smoke')]
    public function test_admin_order_smoke(): void
    {
        $this->order();
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $list = $this->exchange('GET', self::BASE.'/orders')->assertOk();
        self::assertSame('confirmed', $list->json('data.0.order_state'));
        self::assertSame('200.00', $list->json('data.0.grand_total'));
    }

    /** One order, written the way placement writes it. */
    public function test_the_order_detail_carries_the_holds_a_pick_names(): void
    {
        $orderId = $this->order();
        $first = $this->hold($orderId, 2);
        $second = $this->hold($orderId, 1, 'released');
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $detail = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertOk();
        $holds = $detail->json('data.reservations');
        self::assertCount(2, $holds);
        self::assertSame([$first, $second], array_column($holds, 'id'));
        self::assertSame(2, $holds[0]['quantity']);
        self::assertSame('held', $holds[0]['status']);
        self::assertSame('released', $holds[1]['status']);
        self::assertNull($holds[0]['lot_id']);
        // The line and the SKU are the order's own, carried so the screen can name what is being picked without
        // matching ids against a second read.
        self::assertSame((string) DB::table('order_lines')->where('order_id', $orderId)->value('id'),
            $holds[0]['order_line_id']);
        self::assertSame((string) DB::table('order_lines')->where('order_id', $orderId)->value('sku_id'),
            $holds[0]['sku_id']);
    }

    public function test_an_order_with_no_holds_carries_an_empty_array_rather_than_a_missing_key(): void
    {
        $orderId = $this->order();
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $detail = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertOk();
        // Present and empty: a reader must not have to tell "no holds" from "not loaded", which is the same
        // distinction the picking screen would get wrong by rendering nothing at all.
        self::assertTrue($detail->json('data') !== null && array_key_exists('reservations', $detail->json('data')));
        self::assertSame([], $detail->json('data.reservations'));
    }

    public function test_a_detail_carries_its_own_holds_and_never_another_orders(): void
    {
        $mine = $this->order();
        $theirs = $this->order();
        $own = $this->hold($mine);
        $this->hold($theirs);
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $detail = $this->exchange('GET', self::BASE.'/orders/'.$mine)->assertOk();
        self::assertSame([$own], array_column($detail->json('data.reservations'), 'id'));
    }

    public function test_the_detail_carries_the_pick_and_its_state(): void
    {
        $orderId = $this->order();
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        // No pick yet: present and null, so a reader never has to tell "no pick" from "not loaded".
        $before = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertOk();
        self::assertTrue(array_key_exists('pick', $before->json('data')));
        self::assertNull($before->json('data.pick'));

        DB::table('picks')->insert(['created_at' => now(), 'order_id' => $orderId, 'status' => 'validated',
            'revision' => 1, 'version' => 1, 'packed_at' => now(), 'validated_at' => now(), 'updated_at' => now()]);
        $pickId = (string) DB::table('picks')->where('order_id', $orderId)->value('id');

        // Dispatch refuses until the pick is validated while the order is already `packed`, so the order's own state
        // cannot tell the screen where its pick got to.
        $after = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertOk();
        self::assertSame(['id' => $pickId, 'status' => 'validated'], $after->json('data.pick'));
    }

    public function test_the_order_list_does_not_carry_holds(): void
    {
        $orderId = $this->order();
        $this->hold($orderId);
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011'], true);

        $list = $this->exchange('GET', self::BASE.'/orders')->assertOk();
        // The detail-only field must not leak into a page of orders: the list has no use for it, and a page of them
        // would cost one query per row.
        self::assertArrayNotHasKey('reservations', $list->json('data.0'));
    }

    public function test_a_refused_caller_gets_no_body_and_therefore_no_holds(): void
    {
        $orderId = $this->order();
        $this->hold($orderId);
        // A staff session, not the owner: bootstrap() grants the owner every order code, so an owner session cannot
        // be refused this read however short the list above is.
        $this->login(['PERM-F04-ORDER-READ', 'F04-API-010'], false);

        // The holds ride on F04-API-011 and are added after the authorization the controller already applies, so a
        // refused caller gets the refusal and nothing else: there is no separate hold grant to withhold, and the
        // projection cannot widen what the order read does not reach.
        $refused = $this->exchange('GET', self::BASE.'/orders/'.$orderId)->assertStatus(403);
        self::assertArrayNotHasKey('reservations', (array) $refused->json());
    }

    private function order(string $state = 'confirmed', string $paymentState = 'unpaid',
        string $method = 'cod'): string
    {
        $now = now();
        $customerId = DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'uid-'.Str::lower(Str::random(8)),
            'email' => Str::lower(Str::random(6)).'@example.test', 'mobile' => '201022322742',
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $cartId = DB::table('carts')->insertGetId(['customer_id' => $customerId, 'state' => 'ordered', 'version' => 2,
            'created_at' => $now, 'updated_at' => $now]);
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $skuId = DB::table('skus')->insertGetId(['category_id' => $categoryId, 'sku_code' => 'SKU-'.Str::upper(Str::random(8)),
            'public_id' => (string) Str::ulid(), 'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'publication_status' => 'published',
            'seed_batch' => 'seed-2026-12-12', 'current_price' => '100.00', 'currency' => 'EGP', 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $orderId = (string) DB::table('orders')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'order_number' => 'ORD-'.Str::upper(Str::random(10)), 'public_id' => (string) Str::ulid(),
            'customer_id' => $customerId, 'cart_id' => $cartId, 'payment_method' => $method, 'order_state' => $state,
            'payment_state' => $paymentState, 'delivery_state' => 'not_dispatched',
            'confirmed_at' => $state === 'confirmed' ? $now : null,
            'self_cancel_until' => $state === 'confirmed' ? $now->copy()->addMinutes(30) : null,
            'subtotal' => '200.00', 'discount_total' => '0.00', 'tax_total' => null, 'delivery_fee' => null,
            'grand_total' => '200.00', 'currency' => 'EGP', 'price_assent_hash' => str_repeat('a', 64),
            'price_assented_at' => $now, 'current_revision' => 1, 'version' => 1]);
        DB::table('order_addresses')->insert(['created_at' => $now, 'order_id' => $orderId, 'revision' => 1,
            'recipient_name' => 'من', 'mobile' => '201022322742', 'street_details' => 'شارع الجيش 12',
            'region_code' => 'DK', 'region_label' => 'Dakahlia', 'delivery_notes' => null]);
        DB::table('order_lines')->insert(['created_at' => $now, 'order_id' => $orderId, 'sku_id' => $skuId,
            'line_key' => (string) Str::ulid(), 'revision' => 1, 'sku_code_snapshot' => 'SKU-1',
            'name_ar_snapshot' => 'منتج', 'name_en_snapshot' => 'Product', 'pack_snapshot' => 'box',
            'quantity' => 2, 'unit_price' => '100.00', 'discount_amount' => '0.00', 'tax_amount' => null,
            'line_total' => '200.00']);

        return $orderId;
    }

    /**
     * One hold on an order, the row F05-API-003 names.
     *
     * The fixture writes it directly because placement is the only production writer and these are reads: what the
     * detail has to prove is that it reports the holds of the order it was asked for, not that placement works.
     */
    private function hold(string $orderId, int $quantity = 2, string $status = 'held'): string
    {
        $line = DB::table('order_lines')->where('order_id', $orderId)->orderBy('id')->first();
        $now = now();

        return (string) DB::table('reservations')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'order_id' => $orderId, 'order_line_id' => $line->id, 'sku_id' => $line->sku_id, 'lot_id' => null,
            'quantity' => $quantity, 'status' => $status, 'expires_at' => $now->copy()->addMinutes(15),
            'operation_key' => 'hold-'.Str::lower(Str::random(12))]);
    }

    /** The codes the owner role carries for this feature. */
    private function ownerGrants(): array
    {
        return ['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011',
            'PERM-F04-ORDER-OWNER', 'F04-API-012', 'F04-API-020', 'F04-API-021', 'F04-API-022'];
    }

    private function command(string $path, string $key): TestResponse
    {
        return $this->exchange('POST', self::BASE.$path, [], ['HTTP_IDEMPOTENCY_KEY' => $key]);
    }

    private function login(array $permissions, bool $owner): string
    {
        $now = now();
        $username = 'orders-'.Str::lower(Str::random(8));
        if ($owner) {
            // The owner's role is provisioned by the product, never written here:
            // if bootstrap() stops granting the order codes, these tests fail
            // instead of quietly granting them to themselves.
            app(AdminIdentity::class)->bootstrap($username, 'Synthetic Order Admin', self::PASSWORD);
            $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
            $granted = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                true, flags: JSON_THROW_ON_ERROR);
            self::assertSame([], array_values(array_diff($permissions, $granted)),
                'The provisioned owner role must carry every code these operations need.');
            DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        } else {
            $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
                'display_name' => 'Synthetic Order Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
                'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
                'created_at' => $now, 'updated_at' => $now]);
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-orders-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Order Admin', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
                'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
                'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        }
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => DB::table('admin_users')->where('id', $staffId)->value('username'),
            'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();

        return $staffId;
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
