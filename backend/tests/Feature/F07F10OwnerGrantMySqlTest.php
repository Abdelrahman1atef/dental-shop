<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * The distributor register and the bundle drafts, the two admin surfaces a shipped screen calls and
 * whose codes nothing granted (DR-F04-CANCEL-001 is unrelated; this is the grant seed the operation
 * guard's file named).
 *
 * Both answer 403 to the owner in a deployed install until the codes and their source permissions are
 * in the role row, because currentPurchasingGrant needs the operation code and at least one mapped
 * source permission together. The feature tests write those codes themselves, which is exactly why the
 * gap stayed invisible; these tests start from a freshly bootstrapped owner and go through the real
 * authorization chain.
 */
final class F07F10OwnerGrantMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic owner register phrase 2026';

    private const GRANTED = ['PERM-05', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004',
        'PERM-F10-BUNDLE-DRAFT-READ', 'F10-API-008', 'F10-API-009',
        'PERM-F10-BUNDLE-DRAFT-WRITE', 'F10-API-010', 'F10-API-011'];

    private array $cookies = [];

    private string $username = '';

    private string $skuOne = '';

    private string $skuTwo = '';

    private string $secret = '';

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

    public function test_the_migration_grants_the_codes_to_an_owner_that_already_exists(): void
    {
        $staffId = $this->login([], true, self::GRANTED);

        $migration = require database_path('migrations/2026_12_13_000004_grant_owner_register_and_bundle_permissions.php');
        $migration->up();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)));
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'),
            'The sessions are revoked so the new codes are read at the next sign-in.');
        self::assertSame(0, DB::table('admin_sessions')->where('admin_user_id', $staffId)->whereNull('revoked_at')->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'owner_grants.seeded')->count());
    }

    public function test_a_fresh_install_grants_the_codes_without_the_migration(): void
    {
        // The ordering every new deployment takes: migrations run before the owner exists, so the
        // migration bails and bootstrap() is the only thing that can grant. A migration-only seed
        // leaves a brand new shop refusing the owner on both surfaces.
        $this->login([], true);
        $this->fixture();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        // Literal codes, not the constant: a typo inside the constant has to fail here.
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)),
            'bootstrap() alone must grant every code, because migrations run before the owner exists.');

        $this->exchange('GET', self::BASE.'/distributors')->assertOk();
        $this->exchange('GET', self::BASE.'/bundles')->assertOk();
        // The write half is proved by a real create, because a missing PERM-F10-BUNDLE-DRAFT-WRITE
        // would leave writes at 403 while the read assertions stayed green.
        $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
    }

    public function test_a_granted_owner_reaches_the_register_and_the_bundle_list(): void
    {
        $this->login([], true, self::GRANTED);
        $migration = require database_path('migrations/2026_12_13_000004_grant_owner_register_and_bundle_permissions.php');
        $migration->up();
        $this->signIn();

        // 200 rather than 403 is the assertion that matters: the authorization ran and passed.
        $this->exchange('GET', self::BASE.'/distributors')->assertOk();
        $this->exchange('GET', self::BASE.'/bundles')->assertOk();
    }

    private function fixture(): void
    {
        $now = now();
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'فئة', 'name_en' => 'Category',
            'active' => 1, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        foreach (['one', 'two'] as $suffix) {
            $id = (string) DB::table('skus')->insertGetId(['sku_code' => 'SKU-'.Str::upper(Str::random(8)),
                'public_id' => strtoupper(Str::random(26)), 'category_id' => $categoryId, 'name_ar' => 'منتج',
                'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'batch',
                'expiry_required' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $suffix === 'one' ? $this->skuOne = $id : $this->skuTwo = $id;
        }
    }

    private function body(array $overrides = []): array
    {
        return $overrides + ['code' => 'BND-1', 'name_ar' => 'حزمة', 'name_en' => 'Starter kit',
            'items' => [['sku_id' => $this->skuOne, 'quantity' => 2],
                ['sku_id' => $this->skuTwo, 'quantity' => 1]]];
    }

    public function test_an_owner_without_the_codes_is_refused(): void
    {
        // The upgrade path this migration exists for: an owner that predates the grant.
        $this->login([], true, self::GRANTED);

        $this->exchange('GET', self::BASE.'/distributors')->assertStatus(403);
        $this->exchange('GET', self::BASE.'/bundles')->assertStatus(403);
    }

    public function test_a_staff_account_without_the_codes_is_refused(): void
    {
        $this->login([]);

        $this->exchange('GET', self::BASE.'/distributors')->assertStatus(403);
        $this->exchange('GET', self::BASE.'/bundles')->assertStatus(403);
    }

    /** Signs the account the test last created in, again, so a revoked session is replaced. */
    private function signIn(): void
    {
        // The first sign-in consumed the current TOTP step, and a second verify inside the same
        // window is a replay. Move the accepted step back so the code is fresh.
        $staffId = DB::table('admin_users')->where('username', $this->username)->value('id');
        DB::table('auth_factors')->where('admin_user_id', $staffId)
            ->update(['last_accepted_step' => intdiv(now()->timestamp, 30) - 1]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => $this->username, 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify',
            ['proof' => AdminIdentity::totpForStep($this->secret, intdiv(now()->timestamp, 30))])->assertOk();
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
        $this->username = $username;
        $this->secret = $secret;
        $this->signIn();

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
