<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The settings the owner writes himself: the storefront text, the delivery areas
 * and the tax rate.
 *
 * The write endpoints are owner-only *and* require a permission code, so a code
 * no role holds makes them unreachable by anybody, the owner included. These
 * tests start from a freshly bootstrapped owner and reach every endpoint through
 * the real authorization chain, so a code that stops being granted fails here
 * rather than in his browser.
 */
final class F14OwnerSettingsGrantMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic owner settings phrase 2026';

    private const GRANTED = ['PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-041',
        'F14-API-042', 'PERM-F03-DELIVERY-READ', 'PERM-F03-DELIVERY-WRITE', 'F14-API-039', 'F14-API-040',
        'PERM-F14-TAX-SETTING-READ', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-037', 'F14-API-038'];

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_bootstrap_grants_the_owner_every_settings_code(): void
    {
        $this->owner();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)),
            'A bootstrapped owner must hold every settings code, or the endpoint is unreachable.');
    }

    public function test_a_bootstrapped_owner_reaches_every_settings_endpoint(): void
    {
        $this->owner();

        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()->assertHeader('ETag');
        $this->exchange('GET', self::BASE.'/delivery-coverage')->assertOk()->assertHeader('ETag');
        $this->exchange('GET', self::BASE.'/settings/tax')->assertOk()->assertHeader('ETag');

        // Reaching the endpoint means the authorization passed and the version
        // guard is next: 428, not 403.
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->exchange('PUT', self::BASE.'/delivery-coverage', ['countries' => []])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'ضريبة القيمة المضافة', 'rate_percent' => '14.00'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
    }

    public function test_a_staff_account_with_the_codes_still_cannot_write_the_owners_words(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-041', 'F14-API-042']);

        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])->assertStatus(403);
        self::assertSame('', (string) DB::table('storefront_texts')->where('key', 'refund_policy')->value('body'),
            'A refused write leaves his words untouched.');
    }

    public function test_the_migration_grants_the_codes_to_an_owner_that_already_exists(): void
    {
        $staffId = $this->login([], true, self::GRANTED);

        $migration = require database_path('migrations/2026_12_12_000010_grant_owner_settings_permissions.php');
        $migration->up();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)));
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'),
            'The sessions are revoked so the new codes are read at the next sign-in.');
        self::assertSame(0, DB::table('admin_sessions')->where('admin_user_id', $staffId)->whereNull('revoked_at')->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'settings.grants_seeded')->count());
    }

    private function owner(): string
    {
        // No withheld codes here: this is the fresh install, and the point is
        // that bootstrap alone is enough.
        return $this->login([], true);
    }

    /**
     * A signed-in administrator. The owner's role is provisioned by the product
     * unless $withheld is passed, which writes the role itself so the upgrade
     * path can be tested from an owner that predates the grant.
     */
    private function login(array $permissions, bool $owner = false, array $withheld = []): string
    {
        $now = now();
        $username = 'settings-'.Str::lower(Str::random(8));
        if ($owner) {
            app(AdminIdentity::class)->bootstrap($username, 'Synthetic Settings Owner', self::PASSWORD);
            $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
            if ($withheld !== []) {
                $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                    true, flags: JSON_THROW_ON_ERROR);
                DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
                    array_values(array_diff($codes, $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => $now]);
            }
            DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        } else {
            $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
                'display_name' => 'Synthetic Settings Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
                'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
                'created_at' => $now, 'updated_at' => $now]);
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-settings-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Settings Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)),
                    JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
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
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])->assertOk();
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
