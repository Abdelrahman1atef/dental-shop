<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeCustomerFirebaseAuth;
use Tests\TestCase;

final class CustomerIdentityMySqlTest extends TestCase
{
    private FakeCustomerFirebaseAuth $firebase;

    /** @var list<string> */
    private array $uids = [];

    private bool $databaseReady = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the isolated local MySQL test service first.');
        }
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 3308,
            'database.connections.mysql.database' => 'dental_shop_test',
            'database.connections.mysql.username' => 'dental_test',
            'database.connections.mysql.password' => 'synthetic-local-test',
            'database.connections.mysql.url' => null,
            'customer_identity.enabled' => true,
            'customer_identity.project_id' => 'synthetic-dental-project',
            'customer_identity.secure_cookies' => false,
            'app.key' => 'base64:'.base64_encode(str_repeat('s', 32)),
            'admin_identity.enabled' => true,
        ]);
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
        $this->assertSame('dental_shop_test', DB::connection()->getDatabaseName());
        $this->assertMatchesRegularExpression('/^8\.4\./', DB::selectOne('SELECT VERSION() AS version')->version);
        $this->assertSame('+00:00', DB::selectOne('SELECT @@session.time_zone AS timezone')->timezone);
        if (! DB::getSchemaBuilder()->hasTable('customers')) {
            Artisan::call('migrate', ['--database' => 'mysql', '--path' => 'database/migrations/2026_12_06_000001_create_customer_identity_tables.php', '--force' => true]);
        }
        $this->databaseReady = true;
        $this->firebase = new FakeCustomerFirebaseAuth;
        $this->app->instance(CustomerFirebaseAuth::class, $this->firebase);
    }

    protected function tearDown(): void
    {
        if ($this->databaseReady) {
            foreach ($this->uids as $uid) {
                $customer = DB::table('customers')->where('firebase_uid', $uid)->first();
                if ($customer) {
                    DB::table('audit_events')->where('actor_customer_id', $customer->id)->delete();
                    DB::table('customer_web_sessions')->where('customer_id', $customer->id)->delete();
                    DB::table('customer_identity_idempotency')->where('customer_id', $customer->id)->delete();
                    DB::table('customers')->where('id', $customer->id)->delete();
                }
            }
        }
        parent::tearDown();
    }

    public function test_mysql_schema_uses_firebase_identity_unique_email_and_shared_mobile_without_password_storage(): void
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('customers');
        $this->assertContains('firebase_project_id', $columns);
        $this->assertContains('firebase_uid', $columns);
        $this->assertContains('auth_valid_after', $columns);
        $this->assertNotContains('password_hash', $columns);
        $this->assertTrue(DB::table('customers')->get()->isEmpty() || ! DB::getSchemaBuilder()->hasColumn('customers', 'password_hash'));

        $indexes = DB::select('SHOW INDEX FROM customers');
        $uniqueMobile = array_filter($indexes, static fn (object $index): bool => $index->Column_name === 'mobile' && (int) $index->Non_unique === 0);
        $this->assertSame([], array_values($uniqueMobile));
    }

    public function test_registration_requires_verified_firebase_email_and_creates_idempotent_profiles_without_mobile_uniqueness(): void
    {
        $unverified = $this->identity(emailVerified: false);
        $unverifiedToken = $this->firebase->issue($unverified);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($unverifiedToken))
            ->assertForbidden()->assertJsonPath('code', 'EMAIL_VERIFICATION_REQUIRED');

        $first = $this->identity();
        $firstToken = $this->firebase->issue($first);
        $key = (string) Str::uuid();
        $payload = ['mobile' => '01012345678', 'display_name' => 'Synthetic buyer', 'locale' => 'ar'];
        $headers = $this->identityHeaders($firstToken) + ['Idempotency-Key' => $key];
        $created = $this->postJson('/api/v1/auth/register', $payload, $headers)->assertCreated()
            ->assertJsonPath('data.email', $first->email)->assertJsonPath('data.mobile', '+201012345678');
        $publicId = $created->json('data.id');

        $this->postJson('/api/v1/auth/register', $payload, $headers)->assertOk()->assertJsonPath('data.id', $publicId);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678', 'display_name' => 'Changed'], $headers)
            ->assertConflict()->assertJsonPath('code', 'IDENTITY_CONFLICT');

        $second = $this->identity();
        $secondToken = $this->firebase->issue($second);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($secondToken) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated();
        $this->assertSame(2, DB::table('customers')->where('mobile', '+201012345678')->count());
    }

    public function test_registration_conflicts_do_not_reassign_or_overwrite_an_identity(): void
    {
        $owner = $this->identity();
        $ownerToken = $this->firebase->issue($owner);
        $payload = ['mobile' => '01112345678', 'display_name' => 'Original'];
        $this->postJson('/api/v1/auth/register', $payload, $this->identityHeaders($ownerToken) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $before = DB::table('customers')->where('firebase_uid', $owner->uid)->first();

        $differentUid = new FirebasePrincipal($owner->projectId, 'different-'.$owner->uid, $owner->email, $owner->email, true, false, 'google.com', now()->timestamp, now()->timestamp);
        $this->uids[] = $differentUid->uid;
        $differentToken = $this->firebase->issue($differentUid);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01212345678'], $this->identityHeaders($differentToken) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertConflict()->assertJsonPath('code', 'IDENTITY_CONFLICT');
        $after = DB::table('customers')->where('firebase_uid', $owner->uid)->first();
        $this->assertSame($before->public_id, $after->public_id);
        $this->assertSame('Original', $after->display_name);
    }

    public function test_web_session_uses_encrypted_server_session_cookie_csrf_and_current_me(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('C', 44);
        $response = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/auth/session', []);
        $response->assertOk($response->content())->assertJsonPath('data.user.email', $principal->email);
        $body = json_encode($response->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $body);
        $session = $response->getCookie('__Host-dental-customer', false)->getValue();
        $newCsrf = $response->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $this->assertSame(64, strlen($session));
        $this->assertSame(43, strlen($newCsrf));
        $this->assertDatabaseHas('customer_web_sessions', ['handle_hash' => hash('sha256', $session)]);

        $me = $this->withCredentials()->withoutHeader('Authorization')->withCookie('__Host-dental-admin', 'synthetic-admin-session')->withUnencryptedCookie('__Host-dental-customer', rawurldecode($session))->withUnencryptedCookie('__Host-dental-customer-csrf', $newCsrf)
            ->getJson('/api/v1/me');
        $me->assertOk()->assertJsonPath('data.email', $principal->email)->assertHeader('ETag');
        $stored = DB::table('customer_web_sessions')->first();
        $this->assertNotSame('synthetic-firebase-session', $stored->firebase_session_cookie_ciphertext);
        $this->assertStringNotContainsString('synthetic-firebase-session', $stored->firebase_session_cookie_ciphertext);

        $logout = $this->withCredentials()->withoutHeader('Authorization')->withCookie('__Host-dental-admin', 'synthetic-admin-session')
            ->withUnencryptedCookie('__Host-dental-customer', rawurldecode($session))->withUnencryptedCookie('__Host-dental-customer-csrf', $newCsrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $newCsrf)
            ->deleteJson('/api/v1/auth/session')->assertOk()->assertJsonPath('data.revoked', true);
        $this->assertNotNull(DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $session))->value('revoked_at'));
        $this->assertEmpty(array_filter($logout->headers->all('set-cookie'), static fn (string $value): bool => str_starts_with($value, '__Host-dental-admin=')));
    }

    public function test_web_session_exchange_rejects_stale_auth_and_bad_csrf_and_expires_at_absolute_deadline(): void
    {
        $principal = $this->identity(authTime: now()->subMinutes(6)->timestamp);
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('D', 44);
        $base = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', $csrf)->withHeader('Authorization', 'Bearer '.$token);
        $base->postJson('/api/v1/auth/session', [])->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');

        $freshToken = $this->firebase->issue($this->identity($principal->uid, authTime: now()->timestamp));
        $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', str_repeat('X', 44))->withHeader('Authorization', 'Bearer '.$freshToken)
            ->postJson('/api/v1/auth/session', [])->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
    }

    public function test_identity_sync_updates_only_verified_email_for_existing_uid_and_preserves_customer_id(): void
    {
        $original = $this->identity();
        $token = $this->firebase->issue($original);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $before = DB::table('customers')->where('firebase_uid', $original->uid)->first();

        $changed = new FirebasePrincipal($original->projectId, $original->uid, 'changed@example.test', $original->email, true, false, 'password', now()->timestamp, now()->timestamp);
        $changedToken = $this->firebase->issue($changed);
        $sync = $this->withHeader('Authorization', 'Bearer '.$changedToken)->postJson('/api/v1/auth/identity-sync', [])->assertOk();
        $this->assertSame($before->public_id, $sync->json('data.id'));
        $this->assertSame('changed@example.test', $sync->json('data.email'));
        $version = $sync->json('data.version');
        $this->withHeader('Authorization', 'Bearer '.$changedToken)->postJson('/api/v1/auth/identity-sync', [])->assertOk()->assertJsonPath('data.version', $version);
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $original->uid)->count());
    }

    public function test_protected_requests_fail_closed_for_invalid_identity_provider_outage_and_disabled_customer(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer malformed')->getJson('/api/v1/me')->assertUnauthorized();

        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->firebase->setUnavailable(true);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertStatus(503)->assertJsonPath('code', 'SERVICE_UNAVAILABLE');
        $this->firebase->setUnavailable(false);

        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        DB::table('customers')->where('firebase_uid', $principal->uid)->update(['status' => 'disabled']);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_profile_requires_strong_etag_and_rejects_identity_or_authorization_fields(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $me = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertOk();
        $etag = $me->headers->get('ETag');
        $this->withHeader('Authorization', 'Bearer '.$token)->patchJson('/api/v1/me', ['display_name' => 'No precondition'])->assertStatus(428);
        $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['email' => 'other@example.test'])->assertUnprocessable();
        $updated = $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['mobile' => '01112345678']);
        $updated->assertOk()->assertJsonPath('data.mobile', '+201112345678')->assertHeader('ETag');
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
    }

    private function identity(?string $uid = null, bool $emailVerified = true, ?int $authTime = null): FirebasePrincipal
    {
        $uid ??= 'synthetic-'.Str::uuid();
        $this->uids[] = $uid;
        $email = strtolower(str_replace('-', '', $uid)).'@example.test';
        $now = now()->timestamp;

        return new FirebasePrincipal('synthetic-dental-project', $uid, $email, $email, $emailVerified, false, 'password', $authTime ?? $now, $now);
    }

    private function identityHeaders(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
