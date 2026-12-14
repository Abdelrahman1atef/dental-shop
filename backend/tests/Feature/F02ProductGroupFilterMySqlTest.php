<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * DR-F02-GROUP-FILTER-001: one optional product_group_id on F02-API-011.
 *
 * The delta's whole point is that a new filter on a list operation is a new way to ask for rows and not a
 * new way to see them, so the tests are the ones it names: the filtered set is a subset of the unfiltered
 * set for the same caller, the projection is not widened by the parameter, the grant is not escaped by it,
 * and the parameter is not a wildcard.
 *
 * NOTE: this file was written where no PHP runtime exists, so its first execution is CI. It is not
 * claimed as run.
 */
final class F02ProductGroupFilterMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic group filter phrase 2026';

    private array $cookies = [];

    private string $categoryId = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_filter_narrows_to_the_group_and_nothing_else_changes(): void
    {
        $this->owner();
        $group = $this->product('Group A');
        $other = $this->product('Group B');
        $inGroup = $this->sku($group, 'draft');
        $alsoInGroup = $this->sku($group, 'published');
        $outside = $this->sku($other, 'draft');
        $ungrouped = $this->sku(null, 'draft');

        $all = $this->listing();
        $expected = [$ungrouped, $inGroup, $alsoInGroup, $outside];
        sort($expected);
        self::assertSame($expected, $this->sortedIds($all),
            'the unfiltered list is the four rows, whatever their group');

        $filtered = $this->listing(['product_group_id' => $group]);
        self::assertSame([$inGroup, $alsoInGroup], $this->sortedIds($filtered));

        // The delta's first test: the filtered set is a row-for-row subset of the unfiltered one, including the
        // projected arrays, so the filter cannot reach a row the unfiltered call would not return.
        foreach ($filtered['data'] as $row) {
            $match = array_values(array_filter($all['data'], fn (array $one): bool => $one['id'] === $row['id']));
            self::assertCount(1, $match, 'a filtered row exists in the unfiltered set');
            self::assertSame($match[0], $row, 'the projection of a filtered row equals the unfiltered projection');
        }
    }

    public function test_the_filter_does_not_widen_the_projection(): void
    {
        // Without F02-API-026 the media array is empty and without F14-API-023 the evidence array is; the
        // parameter must change neither.
        $this->owner(['F02-API-026', 'F14-API-023']);
        $group = $this->product('Group C');
        $id = $this->sku($group, 'draft');
        $this->image($id);
        $this->document($id);

        $unfiltered = array_values(array_filter($this->listing()['data'], fn (array $row): bool => $row['id'] === $id));
        self::assertCount(1, $unfiltered);
        self::assertSame([], $unfiltered[0]['images']);
        self::assertSame([], $unfiltered[0]['documents']);

        $filtered = array_values(array_filter(
            $this->listing(['product_group_id' => $group])['data'],
            fn (array $row): bool => $row['id'] === $id,
        ));
        self::assertCount(1, $filtered);
        self::assertSame([], $filtered[0]['images'], 'the filter does not surface media the caller may not see');
        self::assertSame([], $filtered[0]['documents'], 'the filter does not surface evidence the caller may not see');
    }

    public function test_the_filter_carries_the_media_and_evidence_a_granted_caller_already_sees(): void
    {
        // The other half of the projection case. The denied half passes even if the projection is empty for
        // everyone, so this pins the positive: a caller holding the owner's grants gets the image and the
        // evidence on the filtered row, and gets exactly what the unfiltered call gave it.
        $this->owner();
        $group = $this->product('Group F');
        $id = $this->sku($group, 'draft');
        $this->image($id);
        $this->document($id);

        $unfiltered = array_values(array_filter($this->listing()['data'], fn (array $row): bool => $row['id'] === $id));
        self::assertCount(1, $unfiltered);
        self::assertCount(1, $unfiltered[0]['images'], 'a granted caller sees the image unfiltered');
        self::assertCount(1, $unfiltered[0]['documents'], 'a granted caller sees the evidence unfiltered');

        $filtered = array_values(array_filter(
            $this->listing(['product_group_id' => $group])['data'],
            fn (array $row): bool => $row['id'] === $id,
        ));
        self::assertCount(1, $filtered);
        self::assertSame($unfiltered[0]['images'], $filtered[0]['images'],
            'the filter carries the image a granted caller already sees, row for row');
        self::assertSame($unfiltered[0]['documents'], $filtered[0]['documents'],
            'the filter carries the evidence a granted caller already sees, row for row');
    }

    public function test_the_filter_does_not_escape_the_grant(): void
    {
        $this->owner(['F02-API-011']);
        $group = $this->product('Group D');
        $this->sku($group, 'draft');

        // Refused exactly as the unfiltered call is, with or without the parameter.
        $this->exchange('GET', self::BASE.'/skus')->assertStatus(403);
        $this->exchange('GET', self::BASE.'/skus?product_group_id='.$group)->assertStatus(403);
    }

    public function test_the_parameter_is_not_a_wildcard(): void
    {
        $this->owner();
        $group = $this->product('Group E');
        $this->sku($group, 'draft');

        // A value that is not an id at all.
        $this->exchange('GET', self::BASE.'/skus?product_group_id=not-an-id')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/skus?product_group_id=0')->assertStatus(422);

        // The control: a group holding a row answers with it. This is what fails if the filter is compared
        // against the wrong column or matches nothing, which is a different failure from the one below.
        self::assertCount(1, $this->listing(['product_group_id' => $group])['data']);

        // A well-formed id for a group that does not exist answers an empty list. This is what fails if the
        // filter is ignored: the listing then returns the row above for any id.
        $unknown = $this->listing(['product_group_id' => '999999999'])['data'];
        self::assertSame([], $unknown);

        // And a group that exists with nothing this caller can see answers the same empty list. F02-API-011 has
        // no row-level visibility - the grant gates the media and evidence columns, not the rows - so a real
        // group with no SKU is the case that exists today, and it must be indistinguishable from the unknown id.
        $empty = $this->product('Group G');
        $invisible = $this->listing(['product_group_id' => $empty])['data'];
        self::assertSame([], $invisible);
        self::assertSame($unknown, $invisible, 'an existing group with nothing to show is not told apart from an unknown id');
    }

    private function listing(array $query = []): array
    {
        $path = self::BASE.'/skus'.($query === [] ? '' : '?'.http_build_query($query));

        return $this->exchange('GET', $path)->assertOk()->json();
    }

    private function sortedIds(array $listing): array
    {
        $ids = array_map(fn (array $row): string => (string) $row['id'], $listing['data']);
        sort($ids);

        return $ids;
    }

    private function owner(array $withheld = []): string
    {
        $now = now();
        $username = 'group-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic Group Owner', self::PASSWORD);
        $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
        if ($withheld !== []) {
            $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                true, flags: JSON_THROW_ON_ERROR);
            DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
                array_values(array_diff($codes, $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => $now]);
        }
        DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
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

    private function product(string $name): string
    {
        $now = now();

        // products.category_id is NOT NULL, so the group needs a category before it exists; the SKUs below share it.
        return (string) DB::table('products')->insertGetId(['category_id' => $this->category(),
            'name_ar' => $name, 'name_en' => $name, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function category(): string
    {
        if ($this->categoryId === '') {
            $now = now();
            $this->categoryId = (string) DB::table('categories')->insertGetId(['name_ar' => 'تصنيف',
                'name_en' => 'Category', 'active' => 1, 'version' => 1, 'created_at' => $now,
                'updated_at' => $now]);
        }

        return $this->categoryId;
    }

    private function sku(?string $group, string $state): string
    {
        $now = now();
        $category = $this->category();
        $publicId = (string) Str::ulid();
        DB::table('skus')->insert(['sku_code' => 'SKU-'.Str::upper(Str::random(8)), 'public_id' => $publicId,
            'category_id' => $category, 'product_group_id' => $group, 'name_ar' => 'منتج', 'name_en' => 'Product',
            'pack_variant' => 'box', 'tracking_mode' => 'untracked', 'expiry_required' => 0,
            'publication_status' => $state, 'current_price' => null, 'currency' => 'EGP', 'version' => 1,
            'created_at' => $now, 'updated_at' => $now]);

        return $publicId;
    }

    private function image(string $publicId): void
    {
        $now = now();
        DB::table('sku_media')->insert(['sku_id' => (string) DB::table('skus')->where('public_id', $publicId)->value('id'),
            'storage_key' => 'catalog-private/'.Str::uuid().'.jpg', 'alt_ar' => null, 'alt_en' => 'Product',
            'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** A document linked to the SKU, in the two tables the catalogue actually writes (2026_12_07_000002). */
    private function document(string $publicId): void
    {
        $now = now();
        $evidence = (string) DB::table('document_evidence')->insertGetId([
            'created_at' => $now, 'storage_key' => 'evidence/'.Str::uuid().'.pdf',
            'sha256' => hash('sha256', 'synthetic evidence'), 'mime_type' => 'application/pdf',
            'byte_size' => 12, 'document_type' => 'catalog_product_evidence',
            'original_name' => 'synthetic.pdf', 'provided_by_admin_id' => null,
            'provided_by_customer_id' => null, 'source_label' => 'synthetic',
        ]);
        DB::table('product_documents')->insert([
            'created_at' => $now, 'updated_at' => $now,
            'sku_id' => (string) DB::table('skus')->where('public_id', $publicId)->value('id'),
            'document_id' => $evidence, 'approval_state' => 'pending',
            'reviewed_by' => null, 'reviewed_at' => null,
        ]);
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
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
}
