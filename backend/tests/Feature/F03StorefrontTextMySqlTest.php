<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The storefront text (F14-API-041/042) and the customer read (F03-API-010)
 * against the isolated MySQL 8.4 profile.
 *
 * The rule under test is the owner's: the customer reads his words, an option
 * with no destination is absent rather than broken, and nothing is computed.
 */
final class F03StorefrontTextMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic storefront text phrase 2026';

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
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_customer_sees_only_what_he_has_filled_in(): void
    {
        $text = $this->customer();

        self::assertSame(['cash_on_delivery'], array_column($text['payment_options'], 'code'),
            'A transfer option with no destination is not shown.');
        self::assertSame('', $text['refund_policy']);
    }

    public function test_filling_in_a_destination_shows_the_option(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->patch(['payment_option' => ['code' => 'instapay', 'destination' => 'atef@instapay',
            'instructions' => 'حوّل على الرقم ده وبعت صورة التحويل', 'is_enabled' => true, 'sort_order' => 1]])->assertOk();

        $options = $this->customer()['payment_options'];
        self::assertSame(['instapay', 'cash_on_delivery'], array_column($options, 'code'));
        self::assertSame('حوّل على الرقم ده وبعت صورة التحويل', $options[0]['instructions'],
            'The customer reads his words unchanged.');
    }

    public function test_an_option_cannot_be_switched_on_without_its_destination(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->patch(['payment_option' => ['code' => 'vodafone_cash', 'destination' => null,
            'instructions' => null, 'is_enabled' => true, 'sort_order' => 2]])->assertStatus(422);

        self::assertSame([], DB::table('payment_options')->where('code', 'vodafone_cash')->where('is_enabled', true)->get()->all());
    }

    public function test_each_operation_needs_its_own_grant(): void
    {
        $this->login([], true);
        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertStatus(403);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            ['HTTP_IF_MATCH' => '"sf-0000000000000000"'])->assertStatus(403);

        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041'], true);
        $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk();
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            $this->ifMatch())->assertStatus(403);
    }

    public function test_the_write_requires_the_current_etag(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'])->assertStatus(428);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', ['refund_policy' => 'x'],
            ['HTTP_IF_MATCH' => '"sf-0000000000000000"'])->assertStatus(412);
        self::assertSame('', DB::table('storefront_texts')->where('key', 'refund_policy')->value('body'));
    }

    public function test_one_patch_carries_one_block(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text',
            ['refund_policy' => 'x', 'payment_option' => ['code' => 'instapay']], $this->ifMatch())->assertStatus(422);
        $this->exchange('PATCH', self::BASE.'/settings/storefront-text', [], $this->ifMatch())->assertStatus(422);
    }

    public function test_the_refund_policy_is_audited(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->patch(['refund_policy' => 'الاسترجاع خلال ١٤ يوم للمنتجات المقفولة'])->assertOk();

        $row = DB::table('audit_events')->where('event_type', 'storefront_text.updated')->first();
        self::assertNotNull($row);
        self::assertSame('refund_policy', $row->subject_type);
        self::assertEquals(['from' => ['length' => 0], 'to' => ['length' => 37]],
            json_decode((string) $row->safe_metadata, true));
    }

    #[Group('smoke')]
    public function test_storefront_text_smoke(): void
    {
        $this->login(['PERM-F03-STOREFRONT-TEXT-READ', 'F14-API-041', 'PERM-F03-STOREFRONT-TEXT-WRITE', 'F14-API-042'], true);
        $this->patch(['payment_option' => ['code' => 'vodafone_cash', 'destination' => '01022322742',
            'instructions' => 'حوّل على المحفظة', 'is_enabled' => true, 'sort_order' => 2]])->assertOk();
        $this->patch(['refund_policy' => 'الاسترجاع خلال ١٤ يوم'])->assertOk();

        $text = $this->customer();
        self::assertSame(['instapay', 'vodafone_cash', 'cash_on_delivery'], array_column($text['payment_options'], 'code'),
            'The options are ordered by sort_order, then id.');
        self::assertSame('الاسترجاع خلال ١٤ يوم', $text['refund_policy']);
    }

    /** @return array<string,mixed> */
    private function customer(): array
    {
        return $this->getJson('/api/v1/checkout/storefront-text')->assertOk()->json('data');
    }

    /** @return array<string,string> */
    private function ifMatch(): array
    {
        $tag = $this->exchange('GET', self::BASE.'/settings/storefront-text')->assertOk()->headers->get('ETag');
        self::assertIsString($tag);
        self::assertNotSame('', $tag);

        return ['HTTP_IF_MATCH' => $tag];
    }

    private function patch(array $body): TestResponse
    {
        return $this->exchange('PATCH', self::BASE.'/settings/storefront-text', $body, $this->ifMatch());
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
