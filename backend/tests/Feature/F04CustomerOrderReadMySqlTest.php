<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * F04-API-001 and F04-API-002: a buyer reads their own orders and nobody else's.
 *
 * The rule worth proving is the scope: the list carries only this customer's
 * rows, and another buyer's order id answers the same 404 as one that does not
 * exist, so the read cannot be used to learn which ids are real.
 */
final class F04CustomerOrderReadMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1';

    private string $handle;

    private string $csrf = 'synthetic-csrf-token-for-the-order-read-suite';

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('o', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->fakeFirebase();
        $this->signIn('order-read@example.test');
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_list_carries_only_this_buyers_orders(): void
    {
        $mine = $this->order($this->customerId, 'ORD-MINE-1');
        $theirs = $this->order($this->otherCustomer(), 'ORD-THEIRS-1');

        $response = $this->read(self::BASE.'/orders')->assertOk();

        self::assertSame([$mine], array_column($response->json('data'), 'id'));
        self::assertNotContains($theirs, array_column($response->json('data'), 'id'));
        // The buyer DTO is the admin row minus one key, so the key set is asserted
        // rather than only the absent one: a field added to the admin projection
        // must not appear in a buyer's response by accident.
        self::assertSame(['id', 'order_number', 'order_state', 'payment_method', 'payment_option', 'confirmed_at', 'self_cancel_until',
            'subtotal', 'discount_total', 'tax_total', 'delivery_fee', 'grand_total', 'currency', 'current_revision',
            'version', 'created_at', 'payment_state', 'delivery_state', 'refund_state', 'allowed_actions', 'items',
            'address'], array_keys($response->json('data.0')),
            'The approved Order DTO is AdminOrder without customer_id, and nothing else.');
        self::assertSame(1, $response->json('pagination.total'));
    }

    public function test_the_detail_answers_for_my_order_and_404s_for_another(): void
    {
        $mine = $this->order($this->customerId, 'ORD-MINE-2');
        $theirs = $this->order($this->otherCustomer(), 'ORD-THEIRS-2');

        $detail = $this->read(self::BASE.'/orders/'.$mine)->assertOk();
        self::assertSame($mine, $detail->json('data.id'));
        self::assertNotNull($detail->headers->get('ETag'), 'A versioned order returns its version as a tag.');

        $this->read(self::BASE.'/orders/'.$theirs)->assertNotFound();
        $this->read(self::BASE.'/orders/99999999')->assertNotFound();
    }

    public function test_the_filters_and_the_sort_are_the_ones_the_row_names(): void
    {
        $this->order($this->customerId, 'ORD-STATE-1', ['order_state' => 'confirmed', 'created_at' => now()->subDay()]);
        $second = $this->order($this->customerId, 'ORD-STATE-2', ['order_state' => 'cancelled']);

        $confirmed = $this->read(self::BASE.'/orders?order_state=confirmed')->assertOk();
        self::assertSame(['ORD-STATE-1'], array_column($confirmed->json('data'), 'order_number'));

        $sorted = $this->read(self::BASE.'/orders?sort_by=created_at&sort_direction=asc')->assertOk();
        self::assertSame(['ORD-STATE-1', 'ORD-STATE-2'], array_column($sorted->json('data'), 'order_number'));

        $this->read(self::BASE.'/orders?order_state=invented')->assertStatus(422);
        $this->read(self::BASE.'/orders?sort_by=order_number')->assertStatus(422);
        $this->read(self::BASE.'/orders?per_page=101')->assertStatus(422);
        $this->read(self::BASE.'/orders?search=x')->assertStatus(400);
        self::assertNotNull($second);
    }

    public function test_a_buyer_cancels_their_own_order_while_the_payment_is_unverified(): void
    {
        $order = $this->order($this->customerId, 'ORD-CANCEL-1', [
            'order_state' => 'created', 'payment_state' => 'pending', 'payment_method' => 'online',
            'confirmed_at' => null]);

        $response = $this->cancel($order, 1, ['reason' => 'ordered the wrong pack'])->assertOk();

        self::assertSame('cancelled', $response->json('data.order_state'));
        self::assertSame('none', $response->json('data.refund_state'));
        self::assertSame(2, $response->json('data.version'));
        self::assertSame('"order-'.$order.'-v2"', $response->headers->get('ETag'));
        $audit = DB::table('audit_events')->where('event_type', 'orders.cancelled_by_customer')
            ->where('subject_id', $order)->first();
        self::assertNotNull($audit);
        self::assertSame('customer', $audit->actor_type);
        self::assertSame($this->customerId, (string) $audit->actor_customer_id);
        $metadata = json_decode((string) $audit->safe_metadata, true);
        // No order holds stock yet, and the audit row says what happened rather than what a later
        // slice will do.
        self::assertFalse($metadata['stock_released']);
        self::assertSame('ordered the wrong pack', $metadata['reason']);
        self::assertSame('none', $metadata['refund_state']);
    }

    public function test_a_verified_payment_is_the_owners_decision_not_the_buyers(): void
    {
        $order = $this->order($this->customerId, 'ORD-CANCEL-2', ['payment_state' => 'paid']);

        $this->cancel($order, 1)->assertStatus(409)->assertJsonPath('code', 'OWNER_APPROVAL_REQUIRED');
        self::assertSame('confirmed', DB::table('orders')->where('id', $order)->value('order_state'));
    }

    public function test_a_payment_under_review_cannot_be_withdrawn_by_the_buyer(): void
    {
        // The proof did not add up and someone is looking at it. Withdrawing the order here would destroy
        // the evidence of what the buyer submitted, so the state refuses and the review finishes first.
        $order = $this->order($this->customerId, 'ORD-CANCEL-8', [
            'order_state' => 'created', 'payment_state' => 'review_required', 'payment_method' => 'online']);

        $this->cancel($order, 1)->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertSame('created', DB::table('orders')->where('id', $order)->value('order_state'));
    }

    public function test_a_failed_or_unknown_payment_is_still_cancellable(): void
    {
        foreach (['failed', 'unknown'] as $state) {
            $order = $this->order($this->customerId, 'ORD-CANCEL-'.$state, [
                'order_state' => 'created', 'payment_state' => $state, 'payment_method' => 'online']);
            $this->cancel($order, 1)->assertOk();
        }
    }

    public function test_a_missing_cash_window_is_closed_rather_than_open_ended(): void
    {
        // Placement always writes self_cancel_until, so a null one is a record that is not what placement
        // writes; reading it as open-ended is how a missing value becomes a cancel after the parcel is packed.
        $order = $this->order($this->customerId, 'ORD-CANCEL-9', [
            'order_state' => 'created', 'self_cancel_until' => null]);

        $this->cancel($order, 1)->assertStatus(409)->assertJsonPath('code', 'CANCEL_WINDOW_CLOSED');
    }

    public function test_a_cancelled_order_cannot_be_cancelled_again_under_a_fresh_key(): void
    {
        $order = $this->order($this->customerId, 'ORD-CANCEL-10', [
            'order_state' => 'created', 'self_cancel_until' => now()->addMinutes(10)]);
        $this->cancel($order, 1)->assertOk();
        // Cancellation is terminal, and a new key is a new request: it must not reopen or re-cancel.
        $this->cancel($order, 2)->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.cancelled_by_customer')
            ->where('subject_id', $order)->count());
    }

    public function test_an_order_past_confirmed_refuses_the_buyers_cancel(): void
    {
        foreach (['picking', 'packed', 'handed_to_carrier', 'delivered'] as $state) {
            $order = $this->order($this->customerId, 'ORD-CANCEL-'.$state, ['order_state' => $state]);
            $this->cancel($order, 1)->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
            self::assertSame($state, DB::table('orders')->where('id', $order)->value('order_state'));
        }
    }

    public function test_a_cash_on_delivery_order_stops_being_cancellable_when_its_window_closes(): void
    {
        $inside = $this->order($this->customerId, 'ORD-CANCEL-3', [
            'order_state' => 'created', 'self_cancel_until' => now()->addMinutes(5)]);
        $this->cancel($inside, 1)->assertOk();

        $closed = $this->order($this->customerId, 'ORD-CANCEL-4', [
            'order_state' => 'created', 'self_cancel_until' => now()->subMinute()]);
        $this->cancel($closed, 1)->assertStatus(409)->assertJsonPath('code', 'CANCEL_WINDOW_CLOSED');
        self::assertSame('created', DB::table('orders')->where('id', $closed)->value('order_state'));
    }

    public function test_another_buyers_order_and_a_stale_tag_are_both_refused(): void
    {
        $theirs = $this->order($this->otherCustomer(), 'ORD-CANCEL-5', ['order_state' => 'created']);
        $this->cancel($theirs, 1)->assertNotFound();

        $mine = $this->order($this->customerId, 'ORD-CANCEL-6', ['order_state' => 'created']);
        $this->cancel($mine, 2)->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        // A missing tag is a request the contract does not define, and it says so rather than
        // guessing which version the buyer meant.
        $this->call('POST', self::BASE.'/orders/'.$mine.'/cancel', [], $this->cookies(), [],
            $this->writeServer() + ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        self::assertSame('created', DB::table('orders')->where('id', $mine)->value('order_state'));
    }

    public function test_the_same_key_does_not_cancel_twice(): void
    {
        $order = $this->order($this->customerId, 'ORD-CANCEL-7', [
            'order_state' => 'created', 'self_cancel_until' => now()->addMinutes(10)]);
        $key = (string) Str::uuid();

        $first = $this->cancel($order, 1, [], $key)->assertOk();
        $replay = $this->cancel($order, 1, [], $key)->assertOk();
        self::assertSame($first->json('data.version'), $replay->json('data.version'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'orders.cancelled_by_customer')
            ->where('subject_id', $order)->count());
    }

    /** @param array<string,mixed> $body */
    private function cancel(string $orderId, int $version, array $body = [], ?string $key = null): TestResponse
    {
        $server = $this->writeServer() + ['HTTP_IF_MATCH' => '"order-'.$orderId.'-v'.$version.'"'];

        return $this->call('POST', self::BASE.'/orders/'.$orderId.'/cancel', [], $this->cookies(), [],
            $server + ['HTTP_IDEMPOTENCY_KEY' => $key ?? (string) Str::uuid()],
            $body === [] ? '' : json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array<string,string> */
    private function cookies(): array
    {
        return [config('customer_identity.session_cookie') => $this->handle,
            config('customer_identity.csrf_cookie') => $this->csrf];
    }

    /** @return array<string,string> */
    private function writeServer(): array
    {
        return ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
            'HTTP_X_CUSTOMER_CSRF' => $this->csrf];
    }

    private function read(string $uri): TestResponse
    {
        return $this->call('GET', $uri, [], [config('customer_identity.session_cookie') => $this->handle,
            config('customer_identity.csrf_cookie') => $this->csrf], [], [
                'HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
                'HTTP_X_CUSTOMER_CSRF' => $this->csrf]);
    }

    /** @param array<string,mixed> $overrides */
    private function order(string $customerId, string $number, array $overrides = []): string
    {
        $now = now();
        $cartId = DB::table('carts')->insertGetId(['customer_id' => $customerId, 'state' => 'ordered', 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);

        return (string) DB::table('orders')->insertGetId($overrides + [
            'created_at' => $now, 'updated_at' => $now, 'order_number' => $number,
            'public_id' => (string) Str::ulid(), 'customer_id' => $customerId, 'cart_id' => $cartId,
            'payment_method' => 'cod', 'order_state' => 'confirmed', 'payment_state' => 'unpaid',
            'delivery_state' => 'not_dispatched', 'confirmed_at' => $now,
            'subtotal' => '100.00', 'discount_total' => '0.00', 'grand_total' => '100.00', 'currency' => 'EGP',
            'price_assent_hash' => str_repeat('a', 64), 'price_assented_at' => $now,
            'current_revision' => 1, 'version' => 1]);
    }

    private function otherCustomer(): string
    {
        $now = now();

        return (string) DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'other-uid',
            'email' => 'other@example.test', 'mobile' => '201000000001', 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function fakeFirebase(): void
    {
        $principal = new FirebasePrincipal('synthetic-project', 'synthetic-uid', 'order-read@example.test',
            'order-read@example.test', true, false, 'password', now()->timestamp - 60, now()->timestamp - 30);
        $auth = Mockery::mock(CustomerFirebaseAuth::class);
        $auth->shouldReceive('verifyIdToken')->andReturn($principal);
        $auth->shouldReceive('verifySessionCookie')->andReturn($principal);
        $auth->shouldReceive('createSessionCookie')->andReturn('synthetic-session-cookie');
        $this->app->instance(CustomerFirebaseAuth::class, $auth);
    }

    private function signIn(string $email): void
    {
        $now = now();
        $this->customerId = (string) DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => 'synthetic-uid',
            'email' => $email, 'mobile' => '201022322742', 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->handle = bin2hex(random_bytes(32));
        DB::table('customer_web_sessions')->insert(['handle_hash' => hash('sha256', $this->handle),
            'customer_id' => $this->customerId,
            'firebase_session_cookie_ciphertext' => Crypt::encryptString('synthetic-session-cookie'),
            'csrf_hash' => hash('sha256', $this->csrf), 'auth_version' => 1, 'created_at' => $now,
            'expires_at' => $now->copy()->addHour()]);
    }
}
