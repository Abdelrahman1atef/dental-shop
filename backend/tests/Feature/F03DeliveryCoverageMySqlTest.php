<?php

namespace Tests\Feature;

use App\Checkout\CheckoutService;
use App\Identity\AdminIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * Delivery coverage (F14-API-039/040) and the customer's delivery areas
 * (F03-API-005) against the isolated MySQL 8.4 profile.
 *
 * The rule under test is the owner's: a place we have not opened is absent for
 * the customer, not shown disabled, and unreachable by API.
 */
final class F03DeliveryCoverageMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic delivery coverage phrase 2026';

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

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
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_customer_sees_only_what_is_open(): void
    {
        $areas = $this->areas();

        self::assertSame(['DK', 'C'], array_column($areas, 'code'),
            'The approved DeliveryArea[] is flat and carries the region code the address sends.');
        self::assertSame(['Dakahlia', 'Cairo'], array_column($areas, 'label_en'));
        self::assertSame(['الدقهلية', 'القاهرة'], array_column($areas, 'label_ar'));
        self::assertSame([true, true], array_column($areas, 'available'));
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039'], true);
        self::assertSame(['DK', 'C'], array_column($this->tree()['countries'][0]['regions'], 'code'),
            'A region carries a stable code, so a rename is not a new row.');
    }

    public function test_every_area_the_customer_is_offered_is_one_the_address_accepts(): void
    {
        // The blocker this covers: the buyer's address carries region_code and no
        // country, so a code the screen shows but the checkout cannot resolve leaves
        // the customer with a governorate they can read and cannot send.
        $areas = $this->areas();
        self::assertNotSame([], $areas);
        foreach ($areas as $area) {
            $region = CheckoutService::openRegion($area['code']);
            self::assertNotNull($region, 'The offered code '.$area['code'].' must resolve to a deliverable region.');
            self::assertSame($area['label_en'], $region['name_en']);
            self::assertSame($area['label_ar'], $region['name_ar']);
        }
    }

    public function test_a_closed_country_is_absent_not_disabled(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $tree['countries'][0]['is_open'] = false;
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();

        self::assertSame([], $this->areas(), 'A closed country is not returned at all, not returned as disabled.');
    }

    public function test_a_closed_region_is_absent_inside_an_open_country(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $tree['countries'][0]['regions'][1]['is_open'] = false;
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();

        $areas = $this->areas();
        self::assertSame(['Dakahlia'], array_column($areas, 'label_en'));
    }

    public function test_each_operation_needs_its_own_grant(): void
    {
        // No grant at all: the read is refused, and so is the write, before any
        // version check could matter. A well-formed tag is sent so the refusal
        // is the grant and not the header.
        $this->login([], true);
        $this->exchange('GET', self::BASE.'/delivery-coverage')->assertStatus(403);
        $tree = ['countries' => []];
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree,
            ['HTTP_IF_MATCH' => '"cov-0000000000000000"'])->assertStatus(403);

        // The read grant alone reads and still cannot write.
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039'], true);
        $this->exchange('GET', self::BASE.'/delivery-coverage')->assertOk();
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertStatus(403);
    }

    public function test_the_write_requires_the_current_etag(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree)->assertStatus(428);
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, ['HTTP_IF_MATCH' => '"cov-0000000000000000"'])
            ->assertStatus(412);
        self::assertTrue((bool) DB::table('delivery_countries')->where('code', 'EG')->value('is_open'),
            'A refused write changes nothing.');
    }

    public function test_each_changed_switch_writes_one_audit_row(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $tree['countries'][0]['regions'][0]['is_open'] = false;
        $tree['countries'][0]['regions'][1]['is_open'] = false;
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();

        $rows = DB::table('audit_events')->where('event_type', 'delivery_coverage.switched')->orderBy('id')->get();
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertSame('delivery_region', $row->subject_type);
            // The JSON column reorders keys, so compare the pair, not its order.
            self::assertEquals(['from' => true, 'to' => false], json_decode((string) $row->safe_metadata, true));
        }
    }

    public function test_a_rename_writes_an_audit_row(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $tree['countries'][0]['regions'][1]['name_ar'] = 'القاهره';
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();

        $row = DB::table('audit_events')->where('event_type', 'delivery_coverage.renamed')->first();
        self::assertNotNull($row, 'A rename is a change the customer sees, so it is audited.');
        self::assertSame('delivery_region', $row->subject_type);
    }

    public function test_the_lock_precedes_the_version_comparison_in_the_source(): void
    {
        // This proves the order of two statements, not concurrent behaviour: it
        // fails if anyone moves the comparison back above the lock. A real
        // two-connection test is a named follow-up that retrofits every
        // If-Match service at once, because this shape now exists in three.
        $source = (string) file_get_contents(dirname(__DIR__, 2).'/app/Settings/DeliveryCoverageService.php');
        $lock = strpos($source, "delivery_countries')->orderBy('id')->lockForUpdate()");
        $compare = strpos($source, 'hash_equals(DeliveryCoverageProjection::etag()');
        self::assertIsInt($lock);
        self::assertIsInt($compare);
        self::assertLessThan($compare, $lock, 'The lock must come before the version comparison.');
    }

    public function test_a_country_left_out_of_the_body_is_closed_not_deleted(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $this->exchange('PUT', self::BASE.'/delivery-coverage', ['countries' => []], $this->ifMatch($tree))->assertOk();

        self::assertSame(1, DB::table('delivery_countries')->where('code', 'EG')->count(), 'History is not deleted.');
        self::assertFalse((bool) DB::table('delivery_countries')->where('code', 'EG')->value('is_open'));
        self::assertSame([], $this->areas());
    }

    public function test_a_new_country_is_opened_from_the_admin_surface(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $tree['countries'][] = ['code' => 'SA', 'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia',
            'is_open' => true, 'sort_order' => 2, 'regions' => []];
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();

        // SA opens with no regions, so the customer list is unchanged: an area is a
        // region, and a country with nothing switched on contributes none.
        self::assertSame(['DK', 'C'], array_column($this->areas(), 'code'));
    }

    public function test_the_table_refuses_two_regions_with_the_same_code_in_one_country(): void
    {
        // The constraint is `UNIQUE KEY region_code (country_id, code)` in the
        // migration that declares delivery_regions, so a duplicate is refused by the
        // database rather than only by the write path. It is per country: two
        // countries may each hold a code of their own.
        $countryId = (string) DB::table('delivery_countries')->where('code', 'EG')->value('id');
        $this->expectException(QueryException::class);
        DB::table('delivery_regions')->insert(['country_id' => $countryId, 'code' => 'DK',
            'name_ar' => 'مكرر', 'name_en' => 'Duplicate', 'is_open' => false, 'sort_order' => 9,
            'version' => 1, 'updated_by' => null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_malformed_body_is_refused(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        $bad = $tree;
        $bad['countries'][0]['code'] = 'eg';
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $bad, $this->ifMatch($tree))->assertStatus(422);
        $bad = $tree;
        $bad['countries'][0]['is_open'] = 'yes';
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $bad, $this->ifMatch($tree))->assertStatus(422);
    }

    #[Group('smoke')]
    public function test_delivery_coverage_smoke(): void
    {
        $this->login(['PERM-F03-DELIVERY-READ', 'F14-API-039', 'PERM-F03-DELIVERY-WRITE', 'F14-API-040'], true);
        $tree = $this->tree();
        // SA opens with one region, so closing it later removes something and the
        // assertion at the end of this smoke proves the rule rather than restating
        // that Egypt has two governorates.
        $tree['countries'][] = ['code' => 'SA', 'name_ar' => 'السعودية', 'name_en' => 'Saudi Arabia',
            'is_open' => true, 'sort_order' => 2, 'regions' => [['code' => 'RUH', 'name_ar' => 'الرياض',
                'name_en' => 'Riyadh', 'is_open' => true, 'sort_order' => 1]]];
        $opened = $this->exchange('PUT', self::BASE.'/delivery-coverage', $tree, $this->ifMatch($tree))->assertOk();
        self::assertSame(['DK', 'C', 'RUH'], array_column($this->areas(), 'code'));

        $closed = $this->tree();
        $closed['countries'][1]['is_open'] = false;
        $this->exchange('PUT', self::BASE.'/delivery-coverage', $closed,
            ['HTTP_IF_MATCH' => (string) $opened->headers->get('ETag')])->assertOk();
        self::assertSame(['DK', 'C'], array_column($this->areas(), 'code'),
            'Closing SA removes Riyadh from the customer list, and Egypt keeps its two.');
    }

    /** @return list<array<string,mixed>> */
    private function areas(): array
    {
        return $this->getJson('/api/v1/checkout/delivery-areas')->assertOk()->json('data');
    }

    /** @return array<string,mixed> */
    private function tree(): array
    {
        $body = $this->exchange('GET', self::BASE.'/delivery-coverage')->assertOk()->json('data');

        return ['countries' => array_map(static function (array $country): array {
            return ['code' => $country['code'], 'name_ar' => $country['name_ar'], 'name_en' => $country['name_en'],
                'is_open' => $country['is_open'], 'sort_order' => $country['sort_order'],
                'regions' => array_map(static fn (array $region): array => ['code' => $region['code'],
                    'name_ar' => $region['name_ar'], 'name_en' => $region['name_en'], 'is_open' => $region['is_open'],
                    'sort_order' => $region['sort_order']], $country['regions'])];
        }, $body['countries'])];
    }

    /** @return array<string,string> */
    private function ifMatch(array $body): array
    {
        $tag = $this->exchange('GET', self::BASE.'/delivery-coverage')->assertOk()->headers->get('ETag');
        self::assertIsString($tag);
        self::assertNotSame('', $tag);

        return ['HTTP_IF_MATCH' => $tag];
    }

    private function login(array $permissions, bool $owner): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'cov-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Coverage Admin', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $grants = json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR);
        $ownerRole = $owner ? DB::table('admin_roles')->where('code', 'owner')->value('id') : null;
        if ($ownerRole !== null) {
            $roleId = (string) $ownerRole;
            DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => $grants, 'updated_at' => $now]);
        } else {
            $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => $owner ? 'owner' : 'fixture-cov-'.Str::lower(Str::random(6)),
                'name' => 'Synthetic Coverage Admin', 'permission_codes' => $grants,
                'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        if ($owner) {
            DB::table('admin_owner_bootstrap')->where('marker', 1)->delete();
            DB::table('admin_owner_bootstrap')->insert(['marker' => 1, 'owner_id' => $staffId, 'created_at' => $now]);
        }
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
