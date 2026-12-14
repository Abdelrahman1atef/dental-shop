<?php

namespace Tests\Feature;

use App\Cart\GuestCartCookie;
use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\DevSignIn;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Mockery;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\MySqlCatalogSuiteTestCase;
use Tests\Support\FakeDevSignIn;

/**
 * The cart before there is an account, and what happens to it when one appears.
 *
 * A visitor is known by the guest cart cookie and a customer by the session, and
 * the two must never see each other's cart. Signing in moves the visitor's lines
 * into the customer's cart exactly once, carrying the price the visitor saw,
 * which is what BR-011 and FR-ORD-007 are about.
 */
final class F03GuestCartMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1';

    private string $csrf = 'synthetic-csrf-token-for-the-guest-cart-suite';

    private string $handle;

    private string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('g', 32)), 'cache.default' => 'array',
            'customer_identity.dev_login' => true]);
        DB::beginTransaction();
        $this->fakeFirebase();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_visitor_fills_a_cart_with_no_account(): void
    {
        $skuId = $this->seededSku();
        $opened = $this->guest('POST', self::BASE.'/cart', [])->assertCreated();

        $cookie = $opened->getCookie(GuestCartCookie::NAME, false);
        self::assertNotNull($cookie, 'Opening a guest cart has to hand the browser its token.');
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('/', $cookie->getPath());
        self::assertSame('lax', strtolower((string) $cookie->getSameSite()));
        $token = (string) $cookie->getValue();

        $line = $this->guest('PUT', self::BASE.'/cart/items/'.$skuId, ['quantity' => 2], $token,
            ['HTTP_IF_MATCH' => (string) $opened->headers->get('ETag')])->assertOk();
        self::assertSame(2, $line->json('data.items.0.quantity'));
        self::assertSame('100.00', $line->json('data.items.0.last_seen_unit_price'));
        self::assertTrue($line->json('data.items.0.is_purchasable'));

        $read = $this->guest('GET', self::BASE.'/cart', [], $token)->assertOk();
        self::assertSame(2, $read->json('data.items.0.quantity'));
        self::assertSame(hash('sha256', $token), DB::table('carts')->where('state', 'active')
            ->whereNotNull('guest_token_hash')->value('guest_token_hash'));
    }

    public function test_reading_an_empty_cart_leaves_no_token_behind(): void
    {
        $response = $this->guest('GET', self::BASE.'/cart', [])->assertOk();

        self::assertNull($response->json('data'));
        self::assertNull($response->getCookie(GuestCartCookie::NAME, false),
            'A visitor who only looked must not be given a cart cookie.');
        self::assertSame(0, DB::table('carts')->whereNotNull('guest_token_hash')->count());
    }

    public function test_two_visitors_do_not_share_a_cart(): void
    {
        $skuId = $this->seededSku();
        $first = $this->openGuestCart();
        $second = $this->openGuestCart();
        self::assertNotSame($first['token'], $second['token']);

        $this->guest('PUT', self::BASE.'/cart/items/'.$skuId, ['quantity' => 1], $first['token'],
            ['HTTP_IF_MATCH' => $first['etag']])->assertOk();

        $other = $this->guest('GET', self::BASE.'/cart', [], $second['token'])->assertOk();
        self::assertSame([], $other->json('data.items'), 'The second visitor must not see the first cart.');
    }

    public function test_signing_in_moves_the_guest_lines_into_the_customer_cart_once(): void
    {
        $skuId = $this->seededSku('100.00');
        $guest = $this->openGuestCart();
        $this->guest('PUT', self::BASE.'/cart/items/'.$skuId, ['quantity' => 2], $guest['token'],
            ['HTTP_IF_MATCH' => $guest['etag']])->assertOk();

        $session = $this->signIn($guest['token']);
        self::assertSame('', (string) $session['cleared']->getValue(),
            'The guest token is cleared once it has been merged.');

        $cart = $this->asCustomer('GET', self::BASE.'/cart', [], $session['cookies'])->assertOk();
        self::assertSame(2, $cart->json('data.items.0.quantity'));
        self::assertSame('100.00', $cart->json('data.items.0.last_seen_unit_price'),
            'The price the visitor saw has to survive the merge.');
        self::assertSame('abandoned', DB::table('carts')->where('guest_token_hash', hash('sha256', $guest['token']))
            ->value('state'));

        // The same stale cookie arriving again must not add the lines twice.
        $this->signIn($guest['token']);
        $again = $this->asCustomer('GET', self::BASE.'/cart', [], $session['cookies'])->assertOk();
        self::assertSame(2, $again->json('data.items.0.quantity'), 'The merge is not idempotent unless it runs once.');
    }

    public function test_a_line_the_customer_already_holds_adds_the_guest_quantity(): void
    {
        $skuId = $this->seededSku('100.00');
        $first = $this->signIn(null);
        $cart = $this->asCustomer('POST', self::BASE.'/cart', [], $first['cookies'])->assertCreated();
        $this->asCustomer('PUT', self::BASE.'/cart/items/'.$skuId, ['quantity' => 1], $first['cookies'],
            ['HTTP_IF_MATCH' => (string) $cart->headers->get('ETag')])->assertOk();

        $guest = $this->openGuestCart();
        $this->guest('PUT', self::BASE.'/cart/items/'.$skuId, ['quantity' => 2], $guest['token'],
            ['HTTP_IF_MATCH' => $guest['etag']])->assertOk();
        $this->signIn($guest['token']);

        $merged = $this->asCustomer('GET', self::BASE.'/cart', [], $first['cookies'])->assertOk();
        self::assertSame(3, $merged->json('data.items.0.quantity'));
    }

    /** @return array{token:string,etag:string} */
    private function openGuestCart(): array
    {
        $opened = $this->guest('POST', self::BASE.'/cart', [])->assertCreated();

        return ['token' => (string) $opened->getCookie(GuestCartCookie::NAME, false)->getValue(),
            'etag' => (string) $opened->headers->get('ETag')];
    }

    /**
     * The real sign-in endpoint, carrying the guest cookie: the merge happens in
     * the request that establishes the session, not in a later one.
     *
     * @return array{cookies:array<string,string>,cleared:Cookie}
     */
    private function signIn(?string $guestToken): array
    {
        $cookies = $guestToken === null ? [] : [GuestCartCookie::NAME => $guestToken];
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call('POST', self::BASE.'/auth/dev-login', [], $cookies, [], $server, '{}')->assertOk();
        $session = (string) config('customer_identity.session_cookie');
        $csrf = (string) config('customer_identity.csrf_cookie');

        return ['cookies' => [$session => (string) $response->getCookie($session, false)->getValue(),
            $csrf => (string) $response->getCookie($csrf, false)->getValue()],
            'cleared' => $response->getCookie(GuestCartCookie::NAME, false)];
    }

    private function guest(string $method, string $uri, array $data, ?string $token = null, array $headers = []): TestResponse
    {
        return $this->send($method, $uri, $data, $token === null ? [] : [GuestCartCookie::NAME => $token], $headers);
    }

    private function asCustomer(string $method, string $uri, array $data, array $cookies, array $headers = []): TestResponse
    {
        return $this->send($method, $uri, $data, $cookies, $headers);
    }

    private function send(string $method, string $uri, array $data, array $cookies, array $headers): TestResponse
    {
        $isWrite = in_array($method, ['GET', 'HEAD'], true) === false;
        if ($isWrite && array_key_exists('HTTP_IDEMPOTENCY_KEY', $headers) === false) {
            $headers['HTTP_IDEMPOTENCY_KEY'] = (string) Str::uuid();
        }
        $server = $headers + ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => (string) config('customer_identity.web_origin'),
            'HTTP_X_CUSTOMER_CSRF' => $cookies[config('customer_identity.csrf_cookie')] ?? $this->csrf];
        $content = $isWrite ? json_encode((object) $data, JSON_THROW_ON_ERROR) : null;

        return $this->call($method, $uri, [], $cookies, [], $server, $content);
    }

    /**
     * The session cookie the dev sign-in writes is a Firebase session cookie, and
     * the middleware verifies it on the way back in. The fake answers for the
     * synthetic customer that endpoint creates, so the second request is a real
     * signed-in request rather than a mocked shortcut.
     */
    private function fakeFirebase(): void
    {
        $principal = new FirebasePrincipal('dev-local', 'dev-local-customer', 'dev-customer@local.test',
            'dev-customer@local.test', true, false, 'password', now()->timestamp - 60, now()->timestamp - 30);
        $auth = Mockery::mock(CustomerFirebaseAuth::class);
        $auth->shouldReceive('verifyIdToken')->andReturn($principal);
        $auth->shouldReceive('verifySessionCookie')->andReturn($principal);
        $auth->shouldReceive('createSessionCookie')->andReturn('synthetic-session-cookie');
        $this->app->instance(CustomerFirebaseAuth::class, $auth);
        $this->app->instance(DevSignIn::class, new FakeDevSignIn);
    }

    private function seededSku(string $price = '100.00'): string
    {
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return (string) DB::table('skus')->insertGetId(['category_id' => $categoryId,
            'sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => (string) Str::ulid(),
            'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => 'published', 'seed_batch' => 'seed-2026-12-13',
            'current_price' => $price, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }
}
