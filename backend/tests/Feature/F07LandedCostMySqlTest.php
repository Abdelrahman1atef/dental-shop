<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use Tests\MySqlCatalogSuiteTestCase;

/**
 * F07 landed cost capture (DEP-013) against the isolated MySQL 8.4 profile.
 *
 * The slice records what a document said. These tests hold the boundary: no
 * derived figure is accepted, a correction is single, and the evidence must be
 * staged by the same session that captures the cost.
 */
final class F07LandedCostMySqlTest extends MySqlCatalogSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic landed cost phrase 2026';

    private const WRITE = ['PERM-F07-LANDED-COST-WRITE', 'F07-API-019'];

    private const READ = ['PERM-F07-LANDED-COST-READ', 'F07-API-018'];

    private array $cookies = [];

    /** @var array<string,string> TOTP seeds for accounts this test created */
    private array $secrets = [];

    private string $fixtureAdminId = '';

    private string $receiptLineId = '';

    private string $secondReceiptLineId = '';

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
        $this->fixture();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    public function test_capture_records_a_documented_cost_and_replays_the_original(): void
    {
        $this->login(self::WRITE);
        $evidenceId = $this->stage((string) $this->lastAdminId());
        $key = (string) Str::uuid();

        $created = $this->exchange('POST', self::BASE.'/landed-costs', $this->body($evidenceId),
            ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $created->assertCreated();
        $id = (string) $created->json('data.id');
        self::assertSame($this->receiptLineId, $created->json('data.receipt_line_id'));
        self::assertSame('freight', $created->json('data.cost_type'));
        self::assertSame('1500.00', $created->json('data.amount'));
        self::assertSame('EGP', $created->json('data.currency'));
        self::assertSame($evidenceId, $created->json('data.evidence_id'));
        self::assertNull($created->json('data.original_allocation_id'));
        self::assertSame('/api/v1/admin/landed-costs/'.$id, $created->headers->get('Location'));
        self::assertSame('"v1-landed-cost-'.$id.'-v1"', $created->headers->get('ETag'));

        $stored = DB::table('landed_cost_allocations')->where('id', $id)->first();
        self::assertSame('1500.000000', (string) $stored->amount);
        self::assertSame('consumed', DB::table('procurement_evidence_staging')
            ->where('evidence_id', $evidenceId)->value('state'));

        // The same intent replays the original 201 and body without a second row.
        $replay = $this->exchange('POST', self::BASE.'/landed-costs', $this->body($evidenceId),
            ['HTTP_IDEMPOTENCY_KEY' => $key]);
        $replay->assertCreated();
        self::assertEquals($created->json(), $replay->json());
        self::assertSame(1, DB::table('landed_cost_allocations')->count());

        // A different intent under the same key is a conflict, not a replay.
        $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($evidenceId, ['amount' => '1600.00']), ['HTTP_IDEMPOTENCY_KEY' => $key])
            ->assertStatus(409);
        self::assertSame(1, DB::table('landed_cost_allocations')->count());
    }

    public function test_a_derived_figure_is_refused_and_leaves_the_evidence_untouched(): void
    {
        $this->login(self::WRITE);
        $evidenceId = $this->stage((string) $this->lastAdminId());

        $refused = $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($evidenceId, ['allocated_amount' => '150.00']), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        // No derivation path exists in this slice, so the contract's 409 for an
        // unapproved formula is never reached; the body is a validation refusal.
        $refused->assertStatus(422);

        // Nothing was written and the staged document is still available.
        self::assertSame(0, DB::table('landed_cost_allocations')->count());
        self::assertSame('staged', DB::table('procurement_evidence_staging')
            ->where('evidence_id', $evidenceId)->value('state'));

        // A currency the design has not approved is a validation refusal, not a silent default.
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body($evidenceId, ['currency' => 'USD']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);

        // An unknown key is refused rather than ignored.
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body($evidenceId, ['note' => 'x']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(422);
    }

    public function test_a_correction_is_single_and_chained_corrections_are_refused(): void
    {
        $this->login(self::WRITE);
        $original = $this->capture($this->stage((string) $this->lastAdminId()));

        $correction = $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($this->stage((string) $this->lastAdminId()), ['original_allocation_id' => $original, 'amount' => '1450.00']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $correction->assertCreated();
        self::assertSame($original, $correction->json('data.original_allocation_id'));

        $second = $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($this->stage((string) $this->lastAdminId()), ['original_allocation_id' => $original, 'amount' => '1400.00']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $second->assertStatus(409);
        self::assertSame('CORRECTION_EXISTS', $second->json('code'));

        $chained = $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($this->stage((string) $this->lastAdminId()),
                ['original_allocation_id' => (string) $correction->json('data.id'), 'amount' => '1390.00']),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $chained->assertStatus(409);
        self::assertSame('CORRECTION_CHAIN_REFUSED', $chained->json('code'));
        self::assertSame(2, DB::table('landed_cost_allocations')->count());

        // The composite key, not the service, is what makes a cross-line correction
        // impossible: the parent can only resolve to a row carrying the same line.
        $crossLineRefused = false;
        try {
            DB::table('landed_cost_allocations')->insert([
                'created_at' => now(), 'receipt_line_id' => $this->secondReceiptLineId,
                'original_allocation_id' => $original, 'cost_type' => 'freight', 'amount' => '1.00',
                'currency' => 'EGP', 'allocation_basis' => 'Cross-line attempt',
                'evidence_id' => $this->stage((string) $this->lastAdminId()),
                'created_by' => (string) $this->lastAdminId(), 'operation_key' => 'test:'.Str::uuid(),
            ]);
        } catch (QueryException) {
            $crossLineRefused = true;
        }
        self::assertTrue($crossLineRefused, 'The composite key must refuse a cross-line correction.');
        self::assertSame(2, DB::table('landed_cost_allocations')->count());
    }

    public function test_evidence_must_be_staged_by_the_same_session_and_still_be_live(): void
    {
        $this->login(self::WRITE);
        $otherSession = $this->stage((string) $this->lastAdminId(), 'landed_cost_document', random_bytes(32));
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body($otherSession),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(404);

        $expired = $this->stage((string) $this->lastAdminId(), 'landed_cost_document', null, true);
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body($expired),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(404);

        // A document staged under another type cannot stand in for a landed cost.
        $wrongType = $this->stage((string) $this->lastAdminId(), 'quote_terms');
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body($wrongType),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(404);

        self::assertSame(0, DB::table('landed_cost_allocations')->count());
    }

    public function test_the_list_is_scoped_by_permission_and_filters(): void
    {
        $this->login(self::WRITE);
        $id = $this->capture($this->stage((string) $this->lastAdminId()));

        $this->exchange('GET', self::BASE.'/landed-costs')->assertStatus(403);

        $this->login(self::READ);
        $listed = $this->exchange('GET', self::BASE.'/landed-costs?sort_by=id&per_page=10');
        $listed->assertOk();
        self::assertSame(1, $listed->json('pagination.total'));
        self::assertSame($id, $listed->json('data.0.id'));

        $this->exchange('GET', self::BASE.'/landed-costs?receipt_line_id='.$this->receiptLineId)->assertOk()
            ->assertJsonPath('pagination.total', 1);
        // S02 line 409 approves only {receipt_line_id?, sort_by?}: anything else is refused.
        $this->exchange('GET', self::BASE.'/landed-costs?unknown=1')->assertStatus(400);
        $this->exchange('GET', self::BASE.'/landed-costs?cost_type=freight')->assertStatus(400);
        $this->exchange('GET', self::BASE.'/landed-costs?sort_by=created_at')->assertStatus(422);
    }

    public function test_a_read_grant_projects_the_list_and_never_the_write(): void
    {
        // The operation lists are hard-coded in AdminIdentity; a read operation that
        // falls into the write branch silently empties the read projection.
        $this->login(self::READ);
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame(['F07-API-018'],
            $me->json('data.purchasing_access.landed_cost_access.read_operations'));
        self::assertSame([], $me->json('data.purchasing_access.landed_cost_access.write_operations'));

        $this->exchange('POST', self::BASE.'/landed-costs',
            $this->body($this->stage((string) $this->lastAdminId())),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403);
    }

    public function test_both_landed_cost_operations_demand_a_current_mfa_proof(): void
    {
        // Both operations carry the S02 F flag, so the finance list in
        // PurchasingAuthorization has to name them. The account is a non-owner staff
        // user with no MFA initialized, which is a supported state, so the proof
        // requirement can only come from that list and not from the user's own flag.
        $this->login(array_merge(self::WRITE, self::READ));
        DB::table('admin_users')->where('id', (string) $this->lastAdminId())->update(['mfa_initialized_at' => null]);
        DB::table('admin_sessions')->whereNull('revoked_at')->update(['mfa_verified_at' => null]);

        // The projection's own finance list decides whether the panel is offered at all.
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        self::assertSame([], $me->json('data.purchasing_access.landed_cost_access.read_operations'));
        self::assertSame([], $me->json('data.purchasing_access.landed_cost_access.write_operations'));

        $this->exchange('GET', self::BASE.'/landed-costs')->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        $this->exchange('POST', self::BASE.'/landed-costs', $this->body('1'),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(403)
            ->assertJsonPath('code', 'MFA_REQUIRED');
        self::assertSame(0, DB::table('landed_cost_allocations')->count());
    }

    #[Group('smoke')]
    public function test_stage4_landed_cost_capture_smoke(): void
    {
        // One pass over the whole slice: stage the document, capture the cost,
        // correct it once, and read both rows back.
        $this->login(self::WRITE);
        $adminId = (string) $this->lastAdminId();
        $first = $this->capture($this->stage($adminId));
        $corrected = $this->capture($this->stage($adminId),
            ['original_allocation_id' => $first, 'amount' => '1499.50', 'cost_type' => 'customs']);

        $this->login(self::READ);
        $listed = $this->exchange('GET', self::BASE.'/landed-costs?sort_by=id&sort_direction=asc');
        $listed->assertOk();
        self::assertSame(2, $listed->json('pagination.total'));
        self::assertSame($first, $listed->json('data.0.id'));
        self::assertSame('1500.00', $listed->json('data.0.amount'));
        self::assertSame('1499.50', $listed->json('data.1.amount'));
        self::assertSame($first, $listed->json('data.1.original_allocation_id'));
    }

    private function capture(string $evidenceId, array $overrides = []): string
    {
        $created = $this->exchange('POST', self::BASE.'/landed-costs', $this->body($evidenceId, $overrides),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $created->assertCreated();

        return (string) $created->json('data.id');
    }

    private function body(string $evidenceId, array $overrides = []): array
    {
        return $overrides + ['receipt_line_id' => $this->receiptLineId, 'cost_type' => 'freight',
            'amount' => '1500.00',
            'allocation_basis' => 'Freight invoice total for this receipt', 'evidence_id' => $evidenceId];
    }

    private function stage(string $adminId, string $type = 'landed_cost_document', ?string $binding = null,
        bool $expired = false): string
    {
        $now = now();
        $createdAt = $expired ? $now->copy()->subHours(2) : $now;
        $evidenceId = (string) DB::table('document_evidence')->insertGetId([
            'created_at' => $now, 'storage_key' => 'evidence/'.Str::uuid().'.pdf',
            'sha256' => hash('sha256', Str::uuid()->toString()), 'mime_type' => 'application/pdf',
            'byte_size' => 2048, 'document_type' => $type, 'original_name' => 'freight-invoice.pdf',
            'provided_by_admin_id' => $adminId, 'source_label' => 'Synthetic freight invoice',
        ]);
        $session = DB::table('admin_sessions')->where('admin_user_id', $adminId)->whereNull('revoked_at')
            ->where('stage', 'active')->orderByDesc('issued_at')->first();
        DB::table('procurement_evidence_staging')->insert([
            'created_at' => $createdAt, 'evidence_id' => $evidenceId, 'handle_hash' => random_bytes(32),
            'actor_admin_id' => $adminId, 'session_binding' => $binding ?? $session->handle_hash,
            'document_type' => $type,
            'expires_at' => $expired ? $now->copy()->subHour() : $now->copy()->addMinutes(30),
            'state' => 'staged', 'consumed_at' => null,
        ]);

        return $evidenceId;
    }

    private function lastAdminId(): string
    {
        return (string) DB::table('admin_sessions')->whereNull('revoked_at')->whereNotNull('admin_user_id')
            ->orderByDesc('issued_at')->value('admin_user_id');
    }

    private function fixture(): void
    {
        $now = now();
        $this->fixtureAdminId = (string) DB::table('admin_users')->insertGetId([
            'username' => 'fixture-receiver-'.Str::lower(Str::random(8)), 'display_name' => 'Fixture Receiver',
            'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID), 'status' => 'active', 'version' => 1,
            'auth_version' => 1, 'mfa_initialized_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $categoryId = DB::table('categories')->insertGetId(['name_ar' => 'فئة', 'name_en' => 'Category',
            'active' => 1, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $skuId = DB::table('skus')->insertGetId(['sku_code' => 'SKU-'.Str::upper(Str::random(8)),
            'public_id' => strtoupper(Str::random(26)), 'category_id' => $categoryId, 'name_ar' => 'منتج',
            'name_en' => 'Product', 'pack_variant' => 'box', 'tracking_mode' => 'batch',
            'expiry_required' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $lotId = DB::table('lots')->insertGetId(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $skuId,
            'internal_code' => 'LOT-'.Str::upper(Str::random(8)), 'blocked' => 0, 'version' => 1]);
        $distributorId = DB::table('distributors')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'legal_name' => 'Synthetic Distributor', 'status' => 'approved', 'version' => 1]);
        $poId = DB::table('purchase_orders')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'po_number' => 'PO-'.Str::upper(Str::random(8)), 'distributor_id' => $distributorId,
            // A draft PO carries no approval or commitment requirements; the landed
            // cost slice never reads the PO status, only the receipt line.
            'status' => 'draft', 'created_by' => $this->fixtureAdminId, 'currency' => 'EGP', 'version' => 1]);
        $poLineId = DB::table('purchase_order_lines')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'purchase_order_id' => $poId, 'sku_id' => $skuId, 'ordered_qty' => 10, 'unit_cost' => '100.000000']);
        $receiptDocumentId = DB::table('document_evidence')->insertGetId(['created_at' => $now,
            'storage_key' => 'evidence/'.Str::uuid().'.pdf', 'sha256' => hash('sha256', Str::uuid()->toString()),
            'mime_type' => 'application/pdf', 'byte_size' => 1024, 'document_type' => 'receipt_source_document',
            'provided_by_admin_id' => $this->fixtureAdminId]);
        $receiptId = DB::table('goods_receipts')->insertGetId(['created_at' => $now, 'updated_at' => $now,
            'receipt_number' => 'GRN-'.Str::upper(Str::random(8)), 'purchase_order_id' => $poId,
            'source_document_id' => $receiptDocumentId, 'received_by' => $this->fixtureAdminId,
            'received_at' => $now, 'status' => 'completed', 'version' => 1]);
        $this->receiptLineId = (string) DB::table('receipt_lines')->insertGetId(['created_at' => $now,
            'updated_at' => $now, 'goods_receipt_id' => $receiptId, 'po_line_id' => $poLineId, 'lot_id' => $lotId,
            'received_qty' => 10, 'unit_cost' => '100.000000', 'accepted_qty' => 10, 'rejected_qty' => 0]);
        $secondLotId = DB::table('lots')->insertGetId(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $skuId,
            'internal_code' => 'LOT-'.Str::upper(Str::random(8)), 'blocked' => 0, 'version' => 1]);
        $this->secondReceiptLineId = (string) DB::table('receipt_lines')->insertGetId(['created_at' => $now,
            'updated_at' => $now, 'goods_receipt_id' => $receiptId, 'po_line_id' => $poLineId, 'lot_id' => $secondLotId,
            'received_qty' => 5, 'unit_cost' => '100.000000', 'accepted_qty' => 5, 'rejected_qty' => 0]);
    }

    private function login(array $permissions): string
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'cost-maker-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic Cost Maker', 'password_hash' => password_hash(self::PASSWORD, PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-cost-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic Cost Maker', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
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
