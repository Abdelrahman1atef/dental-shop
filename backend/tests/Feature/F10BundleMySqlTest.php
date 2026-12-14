<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Pricing\BundleService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * Sequence 5 bundle drafts (F10-API-008..011) against the isolated MySQL 8.4
 * profile.
 *
 * The slice composes SKUs and nothing else: DEP-032 owns the commercial policy
 * and DG-04 owns activation, so these tests hold the refusal as hard as they
 * hold the happy path.
 */
final class F10BundleMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic bundle drafter phrase 2026';

    private const WRITE = ['PERM-F10-BUNDLE-DRAFT-WRITE', 'F10-API-010', 'F10-API-011'];

    private const READ = ['PERM-F10-BUNDLE-DRAFT-READ', 'F10-API-008', 'F10-API-009'];

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

    private string $skuOne = '';

    private string $skuTwo = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('e', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->fixture();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_a_draft_bundle_is_created_and_replayed(): void
    {
        $this->login(self::WRITE);
        $key = (string) Str::uuid();

        $created = $this->exchange('POST', self::BASE.'/bundles', $this->body(), ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');
        self::assertSame('BND-1', $created->json('data.code'));
        self::assertSame('draft', $created->json('data.status'));
        self::assertSame(1, $created->json('data.version'));
        self::assertSame($this->skuOne, $created->json('data.items.0.sku_id'));
        self::assertSame(2, $created->json('data.items.0.quantity'));
        self::assertSame('/api/v1/admin/bundles/'.$id, $created->headers->get('Location'));
        self::assertSame('"v1-bundle-'.$id.'-v1"', $created->headers->get('ETag'));
        self::assertSame(2, DB::table('bundle_lines')->where('bundle_id', $id)->count());

        $replay = $this->exchange('POST', self::BASE.'/bundles', $this->body(), ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $replay->assertCreated();
        self::assertEquals($created->json(), $replay->json());
        self::assertSame(1, DB::table('bundles')->count());

        $this->exchange('POST', self::BASE.'/bundles', $this->body(['name_en' => 'Other']),
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409);
    }

    public function test_a_price_discount_or_live_status_is_refused_by_name(): void
    {
        $this->login(self::WRITE);
        // Every name the service refuses, plus a live status, so adding a field to
        // the constant without covering it here cannot pass unnoticed.
        $bodies = array_map(static fn (string $field) => [$field => 'x'], BundleService::GATED_FIELDS);
        $bodies[] = ['status' => 'active'];
        foreach ($bodies as $gated) {
            $refused = $this->exchange('POST', self::BASE.'/bundles', $this->body($gated),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
            $refused->assertStatus(409);
            self::assertSame('POLICY_NOT_APPROVED', $refused->json('code'));
        }
        self::assertSame(0, DB::table('bundles')->count(), 'A refused body must write nothing.');
    }

    public function test_composition_validation_refuses_what_it_cannot_compose(): void
    {
        $this->login(self::WRITE);
        $duplicate = $this->body(['items' => [['sku_id' => $this->skuOne, 'quantity' => 1],
            ['sku_id' => $this->skuOne, 'quantity' => 2]]]);
        $this->exchange('POST', self::BASE.'/bundles', $duplicate,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);

        $this->exchange('POST', self::BASE.'/bundles', $this->body(['items' => []]),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('POST', self::BASE.'/bundles', $this->body(['code' => ' BND-1']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('POST', self::BASE.'/bundles', $this->body(['items' => [['sku_id' => '999999', 'quantity' => 1]]]),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('POST', self::BASE.'/bundles', $this->body(['items' => [['sku_id' => $this->skuOne, 'quantity' => 0]]]),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(0, DB::table('bundles')->count());
    }

    public function test_a_patch_replaces_the_composition_and_a_stale_etag_is_refused(): void
    {
        $this->login(self::WRITE);
        $created = $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');
        $etag = (string) $created->headers->get('ETag');

        $patched = $this->exchange('PATCH', self::BASE.'/bundles/'.$id,
            $this->body(['code' => 'BND-2', 'items' => [['sku_id' => $this->skuTwo, 'quantity' => 3]]]),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]);
        $patched->assertOk();
        self::assertSame('BND-2', $patched->json('data.code'));
        self::assertSame(2, $patched->json('data.version'));
        self::assertSame(1, count($patched->json('data.items')));
        self::assertSame($this->skuTwo, $patched->json('data.items.0.sku_id'));
        self::assertSame(1, DB::table('bundle_lines')->where('bundle_id', $id)->count());

        // The replaced line is gone, not duplicated, and the stale version cannot win.
        $this->exchange('PATCH', self::BASE.'/bundles/'.$id, $this->body(['code' => 'BND-3']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertStatus(412);
        $this->exchange('PATCH', self::BASE.'/bundles/'.$id, $this->body(['code' => 'BND-3']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(428);
    }

    public function test_the_list_is_scoped_by_grant_and_filters(): void
    {
        $this->login(self::WRITE);
        $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->exchange('POST', self::BASE.'/bundles', $this->body(['code' => 'BND-OTHER', 'name_en' => 'Other kit']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();

        $this->exchange('GET', self::BASE.'/bundles')->assertStatus(403);

        $this->login(self::READ);
        $listed = $this->exchange('GET', self::BASE.'/bundles?status=draft&sort_by=id');
        $listed->assertOk();
        self::assertSame(2, $listed->json('pagination.total'));
        self::assertCount(2, $listed->json('data.0.items'));

        $this->exchange('GET', self::BASE.'/bundles?search=OTHER')->assertOk()
            ->assertJsonPath('pagination.total', 1);
        // S02 approves five filter values; the slice can only write draft, so the
        // other four answer an empty page rather than a refusal.
        $this->exchange('GET', self::BASE.'/bundles?status=active')->assertOk()
            ->assertJsonPath('pagination.total', 0);
        $this->exchange('GET', self::BASE.'/bundles?unknown=1')->assertStatus(400);
        $detail = $this->exchange('GET', self::BASE.'/bundles/'.$listed->json('data.0.id'));
        $detail->assertOk();
        self::assertSame('"v1-bundle-'.$listed->json('data.0.id').'-v1"', $detail->headers->get('ETag'));
    }

    public function test_a_read_grant_projects_the_list_and_never_the_write(): void
    {
        $this->login(self::READ);
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame(['F10-API-008', 'F10-API-009'],
            $me->json('data.purchasing_access.bundle_access.read_operations'));
        self::assertSame([], $me->json('data.purchasing_access.bundle_access.write_operations'));

        $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403);
    }

    public function test_both_bundle_operations_demand_a_current_mfa_proof(): void
    {
        // The account is a non-owner staff user with no MFA initialized, so the only
        // thing that can require a proof is the finance list that names the operation.
        $this->login(array_merge(self::WRITE, self::READ));
        DB::table('admin_users')->where('id', (string) $this->lastAdminId())->update(['mfa_initialized_at' => null]);
        DB::table('admin_sessions')->whereNull('revoked_at')->update(['mfa_verified_at' => null]);

        // The projection's own finance class decides whether the panel is offered.
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame([], $me->json('data.purchasing_access.bundle_access.read_operations'));
        self::assertSame([], $me->json('data.purchasing_access.bundle_access.write_operations'));

        $this->exchange('GET', self::BASE.'/bundles')->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        self::assertSame(0, DB::table('bundles')->count());
    }

    public function test_a_body_may_order_its_item_keys_either_way(): void
    {
        // JSON member order is not part of the contract; only the key set is.
        $this->login(self::WRITE);
        $body = $this->body(['items' => [['quantity' => 2, 'sku_id' => $this->skuOne]]]);
        $created = $this->exchange('POST', self::BASE.'/bundles', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();
        self::assertSame(2, $created->json('data.items.0.quantity'));
    }

    /**
     * A duplicate code is refused 422 whichever layer answers: the exists()
     * pre-check in a sequential request, and the unique key in the race that
     * pre-check cannot close. No sequential body can reach the key, so this pins
     * the answer, not the catch.
     */
    public function test_a_duplicate_code_is_a_validation_refusal(): void
    {
        $this->login(self::WRITE);
        $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->exchange('POST', self::BASE.'/bundles', $this->body(['name_en' => 'Second kit']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertSame(1, DB::table('bundles')->count());
    }

    #[Group('smoke')]
    public function test_sequence_5_bundle_draft_smoke(): void
    {
        $this->login(self::WRITE);
        $created = $this->exchange('POST', self::BASE.'/bundles', $this->body(),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $this->exchange('PATCH', self::BASE.'/bundles/'.$id,
            $this->body(['items' => [['sku_id' => $this->skuOne, 'quantity' => 5],
                ['sku_id' => $this->skuTwo, 'quantity' => 1]]]),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $created->headers->get('ETag')])
            ->assertOk();

        $this->login(self::READ);
        $listed = $this->exchange('GET', self::BASE.'/bundles?status=draft')->assertOk();
        self::assertSame(1, $listed->json('pagination.total'));
        self::assertSame(2, $listed->json('data.0.version'));
        self::assertCount(2, $listed->json('data.0.items'));
    }

    private function body(array $overrides = []): array
    {
        return $overrides + ['code' => 'BND-1', 'name_ar' => 'حزمة', 'name_en' => 'Starter kit',
            'items' => [['sku_id' => $this->skuOne, 'quantity' => 2],
                ['sku_id' => $this->skuTwo, 'quantity' => 1]]];
    }

    private function lastAdminId(): string
    {
        return (string) DB::table('admin_sessions')->whereNull('revoked_at')->whereNotNull('admin_user_id')
            ->orderByDesc('issued_at')->value('admin_user_id');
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

    private function login(array $permissions): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'bundle-maker-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Bundle Drafter', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-bundle-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic Bundle Drafter', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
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
