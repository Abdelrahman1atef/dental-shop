<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * F05-API-001 and F05-API-002: the two pick reads, through the route rather than through the service.
 *
 * Both answered 500 to every caller until this test existed. `PickReadController` uses `AdminReadBoundary` for the
 * request and response boundary, and every other controller that uses it supplies its own `identity()` method for the
 * synthetic reachability check - `ShipmentReadController` does. This one did not, so the first statement of each read
 * called a method that did not exist. Nothing covered either read, so the class passed every test it had while no
 * screen could open it: the picking capture against a real stack was the first caller and got `INTERNAL_ERROR`.
 *
 * The list is asserted on an empty table because that is the state the read has to survive, and the detail is asserted
 * on an id that is not there: a 404 is the proof that the read reached its lookup instead of failing before it.
 */
final class F05PickReadMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic pick read owner phrase 2026';

    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    public function test_the_list_answers_an_empty_page_instead_of_failing(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-001', 'F05-API-002']);

        $list = $this->exchange('GET', self::BASE.'/picks')->assertOk();

        // An empty shop is an answer, not an error: the list envelope is the same one the screen reads when there are
        // rows, and the panel tells the two apart by this succeeding rather than by a row appearing.
        self::assertSame([], $list->json('data'));
        self::assertSame(0, $list->json('pagination.total'));
        self::assertSame(1, $list->json('pagination.current_page'));
    }

    public function test_the_detail_reaches_its_lookup_instead_of_failing(): void
    {
        $this->login(['PERM-F05-PICK-READ', 'F05-API-001', 'F05-API-002']);

        // A pick that is not there is a 404 from the lookup, and the code says which envelope answered it: before the
        // identity method existed this was a 500 named INTERNAL_ERROR. The status alone would not settle it - a route
        // that does not exist also renders RESOURCE_NOT_FOUND - but the list test above answers 200 on the same router,
        // so the route is not in doubt here and this pins that the detail reached its own lookup and found nothing.
        $detail = $this->exchange('GET', self::BASE.'/picks/1')->assertNotFound();
        self::assertSame('RESOURCE_NOT_FOUND', $detail->json('code'));
    }

    public function test_the_list_is_refused_without_the_picking_read(): void
    {
        $this->login(['PERM-F05-PICK-READ']);

        // The permission is the grant, not the route: a session without F05-API-001 is refused rather than shown an
        // empty page it would read as "nothing has been picked yet".
        $this->exchange('GET', self::BASE.'/picks')->assertForbidden();
    }

    /** @param array<int, string> $permissions */
    private function login(array $permissions): void
    {
        $now = now();
        $username = 'pickread-'.Str::lower(Str::random(8));
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
            'display_name' => 'Synthetic Pick Read Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-pickread-'.Str::lower(Str::random(6)),
            'name' => 'Synthetic Pick Read Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)),
                JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp',
            'enrollment_state' => 'active', 'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username,
            'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30))])->assertOk();
    }

    /** @param array<string, string> $extra */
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
