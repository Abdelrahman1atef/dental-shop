<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Identity\IdentityRetention;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class AdminIdentityMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic phrase with spaces 2026';

    private array $jar = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated MySQL identity test service.');
        }

        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->travelTo(now()->startOfMinute());
    }

    protected function tearDown(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') === '1' && isset($this->app) && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_bootstrap_activation_sessions_and_admin_boundary(): void
    {
        $codes = $this->owner();
        $this->assertNotEmpty($codes['emergency_code']);
        $this->assertDatabaseCount('admin_owner_bootstrap', 1);
        $this->exchange('GET', self::BASE.'/me', extra: ['HTTP_AUTHORIZATION' => 'Bearer fixture'])
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $adminJar = $this->jar;
        $this->jar = ['laravel-session' => $adminJar[AdminIdentity::COOKIE], 'XSRF-TOKEN' => $adminJar[AdminIdentity::CSRF]];
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
        $this->jar = $adminJar + ['laravel-session' => 'unrelated-synthetic-customer-context'];
        $this->exchange('GET', self::BASE.'/me')->assertOk()->assertJsonPath('data.user.username', 'synthetic-owner');

        $key = Str::uuid()->toString();
        $new = ['username' => 'synthetic-staff', 'display_name' => 'Synthetic Staff'];
        $options = ['HTTP_IDEMPOTENCY_KEY' => $key];
        $this->exchange('POST', self::BASE.'/users', $new, $options + ['HTTP_ORIGIN' => 'https://wrong.example'])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        $this->exchange('POST', self::BASE.'/users', $new, $options + ['HTTP_X_ADMIN_CSRF' => 'XSRF-TOKEN'])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        $created = $this->exchange('POST', self::BASE.'/users', $new, $options)->assertCreated();
        $id = $created->json('data.user.id');
        $first = $created->json('data.activation_code');
        $this->exchange('POST', self::BASE.'/users', $new, $options)->assertCreated()
            ->assertJsonPath('data.activation_code', null);
        $this->assertDatabaseCount('admin_users', 2);
        $etag = $this->exchange('GET', self::BASE.'/users/'.$id)->assertOk()->headers->get('ETag');
        $reissue = ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()];
        $replacement = $this->exchange('POST', self::BASE.'/users/'.$id.'/activation-code', extra: $reissue)
            ->assertOk()->json('data.activation_code');
        $this->exchange('POST', self::BASE.'/users/'.$id.'/activation-code', extra: $reissue)
            ->assertOk()->assertJsonPath('data.activation_code', null);
        $ownerJar = $this->jar;
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $credentials = ['username' => 'synthetic-staff', 'password' => str_repeat('á', 128)];
        $this->exchange('POST', self::BASE.'/auth/login', $credentials)->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/activate', $credentials + ['activation_code' => $first])->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/activate', $credentials + ['activation_code' => $replacement])->assertOk();
        $this->exchange('POST', self::BASE.'/auth/activate', $credentials + ['activation_code' => $replacement])->assertUnauthorized();
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-staff',
            'password' => str_repeat('á', 127).'b'])->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/login', $credentials)->assertOk()
            ->assertJsonPath('data.owner_security_access.staff_onboarding', false);
        $this->exchange('GET', self::BASE.'/users')->assertForbidden();
        $this->exchange('POST', self::BASE.'/auth/logout')->assertOk();
        $this->jar = $ownerJar;
        $this->exchange('GET', self::BASE.'/me')->assertOk()->assertJsonPath('data.mfa_verified', true);
    }

    public function test_lost_recovery_response_resumes_only_original_transport_and_privileges_stay_blocked(): void
    {
        $codes = $this->owner();
        $prior = $this->jar;
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $transport = $this->jar;
        $body = ['username' => 'synthetic-owner', 'password' => self::PASSWORD,
            'method' => 'owner_emergency', 'code' => $codes['emergency_code']];
        $this->exchange('POST', self::BASE.'/auth/recovery', $body)->assertOk();
        $this->assertSame($transport, $this->jar);
        $this->exchange('GET', self::BASE.'/me')->assertOk()->assertJsonPath('data.stage', 'recovery_enrollment');
        $this->exchange('GET', self::BASE.'/users')->assertForbidden();
        $this->jar = $prior;
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', $body)->assertUnauthorized();
        $this->jar = $transport;
        $replacement = $this->enroll();
        $this->assertNotSame($codes['emergency_code'], $replacement['emergency_code']);
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
    }

    public function test_server_expiry_polling_and_challenge_replay(): void
    {
        $this->owner();
        $this->travel(29)->minutes();
        $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->travel(1)->minute();
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-owner', 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->travel(2)->minutes();
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => '000000'])->assertUnauthorized();
    }

    public function test_retention_keeps_held_and_unrelated_events(): void
    {
        $events = [];
        foreach (['identity.login_attempt', 'identity.mfa_attempt', 'finance.posted'] as $type) {
            $events[$type] = DB::table('audit_events')->insertGetId([
                'created_at' => now()->subDays(181), 'occurred_at' => now()->subDays(181),
                'actor_type' => 'system', 'event_type' => $type, 'correlation_id' => Str::uuid()->toString(),
            ]);
        }
        DB::table('identity_audit_holds')->insert(['audit_event_id' => $events['identity.mfa_attempt'],
            'reason_reference' => 'SYNTHETIC_HOLD', 'placed_at' => now()]);
        $this->app->make(IdentityRetention::class)->purge();
        $this->assertDatabaseMissing('audit_events', ['id' => $events['identity.login_attempt']]);
        $this->assertDatabaseHas('audit_events', ['id' => $events['identity.mfa_attempt']]);
        $this->assertDatabaseHas('audit_events', ['id' => $events['finance.posted']]);
    }

    public function test_framework_customer_csrf_and_admin_cookie_coexist_without_cross_access(): void
    {
        config(['session.driver' => 'array']);
        $this->exchange('GET', '/sanctum/csrf-cookie')->assertNoContent();
        $customerSession = config('session.cookie');
        $customer = $this->jar;
        $this->assertArrayHasKey($customerSession, $customer);
        $this->assertArrayHasKey('XSRF-TOKEN', $customer);
        $this->assertArrayNotHasKey(AdminIdentity::COOKIE, $customer);
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();

        $this->owner();
        $this->assertSame($customer[$customerSession], $this->jar[$customerSession]);
        $this->assertSame($customer['XSRF-TOKEN'], $this->jar['XSRF-TOKEN']);
        $this->exchange('GET', '/api/v1/me')->assertNotFound();
        $this->exchange('POST', self::BASE.'/auth/logout')->assertOk();
        $this->assertSame($customer[$customerSession], $this->jar[$customerSession]);
        $this->assertSame($customer['XSRF-TOKEN'], $this->jar['XSRF-TOKEN']);
        $this->assertArrayNotHasKey(AdminIdentity::COOKIE, $this->jar);
    }

    public function test_bootstrap_rolls_back_if_audit_fails_and_rejects_repeat(): void
    {
        $fail = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$fail): void {
            if ($fail && str_contains($query, 'insert into `audit_events`')) {
                $fail = false;
                throw new RuntimeException('Synthetic audit fault');
            }
        });
        $service = $this->app->make(AdminIdentity::class);
        try {
            $service->bootstrap('synthetic-owner', 'Synthetic Owner', self::PASSWORD);
            $this->fail('Bootstrap must roll back after an audit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic audit fault', $exception->getMessage());
        }
        $this->assertDatabaseCount('admin_users', 0);
        $this->assertDatabaseCount('admin_owner_bootstrap', 0);
        $service->bootstrap('synthetic-owner', 'Synthetic Owner', self::PASSWORD);
        $this->expectException(HttpException::class);
        $service->bootstrap('synthetic-duplicate', 'Synthetic Duplicate', self::PASSWORD);
    }

    public function test_mysql_competing_connection_cannot_claim_bootstrap_marker(): void
    {
        $service = $this->app->make(AdminIdentity::class);
        $service->bootstrap('synthetic-owner', 'Synthetic Owner', self::PASSWORD);
        $second = new PDO('mysql:host=127.0.0.1;port=3308;dbname=dental_shop_test', 'dental_test', 'synthetic-local-test');
        $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $second->exec('SELECT marker FROM admin_owner_bootstrap WHERE marker = 1 FOR UPDATE');
            $this->fail('Competing connection bypassed the bootstrap marker lock.');
        } catch (PDOException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        }
        $this->assertDatabaseCount('admin_owner_bootstrap', 1);
    }

    public function test_five_minute_freshness_and_sixty_minute_proof_are_distinct(): void
    {
        $this->owner();
        $this->travel(5)->minutes();
        $this->exchange('GET', self::BASE.'/me')->assertOk()
            ->assertJsonPath('data.mfa_verified', true)
            ->assertJsonPath('data.owner_security_access.staff_onboarding', false);
        $this->exchange('POST', self::BASE.'/users', ['username' => 'blocked', 'display_name' => 'Blocked'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
        $this->travel(24)->minutes();
        $this->exchange('GET', self::BASE.'/users')->assertOk();
        $this->travel(29)->minutes();
        $this->exchange('GET', self::BASE.'/users')->assertOk();
        $this->travel(2)->minutes();
        $this->exchange('GET', self::BASE.'/me')->assertOk()
            ->assertJsonPath('data.stage', 'mfa_required')
            ->assertJsonPath('data.mfa_verified', false);
        $this->exchange('GET', self::BASE.'/users')->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
    }

    public function test_recovery_absolute_deadline_does_not_restore_consumed_last_proof(): void
    {
        $codes = $this->owner();
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $body = ['username' => 'synthetic-owner', 'password' => self::PASSWORD,
            'method' => 'owner_emergency', 'code' => $codes['emergency_code']];
        $this->exchange('POST', self::BASE.'/auth/recovery', $body)->assertOk();
        $this->travel(9)->minutes();
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $this->travel(1)->minute();
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', $body)->assertUnauthorized();
    }

    public function test_activation_and_staff_recovery_expire_at_twenty_four_hours(): void
    {
        $this->owner();
        $ownerJar = $this->jar;
        $created = $this->exchange('POST', self::BASE.'/users', [
            'username' => 'synthetic-unactivated', 'display_name' => 'Unactivated Fixture',
        ], ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $activation = $created->json('data.activation_code');

        $id = (string) DB::table('admin_users')->insertGetId([
            'username' => 'synthetic-enrolled', 'display_name' => 'Enrolled Fixture', 'status' => 'active',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'mfa_initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('auth_factors')->insert([
            'admin_user_id' => $id, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode(str_repeat('f', 20))),
            'last_accepted_step' => intdiv(now()->timestamp, 30) - 1,
            'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $etag = $this->exchange('GET', self::BASE.'/users/'.$id)->assertOk()->headers->get('ETag');
        $url = self::BASE.'/users/'.$id.'/recovery-authorizations';
        $authorized = $this->exchange('POST', $url, ['reason_code' => 'PHONE_AND_CODE_LOST'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk();
        $oldRecovery = $authorized->json('data.recovery_code');
        $newEtag = $authorized->headers->get('ETag');
        $replacement = $this->exchange('POST', $url, ['reason_code' => 'PHONE_AND_CODE_LOST'],
            ['HTTP_IF_MATCH' => $newEtag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk()->json('data.recovery_code');
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $body = ['username' => 'synthetic-enrolled', 'password' => self::PASSWORD, 'method' => 'staff_recovery'];
        $this->exchange('POST', self::BASE.'/auth/recovery', $body + ['code' => $oldRecovery])->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/recovery', array_replace($body, ['password' => 'Another synthetic phrase']) + ['code' => $replacement])
            ->assertUnauthorized();
        $this->travel(24)->hours();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', $body + ['code' => $replacement])->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/activate', ['username' => 'synthetic-unactivated',
            'activation_code' => $activation, 'password' => self::PASSWORD])->assertUnauthorized();
        $this->jar = $ownerJar;
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
    }

    public function test_absolute_session_expiry_even_after_recent_activity(): void
    {
        $this->owner();
        $digest = $this->app->make(AdminIdentity::class)->digest('session', $this->jar[AdminIdentity::COOKIE]);
        $this->travel(8)->hours();
        DB::table('admin_sessions')->where('handle_hash', $digest)->update(['last_activity_at' => now()]);
        $this->exchange('GET', self::BASE.'/me')->assertUnauthorized();
    }

    public function test_totp_step_cannot_be_reused_on_a_different_session(): void
    {
        $this->owner();
        $encrypted = DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext');
        $raw = base64_decode(Crypt::decryptString($encrypted));
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-owner', 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($raw)])->assertUnauthorized();
        $this->travel(30)->seconds();
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($raw)])->assertOk();
    }

    public function test_mysql_competing_connection_cannot_redeem_locked_activation(): void
    {
        $this->owner();
        $created = $this->exchange('POST', self::BASE.'/users', [
            'username' => 'synthetic-lock', 'display_name' => 'Lock Fixture',
        ], ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $proof = DB::table('admin_security_proofs')->where('purpose', 'activation')
            ->where('admin_user_id', $created->json('data.user.id'))->lockForUpdate()->first();
        $second = new PDO('mysql:host=127.0.0.1;port=3308;dbname=dental_shop_test', 'dental_test', 'synthetic-local-test');
        $second->exec('SET SESSION innodb_lock_wait_timeout = 1');
        try {
            $attempt = $second->prepare('UPDATE admin_security_proofs SET consumed_at = UTC_TIMESTAMP(6) WHERE id = ? AND consumed_at IS NULL');
            $attempt->execute([(string) $proof->id]);
            $this->fail('Competing connection bypassed the proof lock.');
        } catch (PDOException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1]);
        }
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $activation = ['username' => 'synthetic-lock', 'activation_code' => $created->json('data.activation_code'),
            'password' => self::PASSWORD];
        $this->exchange('POST', self::BASE.'/auth/activate', $activation)->assertOk();
        $this->exchange('POST', self::BASE.'/auth/activate', $activation)->assertUnauthorized();
    }

    public function test_ordinary_recovery_cannot_substitute_for_password_and_reissues_codes(): void
    {
        $codes = $this->owner();
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $base = ['username' => 'synthetic-owner', 'method' => 'recovery_code', 'code' => $codes['recovery_code']];
        $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => 'Lost original password'])->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => self::PASSWORD])->assertOk();
        $new = $this->enroll();
        $this->assertNotSame($codes['recovery_code'], $new['recovery_code']);
        $this->assertNotSame($codes['emergency_code'], $new['emergency_code']);
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => self::PASSWORD])->assertUnauthorized();
    }

    public function test_staff_emergency_recovery_does_not_gain_owner_access(): void
    {
        $this->owner();
        $id = (string) DB::table('admin_users')->insertGetId([
            'username' => 'synthetic-recoverable', 'display_name' => 'Recovery Fixture', 'status' => 'active',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'mfa_initialized_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $etag = $this->exchange('GET', self::BASE.'/users/'.$id)->assertOk()->headers->get('ETag');
        $proof = $this->exchange('POST', self::BASE.'/users/'.$id.'/recovery-authorizations', ['reason_code' => 'PHONE_AND_CODE_LOST'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk()->json('data.recovery_code');
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', ['username' => 'synthetic-recoverable', 'password' => self::PASSWORD,
            'method' => 'staff_recovery', 'code' => $proof])->assertOk();
        $this->exchange('GET', self::BASE.'/me')->assertOk()
            ->assertJsonPath('data.stage', 'recovery_enrollment')
            ->assertJsonPath('data.owner_security_access.staff_recovery', false);
        $this->assertNull($this->enroll()['emergency_code']);
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-recoverable', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'mfa_required');
        $this->exchange('GET', self::BASE.'/users')->assertForbidden();
    }

    private function owner(): array
    {
        $this->app->make(AdminIdentity::class)->bootstrap('synthetic-owner', 'Synthetic Owner', self::PASSWORD);
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'enrollment_required');
        $codes = $this->enroll();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'synthetic-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'mfa_required');
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $encrypted = DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext');
        $raw = base64_decode(Crypt::decryptString($encrypted));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($raw)])
            ->assertOk();
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($raw)])
            ->assertUnauthorized();

        return $codes;
    }

    private function enroll(): array
    {
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $encrypted = DB::table('auth_factors')->where('enrollment_state', 'pending')->value('secret_ciphertext');
        $raw = base64_decode(Crypt::decryptString($encrypted));

        return $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $this->totp($raw)])
            ->assertOk()->assertJsonPath('data.mfa_verified', false)->json('data');
    }

    private function totp(string $raw): string
    {
        $digest = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $raw, true);
        $binary = unpack('N', substr($digest, ord($digest[19]) & 15, 4))[1];

        return sprintf('%06d', ($binary & 0x7FFFFFFF) % 1000000);
    }

    private function exchange(string $method, string $path, array $data = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->jar[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->jar, [], $server,
            $method === 'GET' ? null : json_encode((object) $data, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->jar[$cookie->getName()]);
            } else {
                $this->jar[$cookie->getName()] = $cookie->getValue();
            }
        }

        return $response;
    }
}
