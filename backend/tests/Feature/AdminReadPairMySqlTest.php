<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * Two reads, one session, one CSRF pair: `/me` and the shipment list must answer the same way.
 *
 * The journey found this: the console issued both reads in the same instant with byte-identical cookies and
 * `X-Admin-CSRF`, and `/api/v1/admin/me` answered 200 while `/api/v1/admin/shipments?per_page=30&page=1` answered 403
 * `CSRF_FAILED` in 0.04ms - refused before any query ran. A browser's same-origin GET sends no `Origin` header and
 * `Sec-Fetch-Site: same-origin`, and neither of the admin read boundary's own branches explains that body: its 419
 * branch cannot fire without an `Origin`, and its 403 branch renders `FORBIDDEN`, not `CSRF_FAILED`.
 *
 * The assertion is the pair, not the shipments call alone. A test that pinned only the shipments call would pass again
 * the day someone moves `/me` into the same refusal.
 *
 * When this fails, the message carries the status and the body, so the code names the middleware instead of leaving it
 * to be inferred. Issue #232.
 */
final class AdminReadPairMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic read pair owner phrase 2026';

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The owner this test signs in is provisioned by `AdminIdentity::bootstrap()`, which refuses to run anywhere but
        // the verified MySQL 8.4 test profile: `ensureSynthetic()` aborts 404 on SQLite, so in the Feature suite this
        // file skipped instead of failing in its own setUp. It runs in `Laravel (MySQL 8.4) - identity and money`.
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_shipment_list_answers_a_browser_read_the_way_the_projection_does(): void
    {
        $this->login();

        // The exact headers the console sent, which are what a browser sends for a same-origin GET: no `Origin`, and
        // `Sec-Fetch-Site: same-origin`. The harness's own `exchange()` always sends `Origin`, which is why this one
        // calls the kernel directly.
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'en',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'CONTENT_TYPE' => 'application/json',
        ];

        $me = $this->call('GET', self::BASE.'/me', [], $this->cookies, [], $server, null);
        self::assertSame(200, $me->getStatusCode(),
            'the projection read must answer 200, or the comparison below proves nothing: '.$me->getContent());

        $list = $this->call('GET', self::BASE.'/shipments?per_page=30&page=1', [], $this->cookies, [], $server, null);
        self::assertSame(200, $list->getStatusCode(),
            'the shipment list refused a read the same session and the same CSRF pair could make to /me: '
            .$list->getContent());
        self::assertTrue($list->json('status'));
        self::assertIsArray($list->json('data'));
    }

    public function test_the_pair_still_answers_when_the_browser_does_send_an_origin(): void
    {
        // The other half of the same fact: a client that does send the configured origin, which is what the rest of
        // this suite's harness does, must get the same two answers. A fix for the absent-Origin case that broke this
        // one would be a new defect.
        $this->login();

        $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->exchange('GET', self::BASE.'/shipments?per_page=30&page=1')->assertOk();
    }

    public function test_a_read_without_a_token_is_refused(): void
    {
        $this->login();

        // The token is not what broke the console, so it is not what this fix relaxes: a read that carries no token
        // at all is refused exactly as a stateful method would be. The browser's own header set is used here, minus
        // the token, so this is the absent case and not an empty string standing in for it.
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'en',
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'CONTENT_TYPE' => 'application/json',
        ];
        $list = $this->call('GET', self::BASE.'/shipments?per_page=30&page=1', [], $this->cookies, [], $server, null);
        self::assertSame(403, $list->getStatusCode(), 'a read with no CSRF token must be refused: '.$list->getContent());
        self::assertSame('CSRF_FAILED', $list->json('code'));
    }

    public function test_a_read_from_another_origin_is_still_refused(): void
    {
        $this->login();

        // What made the console's own read fail must not become what lets anyone else's in. An `Origin` that is
        // present and not ours is refused, and so is a request the browser labels cross-site. The code is pinned only
        // where one layer can answer it: the boundary and the pair both answer a wrong `Origin` with CSRF_FAILED,
        // while the cross-site label is the boundary's own 403, so that case asserts the refusal and its envelope
        // rather than pretending to know which layer spoke.
        $this->exchange('GET', self::BASE.'/shipments?per_page=30&page=1',
            extra: ['HTTP_ORIGIN' => 'https://attacker.invalid'])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        $this->exchange('GET', self::BASE.'/shipments?per_page=30&page=1',
            extra: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])
            ->assertForbidden()->assertJsonPath('status', false);
    }

    public function test_a_read_that_carries_a_wrong_token_is_still_refused(): void
    {
        $this->login();

        // The token is not required on a read, but it is never ignored when it is there: a client holding a stale
        // pair is told so instead of being served the list.
        $this->exchange('GET', self::BASE.'/shipments?per_page=30&page=1',
            extra: ['HTTP_X_ADMIN_CSRF' => 'not-the-pair'])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
    }

    private function login(): void
    {
        $now = now();
        $username = 'read-pair-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic Read Pair Owner', self::PASSWORD);
        $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);

        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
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
