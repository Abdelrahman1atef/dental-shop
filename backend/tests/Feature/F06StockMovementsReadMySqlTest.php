<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * F06-API-003, the movement ledger, against the isolated MySQL 8.4 profile.
 *
 * The rows are synthetic: two SKUs, two lots and four movements whose `occurred_at` order deliberately differs
 * from their id order, so a sort that ignores the requested column cannot pass. Every test runs in its own
 * transaction.
 */
final class F06StockMovementsReadMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic ledger reader phrase 2026';

    private array $cookies = [];

    private string $firstSku = '';

    private string $secondSku = '';

    private string $firstLot = '';

    private string $secondLot = '';

    /** @var array<string,string> movement key => the id it inserted */
    private array $movements = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        config(['app.key' => 'base64:'.base64_encode(str_repeat('l', 32)), 'cache.default' => 'array']);
        DB::beginTransaction();
        $this->fixture();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_the_ledger_returns_the_documented_movement_newest_first(): void
    {
        $this->loginStaff(['PERM-08', 'F06-API-003']);

        $response = $this->exchange('GET', self::BASE.'/stock-movements')->assertOk();
        // Newest first by id, which is the default the contract names.
        self::assertSame([$this->movements['block'], $this->movements['count'], $this->movements['release'],
            $this->movements['receipt']], array_map(fn (array $row): string => $row['id'], $response->json('data')));
        // The DTO's key set exactly, so a field added or dropped fails here rather than in a client decoder.
        self::assertSame(['id', 'lot_id', 'sku_id', 'movement_type', 'released_delta', 'quarantine_delta',
            'blocked_delta', 'source_type', 'source_id', 'occurred_at', 'reason'],
            array_keys($response->json('data.0')));
        $block = $response->json('data.0');
        // The deltas are integer-strings, and a negative one is what proves they are not unsigned.
        self::assertSame('-1', $block['released_delta']);
        self::assertSame('0', $block['quarantine_delta']);
        self::assertSame('1', $block['blocked_delta']);
        self::assertSame($this->firstLot, $block['lot_id']);
        self::assertSame($this->firstSku, $block['sku_id']);
        self::assertSame('2026-12-03T10:00:00.000000Z', $block['occurred_at']);
        self::assertSame('Damaged in the aisle.', $block['reason']);
        $receipt = $response->json('data.3');
        self::assertNull($receipt['reason'], 'A receipt carries no reason, and null is not an empty string.');
        self::assertSame(4, $response->json('pagination.total'));
        self::assertFalse($response->json('pagination.has_more'));
    }

    public function test_the_filters_bound_the_ledger_and_the_row_does_not_name_a_filter_it_lacks(): void
    {
        $this->loginStaff(['PERM-08', 'F06-API-003']);

        $bySku = $this->exchange('GET', self::BASE.'/stock-movements?sku_id='.$this->secondSku)->assertOk();
        self::assertSame([$this->movements['count']], array_map(fn (array $row): string => $row['id'], $bySku->json('data')));

        $byLot = $this->exchange('GET', self::BASE.'/stock-movements?lot_id='.$this->firstLot)->assertOk();
        self::assertSame([$this->movements['block'], $this->movements['release'], $this->movements['receipt']],
            array_map(fn (array $row): string => $row['id'], $byLot->json('data')));

        // Both ends are inclusive: the count on the 2nd is inside a window that starts and ends that day, and
        // the receipt the day before and the block the day after are not.
        $between = $this->exchange('GET', self::BASE.'/stock-movements?from=2026-12-02&to=2026-12-02')->assertOk();
        self::assertSame([$this->movements['count']], array_map(fn (array $row): string => $row['id'], $between->json('data')));
        $window = $this->exchange('GET', self::BASE.'/stock-movements?from=2026-12-01&to=2026-12-03')->assertOk();
        self::assertSame([$this->movements['block'], $this->movements['count'], $this->movements['receipt']],
            array_map(fn (array $row): string => $row['id'], $window->json('data')));

        // The occurred_at order is not the id order, so this proves the requested column is the one used.
        $sorted = $this->exchange('GET', self::BASE.'/stock-movements?sort_by=occurred_at')->assertOk();
        self::assertSame([$this->movements['release'], $this->movements['block'], $this->movements['count'],
            $this->movements['receipt']], array_map(fn (array $row): string => $row['id'], $sorted->json('data')));

        $second = $this->exchange('GET', self::BASE.'/stock-movements?sort_by=occurred_at&per_page=3&page=2')->assertOk();
        self::assertSame([$this->movements['receipt']], array_map(fn (array $row): string => $row['id'], $second->json('data')));
        self::assertSame(2, $second->json('pagination.current_page'));
        self::assertSame(2, $second->json('pagination.last_page'));
        self::assertFalse($second->json('pagination.has_more'));

        // A filter the row does not name is refused rather than ignored.
        $this->exchange('GET', self::BASE.'/stock-movements?bucket=released')->assertStatus(400);
        $this->exchange('GET', self::BASE.'/stock-movements?sku_id=0')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/stock-movements?from=2026-02-30')->assertStatus(422);
        $this->exchange('GET', self::BASE.'/stock-movements?sort_by=reason')->assertStatus(422);
    }

    public function test_a_role_without_the_ledger_code_is_refused_by_the_gate(): void
    {
        $this->loginStaff(['PERM-08']);
        $refusal = $this->exchange('GET', self::BASE.'/stock-movements')->assertForbidden();
        // The grant, not MFA or CSRF: the code is missing and nothing else about the request is wrong.
        self::assertSame('FORBIDDEN', $refusal->json('code'));

        // The source permission alone is not the grant either: F06-API-003 has to be in the role row.
        $this->loginStaff(['PERM-08', 'F06-API-002']);
        $this->exchange('GET', self::BASE.'/stock-movements')->assertForbidden();
    }

    private function fixture(): void
    {
        $now = now();
        $category = DB::table('categories')->insertGetId(['name_ar' => 'فئة', 'name_en' => 'Category',
            'active' => 1, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $sku = fn (): string => (string) DB::table('skus')->insertGetId(['sku_code' => 'SKU-'.Str::upper(Str::random(8)),
            'public_id' => strtoupper(Str::random(26)), 'category_id' => $category, 'name_ar' => 'منتج',
            'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'batch',
            'expiry_required' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->firstSku = $sku();
        $this->secondSku = $sku();
        $lot = fn (string $skuId): string => (string) DB::table('lots')->insertGetId(['created_at' => $now,
            'updated_at' => $now, 'sku_id' => $skuId, 'internal_code' => 'LOT-'.Str::upper(Str::random(8)),
            'blocked' => 0, 'version' => 1]);
        $this->firstLot = $lot($this->firstSku);
        $this->secondLot = $lot($this->secondSku);
        foreach ([[$this->firstSku, $this->firstLot], [$this->secondSku, $this->secondLot]] as [$skuId, $lotId]) {
            DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'lot_id' => $lotId,
                'sku_id' => $skuId, 'released_qty' => 10, 'quarantine_qty' => 0, 'blocked_qty' => 0,
                'reserved_qty' => 0, 'version' => 1]);
        }

        // The ids follow insertion order; the times deliberately do not, so a sort by `occurred_at` differs.
        $this->movements['receipt'] = $this->movement($this->firstSku, $this->firstLot, 'receipt', 0, 5, 0,
            'goods_receipt', '1', '2026-12-01 10:00:00.000000', null);
        $this->movements['release'] = $this->movement($this->firstSku, $this->firstLot, 'qc_release', 5, -5, 0,
            'qc_record', '2', '2026-12-04 10:00:00.000000', 'Passed inspection.');
        $this->movements['count'] = $this->movement($this->secondSku, $this->secondLot, 'count_adjustment', -2, 0, 0,
            'stock_count', '3', '2026-12-02 10:00:00.000000', 'Counted short by two.');
        $this->movements['block'] = $this->movement($this->firstSku, $this->firstLot, 'block', -1, 0, 1,
            'lot_hold_event', '4', '2026-12-03 10:00:00.000000', 'Damaged in the aisle.');
    }

    /** The id of the row it inserted. */
    private function movement(string $skuId, string $lotId, string $type, int $released, int $quarantine,
        int $blocked, string $sourceType, string $sourceId, string $occurredAt, ?string $reason): string
    {
        $now = now();
        $id = (string) DB::table('stock_movements')->insertGetId(['created_at' => $now, 'lot_id' => $lotId,
            'sku_id' => $skuId, 'movement_type' => $type, 'released_delta' => $released,
            'quarantine_delta' => $quarantine, 'blocked_delta' => $blocked, 'source_type' => $sourceType,
            'source_id' => $sourceId, 'operation_key' => 'synthetic-ledger-'.Str::uuid(), 'occurred_at' => $occurredAt,
            'reason' => $reason]);

        return $id;
    }

    /** A staff account holding exactly the codes handed in, signed in with a fresh TOTP step. */
    private function loginStaff(array $permissions): void
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'ledger-reader-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Ledger Reader', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-ledger-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic Ledger Reader', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $staffId, 'role_id' => $roleId,
            'assigned_by' => $staffId, 'assigned_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $secret = random_bytes(20);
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
