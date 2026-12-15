<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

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
final class AdminReadPairTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic read pair owner phrase 2026';

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);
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
