<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlSuiteTestCase;

/**
 * The settings the owner writes himself: the storefront text, the delivery areas
 * and the tax rate.
 *
 * The write endpoints are owner-only *and* require a permission code, so a code
 * no role holds makes them unreachable by anybody, the owner included. These
 * tests start from a freshly bootstrapped owner and reach every endpoint through
 * the real authorization chain, so a code that stops being granted fails here
 * rather than in his browser.
 */
final class F14OwnerSettingsGrantMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic owner settings phrase 2026';

    private const GRANTED = ['PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-041',
        'F14-API-042', 'PERM-F03-DELIVERY-READ', 'PERM-F03-DELIVERY-WRITE', 'F14-API-039', 'F14-API-040',
        'PERM-F14-TAX-SETTING-READ', 'PERM-F14-TAX-SETTING-WRITE', 'F14-API-037', 'F14-API-038'];

    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_bootstrap_grants_the_owner_every_settings_code(): void
    {
        $this->owner();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)),
            'A bootstrapped owner must hold every settings code, or the endpoint is unreachable.');
    }

    public function test_a_bootstrapped_owner_reaches_every_settings_endpoint(): void
    {
        $this->owner();

        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()->assertHeader('ETag');
        $this->exchange('GET', self::BASE.'/delivery-coverage')->assertOk()->assertHeader('ETag');
        $this->exchange('GET', self::BASE.'/settings/tax')->assertOk()->assertHeader('ETag');

        // Reaching the endpoint means the authorization passed and the version
        // guard is next: 428, not 403.
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->exchange('PUT', self::BASE.'/delivery-coverage', ['countries' => []])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
        $this->exchange('PATCH', self::BASE.'/settings/tax', ['label' => 'ضريبة القيمة المضافة', 'rate_percent' => '14.00'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(428)->assertJsonPath('code', 'PRECONDITION_REQUIRED');
    }

    public function test_a_staff_account_with_the_codes_still_cannot_write_the_owners_words(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-041', 'F14-API-042']);

        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])->assertStatus(403);
        self::assertSame('', (string) DB::table('storefront_texts')->where('key', 'refund_policy')->value('body'),
            'A refused write leaves his words untouched.');
    }

    public function test_the_migration_grants_the_codes_to_an_owner_that_already_exists(): void
    {
        $staffId = $this->login([], true, self::GRANTED);

        $migration = require database_path('migrations/2026_12_12_000010_grant_owner_settings_permissions.php');
        $migration->up();

        $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
            true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_values(array_diff(self::GRANTED, $codes)));
        self::assertSame(2, (int) DB::table('admin_users')->where('id', $staffId)->value('auth_version'),
            'The sessions are revoked so the new codes are read at the next sign-in.');
        self::assertSame(0, DB::table('admin_sessions')->where('admin_user_id', $staffId)->whereNull('revoked_at')->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'settings.grants_seeded')->count());
    }

    public function test_the_popular_row_mode_and_order_round_trip_under_the_document_etag(): void
    {
        $this->owner();
        $read = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $etag = (string) $read->headers->get('ETag');
        // A fresh shop ranks by sales, and it holds no curated list, so nothing claims popularity yet.
        self::assertSame('auto', $read->json('data.popular.mode'));
        self::assertSame([], $read->json('data.popular.skus'));

        [$first, $second] = $this->twoPublishedSkus();

        // The handler's body for a 500 says only "unexpected error", so the exception is
        // raised here instead of answered: its class and line are what name the fault. The
        // refusals expected further down are the handler's own, so it is switched back on
        // before them.
        $this->withoutExceptionHandling();
        try {
            $saved = $this->savePopular($etag, 'manual', [$second, $first]);
        } finally {
            $this->withExceptionHandling();
        }
        $saved->assertOk();
        self::assertSame('manual', $saved->json('data.popular.mode'));
        self::assertSame([$second['sku_public_id'], $first['sku_public_id']],
            array_column($saved->json('data.popular.skus'), 'sku_public_id'),
            'The order he saved is the order the read answers.');
        self::assertSame('available', $saved->json('data.popular.skus.0.state'));

        // A SKU that sells out keeps its place in his list and says so, rather than
        // disappearing from a list he curated.
        // Stock is not a column on the SKU: the lot's released balance is what "in
        // stock" means, so this empties the lot rather than flipping a field that does
        // not exist.
        DB::table('stock_balances')->where('sku_id', $second['id'])->update(['released_qty' => 0]);
        $after = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        self::assertSame($second['sku_public_id'], $after->json('data.popular.skus.0.sku_public_id'));
        self::assertSame('sold_out', $after->json('data.popular.skus.0.state'));

        // An unpublished SKU also keeps its place, with its own state.
        DB::table('stock_balances')->where('sku_id', $second['id'])->update(['released_qty' => 40]);
        DB::table('skus')->where('public_id', $second['sku_public_id'])
            ->update(['publication_status' => 'draft']);
        self::assertSame('unpublished', $this->exchange('GET', self::BASE.'/settings/storefront-text')
            ->assertOk()->json('data.popular.skus.0.state'));

        // A deleted SKU keeps its entry, with the code it had when he picked it: the
        // foreign key nulls instead of cascading, so the row is not silently erased.
        // A SKU is deleted after its stock goes: `lots` refuses the delete while a lot still
        // points at it, which is the real order of those two operations.
        DB::table('stock_balances')->where('sku_id', $second['id'])->delete();
        DB::table('lots')->where('sku_id', $second['id'])->delete();
        DB::table('skus')->where('public_id', $second['sku_public_id'])->delete();
        $gone = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        self::assertSame($second['sku_code'], $gone->json('data.popular.skus.0.sku_code'));
        self::assertNull($gone->json('data.popular.skus.0.sku_public_id'));
        self::assertSame('missing', $gone->json('data.popular.skus.0.state'));
        self::assertSame($first['sku_public_id'], $gone->json('data.popular.skus.1.sku_public_id'));

        // Reordering the row keeps the deleted entry where he puts it instead of
        // dropping it from a list he curated.
        // The deleted entry travels as the panel sends it: no public id, the code it had.
        $reordered = $this->savePopular((string) $gone->headers->get('ETag'), 'manual',
            [$first, ['sku_public_id' => null, 'sku_code' => $second['sku_code']]])->assertOk();
        self::assertSame([$first['sku_public_id'], null],
            array_column($reordered->json('data.popular.skus'), 'sku_public_id'));
        self::assertSame($second['sku_code'], $reordered->json('data.popular.skus.1.sku_code'));

        // The same write under the tag the first save invalidated is refused, and the
        // refused write leaves the mode alone.
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['popular' => ['mode' => 'auto']],
            ['HTTP_IF_MATCH' => $etag])->assertStatus(412);
        self::assertSame('manual', DB::table('storefront_popular')->where('id', 1)->value('mode'));

        // A public id that is not a SKU is refused rather than stored as an empty slot.
        $current = (string) $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()
            ->headers->get('ETag');
        $this->savePopular($current, 'manual', [$first, ['sku_public_id' => (string) Str::ulid(), 'sku_code' => 'X']])
            ->assertStatus(422);
        self::assertSame(2, DB::table('storefront_popular_skus')->count(), 'A refused write changes nothing.');
    }

    public function test_an_untracked_sku_reads_its_stock_from_the_one_balance_row(): void
    {
        $this->owner();
        // An untracked SKU carries no lot: its stock is the aggregate balance row with a
        // null lot_id (#134). A row that read "available" from the price alone would offer
        // what the shop cannot hand over, which is what this case holds.
        $sku = $this->untrackedSku(0);
        $etag = (string) $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()
            ->headers->get('ETag');

        $this->withoutExceptionHandling();
        try {
            $saved = $this->savePopular($etag, 'manual',
                [['sku_public_id' => $sku['sku_public_id'], 'sku_code' => $sku['sku_code']]]);
        } finally {
            $this->withExceptionHandling();
        }
        $saved->assertOk();
        self::assertSame('sold_out', $saved->json('data.popular.skus.0.state'));

        DB::table('stock_balances')->where('sku_id', $sku['id'])->whereNull('lot_id')
            ->update(['released_qty' => 12]);
        self::assertSame('available', $this->exchange('GET', self::BASE.'/settings/storefront-text')
            ->assertOk()->json('data.popular.skus.0.state'));
    }

    /** @return array{sku_public_id:string,sku_code:string,id:string} */
    private function untrackedSku(int $released): array
    {
        $publicId = (string) Str::ulid();
        $code = 'UNT-'.strtoupper(bin2hex(random_bytes(3)));
        DB::table('skus')->insert(['public_id' => $publicId, 'sku_code' => $code,
            'category_id' => $this->category(), 'name_ar' => 'صنف', 'name_en' => 'Synthetic untracked',
            'description_ar' => null, 'description_en' => null, 'brand' => null, 'shade' => null,
            'pack_variant' => 'box', 'pack_units' => null, 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => null,
            'near_expiry_days' => null, 'publication_status' => 'published', 'current_price' => '90.00',
            'currency' => 'EGP', 'version' => 1, 'seed_batch' => 'test-batch',
            'created_at' => now(), 'updated_at' => now()]);
        $id = (string) DB::table('skus')->where('public_id', $publicId)->value('id');
        DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => $id,
            'lot_id' => null, 'released_qty' => $released, 'quarantine_qty' => 0, 'blocked_qty' => 0,
            'reserved_qty' => 0, 'version' => 1]);

        return ['sku_public_id' => $publicId, 'sku_code' => $code, 'id' => $id];
    }

    private function category(): string
    {
        // Read back from the row: an explicit id above the signed range in another test
        // leaves AUTO_INCREMENT saturated, and insertGetId's cast then answers a wrong id.
        $name = 'Synthetic-'.strtoupper(bin2hex(random_bytes(4)));
        DB::table('categories')->insert(['name_ar' => 'تصنيف', 'name_en' => $name, 'parent_id' => null,
            'active' => true, 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return (string) DB::table('categories')->where('name_en', $name)->value('id');
    }

    public function test_the_address_is_its_own_field_and_an_empty_one_never_shows(): void
    {
        $this->owner();
        $read = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $etag = (string) $read->headers->get('ETag');
        // Nothing stored reads as null on his screen, not as an empty string that looks saved.
        self::assertNull($read->json('data.content.footer.address'));

        $address = '١٢ شارع الجمهورية، المنصورة';
        $saved = $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['content' => ['footer' => ['address' => $address]], 'locale' => 'ar'],
            ['HTTP_IF_MATCH' => $etag])->assertOk();
        self::assertSame($address, $saved->json('data.content.footer.address'));

        // The public read resolves the same field, so the footer renders it without a second
        // request: it is beside the note, not inside it.
        $public = $this->getJson('/api/v1/checkout/storefront-text?locale=ar')->assertOk();
        self::assertSame($address, $public->json('data.content.footer.address'));

        // Clearing it goes back to nothing stored, and the page then has nothing to show: an
        // empty address is left out rather than rendered as a blank line. A null is how a block is
        // cleared, which is what the panel sends for a blank field: an empty string is refused,
        // because a field that reads as absent and one that was emptied are not the same thing.
        $cleared = $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['content' => ['footer' => ['address' => null]], 'locale' => 'ar'],
            ['HTTP_IF_MATCH' => (string) $saved->headers->get('ETag')])->assertOk();
        self::assertNull($cleared->json('data.content.footer.address'));
        self::assertSame('', $this->getJson('/api/v1/checkout/storefront-text?locale=ar')
            ->assertOk()->json('data.content.footer.address'));
    }

    /**
     * The wire shape, and only it: an entry is the public id and the code. The helper
     * takes the fixtures' arrays, which carry the row id as well, and narrows them here
     * rather than sending a key the endpoint refuses.
     *
     * @param  list<array{sku_public_id:string,sku_code:string}>  $skus
     */
    private function savePopular(string $etag, string $mode, array $skus): TestResponse
    {
        $entries = array_map(static fn (array $sku): array => ['sku_public_id' => $sku['sku_public_id'],
            'sku_code' => $sku['sku_code']], $skus);

        return $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['popular' => ['mode' => $mode, 'skus' => $entries]], ['HTTP_IF_MATCH' => $etag]);
    }

    /** @return array{0:array{sku_public_id:string,sku_code:string,id:string},1:array{sku_public_id:string,sku_code:string,id:string}} */
    private function twoPublishedSkus(): array
    {
        // Read the id back rather than trusting insertGetId's answer: AdminIdentityMySqlTest
        // inserts a category at an explicit id above the signed range, AUTO_INCREMENT is not
        // rolled back with its transaction, so the next generated id saturates in the cast.
        $category = $this->category();
        $picked = [];
        foreach ([1, 2] as $index) {
            $publicId = (string) Str::ulid();
            $code = 'POP-'.$index.'-'.strtoupper(bin2hex(random_bytes(3)));
            DB::table('skus')->insert(['public_id' => $publicId, 'sku_code' => $code,
                'category_id' => $category, 'name_ar' => 'صنف '.$index, 'name_en' => 'Synthetic '.$index,
                'description_ar' => null, 'description_en' => null, 'brand' => null, 'shade' => null,
                'pack_variant' => 'box', 'pack_units' => null, 'tracking_mode' => 'batch',
                'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => null,
                'near_expiry_days' => null, 'publication_status' => 'published', 'current_price' => '185.00',
                'currency' => 'EGP', 'version' => 1, 'seed_batch' => 'test-batch',
                'created_at' => now(), 'updated_at' => now()]);
            $id = (string) DB::table('skus')->where('public_id', $publicId)->value('id');
            // Batch-tracked with a lot and a balance row: the shape the rest of the suite
            // uses, and the only shape whose stock the catalogue can answer at all.
            $lotId = (string) DB::table('lots')->insertGetId(['created_at' => now(), 'updated_at' => now(),
                'sku_id' => $id, 'internal_code' => 'LOT-'.strtoupper(bin2hex(random_bytes(5))),
                'manufacturer_lot' => 'M-'.strtoupper(bin2hex(random_bytes(3))), 'expiry_date' => null,
                'manufactured_date' => null, 'blocked' => 0, 'block_reason' => null, 'version' => 1]);
            DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(),
                'sku_id' => $id, 'lot_id' => $lotId, 'released_qty' => 40, 'quarantine_qty' => 0,
                'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => 1]);
            $picked[] = ['sku_public_id' => $publicId, 'sku_code' => $code, 'id' => $id];
        }

        return [$picked[0], $picked[1]];
    }

    private function owner(): string
    {
        // No withheld codes here: this is the fresh install, and the point is
        // that bootstrap alone is enough.
        return $this->login([], true);
    }

    /**
     * A signed-in administrator. The owner's role is provisioned by the product
     * unless $withheld is passed, which writes the role itself so the upgrade
     * path can be tested from an owner that predates the grant.
     */
    private function login(array $permissions, bool $owner = false, array $withheld = []): string
    {
        $now = now();
        $username = 'settings-'.Str::lower(Str::random(8));
        if ($owner) {
            app(AdminIdentity::class)->bootstrap($username, 'Synthetic Settings Owner', self::PASSWORD);
            $staffId = (string) DB::table('admin_users')->where('username', $username)->value('id');
            if ($withheld !== []) {
                $codes = json_decode((string) DB::table('admin_roles')->where('code', 'owner')->value('permission_codes'),
                    true, flags: JSON_THROW_ON_ERROR);
                DB::table('admin_roles')->where('code', 'owner')->update(['permission_codes' => json_encode(
                    array_values(array_diff($codes, $withheld)), JSON_THROW_ON_ERROR), 'updated_at' => $now]);
            }
            DB::table('admin_users')->where('id', $staffId)->update(['mfa_initialized_at' => $now, 'updated_at' => $now]);
        } else {
            $staffId = (string) DB::table('admin_users')->insertGetId(['username' => $username,
                'display_name' => 'Synthetic Settings Staff', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
                'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
                'created_at' => $now, 'updated_at' => $now]);
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-settings-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Settings Staff', 'permission_codes' => json_encode(array_values(array_unique($permissions)),
                    JSON_THROW_ON_ERROR), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
                'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        }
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
