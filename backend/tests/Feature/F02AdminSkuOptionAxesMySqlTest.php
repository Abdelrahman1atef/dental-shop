<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * F02-API-013 and F02-API-014 carry the option axes, not just the flat SKU.
 *
 * The approved rows accept `product_group_id` and `option_values`, and the admin
 * SKU projection has to return them or a screen cannot tell a grouped product
 * from twelve unrelated SKUs. Each test here fails if either field leaves the
 * accepted set (the unknown-field guard turns the request into a 422) or leaves
 * the projection (the response assertions fail).
 */
final class F02AdminSkuOptionAxesMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic phrase with spaces 2026';

    private array $cookies = [];

    private ?int $ownerId = null;

    private array $skuIds = [];

    private array $productIds = [];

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
        if ($this->ownerId !== null && isset($this->app)) {
            DB::transaction(function (): void {
                if ($this->skuIds !== []) {
                    DB::table('sku_option_values')->whereIn('sku_id', $this->skuIds)->delete();
                    DB::table('audit_events')->where('subject_type', 'sku')
                        ->whereIn('subject_id', array_map('strval', $this->skuIds))->delete();
                    DB::table('skus')->whereIn('id', $this->skuIds)->delete();
                }
                if ($this->productIds !== []) {
                    DB::table('products')->whereIn('id', $this->productIds)->delete();
                }
                if ($this->categoryIds !== []) {
                    DB::table('audit_events')->where('subject_type', 'category')
                        ->whereIn('subject_id', array_map('strval', $this->categoryIds))->delete();
                    DB::table('categories')->whereIn('id', $this->categoryIds)->delete();
                }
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

    public function test_create_accepts_and_projects_the_option_axes(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes create');
        $productId = $this->createProduct($categoryId, 'Serum with sizes');

        $response = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-CREATE-1', [
            'product_group_id' => $productId,
            'option_values' => [
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'كبير', 'value_en' => 'Large', 'sort_order' => 2],
                ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                    'value_ar' => 'أحمر', 'value_en' => 'Red', 'sort_order' => 1],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();

        $this->trackSku((string) $response->json('data.id'));

        self::assertSame($productId, $response->json('data.product_group_id'), 'The projection must carry the product group.');
        self::assertSame(['colour', 'size'], array_column($response->json('data.option_values'), 'option_code'),
            'The projection must carry one row per axis, ordered by sort_order.');
        self::assertSame('Red', $response->json('data.option_values.0.value_en'));
        self::assertSame(2, DB::table('sku_option_values')->where('sku_id', $this->skuIds[0])->count());
    }

    public function test_patch_keeps_the_stored_axes_when_absent_and_clears_them_on_an_empty_array(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes patch');
        $productId = $this->createProduct($categoryId, 'Cream with colours');

        $created = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-PATCH-1', [
            'product_group_id' => $productId,
            'option_values' => [
                ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                    'value_ar' => 'أحمر', 'value_en' => 'Red', 'sort_order' => 0],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $publicId = (string) $created->json('data.id');
        $this->trackSku($publicId);

        $tag = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->headers->get('ETag');
        $patched = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['name_en' => 'Renamed only'],
            ['HTTP_IF_MATCH' => $tag])->assertOk();
        self::assertSame(['colour'], array_column($patched->json('data.option_values'), 'option_code'),
            'An absent option_values keeps the stored rows.');
        self::assertSame('Red', $patched->json('data.option_values.0.value_en'));
        self::assertSame(1, DB::table('sku_option_values')->where('sku_id', $this->skuIds[0])->count());

        $tag = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->headers->get('ETag');
        $replaced = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['option_values' => [
            ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                'value_ar' => 'أزرق', 'value_en' => 'Blue', 'sort_order' => 0],
        ]], ['HTTP_IF_MATCH' => $tag])->assertOk();
        self::assertSame('Blue', $replaced->json('data.option_values.0.value_en'), 'A supplied option_values replaces the rows.');

        $tag = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->headers->get('ETag');
        $cleared = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['option_values' => []],
            ['HTTP_IF_MATCH' => $tag])->assertOk();
        self::assertSame([], $cleared->json('data.option_values'), 'An explicit empty array clears the axes.');
        self::assertSame(0, DB::table('sku_option_values')->where('sku_id', $this->skuIds[0])->count());
    }

    public function test_the_admin_axes_are_ordered_by_sort_order_then_code(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes order');

        $response = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-ORDER-1', [
            'option_values' => [
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'كبير', 'value_en' => 'Large', 'sort_order' => 1],
                ['option_code' => 'shade', 'option_name_ar' => 'الدرجة', 'option_name_en' => 'Shade',
                    'value_ar' => 'A2', 'value_en' => 'A2', 'sort_order' => 2],
                ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                    'value_ar' => 'أحمر', 'value_en' => 'Red', 'sort_order' => 1],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->trackSku((string) $response->json('data.id'));

        self::assertSame(['colour', 'size', 'shade'], array_column($response->json('data.option_values'), 'option_code'),
            'The same sort_order is broken by the axis code, the same way the public projection does it.');
        self::assertSame([1, 1, 2], array_column($response->json('data.option_values'), 'sort_order'));
    }

    public function test_a_reordered_identical_payload_does_not_bump_the_version(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes reorder');

        $created = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-REORDER-1', [
            'option_values' => [
                ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                    'value_ar' => 'أحمر', 'value_en' => 'Red', 'sort_order' => 0],
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'كبير', 'value_en' => 'Large', 'sort_order' => 1],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $publicId = (string) $created->json('data.id');
        $this->trackSku($publicId);
        $version = $created->json('data.version');
        $auditRows = DB::table('audit_events')->where('subject_type', 'sku')
            ->where('subject_id', $this->skuIds[0])->count();

        $tag = $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertOk()->headers->get('ETag');
        $reordered = $this->exchange('PATCH', self::BASE.'/skus/'.$publicId, ['option_values' => [
            ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                'value_ar' => 'كبير', 'value_en' => 'Large', 'sort_order' => 1],
            ['option_code' => 'colour', 'option_name_ar' => 'اللون', 'option_name_en' => 'Colour',
                'value_ar' => 'أحمر', 'value_en' => 'Red', 'sort_order' => 0],
        ]], ['HTTP_IF_MATCH' => $tag])->assertOk();

        self::assertSame($version, $reordered->json('data.version'),
            'The same axes in another order are not a change, so the version must not move.');
        self::assertSame($auditRows, DB::table('audit_events')->where('subject_type', 'sku')
            ->where('subject_id', $this->skuIds[0])->count(), 'A reorder is not an audited change either.');
        self::assertSame(['colour', 'size'], array_column($reordered->json('data.option_values'), 'option_code'));
    }

    public function test_a_sku_may_carry_twenty_axes_and_not_twenty_one(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes bound');

        $axes = static function (int $count): array {
            $rows = [];
            for ($index = 0; $index < $count; $index++) {
                $rows[] = ['option_code' => sprintf('axis-%02d', $index), 'option_name_ar' => 'محور',
                    'option_name_en' => 'Axis', 'value_ar' => 'قيمة', 'value_en' => 'Value', 'sort_order' => $index];
            }

            return $rows;
        };

        $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-BOUND-21', [
            'option_values' => $axes(21),
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
        self::assertFalse(DB::table('skus')->where('sku_code', 'AXES-BOUND-21')->exists(),
            'A refused payload creates no SKU, so it writes no axes.');

        $created = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-BOUND-20', [
            'option_values' => $axes(20),
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->trackSku((string) $created->json('data.id'));

        self::assertCount(20, $created->json('data.option_values'), 'Twenty axes is the boundary the media rows already use.');
    }

    public function test_a_sku_pushed_past_twenty_axes_is_a_503_not_a_silent_list(): void
    {
        // The payload refuses a 21st axis, so the only way past it is a write that
        // skips the API. The projection must say so rather than serve a longer list,
        // which is what the bound is for.
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes over the bound');
        $created = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-OVER-21'),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $publicId = (string) $created->json('data.id');
        $this->trackSku($publicId);
        $now = now();
        for ($index = 0; $index < 21; $index++) {
            DB::table('sku_option_values')->insert(['sku_id' => $this->skuIds[0],
                'option_code' => sprintf('axis-%02d', $index), 'option_name_ar' => 'محور', 'option_name_en' => 'Axis',
                'value_ar' => 'قيمة', 'value_en' => 'Value', 'sort_order' => $index, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now]);
        }

        $this->exchange('GET', self::BASE.'/skus/'.$publicId)->assertStatus(503);
        $this->exchange('GET', self::BASE.'/skus')->assertStatus(503);
    }

    public function test_a_second_row_for_the_same_axis_is_refused(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes duplicate');

        $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-DUPLICATE-1', [
            'option_values' => [
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'صغير', 'value_en' => 'Small'],
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'كبير', 'value_en' => 'Large'],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        self::assertSame(0, DB::table('skus')->where('sku_code', 'AXES-DUPLICATE-1')->count());
    }

    public function test_an_option_field_outside_the_approved_row_is_refused(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes unknown');

        $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-UNKNOWN-1', [
            'option_values' => [
                ['option_code' => 'size', 'option_name_ar' => 'المقاس', 'option_name_en' => 'Size',
                    'value_ar' => 'كبير', 'value_en' => 'Large', 'colour' => 'Red'],
            ],
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_a_product_group_that_does_not_exist_is_refused(): void
    {
        $this->loginOwner();
        $categoryId = $this->createCategory('Option axes missing product');

        $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, 'AXES-MISSING-1', [
            'product_group_id' => '999999999999',
        ]), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
        self::assertSame(0, DB::table('skus')->where('sku_code', 'AXES-MISSING-1')->count());
    }

    private function trackSku(string $publicId): void
    {
        $this->skuIds[] = (string) DB::table('skus')->where('public_id', $publicId)->value('id');
    }

    private function createProduct(string $categoryId, string $name): string
    {
        $now = now();
        $id = DB::table('products')->insertGetId(['category_id' => $categoryId, 'name_ar' => $name,
            'name_en' => $name, 'description_ar' => null, 'description_en' => null, 'brand' => null,
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->productIds[] = (string) $id;

        return (string) $id;
    }

    private function createCategory(string $name): string
    {
        $response = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة '.$name, 'name_en' => $name],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $response->json('data.id');
        $this->categoryIds[] = $id;

        return $id;
    }

    private function skuBody(string $categoryId, string $code, array $extra = []): array
    {
        return $extra + ['sku_code' => $code, 'category_id' => $categoryId, 'name_ar' => 'صنف اختبار',
            'name_en' => 'Option SKU', 'description_ar' => null, 'description_en' => null, 'brand' => null,
            'shade' => null, 'pack_variant' => 'Single', 'pack_units' => 1, 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => 0,
            'near_expiry_days' => null];
    }

    private function loginOwner(): void
    {
        $this->app->make(AdminIdentity::class)->bootstrap('option-axes-owner', 'Option Axes Owner', self::PASSWORD);
        $this->ownerId = (int) DB::table('admin_users')->where('username', 'option-axes-owner')->value('id');
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'option-axes-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'enrollment_required');
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $proof = $this->totp(base64_decode(Crypt::decryptString(
            (string) DB::table('auth_factors')->where('enrollment_state', 'pending')->value('secret_ciphertext'))));
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $proof])->assertOk();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'option-axes-owner', 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'mfa_required');
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $proof = $this->totp(base64_decode(Crypt::decryptString(
            (string) DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext'))));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $proof])->assertOk();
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
