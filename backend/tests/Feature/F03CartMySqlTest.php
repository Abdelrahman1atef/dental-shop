<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The cart (F03-API-001 to 004) against the isolated MySQL 8.4 profile.
 *
 * The rules under test are the ones the design promised: one active cart per
 * customer, absolute quantities, a version tag on every write, and the price the
 * buyer actually saw kept so a change needs their assent (BR-011, FR-ORD-007).
 */
final class F03CartMySqlTest extends MySqlCatalogSuiteTestCase
{
    private string $handle;

    private string $csrf = 'synthetic-csrf-token-for-the-cart-suite';

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->fakeFirebase();
        $this->signIn();
        // The customer session and CSRF cookies are the ones the middleware
        // reads; they are set unencrypted because this suite talks to the API
        // directly rather than through a browser.
        $this->withUnencryptedCookies([config('customer_identity.session_cookie') => $this->handle,
            config('customer_identity.csrf_cookie') => $this->csrf]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_customer_with_no_cart_reads_null(): void
    {
        $response = $this->get('/api/v1/cart', $this->headers());
        self::assertSame(200, $response->status(), 'refused with: '.$response->getContent());
        $response->assertJsonPath('data', null);
    }

    public function test_opening_a_cart_twice_returns_the_same_one(): void
    {
        $first = $this->get('/api/v1/cart', $this->headers());
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201)->assertJsonPath('data.version', 1);
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(200);

        self::assertSame(1, DB::table('carts')->where('customer_id', $this->customerId)->count(),
            'A second open returns the active cart rather than creating another.');
        self::assertNull($first->json('data'));
    }

    public function test_quantity_is_absolute_not_incremental(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()->assertJsonPath('data.items.0.quantity', 2);
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 5], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()->assertJsonPath('data.items.0.quantity', 5);
    }

    public function test_a_published_sku_is_purchasable_without_the_seed_marker(): void
    {
        // This assertion used to be the opposite: a SKU that did not come from the seed was refused
        // with SKU_NOT_SEEDED. The marker existed because a priced SKU would otherwise have become
        // buyable with no publication decision behind it, and that decision now exists and is gated
        // (F02-API-016, DR-F02-PUBLISH-001). Keeping the refusal would mean a product the owner
        // created and published never appears in the shop.
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku(seed: false);
        $line = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()->json('data.items.0');

        self::assertTrue($line['is_purchasable']);
        self::assertSame([], $line['issues']);
    }

    public function test_an_unpublished_sku_cannot_be_added(): void
    {
        // This assertion used to be the opposite: the line was accepted and came back is_purchasable false with
        // SKU_NOT_PUBLISHED. Accepting it put a product in the basket that checkout could never take, and the buyer
        // learned that at the last step. The refusal now happens at add time, with the same code the projection would
        // have reported, and the cart is left as it was.
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku(published: false);
        $tag = $this->tag();
        $refused = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $tag]));
        $refused->assertStatus(409);
        self::assertSame('SKU_NOT_PUBLISHED', $refused->json('code'));
        self::assertSame($tag, $this->tag());
        self::assertSame(0, DB::table('cart_lines')->count());
        self::assertSame([], $this->get('/api/v1/cart', $this->headers())->json('data.items'));
    }

    public function test_an_unpriced_sku_cannot_be_added(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        DB::table('skus')->where('id', $sku)->update(['current_price' => null]);

        $refused = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $this->tag()]));
        $refused->assertStatus(409);
        self::assertSame('SKU_UNPRICED', $refused->json('code'));
        self::assertSame(0, DB::table('cart_lines')->count());
    }

    public function test_a_line_whose_product_is_unpublished_cannot_be_raised(): void
    {
        // The refusal is not only about new lines: a line the buyer already holds stops being editable once the
        // product is withdrawn, because the same write would be the shop selling something it has taken off sale.
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk();
        DB::table('skus')->where('id', $sku)->update(['publication_status' => 'draft']);

        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))
            ->assertStatus(409);
        self::assertSame(1, DB::table('cart_lines')->where('sku_id', $sku)->value('quantity'));
    }

    public function test_a_changed_price_needs_the_buyers_assent(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku(price: '100.00');
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()
            ->assertJsonPath('data.items.0.last_seen_unit_price', '100.00');
        DB::table('skus')->where('id', $sku)->update(['current_price' => '120.00']);

        $line = $this->get('/api/v1/cart', $this->headers())->assertOk()->json('data.items.0');
        self::assertTrue($line['requires_assent']);
        self::assertFalse($line['is_purchasable'], 'A price that moved under the buyer is not silently accepted.');
        self::assertSame('100.00', $line['last_seen_unit_price']);
        self::assertSame(['PRICE_CHANGED'], $line['issues']);

        $assented = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2, 'assent' => true], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))
            ->assertOk()->json('data.items.0');
        self::assertFalse($assented['requires_assent']);
        self::assertTrue($assented['is_purchasable']);
        self::assertSame('120.00', $assented['last_seen_unit_price']);
    }

    public function test_a_stale_tag_is_refused_and_changes_nothing(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk();

        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 9], $this->headers(['HTTP_IF_MATCH' => '"v1-cart"']))
            ->assertStatus(412);
        self::assertSame(1, (int) DB::table('cart_lines')->where('sku_id', $sku)->value('quantity'));
    }

    public function test_removing_a_line_that_is_not_there_is_a_404(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $this->delete('/api/v1/cart/items/'.$sku, $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertStatus(404);
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk();
        $this->delete('/api/v1/cart/items/'.$sku, $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()->assertJsonPath('data.items', []);
    }

    public function test_a_replayed_add_does_not_double_the_line(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $key = (string) Str::uuid();
        // The tag is part of the request body's fingerprint, so the replay has to
        // carry the tag the first attempt carried, not the one the cart holds now.
        $tag = $this->tag();
        $first = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2],
            $this->headers(['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $tag]))->assertOk();
        $replay = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2],
            $this->headers(['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $tag]))->assertOk();

        // The JSON column reorders keys, so the values are compared, not their order.
        self::assertEquals($first->json('data'), $replay->json('data'),
            'A replay returns what it returned the first time.');
        self::assertSame(1, DB::table('cart_lines')->where('sku_id', $sku)->count());
        self::assertSame(2, (int) DB::table('cart_lines')->where('sku_id', $sku)->value('quantity'));
        self::assertSame(1, DB::table('idempotency_records')->where('operation', 'F03-API-003')->count());
        $cartId = (string) DB::table('carts')->where('customer_id', $this->customerId)->value('id');
        $recordedId = (string) DB::table('idempotency_records')->where('operation', 'F03-API-003')->value('result_id');
        self::assertSame($cartId, $recordedId, 'The record names the cart it acted on, not just the kind of result.');
    }

    public function test_a_write_without_a_tag_is_refused(): void
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);
        $sku = $this->seededSku();

        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->headers())
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->delete('/api/v1/cart/items/'.$sku, $this->headers())
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        self::assertSame(0, DB::table('cart_lines')->where('sku_id', $sku)->count(),
            'A write with no tag changes nothing.');
        self::assertSame(1, (int) DB::table('carts')->where('customer_id', $this->customerId)->value('version'));
    }

    public function test_a_form_encoded_body_is_refused(): void
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);
        $sku = $this->seededSku();

        $this->call('PUT', '/api/v1/cart/items/'.$sku, ['quantity' => 1], $this->cookies(), [],
            $this->server(['HTTP_IF_MATCH' => $this->tag(), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
                'CONTENT_TYPE' => 'application/x-www-form-urlencoded']), null)
            ->assertStatus(415)->assertJsonPath('code', 'UNSUPPORTED_MEDIA_TYPE');
        self::assertSame(0, DB::table('cart_lines')->where('sku_id', $sku)->count());
    }

    public function test_the_same_key_with_a_different_body_is_refused(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();
        $key = (string) Str::uuid();
        $tag = $this->tag();
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 2],
            $this->headers(['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $tag]))->assertOk();
        $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 7],
            $this->headers(['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $tag]))
            ->assertStatus(409);
        self::assertSame(2, (int) DB::table('cart_lines')->where('sku_id', $sku)->value('quantity'));
    }

    public function test_a_write_without_a_key_is_refused(): void
    {
        $this->post('/api/v1/cart', [], $this->headers());
        $sku = $this->seededSku();

        $this->call('PUT', '/api/v1/cart/items/'.$sku, [], $this->cookies(), [],
            $this->server(['HTTP_IF_MATCH' => $this->tag()]),
            json_encode(['quantity' => 1], JSON_THROW_ON_ERROR))->assertStatus(400);
    }

    #[Group('smoke')]
    public function test_cart_smoke(): void
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);
        $sku = $this->seededSku(price: '250.00');
        $cart = $this->put('/api/v1/cart/items/'.$sku, ['quantity' => 3],
            $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk()->json('data');

        self::assertTrue($cart['items'][0]['is_purchasable']);
        self::assertSame('750.00', $cart['subtotal']);
        $read = $this->get('/api/v1/cart', $this->headers())->assertOk();
        self::assertSame($cart['subtotal'], $read->json('data.subtotal'));
    }

    private function fakeFirebase(): void
    {
        $principal = new FirebasePrincipal('synthetic-project', 'synthetic-uid', 'cart@example.test',
            'cart@example.test', true, false, 'password', now()->timestamp - 60, now()->timestamp - 30);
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
            'email' => 'cart@example.test', 'mobile' => '201022322742', 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->handle = bin2hex(random_bytes(32));
        DB::table('customer_web_sessions')->insert(['handle_hash' => hash('sha256', $this->handle),
            'customer_id' => $this->customerId,
            'firebase_session_cookie_ciphertext' => Crypt::encryptString('synthetic-session-cookie'),
            'csrf_hash' => hash('sha256', $this->csrf), 'auth_version' => 1, 'created_at' => $now,
            'expires_at' => $now->copy()->addHour()]);
    }

    private function seededSku(bool $seed = true, bool $published = true, string $price = '100.00'): string
    {
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return (string) DB::table('skus')->insertGetId(['category_id' => $categoryId,
            'sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => $published ? 'published' : 'draft',
            'seed_batch' => $seed ? 'seed-2026-12-12' : null,
            'current_price' => $price, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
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
        $cookies = [];
        $cookies[config('customer_identity.session_cookie')] = $this->handle;
        $cookies[config('customer_identity.csrf_cookie')] = $this->csrf;

        return $cookies;
    }

    /** @return array<string,string> */
    private function server(array $extra = []): array
    {
        return $extra + ['HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_CUSTOMER_CSRF' => $this->csrf,
            'CONTENT_TYPE' => 'application/json'];
    }

    /** The tag of the cart as it stands now; every write has to carry one. */
    private function tag(): string
    {
        $version = DB::table('carts')->where('customer_id', $this->customerId)
            ->where('state', 'active')->value('version');

        return '"v'.$version.'-cart"';
    }
}
