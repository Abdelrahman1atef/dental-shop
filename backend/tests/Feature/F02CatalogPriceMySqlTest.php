<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

final class F02CatalogPriceMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic phrase with spaces 2026';

    private array $cookies = [];

    private ?int $ownerId = null;

    private array $staffIds = [];

    private array $staffRoleIds = [];

    private array $skuIds = [];

    private array $categoryIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicit isolated MySQL test profile.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'cache.default' => 'array']);
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        $this->assertFalse((bool) config('admin_identity.owner_preview'));
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            DB::transaction(function (): void {
                // The seeded fixtures go whether or not this test logged in. A test that seeds a SKU
                // and never signs in used to leave both the SKU and its category behind, and the
                // suite's next whole-table count then failed in a file that did nothing wrong.
                if ($this->skuIds !== []) {
                    DB::table('audit_events')->where('subject_type', 'sku')
                        ->whereIn('subject_id', array_map('strval', $this->skuIds))->delete();
                    DB::table('idempotency_records')->where('operation', 'F02-API-031')->delete();
                    DB::table('skus')->whereIn('id', $this->skuIds)->delete();
                }
                if ($this->categoryIds !== []) {
                    DB::table('categories')->whereIn('id', $this->categoryIds)->delete();
                }
                if ($this->ownerId === null) {
                    return;
                }
                if ($this->staffIds !== []) {
                    DB::table('admin_security_proofs')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_sessions')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('audit_events')->whereIn('actor_admin_id', $this->staffIds)->delete();
                    DB::table('auth_factors')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_role_assignments')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_users')->whereIn('id', $this->staffIds)->delete();
                }
                if ($this->staffRoleIds !== []) {
                    DB::table('admin_roles')->whereIn('id', $this->staffRoleIds)->delete();
                }
                // The owner and its bootstrap marker have to go with the fixtures:
                // bootstrap() refuses a second owner, and the next test class would
                // inherit this one.
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->ownerId)->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->delete();
                DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_security_proofs')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('auth_factors')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_owner_bootstrap')->where('owner_id', $this->ownerId)->delete();
                DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_roles')->where('code', 'owner')->delete();
                DB::table('admin_users')->where('id', $this->ownerId)->delete();
            });
        }
        parent::tearDown();
    }

    public function test_the_owner_edits_a_seeded_price_and_the_write_is_audited(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');

        $response = $this->edit($publicId, '199.50', 'pilot review', (string) Str::uuid())->assertOk();

        self::assertSame('199.50', $response->json('data.price'));
        self::assertSame('185.00', $response->json('data.previous_price'));
        self::assertSame('pilot review', $response->json('data.reason'));
        self::assertSame(2, $response->json('data.version'));
        self::assertSame('199.50', (string) DB::table('skus')->where('public_id', $publicId)->value('current_price'));
        $audit = DB::table('audit_events')->where('subject_type', 'sku')
            ->where('subject_id', $this->skuIds[0])->where('event_type', 'catalog_price.updated')->get();
        self::assertCount(1, $audit, 'One accepted edit leaves one audit row.');
        $metadata = json_decode((string) $audit[0]->safe_metadata, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['185.00', '199.50'], [$metadata['from']['price'], $metadata['to']['price']]);
        self::assertSame(2, $metadata['to']['version']);
    }

    public function test_an_unseeded_sku_accepts_price_without_a_cost_basis(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00', seedBatch: null);

        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price', ['compare_at_price' => null, 'price' => '199.50'],
            ['HTTP_IF_MATCH' => $this->tag($publicId), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('data.cost_basis.unit_cost', null)->assertJsonPath('data.cost_basis.below_cost', false);
        self::assertSame('199.50', (string) DB::table('skus')->where('public_id', $publicId)->value('current_price'));
    }

    public function test_an_unknown_sku_id_is_a_404(): void
    {
        $this->loginOwner();
        $unknown = (string) Str::ulid();

        // A well-formed tag for a SKU that does not exist: the tag is validated first,
        // so a bogus one would answer 400 and prove nothing about the lookup.
        $this->edit($unknown, '199.50', 'no such sku', (string) Str::uuid(), etag: '"sku-'.$unknown.'-v1"')
            ->assertStatus(404);
        self::assertSame(0, DB::table('audit_events')->where('event_type', 'catalog_price.updated')->count());
    }

    public function test_the_stale_and_the_missing_precondition_are_told_apart(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');

        $this->edit($publicId, '199.50', 'no tag', (string) Str::uuid(), etag: false)
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->edit($publicId, '199.50', 'stale tag', (string) Str::uuid(), etag: '"sku-'.$publicId.'-v9"')
            ->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        self::assertSame('185.00', (string) DB::table('skus')->where('public_id', $publicId)->value('current_price'));
    }

    public function test_a_replayed_key_returns_the_same_edit_and_writes_nothing_new(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');
        $key = (string) Str::uuid();
        // A replay resends the request it repeats, the tag included: the tag moved
        // when the first edit landed, so reading it again would be a new request.
        $tag = $this->tag($publicId);

        $first = $this->edit($publicId, '199.50', 'pilot review', $key, etag: $tag)->assertOk();
        $replay = $this->edit($publicId, '199.50', 'pilot review', $key, etag: $tag)->assertOk();

        // The same edit, not the same key order: the replay is decoded from the stored
        // payload, so compare the values rather than the encoding order.
        self::assertEquals($first->json('data'), $replay->json('data'));
        self::assertSame(1, DB::table('audit_events')->where('subject_type', 'sku')
            ->where('subject_id', $this->skuIds[0])->count(), 'A replay is not a second edit.');
        self::assertSame(2, (int) DB::table('skus')->where('public_id', $publicId)->value('version'));
    }

    public function test_the_same_key_with_a_different_price_is_a_conflict(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');
        $key = (string) Str::uuid();

        $this->edit($publicId, '199.50', 'pilot review', $key)->assertOk();
        $this->edit($publicId, '205.00', 'pilot review', $key)
            ->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
    }

    public function test_a_malformed_body_is_refused_before_anything_is_written(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');
        $etag = $this->tag($publicId);

        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price', ['compare_at_price' => null, 'price' => '199.5', 'reason' => 'one decimal'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price', ['compare_at_price' => null, 'price' => '199.50', 'reason' => 'extra', 'note' => 'x'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price', ['compare_at_price' => null, 'price' => '199.50', 'reason' => ''],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);

        self::assertSame('185.00', (string) DB::table('skus')->where('public_id', $publicId)->value('current_price'));
        self::assertSame(0, DB::table('idempotency_records')->where('operation', 'F02-API-031')->count());
    }

    public function test_a_staff_account_holding_the_permission_is_still_refused(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSku('185.00');
        $this->loginStaff(['PERM-F02-CATALOG-PRICE', 'F02-API-031']);

        $this->edit($publicId, '199.50', 'staff attempt', (string) Str::uuid())->assertStatus(403);
        self::assertSame('185.00', (string) DB::table('skus')->where('public_id', $publicId)->value('current_price'));
    }

    /**
     * The PATCH answer is a body the console decodes and no fixture pinned (#305).
     *
     * It is a command response, so the seeded read inventory structurally cannot cover it: that file's invariant is "a
     * shape the seeded server answers to a GET". This is a second inventory with the opposite invariant, and the
     * request that produced each body is recorded beside it, because a command's answer means nothing without the
     * request that earned it.
     *
     * One body, not two: the endpoint is owner-only (`CatalogPriceController` requires `PERM-F02-CATALOG-PRICE` and
     * `F02-API-031`, and a staff account holding both is still refused), so the only caller who can produce this shape
     * is the owner, who holds both grants by construction and always gets `cost_basis`. A second permission shape
     * cannot be recorded because it cannot be produced.
     */
    public function test_the_price_patch_answer_is_the_committed_command_inventory(): void
    {
        $this->loginOwner();
        $publicId = $this->seededSkuAt('01JQZ8N4R2CCCC0000000000CC', 'CMDPRICE-ALPHA', '185.00');
        $body = ['compare_at_price' => null, 'price' => '199.50', 'reason' => 'synthetic command inventory'];
        $key = '5b0d7f5e-0000-4000-8000-000000000305';

        $response = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $this->tag($publicId)])->assertOk();

        $inventory = ['catalog_price_patch' => [[
            'request' => ['method' => 'PATCH', 'path' => self::BASE.'/skus/'.$publicId.'/price',
                'body' => $body, 'preconditions' => ['if_match' => true, 'idempotency_key' => true]],
            'response' => $response->json(),
        ]]];
        $generated = json_encode($inventory, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        $path = base_path('../admin-web/src/test/adminCommandInventorySeeded.json');
        $committed = @file_get_contents($path);

        // A missing file prints what to commit, because the point of this assertion is that the file is the server's
        // answer rather than something typed: a red here is how the file is regenerated, not only how it is checked.
        self::assertNotFalse($committed,
            'The committed command inventory is missing at '.$path.'. Commit this file:'.PHP_EOL.$generated);
        self::assertSame($committed, $generated,
            'The committed command inventory is not what the seeded server answers.');
    }

    private function edit(string $publicId, string $price, string $reason, string $key, string|false $etag = 'current'): TestResponse
    {
        $tag = $etag === 'current' ? $this->tag($publicId) : $etag;
        $headers = ['HTTP_IDEMPOTENCY_KEY' => $key];
        if ($tag !== false) {
            $headers['HTTP_IF_MATCH'] = $tag;
        }

        return $this->exchange('PATCH', self::BASE.'/skus/'.$publicId.'/price',
            ['compare_at_price' => null, 'price' => $price, 'reason' => $reason], $headers);
    }

    private function tag(string $publicId): string
    {
        $version = (int) DB::table('skus')->where('public_id', $publicId)->value('version');

        return '"sku-'.$publicId.'-v'.$version.'"';
    }

    /** A SKU at a chosen public id and code, so its answer can be committed rather than read and thrown away. */
    private function seededSkuAt(string $publicId, string $skuCode, string $price): string
    {
        $now = now();
        $categoryId = DB::table('categories')->insertGetId(['parent_id' => null, 'name_ar' => 'فئة',
            'name_en' => 'Synthetic category', 'regulatory_class' => null, 'active' => true, 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $this->categoryIds[] = (string) $categoryId;
        $this->skuIds[] = (string) DB::table('skus')->insertGetId(['public_id' => $publicId,
            'sku_code' => $skuCode, 'category_id' => $categoryId,
            'name_ar' => 'صنف', 'name_en' => 'Seeded item', 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'box', 'pack_units' => null,
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => null, 'near_expiry_days' => null, 'publication_status' => 'published',
            'current_price' => $price, 'currency' => 'EGP', 'version' => 1, 'seed_batch' => 'command-inventory',
            'created_at' => $now, 'updated_at' => $now]);

        return $publicId;
    }

    private function seededSku(string $price, ?string $seedBatch = 'test-batch'): string
    {
        $now = now();
        $categoryId = DB::table('categories')->insertGetId(['parent_id' => null, 'name_ar' => 'فئة',
            'name_en' => 'Synthetic category', 'regulatory_class' => null, 'active' => true, 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);
        $this->categoryIds[] = (string) $categoryId;
        $publicId = (string) Str::ulid();
        $this->skuIds[] = (string) DB::table('skus')->insertGetId(['public_id' => $publicId,
            'sku_code' => 'SEED-'.Str::upper(Str::random(6)), 'category_id' => $categoryId,
            'name_ar' => 'صنف', 'name_en' => 'Seeded item', 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'box', 'pack_units' => null,
            'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => null, 'near_expiry_days' => null, 'publication_status' => 'published',
            'current_price' => $price, 'currency' => 'EGP', 'version' => 1, 'seed_batch' => $seedBatch,
            'created_at' => $now, 'updated_at' => $now]);

        return $publicId;
    }

    private function loginOwner(): void
    {
        $this->app->make(AdminIdentity::class)->bootstrap('seed-price-owner', 'Seed Price Owner', self::PASSWORD);
        $this->ownerId = (int) DB::table('admin_users')->where('username', 'seed-price-owner')->value('id');
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'seed-price-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'enrollment_required');
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $proof = $this->totp(base64_decode(Crypt::decryptString(
            (string) DB::table('auth_factors')->where('enrollment_state', 'pending')->value('secret_ciphertext'))));
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $proof])->assertOk();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'seed-price-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'mfa_required');
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $proof = $this->totp(base64_decode(Crypt::decryptString(
            (string) DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext'))));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $proof])->assertOk();
    }

    private function loginStaff(array $permissions): void
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'seed-price-staff-'.Str::lower(Str::random(6)),
            'display_name' => 'Synthetic Price Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->staffIds[] = $staffId;
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-seed-price-'.Str::lower(Str::random(6)),
            'name' => 'Synthetic Price Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->staffRoleIds[] = $roleId;
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $this->ownerId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
        DB::table('auth_factors')->insert(['admin_user_id' => $staffId, 'factor_type' => 'totp', 'enrollment_state' => 'active',
            'secret_ciphertext' => Crypt::encryptString(base64_encode($secret)), 'last_accepted_step' => intdiv($now->timestamp, 30) - 1,
            'verified_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->cookies = [];
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => DB::table('admin_users')->where('id', $staffId)->value('username'),
            'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($secret)])->assertOk();
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            $method === 'GET' ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            $value = $cookie->getValue();
            if ($value === null || $value === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $value;
            }
        }

        return $response;
    }

    private function totp(string $raw): string
    {
        $digest = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $raw, true);
        $binary = unpack('N', substr($digest, ord($digest[19]) & 15, 4))[1];

        return sprintf('%06d', ($binary & 0x7FFFFFFF) % 1000000);
    }
}
