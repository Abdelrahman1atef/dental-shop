<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use App\Identity\IdentityRetention;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\MySqlSuiteTestCase;
use Tests\Support\FakeCustomerFirebaseAuth;

final class AdminIdentityMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic phrase with spaces 2026';

    private array $jar = [];

    /** Set by the test that moves a table's counter, so the restore follows the act rather than the test's name. */
    private bool $movedAutoIncrement = false;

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

        // Every test in this file starts with the two counters inside the signed range, whatever order the suite runs
        // in. Without this, the assertion in `test_a_generated_id_after_...` only means something while it happens to
        // run after the test that moves the counter: run it first, on a saturated database, and it passes while
        // proving nothing. `information_schema.TABLES.AUTO_INCREMENT` is the same column the leak guard reads. #281
        $this->assertCountersWithinSignedRange('categories', 'skus');
    }

    protected function tearDown(): void
    {
        if (getenv('DENTAL_MYSQL_TEST') === '1' && isset($this->app) && DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        // An insert at an explicit id above the signed range moves the table's AUTO_INCREMENT and a rollback does not
        // put it back: InnoDB keeps the counter outside the transaction. Left alone, every later fixture in the suite
        // that lets MySQL choose the id gets one above `PHP_INT_MAX`, which is a number PHP cannot hold. #281
        if ($this->movedAutoIncrement) {
            $this->resetAutoIncrement('categories', 'skus');
            $this->movedAutoIncrement = false;
        }
        parent::tearDown();
    }

    /**
     * Whether an id fits in a signed 64-bit integer, compared as text.
     *
     * `(int) $id` cannot answer this: a value above `PHP_INT_MAX` saturates to `PHP_INT_MAX` on cast, so the assertion
     * would pass on exactly the value it exists to catch. Length first, then a string comparison, which is the same
     * shape the unsigned-range test above uses.
     */
    private function withinSignedRange(mixed $id): bool
    {
        $value = (string) $id;
        $max = (string) PHP_INT_MAX;
        if (strlen($value) !== strlen($max)) {
            return strlen($value) < strlen($max);
        }

        return strcmp($value, $max) <= 0;
    }

    /**
     * Fail when a table's next generated id is already above the signed range.
     *
     * Read from `information_schema.TABLES`, which is where the leak guard gets its counts. `null` is a table MySQL
     * has never generated an id for, and that is inside the range by definition.
     */
    private function assertCountersWithinSignedRange(string ...$tables): void
    {
        foreach ($tables as $table) {
            $next = DB::selectOne(
                'SELECT AUTO_INCREMENT AS next_id FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
                [DB::getDatabaseName(), $table],
            )?->next_id;
            if ($next === null) {
                continue;
            }
            $this->assertTrue(
                $this->withinSignedRange($next),
                '`'.$table.'` starts this test with AUTO_INCREMENT at '.$next.', above PHP_INT_MAX: a previous test '
                .'inserted an id in the unsigned range and left the counter there, and any fixture that lets MySQL '
                .'choose an id will now get one PHP cannot hold. #281',
            );
        }
    }

    /**
     * Put a table's next generated id back below the signed range.
     *
     * `ALTER TABLE ... AUTO_INCREMENT = 1` asks MySQL for `max(1, max(id) + 1)`, which is the only expression that is
     * right whatever the baseline holds: it cannot move the counter backwards past an existing row, and a table with no
     * rows gets 1. It is DDL, so it commits - which is why it runs after the rollback rather than inside the test, and
     * why it is called only by the test that moved the counter.
     */
    private function resetAutoIncrement(string ...$tables): void
    {
        foreach ($tables as $table) {
            DB::statement('ALTER TABLE `'.$table.'` AUTO_INCREMENT = 1');
        }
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
        $this->exchange('GET', self::BASE.'/categories', extra: ['HTTP_AUTHORIZATION' => 'Bearer customer-fixture'])->assertUnauthorized();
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
        $this->exchange('GET', self::BASE.'/categories')->assertForbidden();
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

    public function test_synthetic_distributor_facts_require_exact_grants_and_preserve_canonical_contract(): void
    {
        $this->owner();
        $ownerJar = $this->jar;
        // The owner holds the register now: AdminIdentity::REGISTER_AND_BUNDLE is merged by
        // bootstrap(), so this read is 200 and the MFA gate below is what refuses. The assertion
        // here used to be assertForbidden(), which encoded the gap the grant seed closed.
        $this->exchange('GET', self::BASE.'/distributors')->assertOk();
        $ownerSession = $this->app->make(AdminIdentity::class)->digest('session', $ownerJar[AdminIdentity::COOKIE]);
        DB::table('admin_sessions')->where('handle_hash', $ownerSession)->update(['mfa_verified_at' => now()->subMinutes(61)]);
        $this->exchange('GET', self::BASE.'/distributors')->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
        DB::table('admin_sessions')->where('handle_hash', $ownerSession)->update(['mfa_verified_at' => now()]);

        $ownerId = DB::table('admin_users')->where('username', 'synthetic-owner')->value('id');
        $now = now();
        $staffId = DB::table('admin_users')->insertGetId(['username' => 'fixture-purchasing-staff',
            'display_name' => 'Synthetic Purchasing Staff', 'password_hash' => password_hash('Synthetic staff password 2026', PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $roleId = DB::table('admin_roles')->insertGetId(['code' => 'fixture-purchasing', 'name' => 'Synthetic Purchasing',
            'permission_codes' => json_encode(['PERM-05'], JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $ownerId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'fixture-purchasing-staff',
            'password' => 'Synthetic staff password 2026'])->assertOk();
        $this->exchange('GET', self::BASE.'/distributors')->assertForbidden();
        $this->exchange('GET', self::BASE.'/distributors', extra: ['HTTP_AUTHORIZATION' => 'Bearer customer-fixture'])->assertUnauthorized();
        $this->exchange('GET', self::BASE.'/distributors', extra: ['HTTP_ORIGIN' => 'https://attacker.invalid'])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode(['F07-API-001'], JSON_THROW_ON_ERROR), 'version' => 2]);
        $this->exchange('GET', self::BASE.'/distributors')->assertForbidden();
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode(['PERM-06', 'F07-API-001'], JSON_THROW_ON_ERROR), 'version' => 3]);
        $this->exchange('GET', self::BASE.'/distributors')->assertOk();

        $codes = ['PERM-05', 'PERM-06', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004'];
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR), 'version' => 4]);

        $this->exchange('GET', self::BASE.'/me')->assertOk()
            ->assertJsonPath('data.purchasing_access.read_operations', ['F07-API-001', 'F07-API-002'])
            ->assertJsonPath('data.purchasing_access.write_operations', ['F07-API-003', 'F07-API-004']);
        $key = Str::uuid()->toString();
        $body = ['legal_name' => 'Synthetic Distributor', 'contact_details' => null];
        $this->exchange('POST', self::BASE.'/distributors', $body,
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString(), 'HTTP_X_ADMIN_CSRF' => ''])
            ->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        foreach (['po_number' => 'UNSUPPORTED', 'currency' => 'USD', 'status' => 'approved'] as $field => $value) {
            $this->exchange('POST', self::BASE.'/distributors', $body + [$field => $value],
                ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertUnprocessable();
        }
        $this->exchange('POST', self::BASE.'/distributors', $body + ['terms_document_id' => '999999'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertForbidden();
        $this->assertDatabaseCount('distributors', 0);

        $created = $this->exchange('POST', self::BASE.'/distributors', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertCreated()->assertJsonPath('data.status', 'pending');
        $created->assertJsonMissingPath('data.currency');
        $id = $created->json('data.id');
        $this->assertSame('/api/v1/admin/distributors/'.$id, $created->headers->get('Location'));
        $this->assertSame('"distributor-'.$id.'-v1"', $created->headers->get('ETag'));
        $this->assertNull($created->json('data.terms_document_id'));
        $createdBody = $created->json();
        $replayBody = $createdBody;
        $replayBody['data']['legal_name'] = '[redacted]';
        $replayBody['data']['contact_details'] = null;
        $replayed = $this->exchange('POST', self::BASE.'/distributors', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertCreated()->assertExactJson($replayBody)
            ->assertHeader('ETag', '"distributor-'.$id.'-v1-receipt"')
            ->assertHeader('Location', '/api/v1/admin/distributors/'.$id);
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Must refresh before edit'],
            ['HTTP_IF_MATCH' => $replayed->headers->get('ETag')])->assertStatus(412)
            ->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Changed'],
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        $this->assertDatabaseCount('distributors', 1);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_created')->count());

        $this->exchange('GET', self::BASE.'/distributors?sort_direction=sideways')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/distributors?unknown=value')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/distributors/'.$id.'?page=2')->assertStatus(400);
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id.'?page=2', ['legal_name' => 'No query'],
            ['HTTP_IF_MATCH' => '"distributor-'.$id.'-v1"'])->assertStatus(400);
        $this->exchange('GET', self::BASE.'/distributors/not-an-id')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/distributors/999999')->assertNotFound();
        $detail = $this->exchange('GET', self::BASE.'/distributors/'.$id)->assertOk();
        $etag = $detail->headers->get('ETag');
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Missing validator'])->assertStatus(428);
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Malformed validator'],
            ['HTTP_IF_MATCH' => 'v1'])->assertStatus(400);
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Updated Distributor'],
            ['HTTP_IF_MATCH' => '"distributor-'.$id.'-v9"'])->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Updated Distributor'],
            ['HTTP_IF_MATCH' => $etag])->assertOk()->assertJsonPath('data.version', 2);
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['status' => 'disabled'],
            ['HTTP_IF_MATCH' => '"distributor-'.$id.'-v2"'])->assertUnprocessable();
        $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['legal_name' => 'Updated Distributor'],
            ['HTTP_IF_MATCH' => '"distributor-'.$id.'-v2"'])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.distributor_updated')->count());
        $this->assertStringNotContainsString('Synthetic contact', DB::table('audit_events')->where('subject_type', 'distributor')->pluck('safe_metadata')->implode(' '));
        $receipt = DB::table('idempotency_records')->where('operation', 'F07-API-003')->where('request_key', strtolower($key))->first();
        $this->assertNotNull($receipt);
        $this->assertSame('completed', $receipt->state);
        $this->assertSame(201, (int) $receipt->response_status);
        $safeResult = json_decode($receipt->safe_result, true);
        $this->assertEqualsCanonicalizing(['id' => $id, 'status' => 'pending', 'version' => 1], $safeResult);
        $this->assertStringNotContainsString('Synthetic contact', $receipt->safe_result);
        $this->assertStringNotContainsString('Synthetic Distributor', $receipt->safe_result);

        $processingKey = Str::uuid()->toString();
        $processingHash = hash('sha256', json_encode([
            ['contact_details' => null, 'legal_name' => 'Synthetic Distributor'],
            'api/v1/admin/distributors', null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        DB::table('idempotency_records')->insert([
            'actor_scope' => 'admin:'.$staffId, 'operation' => 'F07-API-003', 'request_key' => $processingKey,
            'request_hash' => $processingHash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->exchange('POST', self::BASE.'/distributors', $body, ['HTTP_IDEMPOTENCY_KEY' => $processingKey])
            ->assertConflict()->assertJsonPath('code', 'REQUEST_IN_PROGRESS');
        $this->assertSame(1, DB::table('distributors')->count());

        $auditFailure = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$auditFailure): void {
            if ($auditFailure && str_starts_with(strtolower($query), 'insert into `audit_events`')) {
                $auditFailure = false;
                throw new RuntimeException('Synthetic audit insert failure.');
            }
        });
        $auditFailureKey = Str::uuid()->toString();
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Audit rollback'],
            ['HTTP_IDEMPOTENCY_KEY' => $auditFailureKey])->assertServerError();
        $this->assertDatabaseMissing('distributors', ['legal_name' => 'Audit rollback']);
        $this->assertDatabaseMissing('idempotency_records', ['request_key' => strtolower($auditFailureKey)]);

        $receiptFailure = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$receiptFailure): void {
            if ($receiptFailure && str_starts_with(strtolower($query), 'update `idempotency_records`')) {
                $receiptFailure = false;
                throw new RuntimeException('Synthetic receipt completion failure.');
            }
        });
        $receiptFailureKey = Str::uuid()->toString();
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Receipt rollback'],
            ['HTTP_IDEMPOTENCY_KEY' => $receiptFailureKey])->assertServerError();
        $this->assertDatabaseMissing('distributors', ['legal_name' => 'Receipt rollback']);
        $this->assertDatabaseMissing('idempotency_records', ['request_key' => strtolower($receiptFailureKey)]);

        $stamp = now();
        foreach ([['Tie', 'pending'], ['Tie', 'approved'], ['Percent%_Name', 'pending'], ['Zulu', 'disabled']] as [$name, $status]) {
            DB::table('distributors')->insert(['created_at' => $stamp, 'updated_at' => $stamp,
                'legal_name' => $name, 'contact_details' => null, 'terms_document_id' => null,
                'status' => $status, 'version' => 1]);
        }
        $rows = $this->exchange('GET', self::BASE.'/distributors')->assertOk()->json('data');
        $this->assertSame('Zulu', $rows[0]['legal_name'], 'Default order is ID descending.');
        $asc = $this->exchange('GET', self::BASE.'/distributors?sort_by=legal_name&sort_direction=asc&per_page=2&page=1')
            ->assertOk()->json('data');
        $this->assertSame(['Percent%_Name', 'Tie'], array_column($asc, 'legal_name'));
        $descTie = $this->exchange('GET', self::BASE.'/distributors?sort_by=legal_name&sort_direction=desc&per_page=2&page=2')
            ->assertOk()->json('data');
        $this->assertSame('Tie', $descTie[0]['legal_name']);
        $this->assertGreaterThan(
            0,
            strcmp($descTie[0]['id'], $descTie[1]['id']),
            'Descending tie-break must return the larger decimal ID first.'
        );
        $this->exchange('GET', self::BASE.'/distributors?search=%25%5F')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.legal_name', 'Percent%_Name');
        $this->exchange('GET', self::BASE.'/distributors?status=approved')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.legal_name', 'Tie');
        $this->exchange('GET', self::BASE.'/distributors?page=99')->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('pagination.current_page', 99);
        foreach (['sort_direction=sideways', 'sort_by=contact_details', 'per_page=101', 'page=0', 'unknown=value'] as $query) {
            $this->exchange('GET', self::BASE.'/distributors?'.$query)->assertUnprocessable();
        }
        $column = fn (string $name): ?string => DB::table('information_schema.columns')
            ->where('table_schema', DB::getDatabaseName())->where('table_name', 'distributors')
            ->where('column_name', $name)->value('column_type');
        $this->assertSame('bigint unsigned', $column('id'));
        $this->assertSame('bigint unsigned', $column('terms_document_id'));
        $this->assertSame('int unsigned', $column('version'));
        $this->assertSame('YES', DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'distributors')->where('column_name', 'terms_document_id')->value('is_nullable'));
        $base = ['created_at' => now(), 'updated_at' => now(), 'legal_name' => 'Constraint fixture',
            'contact_details' => null, 'terms_document_id' => null, 'status' => 'pending', 'version' => 1];
        $this->assertMysqlConstraintRejected(fn () => DB::table('distributors')->insert(array_replace($base, ['status' => 'unknown'])), 3819);
        $this->assertMysqlConstraintRejected(fn () => DB::table('distributors')->insert(array_replace($base, ['version' => 0])), 3819);
        $highId = '9223372036854775815';
        DB::table('distributors')->insert(array_replace($base, ['id' => $highId, 'legal_name' => 'Unsigned ID fixture']));
        $this->exchange('GET', self::BASE.'/distributors/'.$highId)->assertOk()
            ->assertJsonPath('data.id', $highId)->assertHeader('ETag', '"distributor-'.$highId.'-v1"');
        $this->assertNull(app('router')->getRoutes()->getByName('F07-API-005'));

        DB::table('admin_role_assignments')->where('admin_user_id', $staffId)->update(['revoked_at' => now(), 'revoked_by' => $ownerId]);
        $this->exchange('GET', self::BASE.'/distributors')->assertForbidden();
        $this->exchange('POST', self::BASE.'/distributors', $body, ['HTTP_IDEMPOTENCY_KEY' => $key])->assertForbidden();
        $this->assertSame(6, DB::table('distributors')->count());
        DB::table('admin_sessions')->where('handle_hash', $this->app->make(AdminIdentity::class)->digest('session', $this->jar[AdminIdentity::COOKIE]))
            ->update(['revoked_at' => now()]);
        $this->exchange('GET', self::BASE.'/distributors')->assertUnauthorized();
    }

    public function test_catalog_category_and_sku_stage_a_contracts_and_receipts(): void
    {
        $this->owner();
        $ownerId = DB::table('admin_users')->where('username', 'synthetic-owner')->value('id');
        $initialCategories = DB::table('categories')->count();
        $initialCategoryReceipts = DB::table('idempotency_records')->where('actor_scope', 'admin:'.$ownerId)->where('operation', 'F02-API-009')->count();
        $initialCategoryAudits = DB::table('audit_events')->where('actor_admin_id', $ownerId)
            ->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count();
        $this->exchange('GET', self::BASE.'/me')->assertOk()
            ->assertJsonPath('data.catalog_draft_access.read_operations', ['F02-API-007', 'F02-API-008', 'F02-API-011', 'F02-API-012',
                'F02-API-026', 'F14-API-023', 'F14-API-024'])
            ->assertJsonPath('data.catalog_draft_access.write_operations', ['F02-API-009', 'F02-API-010', 'F02-API-013', 'F02-API-014',
                'F02-API-018', 'F02-API-020', 'F02-API-021', 'F14-API-022', 'F02-API-031']);

        $categoryKey = '123E4567-E89B-42D3-A456-426614174000';
        $categoryBody = ['name_ar' => 'أدوات الحشو', 'name_en' => 'Filling tools', 'regulatory_class' => 'synthetic'];
        $categoryHeaders = ['HTTP_IDEMPOTENCY_KEY' => $categoryKey];
        $createdCategory = $this->exchange('POST', self::BASE.'/categories', $categoryBody, $categoryHeaders)
            ->assertCreated()->assertJsonPath('data.active', false)->assertJsonPath('data.version', 1);
        $categoryId = $createdCategory->json('data.id');
        $this->exchange('POST', self::BASE.'/categories', $categoryBody, ['HTTP_IDEMPOTENCY_KEY' => strtolower($categoryKey)])
            ->assertCreated()->assertJsonPath('data.id', $categoryId);
        $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'مختلف', 'name_en' => 'Different'], $categoryHeaders)
            ->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        $this->assertSame(1, DB::table('categories')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'catalog.category_created')->count());
        $categoryRead = $this->exchange('GET', self::BASE.'/categories/'.$categoryId)->assertOk()
            ->assertJsonPath('data.regulatory_class', 'synthetic');
        $categoryEtag = $categoryRead->headers->get('ETag');
        $categoryPatch = ['name_en' => 'Filling materials', 'active' => true];
        $this->exchange('PATCH', self::BASE.'/categories/'.$categoryId, $categoryPatch,
            ['HTTP_IF_MATCH' => $categoryEtag])
            ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.active', true);
        $categoryUpdateAudit = DB::table('audit_events')->where('subject_type', 'category')->where('subject_id', (string) $categoryId)
            ->where('event_type', 'catalog.category_updated')->first();
        $this->assertNotNull($categoryUpdateAudit);
        $this->assertSame(['name_en', 'active'], json_decode($categoryUpdateAudit->safe_metadata, true)['changed_fields']);
        $freshCategory = $this->exchange('GET', self::BASE.'/categories/'.$categoryId)->assertOk();
        $sameVersion = $this->exchange('PATCH', self::BASE.'/categories/'.$categoryId, $categoryPatch,
            ['HTTP_IF_MATCH' => $freshCategory->headers->get('ETag')])->assertOk()->assertJsonPath('data.version', 2);
        $this->exchange('PATCH', self::BASE.'/categories/'.$categoryId, ['name_en' => 'Stale'],
            ['HTTP_IF_MATCH' => $categoryEtag])
            ->assertStatus(412);

        $skuBody = ['sku_code' => ' dnt-100 ', 'category_id' => $categoryId, 'name_ar' => 'أداة', 'name_en' => 'Tool',
            'description_ar' => null, 'description_en' => null, 'brand' => null, 'shade' => null, 'pack_variant' => 'Single unit',
            'pack_units' => 1, 'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => 0, 'near_expiry_days' => null];
        $skuHeaders = ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174003'];
        $createdSku = $this->exchange('POST', self::BASE.'/skus', $skuBody, $skuHeaders)
            ->assertCreated()->assertJsonPath('data.current_price', null)->assertJsonPath('data.publication_status', 'draft');
        $publicId = $createdSku->json('data.id');
        $this->assertSame(26, strlen($publicId));
        $this->assertSame(self::BASE.'/skus/'.$publicId, $createdSku->headers->get('Location'));
        $this->assertSame('"sku-'.$publicId.'-v1"', $createdSku->headers->get('ETag'));
        $replayedSku = $this->exchange('POST', self::BASE.'/skus', $skuBody, $skuHeaders)->assertCreated()->assertJsonPath('data.id', $publicId);
        $this->assertSame($createdSku->headers->get('Location'), $replayedSku->headers->get('Location'));
        $this->assertSame($createdSku->headers->get('ETag'), $replayedSku->headers->get('ETag'));
        $this->exchange('GET', $replayedSku->headers->get('Location'))->assertOk()->assertJsonPath('data.id', $publicId);
        $this->assertSame(['id', 'version'], array_keys(json_decode(DB::table('idempotency_records')->where('request_key', strtolower($skuHeaders['HTTP_IDEMPOTENCY_KEY']))->value('safe_result'), true)));
        $detail = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->assertJsonPath('data.sku_code', 'dnt-100');
        $skuEtag = $detail->headers->get('ETag');
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['current_price' => '1.00'],
            ['HTTP_IF_MATCH' => $skuEtag])
            ->assertUnprocessable();
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['expiry_required' => 'false'],
            ['HTTP_IF_MATCH' => $skuEtag])->assertUnprocessable();
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['low_stock_threshold' => '0'],
            ['HTTP_IF_MATCH' => $skuEtag])->assertUnprocessable();
        $emptyDescription = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['description_en' => ''],
            ['HTTP_IF_MATCH' => $skuEtag])->assertOk()->assertJsonPath('data.description_en', '')
            ->assertJsonPath('data.version', 2);
        $nullDescription = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['description_en' => null],
            ['HTTP_IF_MATCH' => $emptyDescription->headers->get('ETag')])->assertOk()
            ->assertJsonPath('data.description_en', null)->assertJsonPath('data.version', 3);
        $this->exchange('GET', self::BASE.'/skus?search=dnt&per_page=20')->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $publicId);
        $this->exchange('GET', self::BASE.'/skus?category_id='.$categoryId.'&publication_status=draft&sort_direction=asc')->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $publicId);
        $this->exchange('GET', self::BASE.'/skus?search=%20dnt%20')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->exchange('GET', self::BASE.'/skus?search=%25')->assertOk()->assertJsonPath('pagination.total', 0);
        $this->exchange('GET', self::BASE.'/categories?search=Filling')->assertOk()->assertJsonPath('pagination.total', 1);
        $this->exchange('GET', self::BASE.'/categories?search='.rawurlencode('أدوات'))->assertOk()->assertJsonPath('pagination.total', 1);
        $this->exchange('GET', self::BASE.'/categories?page=99&per_page=100')->assertOk()->assertJsonPath('data', []);
        $this->exchange('GET', self::BASE.'/categories?active=1')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/categories?sort_direction=sideways')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/categories?per_page=101')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/categories?search='.str_repeat('x', 101))->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/skus?unknown=1')->assertUnprocessable()
            ->assertJsonPath('errors.unknown.0', __('api.VALIDATION_ERROR'));
        $this->exchange('GET', self::BASE.'/skus?sort_by=internal_id')->assertUnprocessable()
            ->assertJsonPath('errors.sort_by.0', __('api.VALIDATION_ERROR'));
        $this->exchange('GET', self::BASE.'/categories?parent_id=null')->assertUnprocessable()
            ->assertJsonPath('errors.parent_id.0', __('api.VALIDATION_ERROR'));
        $this->exchange('GET', self::BASE.'/categories?parent_id=18446744073709551616')->assertUnprocessable()
            ->assertJsonPath('errors.parent_id.0', __('api.VALIDATION_ERROR'));
        $this->exchange('GET', self::BASE.'/skus?search=dnt&%73earch=other')->assertUnprocessable();
        $duplicateCode = $skuBody;
        $duplicateCode['sku_code'] = 'DNT-100';
        $this->exchange('POST', self::BASE.'/skus', $duplicateCode,
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174007'])
            ->assertStatus(409)->assertJsonPath('code', 'DUPLICATE_REFERENCE');
        $latestSku = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk();
        $skuPatch = ['name_en' => 'Updated tool'];
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, $skuPatch,
            ['HTTP_IF_MATCH' => $latestSku->headers->get('ETag')])->assertOk()->assertJsonPath('data.version', 4);
        $latestSku = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk();
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, $skuPatch,
            ['HTTP_IF_MATCH' => $latestSku->headers->get('ETag')])->assertOk()->assertJsonPath('data.version', 4);
        $this->assertSame(1, DB::table('skus')->count());
        $this->assertSame('201', (string) DB::table('idempotency_records')->where('operation', 'F02-API-013')->where('request_key', $skuHeaders['HTTP_IDEMPOTENCY_KEY'])->value('response_status'));
        DB::table('skus')->where('public_id', $publicId)->update(['publication_status' => 'review']);
        $reviewSku = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk();
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['name_en' => 'Forbidden review edit'],
            ['HTTP_IF_MATCH' => $reviewSku->headers->get('ETag')])->assertStatus(409)
            ->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = json_decode($role->permission_codes, true);
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode(array_values(array_diff($codes, ['F02-API-009'])), JSON_THROW_ON_ERROR)]);
        $this->exchange('POST', self::BASE.'/categories', $categoryBody, $categoryHeaders)->assertForbidden();
        $this->assertSame($initialCategories + 1, DB::table('categories')->count());
        $this->assertSame($initialCategoryReceipts + 1, DB::table('idempotency_records')->where('actor_scope', 'admin:'.$ownerId)->where('operation', 'F02-API-009')->count());
        $this->assertSame($initialCategoryAudits + 2, DB::table('audit_events')->where('actor_admin_id', $ownerId)
            ->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count());
    }

    public function test_catalog_audit_uses_approved_create_update_names_and_skips_replay_and_noop(): void
    {
        $this->owner();
        $categoryBody = ['name_ar' => 'فئة التدقيق', 'name_en' => 'Audit category'];
        $categoryKey = '123e4567-e89b-42d3-a456-426614174071';
        $createdCategory = $this->exchange('POST', self::BASE.'/categories', $categoryBody,
            ['HTTP_IDEMPOTENCY_KEY' => $categoryKey])->assertCreated();
        $categoryId = (string) $createdCategory->json('data.id');
        $this->exchange('POST', self::BASE.'/categories', $categoryBody,
            ['HTTP_IDEMPOTENCY_KEY' => $categoryKey])->assertCreated();
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'category')->where('subject_id', $categoryId)
            ->where('event_type', 'catalog.category_created')->count());
        $categoryTag = $createdCategory->headers->get('ETag');
        $updatedCategory = $this->exchange('PATCH', self::BASE.'/categories/'.$categoryId, ['name_en' => 'Updated audit category'],
            ['HTTP_IF_MATCH' => $categoryTag])->assertOk();
        $categoryTag = $updatedCategory->headers->get('ETag');
        $this->exchange('PATCH', self::BASE.'/categories/'.$categoryId, ['name_en' => 'Updated audit category'],
            ['HTTP_IF_MATCH' => $categoryTag])->assertOk()->assertJsonPath('data.version', 2);
        $categoryEvents = DB::table('audit_events')->where('subject_type', 'category')->where('subject_id', $categoryId)
            ->orderBy('id')->pluck('event_type')->all();
        $this->assertSame(['catalog.category_created', 'catalog.category_updated'], $categoryEvents);

        $skuBody = ['sku_code' => 'AUDIT-01', 'category_id' => $categoryId, 'name_ar' => 'أداة', 'name_en' => 'Audit tool',
            'pack_variant' => 'Single', 'tracking_mode' => 'untracked', 'expiry_required' => false];
        $skuKey = '123e4567-e89b-42d3-a456-426614174072';
        $createdSku = $this->exchange('POST', self::BASE.'/skus', $skuBody,
            ['HTTP_IDEMPOTENCY_KEY' => $skuKey])->assertCreated();
        $publicId = $createdSku->json('data.id');
        $internalId = (string) DB::table('skus')->where('public_id', $publicId)->value('id');
        $this->exchange('POST', self::BASE.'/skus', $skuBody,
            ['HTTP_IDEMPOTENCY_KEY' => $skuKey])->assertCreated();
        $tag = $createdSku->headers->get('ETag');
        $updatedSku = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['name_en' => 'Updated audit tool'],
            ['HTTP_IF_MATCH' => $tag])->assertOk();
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['name_en' => 'Updated audit tool'],
            ['HTTP_IF_MATCH' => $updatedSku->headers->get('ETag')])->assertOk()->assertJsonPath('data.version', 2);
        $skuEvents = DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', $internalId)
            ->orderBy('id')->get(['event_type', 'safe_metadata']);
        $this->assertSame(['catalog.sku_created', 'catalog.sku_updated'], $skuEvents->pluck('event_type')->all());
        $skuMetadata = json_decode($skuEvents[1]->safe_metadata, true);
        $this->assertSame(1, $skuMetadata['before_version']);
        $this->assertSame(2, $skuMetadata['after_version']);
        $this->assertSame(['name_en'], $skuMetadata['changed_fields']);
        $this->assertArrayNotHasKey('name_en', $skuMetadata);
    }

    public function test_catalog_category_and_sku_precondition_headers_reject_missing_weak_multiple_and_foreign_tags(): void
    {
        $this->owner();
        $ownerId = DB::table('admin_users')->where('username', 'synthetic-owner')->value('id');
        $initialReceipts = DB::table('idempotency_records')->where('actor_scope', 'admin:'.$ownerId)->count();
        $initialCategoryAudits = DB::table('audit_events')->where('actor_admin_id', $ownerId)
            ->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count();
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة', 'name_en' => 'Validator category'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174061'])->assertCreated();
        $this->exchangeRaw('POST', self::BASE.'/categories', '{"name_ar":"First","\\u006eame_ar":"Duplicate","name_en":"Bad"}',
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174063'])->assertStatus(400);
        $this->exchangeRaw('POST', self::BASE.'/categories', '{"name_ar":',
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174065'])->assertStatus(400);
        $this->exchangeRaw('POST', self::BASE.'/categories', str_repeat(' ', 65537),
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174064'])->assertStatus(413);
        $publicId = $this->exchange('POST', self::BASE.'/skus', ['sku_code' => 'VALIDATOR-1', 'category_id' => (string) $category->json('data.id'),
            'name_ar' => 'أداة', 'name_en' => 'Validator tool', 'pack_variant' => 'Single', 'tracking_mode' => 'untracked',
            'expiry_required' => false], ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174062'])->assertCreated()->json('data.id');
        $categoryTag = $category->headers->get('ETag');
        $skuTag = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->headers->get('ETag');
        $this->exchange('PATCH', self::BASE.'/categories/'.$category->json('data.id'), ['name_en' => 'Missing'])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->exchange('PATCH', self::BASE.'/categories/'.$category->json('data.id'), ['name_en' => 'Weak'],
            ['HTTP_IF_MATCH' => 'W/'.$categoryTag])->assertStatus(400);
        $this->exchange('PATCH', self::BASE.'/categories/'.$category->json('data.id'), ['name_en' => 'Multiple'],
            ['HTTP_IF_MATCH' => $categoryTag.', '.$categoryTag])->assertStatus(400);
        $this->exchange('PATCH', self::BASE.'/categories/'.$category->json('data.id'), ['name_en' => 'Foreign'],
            ['HTTP_IF_MATCH' => $skuTag])->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['name_en' => 'Wrong resource'],
            ['HTTP_IF_MATCH' => $categoryTag])->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        $this->assertSame('Validator category', DB::table('categories')->where('id', $category->json('data.id'))->value('name_en'));
        $this->assertSame('Validator tool', DB::table('skus')->where('public_id', $publicId)->value('name_en'));
        $this->assertSame($initialReceipts + 2, DB::table('idempotency_records')->where('actor_scope', 'admin:'.$ownerId)->count());
        $this->assertSame($initialCategoryAudits + 1, DB::table('audit_events')->where('actor_admin_id', $ownerId)
            ->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count());
    }

    public function test_catalog_cycle_rejection_and_audit_failure_roll_back_receipt_and_category(): void
    {
        $this->owner();
        $root = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'أ', 'name_en' => 'A'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174008'])->assertCreated();
        $rootId = $root->json('data.id');
        $child = $this->exchange('POST', self::BASE.'/categories', ['parent_id' => $rootId, 'name_ar' => 'ب', 'name_en' => 'B'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174009'])->assertCreated();
        $this->exchange('GET', self::BASE.'/categories?parent_id='.$rootId.'&active=false')->assertOk()
            ->assertJsonPath('pagination.total', 1)->assertJsonPath('data.0.id', $child->json('data.id'));
        $this->exchange('PATCH', self::BASE.'/categories/'.$rootId, ['parent_id' => $child->json('data.id')],
            ['HTTP_IF_MATCH' => $root->headers->get('ETag')])->assertUnprocessable();
        $armed = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armed): void {
            if ($armed && str_starts_with(strtolower($query), 'insert into `audit_events`')) {
                $armed = false;
                throw new RuntimeException('Synthetic catalog audit write failure');
            }
        });
        $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'ج', 'name_en' => 'C'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174010'])->assertInternalServerError();
        $this->assertSame(2, DB::table('categories')->count());
        $this->assertDatabaseMissing('idempotency_records', ['request_key' => '123e4567-e89b-42d3-a456-426614174010']);

        $skuBody = ['sku_code' => 'ROLLBACK-SKU', 'category_id' => $rootId, 'name_ar' => 'أداة', 'name_en' => 'Rollback tool',
            'pack_variant' => 'Single', 'tracking_mode' => 'untracked', 'expiry_required' => false];
        $armedReceipt = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$armedReceipt): void {
            if ($armedReceipt && str_starts_with(strtolower($query), 'insert into `idempotency_records`')) {
                $armedReceipt = false;
                throw new RuntimeException('Synthetic catalog receipt write failure');
            }
        });
        $this->exchange('POST', self::BASE.'/skus', $skuBody,
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174066'])->assertInternalServerError();
        $this->assertSame(0, DB::table('skus')->count());
        $this->assertDatabaseMissing('idempotency_records', ['request_key' => '123e4567-e89b-42d3-a456-426614174066']);
    }

    public function test_catalog_access_is_denied_without_admin_session_and_untracked_expiry_is_invalid(): void
    {
        $this->exchange('GET', self::BASE.'/categories')->assertUnauthorized();
        $this->owner();
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة', 'name_en' => 'Category'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174005'])->assertCreated()->json('data.id');
        $invalid = ['sku_code' => 'X1', 'category_id' => $category, 'name_ar' => 'اسم', 'name_en' => 'Name', 'pack_variant' => 'Pack',
            'tracking_mode' => 'untracked', 'expiry_required' => true];
        $this->exchange('POST', self::BASE.'/skus', $invalid,
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174006'])->assertUnprocessable();
        $invalid['sku_code'] = '   ';
        $invalid['expiry_required'] = false;
        $this->exchange('POST', self::BASE.'/skus', $invalid,
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174011'])->assertUnprocessable()
            ->assertJsonPath('errors.sku_code.0', __('api.VALIDATION_ERROR'));
        $this->exchange('POST', self::BASE.'/categories', ['parent_id' => '18446744073709551616', 'name_ar' => 'P', 'name_en' => 'P'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174012'])->assertUnprocessable()
            ->assertJsonPath('errors.parent_id.0', __('api.VALIDATION_ERROR'));
        $this->assertDatabaseCount('skus', 0);
    }

    public function test_catalog_preserves_unsigned_ids_above_php_signed_range_and_public_ids_are_binary(): void
    {
        $this->owner();
        $highId = '9223372036854775808';
        // The act this file has to undo: an insert at this id moves the table's AUTO_INCREMENT, and InnoDB keeps that
        // counter outside the transaction, so the rollback in tearDown does not bring it back.
        $this->movedAutoIncrement = true;
        DB::table('categories')->insert(['id' => $highId, 'parent_id' => null, 'name_ar' => 'فئة عالية', 'name_en' => 'High category',
            'regulatory_class' => null, 'active' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $high = $this->exchange('GET', self::BASE.'/categories/'.$highId)->assertOk()
            ->assertJsonPath('data.id', $highId);
        $this->assertSame('"category-'.$highId.'-v1"', $high->headers->get('ETag'));
        $child = $this->exchange('POST', self::BASE.'/categories', ['parent_id' => $highId, 'name_ar' => 'فرعية', 'name_en' => 'Child'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174013'])->assertCreated()
            ->assertJsonPath('data.parent_id', $highId);
        $opaque = str_repeat('0', 25).'A';
        DB::table('skus')->insert(['id' => $highId, 'sku_code' => 'HIGH-0', 'public_id' => $opaque, 'category_id' => $highId,
            'name_ar' => 'أصل مرتفع', 'name_en' => 'High fixture', 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'Single', 'pack_units' => null, 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => null, 'near_expiry_days' => null,
            'publication_status' => 'draft', 'current_price' => null, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $this->exchange('GET', self::BASE.'/skus/'.$opaque)->assertOk()->assertJsonPath('data.id', $opaque)
            ->assertJsonPath('data.category_id', $highId);
        $this->exchange('GET', self::BASE.'/skus/'.strtolower($opaque))->assertNotFound();
        $sku = ['sku_code' => 'HIGH-1', 'category_id' => $highId, 'name_ar' => 'أداة', 'name_en' => 'Tool',
            'pack_variant' => 'Single', 'tracking_mode' => 'untracked', 'expiry_required' => false];
        $created = $this->exchange('POST', self::BASE.'/skus', $sku,
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174014'])->assertCreated()
            ->assertJsonPath('data.category_id', $highId);
        $publicId = $created->json('data.id');
        $this->assertMatchesRegularExpression('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $publicId);
        $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->assertJsonPath('data.category_id', $highId);
        $this->assertNotSame($publicId, strtolower($publicId));
        $this->exchange('GET', self::BASE.'/skus/'.strtolower($publicId))->assertNotFound();
        $receipt = DB::table('idempotency_records')->where('operation', 'F02-API-013')
            ->where('request_key', '123e4567-e89b-42d3-a456-426614174014')->first();
        $this->assertSame('201', (string) $receipt->response_status);
        $this->assertSame((string) DB::table('skus')->where('public_id', $publicId)->value('id'), (string) $receipt->result_id);
        $receiptId = (string) $receipt->result_id;
        $signedMax = (string) PHP_INT_MAX;
        $this->assertTrue(strlen($receiptId) > strlen($signedMax)
            || (strlen($receiptId) === strlen($signedMax) && strcmp($receiptId, $signedMax) > 0));
        $this->assertSame($child->json('data.id'), (string) DB::table('categories')->where('id', $child->json('data.id'))->value('id'));
    }

    /**
     * The counter the previous test moved is back below the signed range.
     *
     * This is the assertion that fails on the old behaviour: the fixture above inserts at `9223372036854775808`, InnoDB
     * keeps `AUTO_INCREMENT` one past it, and a rollback does not restore it - so a row inserted here without an id
     * came back as `9223372036854775809`, a number `PHP_INT_MAX` cannot hold and every later fixture would inherit.
     * It runs immediately after that test because the counter is suite state, not this test's own.
     */
    public function test_a_generated_id_after_the_unsigned_range_fixture_is_below_the_signed_range(): void
    {
        $this->owner();
        $id = DB::table('categories')->insertGetId([
            'parent_id' => null, 'name_ar' => 'فئة', 'name_en' => 'Generated id', 'regulatory_class' => null,
            'active' => false, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(
            $this->withinSignedRange($id),
            'a generated category id came back above PHP_INT_MAX ('.$id.'): the previous test left AUTO_INCREMENT saturated',
        );
        $skuId = DB::table('skus')->insertGetId([
            'sku_code' => 'GENERATED-1', 'public_id' => (string) Str::ulid(), 'category_id' => $id,
            'name_ar' => 'أداة', 'name_en' => 'Generated id', 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'Single', 'pack_units' => null,
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => null, 'near_expiry_days' => null, 'publication_status' => 'draft',
            'current_price' => null, 'currency' => 'EGP', 'version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(
            $this->withinSignedRange($skuId),
            'a generated sku id came back above PHP_INT_MAX ('.$skuId.'): the previous test left AUTO_INCREMENT saturated',
        );
    }

    public function test_catalog_mysql_constraints_reject_invalid_fk_versions_flags_tracking_price_and_pack_without_effect(): void
    {
        $this->owner();
        $now = now();
        DB::table('categories')->insert(['id' => 7001, 'parent_id' => null, 'name_ar' => 'فئة', 'name_en' => 'Constraint category',
            'regulatory_class' => null, 'active' => false, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $category = ['id' => 7002, 'parent_id' => 7001, 'name_ar' => 'فرعية', 'name_en' => 'Child constraint category',
            'regulatory_class' => null, 'active' => false, 'version' => 1, 'created_at' => $now, 'updated_at' => $now];
        $categoryCount = DB::table('categories')->count();
        $this->assertMysqlConstraintRejected(fn () => DB::table('categories')->insert(array_replace($category, ['parent_id' => 7999])), 1452);
        $this->assertSame($categoryCount, DB::table('categories')->count());
        $this->assertMysqlConstraintRejected(fn () => DB::table('categories')->insert(array_replace($category, ['version' => 0])), 3819);
        $this->assertSame($categoryCount, DB::table('categories')->count());
        $this->assertMysqlConstraintRejected(fn () => DB::table('categories')->insert(array_replace($category, ['active' => 2])), 3819);
        $this->assertSame($categoryCount, DB::table('categories')->count());

        $base = ['id' => 7101, 'sku_code' => 'CONSTRAINT-1', 'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'category_id' => 7001,
            'name_ar' => 'أداة', 'name_en' => 'Constraint tool', 'description_ar' => null, 'description_en' => null, 'brand' => null,
            'shade' => null, 'pack_variant' => 'Single', 'pack_units' => 1, 'tracking_mode' => 'batch', 'expiry_required' => true,
            'min_remaining_days' => null, 'low_stock_threshold' => 0, 'near_expiry_days' => null, 'publication_status' => 'draft',
            'current_price' => null, 'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now];
        DB::table('skus')->insert($base);
        $caseCollision = array_replace($base, ['id' => 7103, 'sku_code' => 'constraint-1', 'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAW']);
        $skuCount = DB::table('skus')->count();
        $this->assertMysqlConstraintRejected(fn () => DB::table('skus')->insert($caseCollision), 1062, 'skus_code_unique');
        $this->assertSame($skuCount, DB::table('skus')->count());
        $lowercasePublicId = array_replace($base, ['id' => 7104, 'sku_code' => 'CONSTRAINT-2', 'public_id' => strtolower($base['public_id'])]);
        DB::table('skus')->insert($lowercasePublicId);
        $this->assertSame('ascii_bin', DB::selectOne('SELECT COLLATION(public_id) AS collation_name FROM skus WHERE id = 7101')->collation_name);
        $rejectSku = function (array $changes, int $errno, ?string $messageFragment = null) use ($base): void {
            static $sequence = 0;
            $sequence++;
            $fixture = array_replace($base, [
                'id' => 7190 + $sequence,
                'sku_code' => 'CONSTRAINT-CASE-'.$sequence,
                'public_id' => (string) Str::ulid(),
            ], $changes);
            $before = DB::table('skus')->count();
            $this->assertMysqlConstraintRejected(fn () => DB::table('skus')->insert($fixture), $errno, $messageFragment);
            $this->assertSame($before, DB::table('skus')->count(), 'Rejected SKU constraint case must not add a row.');
        };
        $rejectSku(['category_id' => 7999], 1452);
        $rejectSku(['tracking_mode' => 'untracked'], 3819);
        $rejectSku(['expiry_required' => 2], 3819);
        $rejectSku(['tracking_mode' => 'untracked', 'expiry_required' => false, 'low_stock_threshold' => null, 'pack_units' => 0], 3819);
        $rejectSku(['current_price' => '-0.01'], 3819);
        $rejectSku(['version' => 0], 3819);
        $this->assertMysqlConstraintRejected(fn () => DB::table('categories')->where('id', 7001)->delete(), 1451);
        $this->assertSame(1, DB::table('categories')->whereIn('id', [7001, 7002])->count());
        $this->assertSame(2, DB::table('skus')->count());
        $this->assertSame(1, DB::table('skus')->where('id', 7101)->count());
    }

    public function test_catalog_read_and_create_replay_are_denied_after_current_session_revocation(): void
    {
        $this->owner();
        $key = '123e4567-e89b-42d3-a456-426614174055';
        $body = ['name_ar' => 'فئة', 'name_en' => 'Revocation fixture'];
        $this->exchange('POST', self::BASE.'/categories', $body, ['HTTP_IDEMPOTENCY_KEY' => $key])->assertCreated();
        $ownerId = DB::table('admin_users')->where('username', 'synthetic-owner')->value('id');
        DB::table('admin_sessions')->where('admin_user_id', $ownerId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $categories = DB::table('categories')->count();
        $receipts = DB::table('idempotency_records')->count();
        $audits = DB::table('audit_events')->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count();
        $this->exchange('GET', self::BASE.'/categories')->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED')->assertJsonPath('data', null);
        $this->exchange('POST', self::BASE.'/categories', $body, ['HTTP_IDEMPOTENCY_KEY' => $key])->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->assertSame($categories, DB::table('categories')->count());
        $this->assertSame($receipts, DB::table('idempotency_records')->count());
        $this->assertSame($audits, DB::table('audit_events')->whereIn('event_type', ['catalog.category_created', 'catalog.category_updated'])->count());
    }

    public function test_catalog_read_rejects_disabled_admin_and_expired_current_session_without_leaking_rows(): void
    {
        $this->owner();
        $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة', 'name_en' => 'Protected'],
            ['HTTP_IDEMPOTENCY_KEY' => '123e4567-e89b-42d3-a456-426614174056'])->assertCreated();
        $ownerId = DB::table('admin_users')->where('username', 'synthetic-owner')->value('id');
        $categories = DB::table('categories')->count();
        $receipts = DB::table('idempotency_records')->count();
        DB::table('admin_users')->where('id', $ownerId)->update(['status' => 'disabled']);
        $this->exchange('GET', self::BASE.'/categories')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('data', null);
        DB::table('admin_users')->where('id', $ownerId)->update(['status' => 'active']);
        DB::table('admin_sessions')->where('admin_user_id', $ownerId)->whereNull('revoked_at')
            ->update(['absolute_expires_at' => now()->subSecond()]);
        $this->exchange('GET', self::BASE.'/categories')->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('data', null);
        $this->assertSame($categories, DB::table('categories')->count());
        $this->assertSame($receipts, DB::table('idempotency_records')->count());
    }

    private function assertMysqlConstraintRejected(callable $write, int $expectedErrno, ?string $messageFragment = null): void
    {
        try {
            $write();
            $this->fail('Expected an actual MySQL constraint rejection.');
        } catch (QueryException $exception) {
            $this->assertSame($expectedErrno, $exception->errorInfo[1] ?? null, $exception->getMessage());
            if ($messageFragment !== null) {
                $this->assertStringContainsString($messageFragment, $exception->getMessage());
            }
        }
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
        $this->exchange('GET', '/api/v1/me')->assertUnauthorized();
        $this->exchange('POST', self::BASE.'/auth/logout')->assertOk();
        $this->assertSame($customer[$customerSession], $this->jar[$customerSession]);
        $this->assertSame($customer['XSRF-TOKEN'], $this->jar['XSRF-TOKEN']);
        $this->assertArrayNotHasKey(AdminIdentity::COOKIE, $this->jar);
    }

    public function test_real_customer_and_admin_sessions_coexist_and_logout_independently(): void
    {
        config([
            'customer_identity.enabled' => true,
            'customer_identity.project_id' => 'synthetic-dental-project',
            'customer_identity.secure_cookies' => false,
            'customer_identity.web_origin' => 'http://127.0.0.1:5175',
        ]);
        if (! DB::getSchemaBuilder()->hasTable('customers')) {
            Artisan::call('migrate', ['--database' => 'mysql', '--path' => 'database/migrations/2026_12_06_000001_create_customer_identity_tables.php', '--force' => true]);
        }
        if (! DB::getSchemaBuilder()->hasColumn('customer_identity_idempotency', 'response_status')) {
            Artisan::call('migrate', ['--database' => 'mysql', '--path' => 'database/migrations/2026_12_06_000002_add_customer_identity_replay_status.php', '--force' => true]);
        }
        $firebase = new FakeCustomerFirebaseAuth;
        $this->app->instance(CustomerFirebaseAuth::class, $firebase);
        $principal = new FirebasePrincipal('synthetic-dental-project', 'coexisting-customer', 'coexist@example.test',
            'coexist@example.test', true, false, 'password', now()->timestamp, now()->timestamp);
        $token = $firebase->issue($principal);

        $this->customerExchange('GET', '/sanctum/customer/csrf-cookie')->assertNoContent();
        $this->customerExchange('POST', '/api/v1/auth/register', ['mobile' => '+201012345678'], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString(),
        ])->assertCreated();
        $this->customerExchange('POST', '/api/v1/auth/session', [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token])
            ->assertOk()->assertJsonPath('data.user.id', DB::table('customers')->where('firebase_uid', $principal->uid)->value('public_id'));
        $customerCookies = [
            config('customer_identity.session_cookie') => $this->jar[config('customer_identity.session_cookie')],
            config('customer_identity.csrf_cookie') => $this->jar[config('customer_identity.csrf_cookie')],
        ];

        $this->owner();
        $this->assertArrayHasKey(AdminIdentity::COOKIE, $this->jar);
        $this->exchange('GET', self::BASE.'/me')->assertOk()->assertJsonPath('data.user.username', 'synthetic-owner');
        $this->customerExchange('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.email', $principal->email);
        $this->exchange('GET', self::BASE.'/me', extra: ['HTTP_AUTHORIZATION' => 'Bearer '.$token])->assertUnauthorized();

        $adminOnlyJar = $this->jar;
        unset($this->jar[config('customer_identity.session_cookie')], $this->jar[config('customer_identity.csrf_cookie')]);
        $this->customerExchange('GET', '/api/v1/me')->assertUnauthorized();
        $this->jar = $adminOnlyJar;

        $this->customerExchange('DELETE', '/api/v1/auth/session')->assertOk()->assertJsonPath('data.revoked', true);
        $this->assertArrayNotHasKey(config('customer_identity.session_cookie'), $this->jar);
        $this->assertSame($this->jar[AdminIdentity::COOKIE] ?? null, $adminOnlyJar[AdminIdentity::COOKIE] ?? null);
        $this->exchange('GET', self::BASE.'/me')->assertOk();

        $this->customerExchange('GET', '/sanctum/customer/csrf-cookie')->assertNoContent();
        $this->customerExchange('POST', '/api/v1/auth/session', [], ['HTTP_AUTHORIZATION' => 'Bearer '.$token])->assertOk();
        $this->customerExchange('GET', '/api/v1/me')->assertOk();
        $this->exchange('POST', self::BASE.'/auth/logout')->assertOk();
        $this->assertArrayNotHasKey(AdminIdentity::COOKIE, $this->jar);
        $this->customerExchange('GET', '/api/v1/me')->assertOk();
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
        // The refusal is read by an operator who then runs the command it names. `identity:reset-owner` opens with
        // `ensureSynthetic()`, so on a deployment the advice as it stood sent them to a second refusal; the sentence
        // has to say which environment it is good in. #254
        //
        // Caught and compared with `assertSame` rather than through `expectExceptionMessage`: on phpunit 12.5 that
        // helper is `str_contains` (ExceptionMessageIsOrContains::matches), so it pins a clause and a sentence with a
        // second clause appended to it would still pass. This is the exact text or it fails.
        try {
            $service->bootstrap('synthetic-duplicate', 'Synthetic Duplicate', self::PASSWORD);
            $this->fail('A second bootstrap must be refused.');
        } catch (HttpException $refusal) {
            $this->assertSame(409, $refusal->getStatusCode());
            $this->assertSame(
                'An owner already exists; use identity:reset-owner in the synthetic environment to replace it.',
                $refusal->getMessage());
        }
    }

    public function test_mysql_competing_connection_cannot_claim_bootstrap_marker(): void
    {
        $service = $this->app->make(AdminIdentity::class);
        $service->bootstrap('synthetic-owner', 'Synthetic Owner', self::PASSWORD);
        $second = $this->mysqlPdo();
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
        $this->exchange('GET', self::BASE.'/categories')->assertOk();
        $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'مرفوضة', 'name_en' => 'Fresh proof required'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
        $this->assertDatabaseMissing('categories', ['name_en' => 'Fresh proof required']);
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
        $second = $this->mysqlPdo();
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
        $denied = $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => 'Lost original password'])->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['event_type' => 'identity.recovery_attempt',
            'actor_admin_id' => null, 'correlation_id' => $denied->headers->get('X-Request-ID')]);
        $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => self::PASSWORD])->assertOk();
        $new = $this->enroll();
        $this->assertNotSame($codes['recovery_code'], $new['recovery_code']);
        $this->assertNotSame($codes['emergency_code'], $new['emergency_code']);
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/recovery', $base + ['password' => self::PASSWORD])->assertUnauthorized();
    }

    public function test_the_session_projection_emits_only_inventoried_operations(): void
    {
        $this->owner();
        $payload = $this->exchange('GET', self::BASE.'/me')->assertOk()->json('data');
        $inventory = AdminIdentity::sessionInventory();
        $emitted = static function (array $values): array {
            return array_values(array_filter($values, static fn ($value): bool => is_string($value)));
        };
        $catalog = $payload['catalog_draft_access'];
        self::assertSame([], array_values(array_diff($emitted($catalog['read_operations']), $inventory['catalog_read_operations'])),
            'The owner session reported a catalogue read the client inventory does not name.');
        self::assertSame([], array_values(array_diff($emitted($catalog['write_operations']), $inventory['catalog_write_operations'])));
        $purchasing = $payload['purchasing_access'];
        self::assertSame([], array_values(array_diff($emitted($purchasing['read_operations']), $inventory['purchasing_read_operations'])));
        self::assertSame([], array_values(array_diff($emitted($purchasing['write_operations']), $inventory['purchasing_write_operations'])));
        foreach ($purchasing['procurement_evidence_types'] ?? [] as $operation => $types) {
            self::assertContains($operation, array_merge($inventory['purchasing_read_operations'], $inventory['purchasing_write_operations']));
            self::assertSame([], array_values(array_diff($types, $inventory['evidence_types'])),
                'The session offered evidence type the client does not know: '.$operation.'.');
        }
    }

    public function test_owner_can_edit_only_the_display_name_and_read_roles_without_assigning_them(): void
    {
        $this->owner();
        $id = (string) DB::table('admin_users')->insertGetId(['username' => 'directory-fixture', 'display_name' => 'Old name',
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $path = self::BASE.'/users/'.$id;
        $tag = $this->exchange('GET', $path)->assertOk()->headers->get('ETag');
        $this->exchange('PATCH', $path, ['display_name' => 'New name'])->assertStatus(428);
        $this->exchange('PATCH', $path, ['display_name' => 'New name', 'role_codes' => ['owner']], ['HTTP_IF_MATCH' => $tag])->assertUnprocessable();
        $saved = $this->exchange('PATCH', $path, ['display_name' => 'New name'], ['HTTP_IF_MATCH' => $tag])->assertOk()
            ->assertJsonPath('data.display_name', 'New name')->assertJsonPath('data.version', 2)->assertJsonPath('data.role_codes', []);
        $this->exchange('PATCH', $path, ['display_name' => 'Stale'], ['HTTP_IF_MATCH' => $tag])->assertStatus(412);
        $this->exchange('PATCH', $path, ['display_name' => 'New name'], ['HTTP_IF_MATCH' => $saved->headers->get('ETag')])->assertOk()
            ->assertJsonPath('data.version', 2);
        // audit() prefixes every identity event with 'identity.', so the stored row is the prefixed name.
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.staff_display_name_updated')
            ->where('subject_id', $id)->count());
        self::assertSame(1, (int) DB::table('admin_users')->where('id', $id)->value('auth_version'));
        // A blank name is refused at the endpoint even though the client would have trimmed it.
        $this->exchange('PATCH', $path, ['display_name' => '   '], ['HTTP_IF_MATCH' => $saved->headers->get('ETag')])
            ->assertUnprocessable();
        self::assertSame('New name', DB::table('admin_users')->where('id', $id)->value('display_name'));
        // This operation is not idempotency-wrapped, so a stray key is refused rather than half-honoured.
        $this->exchange('PATCH', $path, ['display_name' => 'Newer name'], ['HTTP_IF_MATCH' => $saved->headers->get('ETag'),
            'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertBadRequest();
        self::assertSame('New name', DB::table('admin_users')->where('id', $id)->value('display_name'));
        $this->exchange('GET', self::BASE.'/roles?sort_by=code')->assertOk()->assertJsonPath('data.0.code', 'owner')
            ->assertJsonStructure(['data' => [['id', 'code', 'name', 'permission_codes', 'version']]]);
        $this->exchange('GET', self::BASE.'/roles?sort_by=name')->assertUnprocessable();
        $this->exchange('PUT', $path.'/roles', ['role_ids' => []])->assertNotFound();
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode(
            array_values(array_diff($codes, AdminIdentity::OWNER_ADMIN_DIRECTORY)), JSON_THROW_ON_ERROR)]);
        $this->exchange('GET', self::BASE.'/roles')->assertForbidden();
        $this->exchange('PATCH', $path, ['display_name' => 'Revoked'], ['HTTP_IF_MATCH' => $saved->headers->get('ETag')])->assertForbidden();
    }

    public function test_owner_records_and_completes_a_daily_security_review(): void
    {
        $this->owner();
        $path = self::BASE.'/security-reviews';
        $created = $this->exchange('POST', $path, ['review_date' => '2026-12-13', 'notes' => 'Quiet day.'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated()
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.version', 1);
        $id = (string) $created->json('data.id');
        $key = Str::uuid()->toString();
        // The same day is the same review, so a second create answers 200 with it rather than minting another,
        // and a replay of one key answers with the recorded body.
        $this->exchange('POST', $path, ['review_date' => '2026-12-13', 'notes' => 'Quiet day.'],
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertOk()->assertJsonPath('data.id', $id);
        $this->exchange('POST', $path, ['review_date' => '2026-12-13', 'notes' => 'Quiet day.'],
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertOk()->assertJsonPath('data.id', $id);
        $this->exchange('POST', $path, ['review_date' => '2026-12-13', 'notes' => 'A different record.'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertStatus(409);
        $this->exchange('POST', $path, ['review_date' => '2026-12-13', 'notes' => 'Quiet day.'])->assertStatus(400);
        // Completion is versioned: the precondition is required, and a stale one is refused.
        $etag = $this->exchange('GET', $path.'/'.$id)->assertOk()->headers->get('ETag');
        $this->exchange('POST', $path.'/'.$id.'/complete', ['notes' => 'Every entry read.'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertStatus(428);
        $done = $this->exchange('POST', $path.'/'.$id.'/complete', ['notes' => 'Every entry read.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.escalation', null)->assertJsonPath('data.suspicious_event', null);
        $this->exchange('POST', $path.'/'.$id.'/complete', ['notes' => 'Rewriting history.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertStatus(412);
        $current = $this->exchange('GET', $path.'/'.$id)->assertOk()->headers->get('ETag');
        $this->exchange('POST', $path.'/'.$id.'/complete', ['notes' => 'Every entry read.'],
            ['HTTP_IF_MATCH' => $current, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $this->exchange('GET', $path.'?status=completed')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->exchange('GET', $path.'?status=open')->assertOk()->assertJsonPath('data', []);
        self::assertSame(2, DB::table('audit_events')->where('subject_type', 'security_review')
            ->where('subject_id', $id)->count());
    }

    public function test_a_suspicious_event_escalates_the_review_and_records_it_as_queued(): void
    {
        $this->owner();
        $event = (string) DB::table('audit_events')->insertGetId(['actor_type' => 'system', 'actor_admin_id' => null,
            'subject_type' => 'admin', 'subject_id' => null, 'event_type' => 'identity.login_failed',
            'safe_metadata' => json_encode(['outcome' => 'denied'], JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => (string) Str::uuid()]);
        $path = self::BASE.'/security-reviews';
        $created = $this->exchange('POST', $path, ['review_date' => '2026-12-12', 'suspicious_event_id' => $event],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated()
            // The id alone is a number he cannot read: the record names the event it is about, and the
            // id stays where it was so nothing that reads it today has to change.
            ->assertJsonPath('data.suspicious_event.id', $event)
            ->assertJsonPath('data.suspicious_event.event_type', 'identity.login_failed');
        self::assertNotNull($created->json('data.suspicious_event.occurred_at'));
        $id = (string) $created->json('data.id');
        $etag = $this->exchange('GET', $path.'/'.$id)->assertOk()->headers->get('ETag');
        $ownerId = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        // A review that carries a suspicious event is escalated, never closed as completed, and the escalation
        // is recorded against the owner with delivery queued: F13 has no transport, so nothing was delivered.
        $this->exchange('POST', $path.'/'.$id.'/complete', [],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertOk()
            ->assertJsonPath('data.status', 'escalated')
            ->assertJsonPath('data.escalation.target_admin_id', $ownerId)
            ->assertJsonPath('data.escalation.delivery_state', 'queued')
            // The detail read carries the same event, so an escalation opened later still says what it is about.
            ->assertJsonPath('data.suspicious_event.event_type', 'identity.login_failed');
        // The list is the path with its own query: a page of rows must carry the same event, or every
        // row silently loses it while create and detail still look right.
        $this->exchange('GET', $path.'?status=escalated')->assertOk()
            ->assertJsonPath('data.0.suspicious_event.event_type', 'identity.login_failed')
            ->assertJsonPath('data.0.suspicious_event.id', $event);
        self::assertNotNull(DB::table('security_reviews')->where('id', $id)->value('escalated_at'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'security.review_escalated')
            ->where('subject_id', $id)->count());
        // The record itself never claims delivery: the only state this code can write is queued.
        self::assertSame(['queued'], DB::table('security_reviews')->distinct()->pluck('escalation_delivery_state')->all());
        $this->exchange('POST', $path, ['review_date' => '2026-12-11', 'suspicious_event_id' => '999999'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertStatus(422);
    }

    public function test_the_security_review_operations_are_granted_and_revocable(): void
    {
        $this->owner();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_SECURITY_REVIEW, $this->ownerCodes())),
            'bootstrap() must grant every security review operation.');
        // The panel is offered only when the session can actually make the call: the review sits with PERM-20
        // and needs F14-API-018, so losing that grant has to take the panel away with it.
        self::assertTrue($this->exchange('GET', self::BASE.'/me')->assertOk()
            ->json('data.owner_security_access.security_review'),
            'An owner holding the review grants must be offered the security review panel.');
        $path = self::BASE.'/security-reviews';
        $id = (string) $this->exchange('POST', $path, ['review_date' => '2026-12-10'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated()->json('data.id');
        $etag = $this->exchange('GET', $path.'/'.$id)->assertOk()->headers->get('ETag');
        $original = $this->ownerCodes();
        // Every one of the four operations refuses rather than half-working once the codes are gone. The helper
        // re-reads the role before each refusal, so an assertion cannot pass by running before the setup.
        $withheld = $this->withholdSecurityReviewCodes();
        self::assertFalse($this->exchange('GET', self::BASE.'/me')->assertOk()
            ->json('data.owner_security_access.security_review'),
            'Without the review grants the panel must not be offered, or it shows a screen the server refuses.');
        $this->assertGrantRefusal('GET', $path, $withheld);
        $this->assertGrantRefusal('GET', $path.'/'.$id, $withheld);
        $this->assertGrantRefusal('POST', $path, $withheld, ['review_date' => '2026-12-09'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()]);
        $this->assertGrantRefusal('POST', $path.'/'.$id.'/complete', $withheld, [],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()]);
        $this->restoreOwnerCodes($original);
        // The migration applies the same constant to an owner that predates the operations, is safe to re-run,
        // and removes only what it added.
        $this->withholdSecurityReviewCodes();
        $migration = require database_path('migrations/2026_12_13_000030_grant_owner_security_review_permissions.php');
        $migration->up();
        $migration->up();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_SECURITY_REVIEW, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.security_review_grants_seeded')->count());
        $migration->down();
        self::assertSame([], array_values(array_intersect(AdminIdentity::OWNER_SECURITY_REVIEW, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.security_review_grants_removed')->count());
    }

    public function test_the_owner_grants_codes_to_a_personal_role_and_it_takes_effect_at_once(): void
    {
        $this->owner();
        $created = $this->exchange('POST', self::BASE.'/users',
            ['username' => 'role-fixture', 'display_name' => 'Role Fixture'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $staffId = (string) $created->json('data.user.id');
        // The account's own role is created with it and starts empty: DEP-018 gives nobody a permission.
        $role = DB::table('admin_roles')->where('code', 'staff-role-'.$staffId)->first();
        self::assertNotNull($role, 'Staff creation must give the account its own role.');
        self::assertSame([], json_decode((string) $role->permission_codes, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(1, (int) $role->version);
        self::assertSame('Role Fixture', $role->name);
        $ownerId = (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        $assignment = DB::table('admin_role_assignments')->where('role_id', $role->id)->whereNull('revoked_at')->first();
        self::assertNotNull($assignment);
        self::assertSame($staffId, (string) $assignment->admin_user_id);
        self::assertSame($ownerId, (string) $assignment->assigned_by);
        self::assertSame(['staff-role-'.$staffId],
            $this->exchange('GET', self::BASE.'/users/'.$staffId)->assertOk()->json('data.role_codes'));
        // A session of the holder's own, so the revocation below is observable rather than assumed.
        DB::table('admin_sessions')->insert(['handle_hash' => hash('sha256', 'role-fixture-session', true),
            'admin_user_id' => $staffId, 'auth_version' => 1, 'stage' => 'active',
            'issued_at' => now(), 'last_activity_at' => now(), 'absolute_expires_at' => now()->addHour(),
            'mfa_verified_at' => now(), 'csrf_state' => 'synthetic']);

        $path = self::BASE.'/roles/'.$role->id;
        $tag = '"v1-staff-role-'.$staffId.'"';
        $body = ['permission_codes' => ['PERM-08', 'F06-API-001'], 'reason' => 'The receiving desk needs the list.'];
        $key = Str::uuid()->toString();
        // Each refusal happens before anything is written, and each names its own reason.
        $this->exchange('PATCH', $path, $body, ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(428);
        $this->exchange('PATCH', $path, $body, ['HTTP_IF_MATCH' => $tag])->assertStatus(400);
        $this->exchange('PATCH', $path, ['permission_codes' => ['not-a-code'], 'reason' => 'Fixture.'],
            ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertUnprocessable();
        $this->exchange('PATCH', $path, ['permission_codes' => [], 'reason' => '   '],
            ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertUnprocessable();
        $this->exchange('PATCH', self::BASE.'/roles/999999', $body,
            ['HTTP_IF_MATCH' => '"v1-none"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertNotFound();
        self::assertSame([], json_decode((string) DB::table('admin_roles')->where('id', $role->id)
            ->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR));

        $granted = $this->exchange('PATCH', $path, $body, ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => $key])
            ->assertOk()->assertJsonPath('data.permission_codes', ['PERM-08', 'F06-API-001'])
            ->assertJsonPath('data.version', 2);
        // The tag is the version and the code, which the role list states, so a client can always send it.
        self::assertSame('"v2-staff-role-'.$staffId.'"', $granted->headers->get('ETag'));
        // A grant is in force at once: the holder's auth_version moved and its sessions ended.
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'));
        self::assertNotNull(DB::table('admin_sessions')->where('admin_user_id', $staffId)->value('revoked_at'));
        // A replay answers with the recorded result; the same key with a different body is a conflict.
        $this->exchange('PATCH', $path, $body, ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => $key])
            ->assertOk()->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.permission_codes', ['PERM-08', 'F06-API-001']);
        $this->exchange('PATCH', $path, ['permission_codes' => ['PERM-09'], 'reason' => 'A different request.'],
            ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409)
            ->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        // The same set in another order is not a change: no version bump, no audit row, nobody signed out,
        // and the stored list keeps the order the owner first sent.
        $this->exchange('PATCH', $path, ['permission_codes' => ['F06-API-001', 'PERM-08'], 'reason' => 'Same set.'],
            ['HTTP_IF_MATCH' => '"v2-staff-role-'.$staffId.'"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.permission_codes', ['PERM-08', 'F06-API-001']);
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.role_permission_codes_updated')
            ->where('subject_id', $role->id)->count());
        // A stale tag is refused rather than overwriting a change the owner has not seen.
        $this->exchange('PATCH', $path, ['permission_codes' => ['PERM-09'], 'reason' => 'Stale tag.'],
            ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertStatus(412);
        // A well-formed code this build does not read is stored and inert, not refused.
        $this->exchange('PATCH', $path, ['permission_codes' => ['F99-API-999'], 'reason' => 'Unknown here.'],
            ['HTTP_IF_MATCH' => '"v2-staff-role-'.$staffId.'"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('data.permission_codes', ['F99-API-999'])
            ->assertJsonPath('data.version', 3);
        // The contract is `string[]0`: revoking every code is a write, not a missing field.
        $this->exchange('PATCH', $path, ['permission_codes' => [], 'reason' => 'Nothing is needed now.'],
            ['HTTP_IF_MATCH' => '"v3-staff-role-'.$staffId.'"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('data.permission_codes', [])->assertJsonPath('data.version', 4);
        // The owner's own role is refused with its own code, because 403 here already means a missing grant.
        $ownerRole = DB::table('admin_roles')->where('code', 'owner')->first();
        $this->exchange('PATCH', self::BASE.'/roles/'.$ownerRole->id, ['permission_codes' => [], 'reason' => 'No.'],
            ['HTTP_IF_MATCH' => '"v'.(int) $ownerRole->version.'-owner"',
                'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertStatus(409)->assertJsonPath('code', 'OWNER_ROLE_IMMUTABLE');
        self::assertSame((string) $ownerRole->permission_codes,
            (string) DB::table('admin_roles')->where('id', $ownerRole->id)->value('permission_codes'));
        // The audit row is the record of the change: who, why, and the codes either side of it.
        $audit = DB::table('audit_events')->where('event_type', 'identity.role_permission_codes_updated')
            ->where('subject_type', 'admin_role')->where('subject_id', $role->id)->orderBy('id')->get();
        self::assertSame(3, $audit->count());
        $first = json_decode((string) $audit->first()->safe_metadata, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $first['before']);
        self::assertSame(['PERM-08', 'F06-API-001'], $first['after']);
        self::assertSame('The receiving desk needs the list.', $first['reason']);
        self::assertSame($ownerId, (string) $audit->first()->actor_admin_id);
    }

    public function test_a_staff_account_with_the_longest_allowed_name_still_gets_its_role(): void
    {
        $this->owner();
        // F14-API-009 accepts a 150-character display name while admin_roles.name holds 120, so the role
        // label is truncated rather than the account failing for input its own contract allows.
        $name = str_repeat('a', 150);
        $created = $this->exchange('POST', self::BASE.'/users',
            ['username' => 'long-name-fixture', 'display_name' => $name],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $staffId = (string) $created->json('data.user.id');
        self::assertSame($name, DB::table('admin_users')->where('id', $staffId)->value('display_name'));
        $role = DB::table('admin_roles')->where('code', 'staff-role-'.$staffId)->first();
        self::assertNotNull($role, 'A display name at the contract maximum must not break role creation.');
        self::assertSame(mb_substr($name, 0, 120), $role->name);
        self::assertSame(120, mb_strlen($role->name));
    }

    public function test_the_role_permission_writer_is_granted_and_revocable(): void
    {
        $this->owner();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_ROLE_CODES, $this->ownerCodes())),
            'bootstrap() must grant the role permission writer.');
        $staffId = (string) $this->exchange('POST', self::BASE.'/users',
            ['username' => 'revocable-staff', 'display_name' => 'Revocable Staff'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated()->json('data.user.id');
        $roleId = (string) DB::table('admin_roles')->where('code', 'staff-role-'.$staffId)->value('id');
        $original = $this->ownerCodes();
        $withheld = array_values(array_intersect($original, AdminIdentity::OWNER_ROLE_CODES));
        self::assertNotSame([], $withheld, 'The owner must hold the role codes for this test to mean anything.');
        $this->restoreOwnerCodes(array_values(array_diff($original, AdminIdentity::OWNER_ROLE_CODES)));
        self::assertSame([], array_values(array_intersect($this->ownerCodes(), AdminIdentity::OWNER_ROLE_CODES)),
            'The setup did not actually remove the codes.');
        $this->assertGrantRefusal('PATCH', self::BASE.'/roles/'.$roleId, $withheld,
            ['permission_codes' => ['PERM-08'], 'reason' => 'Fixture.'],
            ['HTTP_IF_MATCH' => '"v1-staff-role-'.$staffId.'"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()]);
        $this->restoreOwnerCodes($original);
        // The migration applies the same constant to an owner that predates the operation, is safe to re-run,
        // and removes only what it added.
        $this->restoreOwnerCodes(array_values(array_diff($this->ownerCodes(), AdminIdentity::OWNER_ROLE_CODES)));
        $migration = require database_path('migrations/2026_12_13_000031_grant_owner_role_permission_codes.php');
        $migration->up();
        $migration->up();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_ROLE_CODES, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.role_code_grants_seeded')->count());
        $migration->down();
        self::assertSame([], array_values(array_intersect(AdminIdentity::OWNER_ROLE_CODES, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.role_code_grants_removed')->count());
    }

    public function test_the_owner_inventory_reads_are_granted_revocable_and_read_only(): void
    {
        $this->owner();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_INVENTORY_READ, $this->ownerCodes())),
            'bootstrap() must grant the owner the inventory reads.');
        // The reads he now holds.
        $this->exchange('GET', self::BASE.'/inventory/lots')->assertOk();
        $this->exchange('GET', self::BASE.'/stock-movements')->assertOk();
        // The block operation is outside the boundary even when the owner holds everything it would take to
        // reach it. F06-API-008 routes, so the request arrives and the boundary answers first; if the boundary
        // stopped excluding it, the codes below would carry him through the grant and the deferral would answer
        // 409 POLICY_NOT_APPROVED instead of this 403. A 404 here would prove only that no route exists.
        $original = $this->ownerCodes();
        $this->restoreOwnerCodes(array_values(array_unique(
            [...$original, 'F06-API-008', 'PERM-09', 'PERM-F06-LOT-BLOCK'])));
        self::assertSame([], array_values(array_diff(['F06-API-008', 'PERM-09'], $this->ownerCodes())),
            'The setup did not actually grant the block operation, so this refusal would prove nothing.');
        $refused = $this->exchange('POST', self::BASE.'/inventory/lots/1/block',
            ['source_qc_record_id' => '1', 'reason' => 'Synthetic hold.'],
            ['HTTP_IF_MATCH' => '"v1-s1-lot-1-inventory-v1"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertForbidden();
        self::assertSame('FORBIDDEN', $refused->json('code'),
            'The refusal must be the F06 owner boundary, not a missing code, MFA or CSRF.');
        $this->restoreOwnerCodes($original);
        $this->restoreOwnerCodes(array_values(array_diff($original, AdminIdentity::OWNER_INVENTORY_READ)));
        self::assertSame([], array_values(array_intersect($this->ownerCodes(), AdminIdentity::OWNER_INVENTORY_READ)),
            'The setup did not actually remove the codes.');
        $refusal = $this->exchange('GET', self::BASE.'/inventory/lots')->assertForbidden();
        self::assertSame('FORBIDDEN', $refusal->json('code'),
            'The refusal must be the grant, not MFA or CSRF.');
        $this->restoreOwnerCodes($original);
        // The migration applies the same constant to an owner that predates the reads, is safe to re-run, and
        // removes only what it added. It revokes his sessions, so the request checks above come first.
        $this->restoreOwnerCodes(array_values(array_diff($this->ownerCodes(), AdminIdentity::OWNER_INVENTORY_READ)));
        $migration = require database_path('migrations/2026_12_13_000033_grant_owner_inventory_reads.php');
        $migration->up();
        $migration->up();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_INVENTORY_READ, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')
            ->where('event_type', 'identity.inventory_read_grants_seeded')->count());
        $migration->down();
        self::assertSame([], array_values(array_intersect(AdminIdentity::OWNER_INVENTORY_READ, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')
            ->where('event_type', 'identity.inventory_read_grants_removed')->count());
    }

    public function test_the_owner_lifts_a_hold_himself_and_that_grant_is_revocable(): void
    {
        $this->owner();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_LOT_UNBLOCK, $this->ownerCodes())),
            'bootstrap() must grant the owner the unblock operation.');
        $original = $this->ownerCodes();
        $request = ['HTTP_IF_MATCH' => '"v1-s1-lot-1-inventory-v1"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()];
        // The code is what admits him: without it the same request is refused by the grant, and with it the request
        // reaches the service, which answers that the lot does not exist. The pair is the proof that the boundary
        // lets this one through - a 404 alone would also be what an unrouted operation answers.
        $this->restoreOwnerCodes(array_values(array_diff($original, ['F06-API-009'])));
        self::assertNotContains('F06-API-009', $this->ownerCodes(), 'The setup did not actually remove the code.');
        $refused = $this->exchange('POST', self::BASE.'/inventory/lots/1/unblock', ['reason' => 'Synthetic.'],
            $request + ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertForbidden();
        self::assertSame('FORBIDDEN', $refused->json('code'));
        $this->restoreOwnerCodes($original);
        $this->exchange('POST', self::BASE.'/inventory/lots/1/unblock', ['reason' => 'Synthetic.'],
            ['HTTP_IF_MATCH' => '"v1-s1-lot-1-inventory-v1"', 'HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])
            ->assertNotFound();

        // The migration applies the same constant to an owner that predates the operation, is safe to re-run, and
        // removes only what it added.
        $this->restoreOwnerCodes(array_values(array_diff($this->ownerCodes(), AdminIdentity::OWNER_LOT_UNBLOCK)));
        $migration = require database_path('migrations/2026_12_13_000034_grant_owner_lot_unblock.php');
        $migration->up();
        $migration->up();
        self::assertSame([], array_values(array_diff(AdminIdentity::OWNER_LOT_UNBLOCK, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.lot_unblock_grant_seeded')->count());
        $migration->down();
        self::assertSame([], array_values(array_intersect(AdminIdentity::OWNER_LOT_UNBLOCK, $this->ownerCodes())));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.lot_unblock_grant_removed')->count());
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

    public function test_strict_json_and_failed_operations_are_audited_without_input(): void
    {
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $path = self::BASE.'/auth/login';
        $origin = config('admin_identity.origin');
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_ORIGIN' => $origin, 'HTTP_X_ADMIN_CSRF' => $this->jar[AdminIdentity::CSRF]];
        foreach (['{"username":"one","user\\u006eame":"two","password":"sensitive-fixture"}',
            '[]', '{"username":', '{"username":"one","password":{"nested":1,"nested":2}}'] as $raw) {
            $this->call('POST', $path, [], $this->jar, [], $headers, $raw)->assertBadRequest()
                ->assertJsonPath('code', 'BAD_REQUEST')->assertHeader('X-Request-ID');
        }
        $this->call('POST', $path.'?username=other', [], $this->jar, [], $headers,
            '{"username":"one","password":"sensitive-fixture"}')->assertBadRequest();
        $this->exchange('POST', $path, ['username' => 123, 'password' => 'sensitive-fixture'])
            ->assertUnprocessable();
        $denial = $this->exchange('POST', $path, ['username' => 'unknown', 'password' => 'sensitive-fixture'])
            ->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', [
            'event_type' => 'identity.login_attempt', 'actor_admin_id' => null,
            'correlation_id' => $denial->headers->get('X-Request-ID'),
        ]);
        $this->assertStringNotContainsString('sensitive-fixture', DB::table('audit_events')->pluck('safe_metadata')->implode(' '));
    }

    public function test_local_blocklist_is_shared_and_fails_closed(): void
    {
        $blocked = '123456789012345';
        $service = $this->app->make(AdminIdentity::class);
        try {
            $service->bootstrap('blocked-owner', 'Blocked Owner', $blocked);
            $this->fail('Expected password policy rejection.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('admin_users', ['username' => 'blocked-owner']);
        }
        $this->owner();
        $creation = $this->exchange('POST', self::BASE.'/users', ['username' => 'blocked-staff', 'display_name' => 'Fixture'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $this->exchange('POST', self::BASE.'/auth/password/change', ['current_password' => self::PASSWORD, 'new_password' => $blocked])
            ->assertUnprocessable();
        $this->jar = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $payload = ['username' => 'blocked-staff', 'activation_code' => $creation->json('data.activation_code'), 'password' => $blocked];
        $this->exchange('POST', self::BASE.'/auth/activate', $payload)->assertUnprocessable();
        $this->assertDatabaseHas('admin_users', ['username' => 'blocked-staff', 'password_hash' => null]);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'identity.activation_attempt']);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'identity.password_change_attempt']);
        config(['admin_identity.blocklist_path' => __DIR__.'/not-a-valid-blocklist']);
        $this->exchange('POST', self::BASE.'/auth/activate', array_replace($payload, ['password' => self::PASSWORD]))
            ->assertServiceUnavailable();
        config(['admin_identity.blocklist_path' => config_path('admin-password-blocklist.LICENSE')]);
        $this->exchange('POST', self::BASE.'/auth/activate', array_replace($payload, ['password' => self::PASSWORD]))
            ->assertServiceUnavailable();
    }

    public function test_replay_keeps_original_issuance_validator_and_requires_current_authority(): void
    {
        $this->owner();
        $creation = $this->exchange('POST', self::BASE.'/users', ['username' => 'receipt-staff', 'display_name' => 'Fixture'],
            ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString()])->assertCreated();
        $id = $creation->json('data.user.id');
        $path = self::BASE."/users/$id/activation-code";
        $proofCount = DB::table('admin_security_proofs')->count();
        $this->exchange('POST', $path, extra: ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString(),
            'HTTP_X_IDEMPOTENCY_RECOVERY' => '1'])->assertNotFound();
        $this->assertSame($proofCount, DB::table('admin_security_proofs')->count());

        $base = $this->exchange('GET', self::BASE."/users/$id")->assertOk()->headers->get('ETag');
        $intent = ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString(), 'HTTP_IF_MATCH' => $base];
        $original = $this->exchange('POST', $path, extra: $intent)->assertOk();
        $etag = $original->headers->get('ETag');
        $next = $this->exchange('POST', $path, extra: ['HTTP_IDEMPOTENCY_KEY' => Str::uuid()->toString(), 'HTTP_IF_MATCH' => $etag])->assertOk();
        $this->assertNotSame($etag, $next->headers->get('ETag'));
        $this->exchange('POST', $path, extra: $intent + ['HTTP_X_IDEMPOTENCY_RECOVERY' => '1'])->assertOk()->assertHeader('ETag', $etag)
            ->assertJsonPath('data.activation_code', null);
        $this->exchange('POST', $path, extra: array_replace($intent, ['HTTP_IF_MATCH' => $next->headers->get('ETag')]))
            ->assertConflict()->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        DB::table('admin_role_assignments')->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->exchange('POST', $path, extra: $intent)->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['event_type' => 'identity.security_operation_denied']);
    }

    public function test_disposal_rolls_back_if_hold_state_cannot_be_read(): void
    {
        $id = DB::table('audit_events')->insertGetId([
            'created_at' => now()->subDays(181), 'occurred_at' => now()->subDays(181),
            'actor_type' => 'system', 'event_type' => 'identity.login_attempt', 'correlation_id' => Str::uuid()->toString(),
        ]);
        // Disarmed once the disposal under test has run. A beforeExecuting hook cannot be removed, and
        // one left armed throws for every later read of the table - including the suite's own teardown,
        // which reads every table to prove the test left the database as it found it.
        $poisoned = true;
        DB::connection()->beforeExecuting(function (string $query) use (&$poisoned): void {
            if ($poisoned && str_starts_with($query, 'select') && str_contains($query, 'identity_audit_holds')) {
                throw new RuntimeException('Synthetic hold store failure');
            }
        });
        try {
            $this->app->make(IdentityRetention::class)->purge();
            $this->fail('Expected disposal to fail closed.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Synthetic hold store failure', $exception->getMessage());
        } finally {
            $poisoned = false;
        }
        $this->assertDatabaseHas('audit_events', ['id' => $id]);
    }

    /** @return list<string> */
    private function ownerCodes(): array
    {
        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($codes);

        return array_values($codes);
    }

    /** @param list<string> $codes */
    private function restoreOwnerCodes(array $codes): void
    {
        DB::table('admin_roles')->where('code', 'owner')
            ->update(['permission_codes' => json_encode(array_values($codes), JSON_THROW_ON_ERROR)]);
    }

    /**
     * Withholds the security review codes and returns what it took away.
     *
     * A refusal test that depends on a line above it having run is one reordering away from passing for the
     * wrong reason, so the removal and the assertion that it happened are one call.
     *
     * @return list<string>
     */
    private function withholdSecurityReviewCodes(): array
    {
        $codes = $this->ownerCodes();
        $withheld = array_values(array_intersect($codes, AdminIdentity::OWNER_SECURITY_REVIEW));
        self::assertNotSame([], $withheld, 'The owner must hold the security review codes for this test to mean anything.');
        $this->restoreOwnerCodes(array_values(array_diff($codes, AdminIdentity::OWNER_SECURITY_REVIEW)));
        self::assertSame([], array_values(array_intersect($this->ownerCodes(), AdminIdentity::OWNER_SECURITY_REVIEW)),
            'The setup did not actually remove the codes.');

        return $withheld;
    }

    /** A refusal that says it is the grant and not a stale MFA challenge. */
    private function assertGrantRefusal(string $method, string $path, array $withheld, array $body = [],
        array $headers = []): void
    {
        self::assertSame([], array_values(array_intersect($this->ownerCodes(), $withheld)),
            'The withheld codes are still granted, so this refusal would prove nothing: '.$method.' '.$path);
        $response = $this->exchange($method, $path, $body, $headers)->assertForbidden();
        // ApiExceptionRenderer answers a plain 403 with FORBIDDEN and only a CSRF failure with CSRF_FAILED, so
        // the positive code excludes both an MFA refusal and a request that never reached the gate.
        self::assertSame('FORBIDDEN', $response->json('code'),
            'The refusal must be the grant, not MFA or CSRF: '.$method.' '.$path);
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

    private function mysqlPdo(): PDO
    {
        return new PDO('mysql:host='.config('database.connections.mysql.host').';port='
            .config('database.connections.mysql.port').';dbname='.config('database.connections.mysql.database'),
            config('database.connections.mysql.username'), config('database.connections.mysql.password'));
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

    private function exchangeRaw(string $method, string $path, string $content, array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->jar[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];

        return $this->call($method, $path, [], $this->jar, [], $server, $content);
    }

    private function customerExchange(string $method, string $path, array $data = [], array $extra = []): TestResponse
    {
        $server = $extra + [
            'HTTP_ORIGIN' => config('customer_identity.web_origin'),
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CUSTOMER_CSRF' => $this->jar[config('customer_identity.csrf_cookie')] ?? '',
            'CONTENT_TYPE' => 'application/json',
        ];
        $response = $this->call($method, $path, [], $this->jar, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $data, JSON_THROW_ON_ERROR));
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
