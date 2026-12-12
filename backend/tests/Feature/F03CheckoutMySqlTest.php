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
use Tests\TestCase;

/**
 * The checkout preview (F03-API-007) against the isolated MySQL 8.4 profile.
 *
 * The rules under test are the ones the design promised for this stage: a quote
 * is issued only when the cart can actually be ordered, the buyer's assent is
 * required rather than assumed when a price moved, a cart that changed under the
 * page is refused instead of repriced, and a place we do not deliver to gets no
 * quote at all.
 */
final class F03CheckoutMySqlTest extends TestCase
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
        DB::beginTransaction();
        $this->fakeFirebase();
        $this->signIn();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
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
        $this->cartWith(['quantity' => 1], published: false);

        $preview = $this->preview()->assertOk()->json('data');

        self::assertFalse($preview['can_place_order']);
        self::assertNull($preview['quote_token']);
        self::assertSame(['SKU_NOT_PUBLISHED'], array_column($preview['issues'], 'code'));
    }

    public function test_an_empty_cart_cannot_be_placed(): void
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);

        $preview = $this->post('/api/v1/checkout/preview', $this->body(), $this->headers())->assertOk()->json('data');

        self::assertFalse($preview['can_place_order']);
        self::assertNull($preview['quote_token']);
        self::assertSame(['CART_EMPTY'], array_column($preview['issues'], 'code'));
    }

    public function test_an_unknown_address_field_is_refused(): void
    {
        $this->cartWith(['quantity' => 1]);

        $this->preview(['address' => $this->address(['country_code' => 'EG'])])->assertStatus(422);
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
        return $this->post('/api/v1/checkout/preview', $overrides + $this->body(), $this->headers());
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        return ['cart_version' => $this->version(), 'payment_method' => 'cod', 'address' => $this->address()];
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
    private function cartWith(array $line, bool $published = true, string $price = '100.00'): string
    {
        $this->post('/api/v1/cart', [], $this->headers())->assertStatus(201);
        $sku = $this->seededSku(published: $published, price: $price);
        $this->put('/api/v1/cart/items/'.$sku, $line,
            $this->headers(['HTTP_IF_MATCH' => $this->tag()]))->assertOk();

        return $sku;
    }

    private function tag(): string
    {
        return '"v'.$this->version().'-cart"';
    }

    private function seededSku(bool $published = true, string $price = '100.00'): string
    {
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return (string) DB::table('skus')->insertGetId(['category_id' => $categoryId,
            'sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => $published ? 'published' : 'draft',
            'seed_batch' => 'seed-2026-12-12', 'current_price' => $price, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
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
