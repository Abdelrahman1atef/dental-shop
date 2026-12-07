<?php

namespace Tests\Feature;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\CustomerIdentityPolicy;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConcurrentCustomerFirebaseAuth;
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
            'database.connections.mysql.port' => (int) (getenv('DENTAL_MYSQL_TEST_PORT') ?: 3308),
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
        if (! DB::getSchemaBuilder()->hasColumn('customer_identity_idempotency', 'response_status')) {
            Artisan::call('migrate', ['--database' => 'mysql', '--path' => 'database/migrations/2026_12_06_000002_add_customer_identity_replay_status.php', '--force' => true]);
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

        $this->postJson('/api/v1/auth/register', $payload, $headers)->assertCreated()->assertJsonPath('data.id', $publicId);
        $this->postJson('/api/v1/auth/register', $payload, $this->identityHeaders($firstToken) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertOk()->assertJsonPath('data.id', $publicId);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678', 'display_name' => 'Changed'], $headers)
            ->assertConflict()->assertJsonPath('code', 'IDENTITY_CONFLICT');

        $second = $this->identity();
        $secondToken = $this->firebase->issue($second);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($secondToken) + ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated();
        $this->assertSame(2, DB::table('customers')->where('mobile', '+201012345678')
            ->whereIn('firebase_uid', $this->uids)->count());
    }

    public function test_strict_customer_input_rejects_non_object_malformed_duplicate_keys_and_query_ambiguity(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $key = (string) Str::uuid();
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_IDEMPOTENCY_KEY' => $key,
        ];

        $this->call('POST', '/api/v1/auth/register', [], [], [], $server, '[]')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->call('POST', '/api/v1/auth/register', [], [], [], $server, '')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->call('POST', '/api/v1/auth/register', [], [], [], $server, '{"mobile":')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->call('POST', '/api/v1/auth/register', [], [], [], $server,
            '{"mobile":"01012345678","mobile":"01112345678"}')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->call('POST', '/api/v1/auth/register', [], [], [], $server,
            '{"mobile":["01012345678","01112345678"],"mobile":"01012345678"}')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->call('POST', '/api/v1/auth/register?locale=en', [], [], [], $server,
            '{"mobile":"01012345678"}')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->assertSame(0, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(0, DB::table('customer_identity_idempotency')->where('firebase_uid', $principal->uid)->count());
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

    public function test_parallel_independent_mysql_registration_requests_replay_one_identity_and_audit_once(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $principal = $this->identity();
        $key = (string) Str::uuid();
        $profile = ['mobile' => '+201012345678', 'display_name' => 'Parallel synthetic buyer', 'locale' => 'ar'];
        $results = $this->runConcurrentRegistrations([
            ['token' => ConcurrentCustomerFirebaseAuth::issue($principal), 'key' => $key, 'profile' => $profile],
            ['token' => ConcurrentCustomerFirebaseAuth::issue($principal), 'key' => $key, 'profile' => $profile],
        ]);
        $this->assertSame([201, 201], array_column($results, 'status'), json_encode($results, JSON_THROW_ON_ERROR));
        $customer = DB::table('customers')->where('firebase_uid', $principal->uid)->first();
        $this->assertNotNull($customer);
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(1, DB::table('customer_identity_idempotency')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(1, DB::table('audit_events')->where('actor_customer_id', $customer->id)->where('event_type', 'customer.profile_created')->count());
        $this->assertSame($customer->public_id, $results[0]['body']['data']['id']);
        $this->assertSame($customer->public_id, $results[1]['body']['data']['id']);
    }

    public function test_parallel_different_firebase_ids_cannot_claim_the_same_canonical_email(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $first = $this->identity();
        $second = $this->identity();
        $secondEmail = strtoupper($first->email);
        $second = new FirebasePrincipal($second->projectId, $second->uid, $secondEmail, $secondEmail,
            true, false, 'google.com', $second->authTime, $second->issuedAt);
        $profile = ['mobile' => '+201012345678', 'display_name' => 'Synthetic email race', 'locale' => 'en'];
        $results = $this->runConcurrentRegistrations([
            ['token' => ConcurrentCustomerFirebaseAuth::issue($first), 'key' => (string) Str::uuid(), 'profile' => $profile],
            ['token' => ConcurrentCustomerFirebaseAuth::issue($second), 'key' => (string) Str::uuid(), 'profile' => $profile],
        ]);
        $statuses = array_values(array_unique(array_column($results, 'status')));
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $this->assertSame(1, DB::table('customers')->whereRaw('LOWER(email) = ?', [mb_strtolower($first->email)])->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'customer.identity_conflict')
            ->whereIn('correlation_id', array_column($results, 'requestId'))->count());
        $winner = DB::table('customers')->whereRaw('LOWER(email) = ?', [mb_strtolower($first->email)])->first();
        $this->assertSame(1, DB::table('audit_events')->where('actor_customer_id', $winner->id)
            ->where('event_type', 'customer.profile_created')->count());
    }

    public function test_parallel_same_uid_different_keys_reuses_one_customer_without_overwriting(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $principal = $this->identity();
        $profile = ['mobile' => '+201012345678', 'display_name' => 'Parallel retry', 'locale' => 'ar'];
        $results = $this->runConcurrentRegistrations([
            ['token' => ConcurrentCustomerFirebaseAuth::issue($principal), 'key' => (string) Str::uuid(), 'profile' => $profile],
            ['token' => ConcurrentCustomerFirebaseAuth::issue($principal), 'key' => (string) Str::uuid(), 'profile' => $profile],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, 201], $statuses);
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(2, DB::table('customer_identity_idempotency')->where('firebase_uid', $principal->uid)->count());
        $customer = DB::table('customers')->where('firebase_uid', $principal->uid)->first();
        $this->assertSame('Parallel retry', $customer->display_name);
        $this->assertSame(1, DB::table('audit_events')->where('actor_customer_id', $customer->id)->where('event_type', 'customer.profile_created')->count());
    }

    public function test_parallel_same_uid_different_keys_and_profiles_preserves_the_winning_profile(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $principal = $this->identity();
        $token = ConcurrentCustomerFirebaseAuth::issue($principal);
        $results = $this->runConcurrentRegistrations([
            ['token' => $token, 'key' => (string) Str::uuid(), 'profile' => ['mobile' => '+201012345678', 'display_name' => 'Profile A', 'locale' => 'en']],
            ['token' => $token, 'key' => (string) Str::uuid(), 'profile' => ['mobile' => '+201012345678', 'display_name' => 'Profile B', 'locale' => 'ar']],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $customer = DB::table('customers')->where('firebase_uid', $principal->uid)->first();
        $this->assertContains($customer->display_name, ['Profile A', 'Profile B']);
        $this->assertSame(1, DB::table('customer_identity_idempotency')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(1, DB::table('audit_events')->where('actor_customer_id', $customer->id)->where('event_type', 'customer.profile_created')->count());
    }

    public function test_parallel_same_key_changed_profile_conflicts_without_overwriting(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $principal = $this->identity();
        $token = ConcurrentCustomerFirebaseAuth::issue($principal);
        $key = (string) Str::uuid();
        $results = $this->runConcurrentRegistrations([
            ['token' => $token, 'key' => $key, 'profile' => ['mobile' => '+201012345678', 'display_name' => 'Intent A', 'locale' => 'en']],
            ['token' => $token, 'key' => $key, 'profile' => ['mobile' => '+201012345678', 'display_name' => 'Intent B', 'locale' => 'en']],
        ]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $customer = DB::table('customers')->where('firebase_uid', $principal->uid)->first();
        $this->assertNotNull($customer);
        $this->assertContains($customer->display_name, ['Intent A', 'Intent B']);
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(1, DB::table('customer_identity_idempotency')->where('firebase_uid', $principal->uid)->count());
        $this->assertSame(1, DB::table('audit_events')->where('actor_customer_id', $customer->id)->where('event_type', 'customer.profile_created')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'customer.identity_conflict')
            ->whereIn('correlation_id', array_column($results, 'requestId'))->count());
    }

    public function test_distinct_customers_can_share_a_valid_mobile(): void
    {
        $first = $this->identity();
        $second = $this->identity();
        foreach ([$first, $second] as $principal) {
            $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
                $this->identityHeaders($this->firebase->issue($principal)) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        }
        $this->assertSame(2, DB::table('customers')->where('mobile', '+201012345678')
            ->whereIn('firebase_uid', $this->uids)->count());
    }

    public function test_parallel_distinct_customers_can_share_a_valid_mobile(): void
    {
        if (! function_exists('proc_open')) {
            $this->markTestSkipped('Parallel PHP worker execution is unavailable in this local PHP build.');
        }
        $first = $this->identity();
        $second = $this->identity();
        $profile = ['mobile' => '+201012345678', 'locale' => 'en'];
        $results = $this->runConcurrentRegistrations([
            ['token' => ConcurrentCustomerFirebaseAuth::issue($first), 'key' => (string) Str::uuid(), 'profile' => $profile],
            ['token' => ConcurrentCustomerFirebaseAuth::issue($second), 'key' => (string) Str::uuid(), 'profile' => $profile],
        ]);
        $this->assertSame([201, 201], array_column($results, 'status'));
        $this->assertSame(2, DB::table('customers')->where('mobile', '+201012345678')
            ->whereIn('firebase_uid', [$first->uid, $second->uid])->count());
    }

    public function test_firebase_uid_mapping_uses_case_sensitive_opaque_identity(): void
    {
        $now = now()->timestamp;
        $upper = new FirebasePrincipal('synthetic-dental-project', 'SyntheticUID', 'upper@example.test', 'upper@example.test',
            true, false, 'password', $now, $now);
        $lower = new FirebasePrincipal('synthetic-dental-project', 'syntheticuid', 'lower@example.test', 'lower@example.test',
            true, false, 'google.com', $now, $now);
        $this->uids = array_merge($this->uids, [$upper->uid, $lower->uid]);
        foreach ([$upper, $lower] as $principal) {
            $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
                $this->identityHeaders($this->firebase->issue($principal)) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        }
        $this->assertSame(2, DB::table('customers')->whereIn('firebase_uid', ['SyntheticUID', 'syntheticuid'])->count());
    }

    public function test_customer_registration_rolls_back_identity_and_receipt_when_audit_write_fails(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $key = (string) Str::uuid();
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armed): void {
            if ($armed && str_contains(strtolower($query), 'insert into `audit_events`')) {
                $armed = false;
                throw new \RuntimeException('Synthetic customer audit failure');
            }
        });

        try {
            $response = $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
                $this->identityHeaders($token) + ['Idempotency-Key' => $key]);
            $this->assertSame(500, $response->status());
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic customer audit failure', $exception->getMessage());
        }
        $this->assertDatabaseMissing('customers', ['firebase_uid' => $principal->uid]);
        $this->assertDatabaseMissing('customer_identity_idempotency', ['firebase_uid' => $principal->uid, 'request_key' => $key]);
    }

    /** @return list<array{status:int,body:array}> */
    private function runConcurrentRegistrations(array $workers): array
    {
        if (count($workers) !== 2) {
            throw new RuntimeException('Exactly two isolated workers are supported.');
        }
        $inputPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dental-identity-input-'.bin2hex(random_bytes(8)).'.json';
        $barrierDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dental-identity-barrier-'.bin2hex(random_bytes(8));
        mkdir($barrierDir);
        file_put_contents($inputPath, json_encode(['workers' => array_combine([1, 2], $workers)], JSON_THROW_ON_ERROR));
        $processes = [];
        $pipesByWorker = [];
        try {
            for ($worker = 1; $worker <= 2; $worker++) {
                $process = proc_open([PHP_BINARY, __DIR__.'/../Support/mysql_registration_worker.php', $inputPath, $barrierDir, (string) $worker],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
                $this->assertIsResource($process);
                fclose($pipes[0]);
                $processes[$worker] = $process;
                $pipesByWorker[$worker] = $pipes;
            }
            $deadline = microtime(true) + 30;
            while ((! is_file($barrierDir.DIRECTORY_SEPARATOR.'1.ready') || ! is_file($barrierDir.DIRECTORY_SEPARATOR.'2.ready')) && microtime(true) < $deadline) {
                usleep(1000);
            }
            $this->assertFileExists($barrierDir.DIRECTORY_SEPARATOR.'1.ready');
            $this->assertFileExists($barrierDir.DIRECTORY_SEPARATOR.'2.ready');
            file_put_contents($barrierDir.DIRECTORY_SEPARATOR.'go', 'go', LOCK_EX);
            $results = [];
            foreach ($processes as $worker => $process) {
                $stdout = stream_get_contents($pipesByWorker[$worker][1]);
                $stderr = stream_get_contents($pipesByWorker[$worker][2]);
                fclose($pipesByWorker[$worker][1]);
                fclose($pipesByWorker[$worker][2]);
                $exit = proc_close($process);
                $this->assertSame(0, $exit, 'Worker '.$worker.' failed: '.$stderr);
                $results[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($pipesByWorker as $pipes) {
                foreach ([1, 2] as $index) {
                    if (isset($pipes[$index]) && is_resource($pipes[$index])) {
                        fclose($pipes[$index]);
                    }
                }
            }
            foreach ($processes as $process) {
                if (is_resource($process)) {
                    proc_terminate($process);
                }
            }
            foreach (glob($barrierDir.DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($barrierDir);
            unlink($inputPath);
        }
    }

    public function test_web_session_uses_encrypted_server_session_cookie_csrf_and_current_me(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('C', 44);
        $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->post('/api/v1/auth/session')
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $response = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session');
        $response->assertOk($response->content())->assertJsonPath('data.user.email', $principal->email);
        $body = json_encode($response->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($token, $body);
        $session = $response->getCookie('__Host-dental-customer', false)->getValue();
        $newCsrf = $response->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $this->assertSame(64, strlen($session));
        $this->assertSame(43, strlen($newCsrf));
        $this->assertDatabaseHas('customer_web_sessions', ['handle_hash' => hash('sha256', $session)]);
        $sessionCookie = $response->getCookie('__Host-dental-customer', false);
        $csrfCookie = $response->getCookie('__Host-dental-customer-csrf', false);
        $sessionRow = DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $session))->first();
        $this->assertSame(strtotime($sessionRow->expires_at.' UTC'), $sessionCookie->getExpiresTime());
        $this->assertSame($sessionCookie->getExpiresTime(), $csrfCookie->getExpiresTime());
        $this->assertGreaterThanOrEqual(604799, $sessionCookie->getMaxAge());
        $this->assertLessThanOrEqual(604800, $sessionCookie->getMaxAge());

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

    public function test_csrf_bootstrap_is_no_store_session_aware_and_cannot_replace_a_bound_cookie_with_an_unrelated_value(): void
    {
        $anonymous = $this->withHeader('Origin', 'http://127.0.0.1:5175')->get('/sanctum/customer/csrf-cookie');
        $anonymous->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame('', $anonymous->getContent());
        $this->assertNotNull($anonymous->getCookie('__Host-dental-customer-csrf', false));
        $this->withHeader('Origin', 'https://attacker.example.test')->get('/sanctum/customer/csrf-cookie')->assertForbidden();

        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->withoutHeader('Origin')->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $initialCsrf = str_repeat('R', 44);
        $sessionResponse = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $initialCsrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $initialCsrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session');
        $sessionResponse->assertOk();
        $session = $sessionResponse->getCookie('__Host-dental-customer', false)->getValue();
        $csrf = $sessionResponse->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $hashBefore = DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $session))->value('csrf_hash');

        $bound = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer', rawurldecode($session))
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->get('/sanctum/customer/csrf-cookie')->assertNoContent();
        $this->assertSame($csrf, $bound->getCookie('__Host-dental-customer-csrf', false)->getValue());
        $this->assertSame($hashBefore, DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $session))->value('csrf_hash'));

        $rotated = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer', rawurldecode($session))
            ->withUnencryptedCookie('__Host-dental-customer-csrf', str_repeat('Z', 44))
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('Sec-Fetch-Site', 'same-origin')
            ->get('/sanctum/customer/csrf-cookie')->assertNoContent();
        $newCsrf = $rotated->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $this->assertNotSame($csrf, $newCsrf);
        $this->assertSame(hash('sha256', $newCsrf), DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $session))->value('csrf_hash'));
        $this->withoutHeader('Authorization')->withCredentials()->withUnencryptedCookie('__Host-dental-customer', rawurldecode($session))
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', $csrf)->deleteJson('/api/v1/auth/session')->assertForbidden();
    }

    public function test_csrf_bootstrap_clears_expired_or_unknown_session_cookie(): void
    {
        $response = $this->withUnencryptedCookie('__Host-dental-customer', str_repeat('a', 64))
            ->withHeader('Origin', 'http://127.0.0.1:5175')->get('/sanctum/customer/csrf-cookie')->assertNoContent();
        $this->assertSame('', $response->getCookie('__Host-dental-customer', false)->getValue());
        $this->assertNotEmpty($response->getCookie('__Host-dental-customer-csrf', false)->getValue());
    }

    public function test_local_web_session_expires_at_the_absolute_seven_day_deadline_without_sliding(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('T', 44);
        $response = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session')->assertOk();
        $session = rawurldecode($response->getCookie('__Host-dental-customer', false)->getValue());
        $csrf = $response->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $headers = $this->withoutHeader('Authorization')->withCredentials()->withUnencryptedCookie('__Host-dental-customer', $session)
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf);
        try {
            $expiresAt = Carbon::parse(DB::table('customer_web_sessions')->value('expires_at'), 'UTC');
            Carbon::setTestNow($expiresAt->copy()->subMinute());
            $headers->getJson('/api/v1/me')->assertOk();
            Carbon::setTestNow($expiresAt);
            $headers->getJson('/api/v1/me')->assertUnauthorized();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_profile_write_rejects_web_session_revoked_before_the_lock_time_check(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
            $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('V', 44);
        $sessionResponse = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session')->assertOk();
        $handle = rawurldecode($sessionResponse->getCookie('__Host-dental-customer', false)->getValue());
        $boundCsrf = $sessionResponse->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $etag = $sessionResponse->headers->get('ETag');
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armed, $handle): void {
            if ($armed && str_contains(strtolower($query), 'from `customer_web_sessions`')
                && str_contains(strtolower($query), 'for update')) {
                $armed = false;
                DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))
                    ->update(['revoked_at' => now()]);
            }
        });

        $this->withoutHeader('Authorization')->withUnencryptedCookie('__Host-dental-customer', $handle)
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $boundCsrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $boundCsrf)
            ->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['display_name' => 'Must not apply'])
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->assertNull(DB::table('customers')->where('firebase_uid', $principal->uid)->value('display_name'));
    }

    public function test_profile_write_rejects_web_session_expired_before_the_lock_time_check(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
            $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('E', 44);
        $sessionResponse = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session')->assertOk();
        $handle = rawurldecode($sessionResponse->getCookie('__Host-dental-customer', false)->getValue());
        $boundCsrf = $sessionResponse->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $etag = $sessionResponse->headers->get('ETag');
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armed, $handle): void {
            if ($armed && str_contains(strtolower($query), 'from `customer_web_sessions`')
                && str_contains(strtolower($query), 'for update')) {
                $armed = false;
                DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))
                    ->update(['expires_at' => now()->subSecond()]);
            }
        });

        $this->withoutHeader('Authorization')->withUnencryptedCookie('__Host-dental-customer', $handle)
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $boundCsrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $boundCsrf)
            ->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['display_name' => 'Must not apply'])
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->assertNull(DB::table('customers')->where('firebase_uid', $principal->uid)->value('display_name'));
    }

    public function test_web_session_exchange_rejects_stale_auth_and_bad_csrf(): void
    {
        $principal = $this->identity(authTime: now()->subMinutes(6)->timestamp);
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('D', 44);
        $base = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', $csrf)->withHeader('Authorization', 'Bearer '.$token);
        $base->postEmptyJsonObject('/api/v1/auth/session')->assertForbidden()->assertJsonPath('code', 'REAUTHENTICATION_REQUIRED');

        $freshToken = $this->firebase->issue($this->identity($principal->uid, authTime: now()->timestamp));
        $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', str_repeat('X', 44))->withHeader('Authorization', 'Bearer '.$freshToken)
            ->postEmptyJsonObject('/api/v1/auth/session')->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
    }

    public function test_identity_sync_updates_only_verified_email_for_existing_uid_and_preserves_customer_id(): void
    {
        $original = $this->identity();
        $token = $this->firebase->issue($original);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $before = DB::table('customers')->where('firebase_uid', $original->uid)->first();

        $staleClaims = new FirebasePrincipal($original->projectId, $original->uid, 'changed@example.test', $original->email, true, false, 'password', now()->timestamp, now()->timestamp);
        $staleToken = $this->firebase->issue($staleClaims);
        $this->withHeader('Authorization', 'Bearer '.$staleToken)->postEmptyJsonObject('/api/v1/auth/identity-sync')
            ->assertConflict()->assertJsonPath('code', 'IDENTITY_SYNC_REQUIRED');
        $this->assertSame($before->email, DB::table('customers')->where('firebase_uid', $original->uid)->value('email'));

        $changed = new FirebasePrincipal($original->projectId, $original->uid, 'changed@example.test', 'changed@example.test', true, false, 'password', now()->timestamp, now()->timestamp);
        $changedToken = $this->firebase->issue($changed);
        $sync = $this->withHeader('Authorization', 'Bearer '.$changedToken)->postEmptyJsonObject('/api/v1/auth/identity-sync')->assertOk();
        $this->assertSame($before->public_id, $sync->json('data.id'));
        $this->assertSame('changed@example.test', $sync->json('data.email'));
        $version = $sync->json('data.version');
        $this->withHeader('Authorization', 'Bearer '.$changedToken)->postEmptyJsonObject('/api/v1/auth/identity-sync')->assertOk()->assertJsonPath('data.version', $version);
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $original->uid)->count());
    }

    public function test_bound_web_identity_sync_revokes_and_clears_stale_session_cookie_before_reexchange(): void
    {
        $original = $this->identity();
        $token = $this->firebase->issue($original);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $csrf = str_repeat('W', 44);
        $sessionResponse = $this->withCredentials()->withUnencryptedCookie('__Host-dental-customer-csrf', $csrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')->withHeader('X-Customer-CSRF', $csrf)
            ->withHeader('Authorization', 'Bearer '.$token)->postEmptyJsonObject('/api/v1/auth/session')->assertOk();
        $handle = rawurldecode($sessionResponse->getCookie('__Host-dental-customer', false)->getValue());
        $boundCsrf = $sessionResponse->getCookie('__Host-dental-customer-csrf', false)->getValue();
        $changed = new FirebasePrincipal($original->projectId, $original->uid, 'changed@example.test', 'changed@example.test', true, false, 'password', now()->timestamp, now()->timestamp);
        $freshToken = $this->firebase->issue($changed);

        $sync = $this->withoutHeader('Authorization')->withCredentials()
            ->withUnencryptedCookie('__Host-dental-customer', $handle)
            ->withUnencryptedCookie('__Host-dental-customer-csrf', $boundCsrf)
            ->withHeader('Origin', 'http://127.0.0.1:5175')
            ->withHeader('X-Customer-CSRF', $boundCsrf)
            ->withHeader('Authorization', 'Bearer '.$freshToken)
            ->postEmptyJsonObject('/api/v1/auth/identity-sync')->assertOk();

        $this->assertNotNull(DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))->value('revoked_at'));
        $this->assertSame('', $sync->getCookie('__Host-dental-customer', false)->getValue());
        $this->assertNotEmpty($sync->getCookie('__Host-dental-customer-csrf', false)->getValue());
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

        $unverified = $this->identity(emailVerified: false);
        $this->withHeader('Authorization', 'Bearer '.$this->firebase->issue($unverified))
            ->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'EMAIL_VERIFICATION_REQUIRED');

        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        DB::table('customers')->where('firebase_uid', $principal->uid)->update(['status' => 'disabled']);
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertForbidden();

        DB::table('customers')->where('firebase_uid', $principal->uid)->update(['status' => 'active']);
        $disabled = new FirebasePrincipal($principal->projectId, $principal->uid, $principal->email, $principal->tokenEmail,
            true, true, $principal->provider, $principal->authTime, $principal->issuedAt);
        $this->withHeader('Authorization', 'Bearer '.$this->firebase->issue($disabled))->getJson('/api/v1/me')
            ->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_profile_requires_strong_etag_and_rejects_identity_or_authorization_fields(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '01012345678'], $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $me = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertOk();
        $etag = $me->headers->get('ETag');
        $this->withHeader('Authorization', 'Bearer '.$token)->patchJson('/api/v1/me', ['display_name' => 'No precondition'])->assertStatus(428);
        $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)->patchJson('/api/v1/me', [])->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['email' => 'other@example.test'])->assertUnprocessable();
        $updated = $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)->patchJson('/api/v1/me', ['mobile' => '01112345678']);
        $updated->assertOk()->assertJsonPath('data.mobile', '+201112345678')->assertHeader('ETag');
        $this->assertSame(1, DB::table('customers')->where('firebase_uid', $principal->uid)->count());
        $updatedEtag = $updated->headers->get('ETag');
        $noOp = $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $updatedEtag)
            ->patchJson('/api/v1/me', ['mobile' => '+201112345678'])->assertOk();
        $this->assertSame($updatedEtag, $noOp->headers->get('ETag'));
        $this->assertSame($updated->json('data.version'), $noOp->json('data.version'));
    }

    public function test_local_auth_cutoff_rejects_same_second_and_accepts_only_a_later_second(): void
    {
        $policy = app(CustomerIdentityPolicy::class);
        $this->assertTrue($policy->beforeOrAtAuthCutoff('2026-12-06 12:00:00.000000', 1796558400));
        $this->assertTrue($policy->beforeOrAtAuthCutoff('2026-12-06 12:00:00.500000', 1796558400));
        $this->assertFalse($policy->beforeOrAtAuthCutoff('2026-12-06 12:00:00.500000', 1796558401));
    }

    public function test_profile_update_rechecks_authorization_cutoff_inside_its_locking_transaction(): void
    {
        $principal = $this->identity();
        $token = $this->firebase->issue($principal);
        $this->postJson('/api/v1/auth/register', ['mobile' => '+201012345678'],
            $this->identityHeaders($token) + ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $customer = DB::table('customers')->where('firebase_uid', $principal->uid)->first();
        $etag = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/me')->assertOk()->headers->get('ETag');
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armed, $customer): void {
            if ($armed && str_contains(strtolower($query), 'for update') && str_contains($query, 'customers')) {
                $armed = false;
                DB::table('customers')->where('id', $customer->id)->update([
                    'auth_version' => DB::raw('auth_version + 1'),
                    'auth_valid_after' => now()->addSecond(),
                ]);
            }
        });

        $this->withHeader('Authorization', 'Bearer '.$token)->withHeader('If-Match', $etag)
            ->patchJson('/api/v1/me', ['display_name' => 'Must not apply'])
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->assertNull(DB::table('customers')->where('id', $customer->id)->value('display_name'));
    }

    private function postEmptyJsonObject(string $uri): TestResponse
    {
        return $this->call(
            'POST',
            $uri,
            [],
            $this->prepareCookiesForJsonRequest(),
            [],
            $this->transformHeadersToServerVars([
                'CONTENT_LENGTH' => '2',
                'CONTENT_TYPE' => 'application/json',
                'Accept' => 'application/json',
            ]),
            '{}',
        );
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
