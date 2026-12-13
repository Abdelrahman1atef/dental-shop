<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

/**
 * F04-API-001 and F04-API-002: a buyer reads their own orders and nobody else's.
 *
 * The rule worth proving is the scope: the list carries only this customer's
 * rows, and another buyer's order id answers the same 404 as one that does not
 * exist, so the read cannot be used to learn which ids are real.
 */
final class F04CustomerOrderReadMySqlTest extends TestCase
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
