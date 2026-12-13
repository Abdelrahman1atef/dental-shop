<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * F02-API-015 and F02-API-016, the edge that puts a product in front of a buyer.
 *
 * S02 declares publish as review -> published, so the pair ships together: without 015 nothing can
 * reach review and 016 would refuse every SKU in the tree. The gates S02 names are recorded rather
 * than pretended: approved price and at least one image are enforced, the publishing authority is the
 * owner, and legal/QC document approval and DG-06 eligibility are written into the audit row as not
 * assessed because no operation exists to satisfy them yet.
 */
final class F02PublishMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic publish phrase 2026';

    /** A 1x1 png: the scan outcome is configured, so the bytes only have to be an image. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private array $cookies = [];

    private string $categoryId = '';

    private string $skuCode = '';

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

    public function test_a_fresh_install_grants_the_publishing_codes_to_the_owner(): void
    {
        $this->owner();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        // Literal codes: a typo inside AdminIdentity::PUBLISHING has to fail here.
        self::assertSame([], array_values(array_diff(['F02-API-015', 'F02-API-016'], $codes)));
    }

    public function test_the_migration_grants_publishing_to_an_owner_that_already_exists(): void
    {
        $staffId = $this->owner(['F02-API-015', 'F02-API-016']);

        $migration = require database_path('migrations/2026_12_13_000005_grant_owner_publishing_permissions.php');
        $migration->up();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(['F02-API-015', 'F02-API-016'], $codes)));
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'));
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'publishing.grants_seeded')->count());
    }

    public function test_a_draft_becomes_published_through_review(): void
    {
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $this->image($sku);

        $review = $this->command($sku, 'submit-review', 1, [])->assertOk();
        self::assertSame('review', $review->json('data.publication_status'));

        $published = $this->command($sku, 'publish', 2, ['reason' => 'price and photo checked'])->assertOk();
        self::assertSame('published', $published->json('data.publication_status'));
        self::assertSame(3, $published->json('data.version'));

        // The audit row records who published, when and why. It carries no gate fields: the owner
        // considered the legal and eligibility gates, the operations that would satisfy them do not
        // exist, and he waived them (DR-F02-PUBLISH-001), so recording them as unassessed would be a
        // record of a question nobody is asking.
        $metadata = json_decode((string) DB::table('audit_events')->where('event_type', 'catalog.sku_published')
            ->where('subject_id', (string) DB::table('skus')->where('public_id', $sku)->value('id'))->value('safe_metadata'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('price and photo checked', $metadata['reason']);
        self::assertSame('F02-API-016', $metadata['operation']);
        self::assertArrayNotHasKey('gates', $metadata);
    }

    public function test_a_published_product_appears_in_the_public_catalog(): void
    {
        // The assertion every other test in this file was missing: the admin response saying
        // published is not the shop showing it. The public catalogue used to require the seed marker
        // as well, so a product the owner created, priced, imaged and published answered 200 here and
        // never appeared for a buyer.
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $this->image($sku);
        $this->command($sku, 'submit-review', 1, [])->assertOk();
        $this->command($sku, 'publish', 2, ['reason' => 'ready to sell'])->assertOk();

        // The public DTO answers the internal id, not the public one, so the row is found by its
        // code rather than by the id the admin route uses.
        $public = $this->getJson('/api/v1/catalog/skus')->assertOk();
        self::assertContains($this->skuCode, array_column($public->json('data'), 'sku_code'),
            'A published product the owner created must be in the public catalogue.');
    }

    public function test_a_photo_can_be_added_to_a_published_product(): void
    {
        // The path this branch is about: fixing a wrong photo is an upload, and every other test here
        // is an unlink, so a draft-only helper on upload would have passed them all.
        config(['filesystems.disks.catalog_private.root' => storage_path('framework/testing/catalog-media/'.Str::uuid()),
            'catalog_evidence.synthetic_scanner_enabled' => true, 'catalog_evidence.synthetic_scanner_outcome' => 'clean']);
        Storage::forgetDisk('catalog_private');
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $this->image($sku);
        $this->command($sku, 'submit-review', 1, [])->assertOk();
        $this->command($sku, 'publish', 2, ['reason' => 'ready'])->assertOk();

        $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'A better photo'],
            UploadedFile::fake()->createWithContent('better.png', base64_decode(self::PNG)),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v3"'])
            ->assertCreated();
        self::assertSame(2, DB::table('sku_media')->where('sku_id', (string) DB::table('skus')->where('public_id', $sku)->value('id'))
            ->whereNull('unlinked_at')->count());
    }

    public function test_a_published_product_cannot_lose_its_last_image(): void
    {
        // Publish requires an image, so the rule is an invariant rather than a one-time check
        // (DR-F02-PUBLISH-001): a pictureless product a month after launch cannot be told apart from a
        // mistake, and the owner unpublishes first if he wants it stripped.
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $only = $this->image($sku);
        $this->command($sku, 'submit-review', 1, [])->assertOk();
        $this->command($sku, 'publish', 2, ['reason' => 'ready'])->assertOk();

        $this->exchange('DELETE', self::BASE.'/skus/'.$sku.'/media/'.$only, [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v3"'])
            ->assertStatus(409)->assertJsonPath('code', 'LAST_IMAGE_REQUIRED');
        self::assertSame(0, DB::table('sku_media')->where('id', $only)->whereNotNull('unlinked_at')->count());
    }

    public function test_a_published_product_may_lose_one_of_two_images(): void
    {
        // The point of allowing media writes on a published product: a wrong photo is fixable without
        // taking the product off the shelf.
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $first = $this->image($sku);
        $this->image($sku);
        $this->command($sku, 'submit-review', 1, [])->assertOk();
        $this->command($sku, 'publish', 2, ['reason' => 'ready'])->assertOk();

        $this->exchange('DELETE', self::BASE.'/skus/'.$sku.'/media/'.$first, [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v3"'])->assertOk();
        self::assertSame(1, DB::table('sku_media')->where('id', $first)->whereNotNull('unlinked_at')->count());
    }

    public function test_a_draft_may_lose_its_last_image_because_publish_checks_it(): void
    {
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $only = $this->image($sku);

        $this->exchange('DELETE', self::BASE.'/skus/'.$sku.'/media/'.$only, [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v1"'])->assertOk();
        self::assertSame(1, DB::table('sku_media')->where('id', $only)->whereNotNull('unlinked_at')->count());
    }

    public function test_publishing_a_draft_is_refused_because_review_comes_first(): void
    {
        $this->owner();
        $sku = $this->sku('draft', '100.00');
        $this->image($sku);

        $this->command($sku, 'publish', 1, ['reason' => 'skipping review'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertSame('draft', DB::table('skus')->where('public_id', $sku)->value('publication_status'));
    }

    public function test_a_published_sku_cannot_have_its_price_cleared(): void
    {
        // The other half of the unpriced rule: a published SKU is on the shelf because it carries a
        // price, so no admin write may take that price away, the way a published product cannot lose
        // its last image (LAST_IMAGE_REQUIRED). No writer of `current_price` accepts a null today: the
        // pilot price edit takes a money string, and a catalogue edit does not carry the field at all.
        // This test is what holds that shape, so a writer added later that accepts a null fails here
        // instead of quietly emptying a shelf price.
        $this->owner();
        $sku = $this->sku('published', '100.00');
        // The pilot price edit reaches seeded rows only, so the row it edits carries the marker.
        DB::table('skus')->where('public_id', $sku)->update(['seed_batch' => 'test-batch']);

        foreach ([null, '', 'free'] as $price) {
            $this->exchange('PATCH', self::BASE.'/prices/seed',
                ['sku_id' => $sku, 'price' => $price, 'reason' => 'clearing the price'],
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v1"'])
                ->assertStatus(422);
        }
        self::assertSame('100.00', (string) DB::table('skus')->where('public_id', $sku)->value('current_price'));

        // The same route accepts a real price on the same row, so the three refusals above are about
        // the value and not about a route that cannot work at all.
        $this->exchange('PATCH', self::BASE.'/prices/seed',
            ['sku_id' => $sku, 'price' => '120.00', 'reason' => 'a price, not a clearing'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$sku.'-v1"'])->assertOk();
        self::assertSame('120.00', (string) DB::table('skus')->where('public_id', $sku)->value('current_price'));

        // A catalogue edit cannot carry a price at all, and on a published SKU it is refused before
        // the body is read, so the field has no way in from either side.
        // No Idempotency-Key on either call: F02-API-014 is not an idempotent operation and refuses the
        // header outright, which would answer 400 and hide the field refusal this test is about.
        $draft = $this->sku('draft', '50.00');
        $this->exchange('PATCH', self::BASE.'/skus/'.$draft, ['current_price' => null],
            ['HTTP_IF_MATCH' => '"sku-'.$draft.'-v1"'])
            ->assertStatus(422);
        self::assertSame('50.00', (string) DB::table('skus')->where('public_id', $draft)->value('current_price'));
        $this->exchange('PATCH', self::BASE.'/skus/'.$sku, ['current_price' => null],
            ['HTTP_IF_MATCH' => '"sku-'.$sku.'-v2"'])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
        self::assertSame('120.00', (string) DB::table('skus')->where('public_id', $sku)->value('current_price'));
    }

    public function test_a_draft_without_a_price_cannot_reach_review(): void
    {
        $this->owner();
        $sku = $this->sku('draft', null);

        $this->command($sku, 'submit-review', 1, [])
            ->assertStatus(409)->assertJsonPath('code', 'PRICE_NOT_APPROVED');
        self::assertSame('draft', DB::table('skus')->where('public_id', $sku)->value('publication_status'));
    }

    public function test_a_reviewed_sku_without_an_image_cannot_publish(): void
    {
        $this->owner();
        $sku = $this->sku('review', '100.00');

        $this->command($sku, 'publish', 1, ['reason' => 'no photo yet'])
            ->assertStatus(409)->assertJsonPath('code', 'IMAGE_REQUIRED');
        self::assertSame('review', DB::table('skus')->where('public_id', $sku)->value('publication_status'));
    }

    public function test_publish_needs_the_version_tag_and_a_reason(): void
    {
        $this->owner();
        $sku = $this->sku('review', '100.00');
        $this->image($sku);

        $this->exchange('POST', self::BASE.'/skus/'.$sku.'/publish', ['reason' => 'x'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(428);
        $this->command($sku, 'publish', 1, [])->assertStatus(422);
        self::assertSame('review', DB::table('skus')->where('public_id', $sku)->value('publication_status'));
    }

    /** A signed-in owner. $withheld removes codes so the upgrade path can be tested. */
    private function owner(array $withheld = []): string
    {
        $now = now();
        $username = 'publish-'.Str::lower(Str::random(8));
        app(AdminIdentity::class)->bootstrap($username, 'Synthetic Publish Owner', self::PASSWORD);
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

    private function sku(string $state, ?string $price): string
    {
        $now = now();
        $this->categoryId = (string) DB::table('categories')->insertGetId(['name_ar' => 'تصنيف', 'name_en' => 'Category',
            'active' => 1, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        // A Crockford base32 id: the route accepts that alphabet only, so a random
        // string of letters 404s on a SKU that exists.
        $publicId = (string) Str::ulid();

        $this->skuCode = 'SKU-'.Str::upper(Str::random(8));
        DB::table('skus')->insert(['sku_code' => $this->skuCode, 'public_id' => $publicId,
            'category_id' => $this->categoryId, 'name_ar' => 'منتج', 'name_en' => 'Product', 'pack_variant' => 'box',
            'tracking_mode' => 'untracked', 'expiry_required' => 0, 'publication_status' => $state,
            'current_price' => $price, 'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);

        return $publicId;
    }

    private function image(string $publicId): string
    {
        $now = now();

        return (string) DB::table('sku_media')->insertGetId(['sku_id' => (string) DB::table('skus')->where('public_id', $publicId)->value('id'),
            'storage_key' => 'catalog-private/'.Str::uuid().'.jpg', 'alt_ar' => null, 'alt_en' => 'Product',
            'sort_order' => 0, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function command(string $publicId, string $action, int $version, array $body): TestResponse
    {
        return $this->exchange('POST', self::BASE.'/skus/'.$publicId.'/'.$action, $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => '"sku-'.$publicId.'-v'.$version.'"']);
    }

    private function multipart(string $method, string $path, array $fields, UploadedFile $file, array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic-test-boundary'];
        $response = $this->call($method, $path, $fields, $this->cookies, ['file' => $file], $server);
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
