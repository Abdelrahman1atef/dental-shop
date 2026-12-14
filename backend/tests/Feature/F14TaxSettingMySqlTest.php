<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlSuiteTestCase;

/**
 * The single admin tax setting (F14-API-037/038) against the isolated MySQL 8.4
 * profile.
 *
 * It is recorded by hand and used by nothing: the tests hold that as hard as
 * they hold the update path.
 */
final class F14TaxSettingMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic tax setting phrase 2026';

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('f', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_seeded_setting_is_empty_and_readable(): void
    {
        $this->login(['PERM-F14-TAX-SETTING-READ', 'F14-API-037'], true);

        $read = $this->exchange('GET', self::BASE.'/settings/tax')->assertOk();
        self::assertSame('', $read->json('data.label'));
        self::assertNull($read->json('data.rate_percent'));
        self::assertNull($read->json('data.note'));
        self::assertTrue($read->json('data.recorded_manually'));
        self::assertSame(1, $read->json('data.version'));
        self::assertSame('"v1-tax-setting-v1"', $read->headers->get('ETag'));
    }

    public function test_the_owner_records_the_setting_and_the_version_advances(): void
    {
        $this->login(['PERM-F14-TAX-SETTING-READ', 'F14-API-037', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-038'], true);
        $key = (string) Str::uuid();
        $body = ['label' => 'VAT 14%', 'rate_percent' => '14', 'note' => 'Recorded by hand; nothing computes with it.'];

        $updated = $this->exchange('PATCH', self::BASE.'/settings/tax', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"']);
        $updated->assertOk();
        self::assertSame('VAT 14%', $updated->json('data.label'));
        self::assertSame('14', $updated->json('data.rate_percent'));
        self::assertSame(2, $updated->json('data.version'));
        self::assertSame('"v2-tax-setting-v1"', $updated->headers->get('ETag'));
        $stored = DB::table('admin_settings')->where('key', 'tax')->first();
        self::assertSame('VAT 14%', json_decode((string) $stored->value, true)['label']);
        self::assertSame($this->lastAdminId(), (string) $stored->updated_by);

        // The same intent replays the original response.
        $replay = $this->exchange('PATCH', self::BASE.'/settings/tax', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"']);
        $replay->assertOk();
        self::assertEquals($updated->json(), $replay->json());
        self::assertSame(2, (int) DB::table('admin_settings')->where('key', 'tax')->value('version'));

        // A stale version cannot overwrite, and a missing one is refused before anything else.
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'Other'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"'])
            ->assertStatus(412);
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'Other'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(428);
    }

    public function test_a_staff_account_with_the_write_permission_is_not_the_owner(): void
    {
        $this->login(['PERM-F14-TAX-SETTING-WRITE', 'F14-API-038'], false);

        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'VAT 14%', 'rate_percent' => '14'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"'])
            ->assertStatus(403);
        self::assertSame(1, (int) DB::table('admin_settings')->where('key', 'tax')->value('version'));
    }

    public function test_a_computed_field_is_refused_and_a_bad_rate_is_validation(): void
    {
        $this->login(['PERM-F14-TAX-SETTING-READ', 'F14-API-037', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-038'], true);

        foreach (['tax_amount' => '14.00', 'tax_rate_applied' => '14', 'computed_for' => 'price',
            'sku_id' => '1', 'product_id' => '1'] as $field => $value) {
            $refused = $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'VAT', $field => $value],
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"']);
            $refused->assertStatus(409);
            self::assertSame('POLICY_NOT_APPROVED', $refused->json('code'));
        }

        foreach ([['label' => ''], ['label' => ' VAT'], ['label' => 'VAT', 'rate_percent' => '101'],
            ['label' => 'VAT', 'rate_percent' => '1.234'], ['label' => 'VAT', 'rate_percent' => 'fourteen'],
            ['label' => 'VAT', 'unknown' => 'x'], ['label' => 'VAT', 'recorded_manually' => false]] as $body) {
            $this->exchange('PATCH', self::BASE.'/settings/tax', $body,
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"'])
                ->assertStatus(422);
        }
        self::assertSame(1, (int) DB::table('admin_settings')->where('key', 'tax')->value('version'));
    }

    public function test_a_second_setting_row_is_impossible(): void
    {
        $refused = false;
        try {
            DB::table('admin_settings')->insert(['key' => 'other', 'created_at' => now(), 'updated_at' => now(),
                'version' => 1, 'value' => '{}', 'updated_by' => null]);
        } catch (QueryException) {
            $refused = true;
        }
        self::assertTrue($refused, 'The key CHECK must refuse anything but tax.');
        self::assertSame(1, DB::table('admin_settings')->count());
    }

    public function test_each_operation_needs_its_own_grant(): void
    {
        // These pin the permission gate rather than the owner check: an owner
        // holding neither operation can neither read nor write the setting.
        $this->login([], true);
        $this->exchange('GET', self::BASE.'/settings/tax')->assertStatus(403);
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'VAT 14%', 'rate_percent' => '14'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"'])
            ->assertStatus(403);
        self::assertSame(1, (int) DB::table('admin_settings')->where('key', 'tax')->value('version'));

        // Holding only the read operation reads and cannot write.
        $this->login(['PERM-F14-TAX-SETTING-READ', 'F14-API-037'], true);
        $this->exchange('GET', self::BASE.'/settings/tax')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'VAT 14%', 'rate_percent' => '14'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"v1-tax-setting-v1"'])
            ->assertStatus(403);
    }

    #[Group('smoke')]
    public function test_tax_setting_smoke(): void
    {
        $this->login(['PERM-F14-TAX-SETTING-READ', 'F14-API-037', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-038'], true);
        $read = $this->exchange('GET', self::BASE.'/settings/tax')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'VAT 14%', 'rate_percent' => '14'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $read->headers->get('ETag')])
            ->assertOk();
        $again = $this->exchange('GET', self::BASE.'/settings/tax')->assertOk();
        self::assertSame('VAT 14%', $again->json('data.label'));
        self::assertSame(2, $again->json('data.version'));
    }

    private function lastAdminId(): string
    {
        return (string) DB::table('admin_sessions')->whereNull('revoked_at')->whereNotNull('admin_user_id')
            ->orderByDesc('issued_at')->value('admin_user_id');
    }

    private function login(array $permissions, bool $owner): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'tax-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Tax Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $grants = json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR);
        // The schema allows one owner role and one bootstrap row, so a test that
        // logs in as the owner twice reuses them instead of inserting a second.
        $ownerRole = $owner ? DB::table('admin_roles')->where('code', 'owner')->value('id') : null;
        if ($ownerRole !== null) {
            $roleId = (string) $ownerRole;
            DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => $grants, 'updated_at' => $now]);
        } else {
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => $owner ? 'owner' : 'fixture-tax-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Tax Admin', 'permission_codes' => $grants,
                'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        if ($owner) {
            DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
            DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $staffId, 'created_at' => $now]);
        }
        $secret = random_bytes(20);
        $this->secrets[$staffId] = $secret;
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)),
            'last_accepted_step' => intdiv($now->timestamp, 30) - 1, 'verified_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => DB::table('admin_users')->where('id', $staffId)->value('username'),
            'password' => self::PASSWORD])->assertOk();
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
