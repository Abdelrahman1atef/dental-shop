<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use App\Inventory\LotShelfLife;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The checkout preview (F03-API-007) against the isolated MySQL 8.4 profile.
 *
 * The rules under test are the ones the design promised for this stage: a quote
 * is issued only when the cart can actually be ordered, the buyer's assent is
 * required rather than assumed when a price moved, a cart that changed under the
 * page is refused instead of repriced, and a place we do not deliver to gets no
 * quote at all.
 */
final class F03CheckoutMySqlTest extends MySqlCatalogSuiteTestCase
{
    private string $handle;

    private string $csrf = 'synthetic-csrf-token-for-the-checkout-suite';

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32)), 'cache.default' => 'array']);
        Storage::fake('catalog_private');
        DB::beginTransaction();
        $this->fakeFirebase();
        $this->signIn();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_refusal_names_the_field_the_buyer_has_to_fix(): void
    {
        // The screen used to see a bare 422 and say "the order could not be completed",
        // whatever was wrong. A code and a field let it point at the input instead.
        $this->cartWith(['quantity' => 1]);

        $address = array_diff_key($this->body(), ['quote_token' => true, 'payment_option' => true]);
        $address['address']['mobile'] = '12345';
        $this->post('/api/v1/checkout/preview', $address, $this->headers())->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonPath('data.field', 'address.mobile');

        $version = array_diff_key($this->body(), ['quote_token' => true, 'payment_option' => true]);
        $version['cart_version'] = 0;
        $this->post('/api/v1/checkout/preview', $version, $this->headers())->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonPath('data.field', 'cart_version');

        $this->place('not-a-quote')->assertStatus(422)->assertJsonPath('code', 'QUOTE_INVALID');
    }

    public function test_a_complete_cart_previews_with_a_quote(): void
    {
        $this->cartWith(['quantity' => 2]);

        $preview = $this->preview()->assertOk()->json('data');

        self::assertSame('200.00', $preview['subtotal']);
        self::assertSame('200.00', $preview['grand_total']);
        self::assertNull($preview['delivery_fee'], 'Shipping is unpriced, so it is null rather than zero.');
        self::assertNull($preview['tax_total']);
        self::assertSame('EGP', $preview['currency']);
        self::assertTrue($preview['can_place_order']);
        self::assertSame([], $preview['issues']);
        self::assertNotNull($preview['quote_token']);
        self::assertNotNull($preview['quote_expires_at']);
        self::assertTrue($preview['items'][0]['is_purchasable']);
        self::assertSame([], $preview['items'][0]['issues']);
        $codes = array_column($preview['payment_options'], 'code');
        self::assertContains('cash_on_delivery', $codes);
    }

    public function test_a_wrong_cart_version_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);

        $this->preview(['cart_version' => $this->version() + 1])
            ->assertStatus(409)->assertJsonPath('code', 'CART_VERSION_CONFLICT');
    }

    public function test_an_uncovered_region_gets_no_quote(): void
    {
        $this->cartWith(['quantity' => 1]);

        $preview = $this->preview(['address' => $this->address(['region_code' => 'ALX'])])
            ->assertOk()->json('data');

        self::assertFalse($preview['can_place_order']);
        self::assertNull($preview['quote_token'], 'No quote is issued for a place we do not deliver to.');
        self::assertNull($preview['grand_total']);
        self::assertSame(['DELIVERY_AREA_UNAVAILABLE'], array_column($preview['issues'], 'code'));
        self::assertSame('region_code', $preview['issues'][0]['field']);
    }

    public function test_a_changed_price_blocks_the_quote(): void
    {
        $sku = $this->cartWith(['quantity' => 1]);
        DB::table('skus')->where('id', $sku)->update(['current_price' => '120.00']);

        $preview = $this->preview()->assertOk()->json('data');

        self::assertFalse($preview['can_place_order'], 'Assent is not assumed at checkout.');
        self::assertNull($preview['quote_token']);
        self::assertSame(['PRICE_CHANGED'], array_column($preview['issues'], 'code'));
        self::assertFalse($preview['items'][0]['is_purchasable']);
    }

    public function test_a_seeded_sku_that_is_not_published_blocks_the_quote(): void
    {
        // The line is added while the product is on sale and withdrawn afterwards, which is the only way this state can
        // still happen: an unpublished product cannot be added at all now (F03-API-003 refuses it at add time), but one
        // that was published when the buyer put it in the cart and is withdrawn before checkout still has to block the
        // quote. Building the state directly instead would test a cart the API cannot produce.
        $sku = $this->cartWith(['quantity' => 1]);
        DB::table('skus')->where('id', $sku)->update(['publication_status' => 'draft']);

        $preview = $this->preview()->assertOk()->json('data');

        self::assertFalse($preview['can_place_order']);
        self::assertNull($preview['quote_token']);
        self::assertSame(['SKU_NOT_PUBLISHED'], array_column($preview['issues'], 'code'));
    }

    public function test_an_empty_cart_cannot_be_placed(): void
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);

        $preview = $this->preview()->assertOk()->json('data');

        self::assertFalse($preview['can_place_order']);
        self::assertNull($preview['quote_token']);
        self::assertSame(['CART_EMPTY'], array_column($preview['issues'], 'code'));
    }

    public function test_an_unknown_address_field_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);

        $this->preview(['address' => $this->address(['country_code' => 'EG'])])->assertStatus(422);
    }

    public function test_placing_a_cod_order_confirms_it_and_consumes_the_cart(): void
    {
        $sku = $this->cartWith(['quantity' => 2]);

        $order = $this->place($this->quote())->assertStatus(201)->json('data');

        self::assertNull($order['payment'], 'No payment record is written in this sequence.');
        self::assertSame('confirmed', $order['order']['order_state']);
        self::assertSame('unpaid', $order['order']['payment_state']);
        self::assertSame('not_dispatched', $order['order']['delivery_state']);
        self::assertNotNull($order['order']['confirmed_at']);
        self::assertNotNull($order['order']['self_cancel_until']);
        self::assertSame('200.00', $order['order']['grand_total']);
        self::assertNull($order['order']['delivery_fee']);
        self::assertSame('none', $order['order']['refund_state']);
        self::assertSame([], $order['order']['allowed_actions']);
        self::assertSame(2, $order['order']['items'][0]['quantity']);
        self::assertSame('100.00', $order['order']['items'][0]['unit_price']);
        self::assertSame('200.00', $order['order']['items'][0]['line_total']);
        self::assertSame((string) $sku, $order['order']['items'][0]['sku_id']);
        self::assertSame('DK', $order['order']['address']['region_code']);
        self::assertNotNull($order['order']['address']['region_label']);
        self::assertSame('ordered', DB::table('carts')->where('customer_id', $this->customerId)->value('state'));
        self::assertSame(1, DB::table('orders')->where('customer_id', $this->customerId)->count());
    }

    public function test_the_rail_the_buyer_picked_is_stored_with_the_order(): void
    {
        // The field exists because an online order could not say whether the money
        // went to InstaPay or to Vodafone Cash, so he had to guess which account to
        // check. Both rails are online, and only this column tells them apart.
        $this->enableTransfer('instapay');
        $this->enableTransfer('vodafone_cash');
        $this->cartWith(['quantity' => 1]);

        $order = $this->place($this->quote(['payment_method' => 'online']),
            ['payment_method' => 'online', 'payment_option' => 'vodafone_cash'])->assertStatus(201)->json('data.order');

        // The stored row first: if the rail is wrong there, the projection is not the
        // thing to look at.
        // CheckoutProjection's `id` is the row's internal id, unlike the admin
        // projection's public one, so the lookup is by id here.
        self::assertSame('vodafone_cash', (string) DB::table('orders')->where('id', $order['id'])->value('payment_option_code'),
            'The order row records the rail the buyer picked.');
        self::assertSame('vodafone_cash', $order['payment_option']);
        self::assertSame('online', $order['payment_method']);
    }

    public function test_a_rail_that_settles_as_another_method_is_refused_by_name(): void
    {
        $this->enableTransfer('instapay');
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote(['payment_method' => 'online']);

        $response = $this->place($token, ['payment_method' => 'online', 'payment_option' => 'cash_on_delivery'])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_OPTION_MISMATCH');
        self::assertStringContainsString('cash_on_delivery', (string) $response->json('message'),
            'The refusal names the rail, so he can see what went wrong.');
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_a_rail_that_is_switched_off_is_refused_by_name(): void
    {
        // InstaPay starts with no destination, which means it is not offered.
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote(['payment_method' => 'online']);

        $response = $this->place($token, ['payment_method' => 'online', 'payment_option' => 'instapay'])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_OPTION_UNAVAILABLE');
        self::assertStringContainsString('instapay', (string) $response->json('message'));
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_a_placement_without_a_rail_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote(['payment_method' => 'cod']);
        $body = $this->body($token);
        unset($body['payment_option']);

        $this->post('/api/v1/orders', $body, $this->headers())->assertStatus(422);
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_placing_an_online_order_waits_for_confirmation(): void
    {
        $this->cartWith(['quantity' => 1]);

        $this->enableTransfer('instapay');
        $order = $this->place($this->quote(['payment_method' => 'online']),
            ['payment_method' => 'online', 'payment_option' => 'instapay'])->assertStatus(201)->json('data.order');

        self::assertSame('created', $order['order_state'], 'A transfer order is real only when the owner confirms it.');
        self::assertSame('pending', $order['payment_state']);
        self::assertNull($order['confirmed_at']);
        self::assertNull($order['self_cancel_until'], 'The thirty-minute window belongs to a confirmed COD order.');
    }

    public function test_a_quote_for_another_address_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote();

        $this->place($token, ['address' => $this->address(['street_details' => 'شارع آخر 5'])])
            ->assertStatus(422)->assertJsonPath('code', 'QUOTE_INVALID');
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_a_price_that_moved_after_the_quote_is_refused(): void
    {
        $sku = $this->cartWith(['quantity' => 1]);
        $token = $this->quote();
        DB::table('skus')->where('id', $sku)->update(['current_price' => '120.00']);

        $this->place($token)->assertStatus(409)->assertJsonPath('code', 'PRICE_CHANGED_RECONFIRM');
        self::assertSame(0, DB::table('orders')->count(), 'Nothing is written for a price the buyer did not assent to.');
    }

    public function test_a_replayed_place_does_not_create_a_second_order(): void
    {
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote();
        $key = (string) Str::uuid();
        $headers = $this->headers(['HTTP_IDEMPOTENCY_KEY' => $key]);
        // The retry carries the body it first sent, cart version included: the
        // cart version is part of the request fingerprint.
        $body = $this->body($token);

        $first = $this->post('/api/v1/orders', $body, $headers)->assertStatus(201);
        $replay = $this->post('/api/v1/orders', $body, $headers)->assertStatus(201);

        self::assertSame($first->json('data.order.id'), $replay->json('data.order.id'));
        self::assertSame(1, DB::table('orders')->count());
        self::assertSame(1, DB::table('order_lines')->count());
        self::assertSame((string) $first->json('data.order.id'),
            (string) DB::table('idempotency_records')->where('operation', 'F03-API-008')->value('result_id'));
    }

    public function test_a_place_without_a_key_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote();

        $this->call('POST', '/api/v1/orders', [], $this->cookies(), [], $this->server(),
            json_encode($this->body($token), JSON_THROW_ON_ERROR))->assertStatus(400);
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_a_batch_tracked_sku_with_no_stock_is_refused_at_placement(): void
    {
        // This test used to assert 422 STOCK_TRACKING_UNSUPPORTED: a batch-tracked SKU could not be ordered at all,
        // because there was no way to hold stock for it. The refusal is gone and the assertion is flipped on purpose,
        // so the reason it existed is not lost: what refuses a tracked line now is having nothing to hold.
        // A tracked SKU with no lot and no balance row: the cart can hold it, and the quote can price it, but there
        // is nothing on a shelf to hold.
        $sku = $this->cartWith(['quantity' => 1], tracking: 'batch');
        $token = $this->quote();

        $this->place($token)->assertStatus(409)->assertJsonPath('code', 'INSUFFICIENT_STOCK');
        self::assertSame(0, DB::table('orders')->count());
        self::assertSame(0, DB::table('reservations')->count());
    }

    public function test_a_batch_tracked_sku_is_ordered_from_its_earliest_lot_and_the_hold_is_taken(): void
    {
        $sku = $this->cartWith(['quantity' => 2], tracking: 'batch');
        $later = $this->lot($sku, '2027-06-01', 5);
        $sooner = $this->lot($sku, '2027-01-01', 5);

        $this->place($this->quote())->assertStatus(201);

        $held = DB::table('reservations')->where('sku_id', $sku)->first();
        self::assertSame((string) $sooner, (string) $held->lot_id, 'first expired, first out');
        self::assertSame(2, (int) $held->quantity);
        self::assertSame(2, (int) DB::table('stock_balances')->where('lot_id', $sooner)->value('reserved_qty'));
        self::assertSame(0, (int) DB::table('stock_balances')->where('lot_id', $later)->value('reserved_qty'));
    }

    public function test_listing_and_reservation_agree_on_the_required_shelf_life(): void
    {
        $sku = $this->cartWith(['quantity' => 2], tracking: 'batch');
        DB::table('skus')->where('id', $sku)->update(['expiry_required' => true, 'min_remaining_days' => 10]);
        $today = CarbonImmutable::now('UTC');
        $inside = $today->addDays(10)->toDateString();
        $outside = $today->addDays(9)->toDateString();
        $eligibleLot = $this->lot($sku, $inside, 2);
        $shortLot = $this->lot($sku, $outside, 10);
        self::assertTrue(LotShelfLife::allows($inside, true, 10, $today));
        self::assertFalse(LotShelfLife::allows($outside, true, 10, $today));
        $code = DB::table('skus')->where('id', $sku)->value('sku_code');
        $publicPath = '/api/v1/catalog/skus?code='.rawurlencode($code).'&in_stock=true';
        $this->getJson($publicPath)->assertOk()->assertJsonPath('data.0.in_stock', true);
        $this->place($this->quote())->assertCreated();
        self::assertSame(2, (int) DB::table('stock_balances')->where('lot_id', $eligibleLot)->value('reserved_qty'));
        self::assertSame(0, (int) DB::table('stock_balances')->where('lot_id', $shortLot)->value('reserved_qty'));
        $this->getJson($publicPath)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/catalog/skus/'.$sku)->assertOk()->assertJsonPath('data.in_stock', false);
    }

    public function test_a_cancel_gives_the_hold_back_and_says_so(): void
    {
        $sku = $this->cartWith(['quantity' => 3]);
        $orderId = (string) $this->place($this->quote())->assertStatus(201)->json('data.order.id');
        self::assertSame(3, (int) DB::table('stock_balances')->where('sku_id', $sku)->value('reserved_qty'));

        // F04-API-004 is POST, not DELETE: the cancel is a command with a body, not a removal.
        $this->post('/api/v1/orders/'.$orderId.'/cancel',
            ['reason' => 'changed my mind'],
            $this->headers(['HTTP_IF_MATCH' => '"order-'.$orderId.'-v1"',
                'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]))->assertOk();

        self::assertSame(0, (int) DB::table('stock_balances')->where('sku_id', $sku)->value('reserved_qty'));
        self::assertSame('released', DB::table('reservations')->where('sku_id', $sku)->value('status'));
        $audit = json_decode((string) DB::table('audit_events')->where('event_type', 'orders.cancelled_by_customer')
            ->value('safe_metadata'), true, flags: JSON_THROW_ON_ERROR);
        self::assertTrue($audit['stock_released']);
    }

    public function test_an_online_hold_expires_in_the_fifteen_minutes_the_decision_names(): void
    {
        // Nothing else in the suite reads `expires_at`, so without this a change back to a day would stay green:
        // DR-GAP14-COD-001 decides fifteen minutes for the online payment reservation and forbids inventing a
        // substitute deadline, and this is the assertion that holds it.
        $orderId = $this->transferOrder();

        $expires = DB::table('reservations')->where('order_id', $orderId)->value('expires_at');
        self::assertNotNull($expires, 'an online hold must carry the window it lapses on');
        $placedAt = Carbon::parse((string) DB::table('orders')->where('id', $orderId)->value('created_at'));
        self::assertEqualsWithDelta(15.0, (float) $placedAt->diffInMinutes(Carbon::parse((string) $expires), false),
            1.0, 'the online hold is fifteen minutes from placement');
    }

    public function test_a_cash_hold_carries_no_timer(): void
    {
        // Cash reserves at confirmation and is released by a cancel, a delivery failure or a return, never by a clock.
        $this->cartWith(['quantity' => 1]);
        $orderId = (string) $this->place($this->quote())->assertStatus(201)->json('data.order.id');

        self::assertNull(DB::table('reservations')->where('order_id', $orderId)->value('expires_at'));
    }

    public function test_a_transfer_order_takes_one_screenshot(): void
    {
        $orderId = $this->transferOrder();
        $key = (string) Str::uuid();

        $proof = $this->upload($orderId, $key)->assertStatus(201)->json('data.proof');
        $replay = $this->upload($orderId, $key)->assertStatus(201)->json('data.proof');

        self::assertSame($proof['id'], $replay['id'], 'A retried upload returns the proof it already stored.');
        self::assertSame($orderId, $proof['order_id']);
        self::assertSame('image/png', $proof['mime_type']);
        self::assertSame(1, DB::table('order_payment_proofs')->count());
        Storage::disk('catalog_private')->assertExists((string) DB::table('order_payment_proofs')->value('storage_key'));
        $order = DB::table('orders')->where('id', $orderId)->first();
        self::assertSame('created', $order->order_state, 'A screenshot is a claim, not a payment.');
        self::assertSame('pending', $order->payment_state);
    }

    public function test_a_second_screenshot_is_refused(): void
    {
        $orderId = $this->transferOrder();
        $this->upload($orderId, (string) Str::uuid())->assertStatus(201);

        $this->upload($orderId, (string) Str::uuid())->assertStatus(409)->assertJsonPath('code', 'PAYMENT_PROOF_EXISTS');
        self::assertSame(1, DB::table('order_payment_proofs')->count());
    }

    public function test_a_cod_order_takes_no_screenshot(): void
    {
        $this->cartWith(['quantity' => 1]);
        $orderId = (string) $this->place($this->quote())->assertStatus(201)->json('data.order.id');

        $this->upload($orderId, (string) Str::uuid())
            ->assertStatus(409)->assertJsonPath('code', 'PAYMENT_PROOF_NOT_APPLICABLE');
    }

    public function test_a_file_that_is_not_an_image_is_refused(): void
    {
        $orderId = $this->transferOrder();

        $this->upload($orderId, (string) Str::uuid(), 'notes.txt', 'plain text')
            ->assertStatus(415)->assertJsonPath('code', 'UNSUPPORTED_MEDIA_TYPE');
        self::assertSame(0, DB::table('order_payment_proofs')->count());
    }

    public function test_an_order_that_is_not_the_buyers_is_a_404(): void
    {
        $this->upload('999999999', (string) Str::uuid())->assertStatus(404);
    }

    public function test_a_batch_tracked_cart_is_quoted_because_a_quote_reserves_nothing(): void
    {
        // Flipped from "gets no quote": the preview used to refuse a tracked line because placement did too. The
        // quote reserves nothing, so the only thing that can refuse a tracked line is having no stock to hold, and
        // that is answered at placement.
        $this->cartWith(['quantity' => 1], tracking: 'batch');

        $preview = $this->preview()->assertOk()->json('data');

        self::assertTrue($preview['can_place_order']);
        self::assertIsString($preview['quote_token']);
        self::assertSame([], $preview['issues']);
    }

    /** A lot with a released balance, for a batch-tracked SKU. */
    private function lot(string $skuId, string $expiry, int $released): string
    {
        $lotId = (string) DB::table('lots')->insertGetId(['created_at' => now(), 'updated_at' => now(),
            'sku_id' => $skuId, 'internal_code' => 'LOT-'.Str::upper(Str::random(12)),
            'manufacturer_lot' => 'M-'.Str::upper(Str::random(6)), 'expiry_date' => $expiry,
            'manufactured_date' => null, 'blocked' => 0, 'block_reason' => null, 'version' => 1]);
        DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => $skuId,
            'lot_id' => $lotId, 'released_qty' => $released, 'quarantine_qty' => 0, 'blocked_qty' => 0,
            'reserved_qty' => 0, 'version' => 1]);

        return $lotId;
    }

    public function test_an_expired_quote_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);
        $token = $this->quote();

        $this->travel(6)->minutes();

        $this->place($token)->assertStatus(422)->assertJsonPath('code', 'QUOTE_INVALID');
        self::assertSame(0, DB::table('orders')->count());
    }

    public function test_an_oversized_screenshot_is_refused(): void
    {
        $orderId = $this->transferOrder();
        $big = UploadedFile::fake()->create('receipt.png', 6000, 'image/png');

        $this->call('POST', '/api/v1/orders/'.$orderId.'/payment-proof', [], $this->cookies(),
            ['file' => $big], $this->server(['CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic',
                'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]), null)
            ->assertStatus(413)->assertJsonPath('code', 'FILE_TOO_LARGE');
        self::assertSame(0, DB::table('order_payment_proofs')->count());
    }

    public function test_the_assent_hash_is_reproducible_from_the_order(): void
    {
        $this->cartWith(['quantity' => 2]);
        $version = $this->version();
        $orderId = (string) $this->place($this->quote())->assertStatus(201)->json('data.order.id');

        $order = DB::table('orders')->where('id', $orderId)->first();
        $facts = DB::table('order_lines')->where('order_id', $orderId)->orderBy('id')->get()
            ->map(static fn (object $line): string => $line->sku_id.':'.$line->unit_price.':'.$line->quantity)->all();
        sort($facts);
        $expected = hash('sha256', json_encode([(string) $order->cart_id, $version, $facts], JSON_THROW_ON_ERROR));

        self::assertSame($expected, (string) $order->price_assent_hash,
            'A reader can recompute what was assented to: the cart, its version and every line at its price and quantity.');
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', (string) $order->price_assent_hash);
    }

    #[Group('smoke')]
    public function test_checkout_smoke(): void
    {
        $this->cartWith(['quantity' => 3], price: '250.00');

        $preview = $this->preview()->assertOk()->json('data');

        self::assertSame('750.00', $preview['grand_total']);
        self::assertTrue($preview['can_place_order']);
        self::assertIsString($preview['quote_token']);
    }

    /** @param array<string,mixed> $overrides */
    private function preview(array $overrides = []): TestResponse
    {
        // The preview input carries neither the quote token nor the rail: the token is
        // the placement's, and the rail is chosen when the order is placed.
        $body = array_diff_key($overrides + $this->body(), ['quote_token' => true, 'payment_option' => true]);

        return $this->post('/api/v1/checkout/preview', $body, $this->headers());
    }

    /** An online order waiting for the owner's confirmation. */
    /**
     * A transfer rail is off until he gives it a destination, so a test that pays by
     * transfer has to open one first: that is the same rule the storefront obeys.
     */
    private function enableTransfer(string $code): void
    {
        DB::table('payment_options')->where('code', $code)->update(['destination' => '01000000000',
            'is_enabled' => true, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }

    private function transferOrder(): string
    {
        $this->cartWith(['quantity' => 1]);

        $this->enableTransfer('instapay');

        return (string) $this->place($this->quote(['payment_method' => 'online']),
            ['payment_method' => 'online', 'payment_option' => 'instapay'])->assertStatus(201)->json('data.order.id');
    }

    private function upload(string $orderId, string $key, string $name = 'receipt.png',
        ?string $contents = null): TestResponse
    {
        // A real one-pixel PNG, so the type check reads the bytes rather than the name.
        $png = $contents ?? base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/AL+2wUAAAAASUVORK5CYII=', true);
        $file = UploadedFile::fake()->createWithContent($name, $png);

        return $this->call('POST', '/api/v1/orders/'.$orderId.'/payment-proof', [], $this->cookies(),
            ['file' => $file], $this->server(['CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic',
                'HTTP_IDEMPOTENCY_KEY' => $key]), null);
    }

    private function quote(array $overrides = []): string
    {
        $token = $this->preview($overrides)->assertOk()->json('data.quote_token');
        self::assertIsString($token);

        return $token;
    }

    /** @param array<string,mixed> $overrides */
    private function place(string $token, array $overrides = []): TestResponse
    {
        return $this->post('/api/v1/orders', $overrides + $this->body($token), $this->headers());
    }

    /** @return array<string,mixed> */
    private function body(?string $token = null): array
    {
        return ['cart_version' => $this->version(), 'quote_token' => $token, 'payment_method' => 'cod',
            'payment_option' => 'cash_on_delivery', 'address' => $this->address()];
    }

    /** @return array<string,string|null> */
    private function address(array $overrides = []): array
    {
        return $overrides + ['recipient_name' => 'من', 'mobile' => '01022322742',
            'street_details' => 'شارع الجيش 12', 'region_code' => 'DK', 'delivery_notes' => null];
    }

    private function version(): int
    {
        return (int) DB::table('carts')->where('customer_id', $this->customerId)->value('version');
    }

    /** A cart holding one line, returned as the sku id. */
    private function cartWith(array $line, bool $published = true, string $price = '100.00',
        string $tracking = 'untracked'): string
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);
        $sku = $this->seededSku(published: $published, price: $price, tracking: $tracking);
        $this->put('/api/v1/cart/items/'.$sku, $line,
            $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk();

        return $sku;
    }

    private function tag(): string
    {
        return '"v'.$this->version().'-cart"';
    }

    private function seededSku(bool $published = true, string $price = '100.00',
        string $tracking = 'untracked'): string
    {
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $id = (string) DB::table('skus')->insertGetId(['category_id' => $categoryId,
            'sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => $tracking, 'expiry_required' => false,
            'publication_status' => $published ? 'published' : 'draft',
            'seed_batch' => 'seed-2026-12-12', 'current_price' => $price, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        if ($tracking === 'untracked') {
            // An untracked SKU's stock is one aggregate balance row with no lot, which is what the seed writes and
            // what placement reserves against. A tracked SKU gets its stock through lots, so the test that needs
            // some adds them itself.
            DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => $id,
                'lot_id' => null, 'released_qty' => 500, 'quarantine_qty' => 0, 'blocked_qty' => 0,
                'reserved_qty' => 0, 'version' => 1]);
        }

        return $id;
    }

    private function fakeFirebase(): void
    {
        $principal = new FirebasePrincipal('synthetic-project', 'synthetic-uid', 'checkout@example.test',
            'checkout@example.test', true, false, 'password', now()->timestamp - 60, now()->timestamp - 30);
        $auth = Mockery::mock(CustomerFirebaseAuth::class);
        $auth->shouldReceive('verifyIdToken')->andReturn($principal);
        $auth->shouldReceive('verifySessionCookie')->andReturn($principal);
        $auth->shouldReceive('createSessionCookie')->andReturn('synthetic-session-cookie');
        $this->app->instance(CustomerFirebaseAuth::class, $auth);
    }

    private function signIn(): void
    {
        $now = now();
        $this->customerId = (string) DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'synthetic-uid',
            'email' => 'checkout@example.test', 'mobile' => '201022322742', 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->handle = bin2hex(random_bytes(32));
        DB::table('customer_web_sessions')->insert(['handle_hash' => hash('sha256', $this->handle),
            'customer_id' => $this->customerId,
            'firebase_session_cookie_ciphertext' => Crypt::encryptString('synthetic-session-cookie'),
            'csrf_hash' => hash('sha256', $this->csrf), 'auth_version' => 1, 'created_at' => $now,
            'expires_at' => $now->copy()->addHour()]);
    }

    private function headers(array $extra = []): array
    {
        return $extra + ['HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CUSTOMER_CSRF' => $this->csrf,
            'CONTENT_TYPE' => 'application/json'];
    }

    public function get($uri, array $headers = [], $cookies = []): TestResponse
    {
        return $this->send('GET', $uri, [], $headers);
    }

    public function post($uri, array $data = [], array $headers = [], $cookies = []): TestResponse
    {
        return $this->send('POST', $uri, $data, $headers);
    }

    public function put($uri, array $data = [], array $headers = [], $cookies = []): TestResponse
    {
        return $this->send('PUT', $uri, $data, $headers);
    }

    public function delete($uri, array $headers = [], $data = [], $cookies = []): TestResponse
    {
        return $this->send('DELETE', $uri, $data, $headers);
    }

    /** One path for every verb: the cookies are the raw ones the middleware reads. */
    private function send(string $method, string $uri, array $data, array $headers): TestResponse
    {
        $isWrite = in_array($method, ['GET', 'HEAD'], true) === false;
        if ($isWrite && array_key_exists('HTTP_IDEMPOTENCY_KEY', $headers) === false) {
            $headers['HTTP_IDEMPOTENCY_KEY'] = (string) Str::uuid();
        }
        $content = in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $data, JSON_THROW_ON_ERROR);

        return $this->call($method, $uri, [], $this->cookies(), [], $this->server($headers), $content);
    }

    /** @return array<string,string> */
    private function cookies(): array
    {
        return [config('customer_identity.session_cookie') => $this->handle,
            config('customer_identity.csrf_cookie') => $this->csrf];
    }

    /** @return array<string,string> */
    private function server(array $extra = []): array
    {
        return $extra + ['HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CUSTOMER_CSRF' => $this->csrf,
            'CONTENT_TYPE' => 'application/json'];
    }
}
