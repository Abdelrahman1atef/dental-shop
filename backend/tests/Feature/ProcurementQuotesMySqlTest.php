<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\PurchaseOrderRevisionService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\MySqlSuiteTestCase;

final class ProcurementQuotesMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic procurement phrase 2026';

    private array $cookies = [];

    private ?string $ownerId = null;

    private array $distributorIds = [];

    private array $skuIds = [];

    private array $categoryIds = [];

    public function test_po_revision_canonicalizer_matches_approved_v2_vector(): void
    {
        $source = file_get_contents(base_path('../docs/development/F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md'));
        self::assertIsString($source);
        self::assertSame(1, preg_match('/### Corrected version-2 fixture bytes.*?```json\R(.*?)\R```/s', $source, $match));
        $bytes = $match[1];
        self::assertSame(999, strlen($bytes));
        self::assertSame('83bbd846b824ac9a1f2a10b643ea1405b5ce5425d2310a12961f734b5e697796', hash('sha256', $bytes));
        $fixture = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        $method = new \ReflectionMethod(PurchaseOrderRevisionService::class, 'canonicalRevision');
        self::assertSame($bytes, $method->invoke(app(PurchaseOrderRevisionService::class), $fixture));
    }

    public function test_class_a_distributor_read_does_not_inherit_finance_mfa_requirement(): void
    {
        $this->loginStaff(['PERM-05', 'F07-API-001']);
        DB::table('admin_users')->where('id', $this->staffIds[0])->update(['mfa_initialized_at' => null]);

        $this->exchange('GET', self::BASE.'/distributors')->assertOk();
    }

    private array $staffIds = [];

    private array $staffRoleIds = [];

    private string $storageRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicitly verified isolated MySQL 8.4 test profile.');
        }
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        $this->assertSame('dental_test', config('database.connections.mysql.username'));
        $this->assertFalse((bool) config('admin_identity.owner_preview'));
        $this->assertSame(0, DB::table('admin_owner_bootstrap')->count());
        $storageParent = (string) getenv('PROCUREMENT_TEST_PRIVATE_ROOT');
        $this->assertNotSame('', $storageParent, 'Private test storage must be outside the repository.');
        $this->storageRoot = $storageParent.DIRECTORY_SEPARATOR.Str::uuid();
        $this->assertStringNotContainsString(DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR,
            $this->storageRoot.DIRECTORY_SEPARATOR);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32)), 'cache.default' => 'array',
            'catalog_evidence.synthetic_scanner_enabled' => true, 'catalog_evidence.synthetic_scanner_outcome' => 'clean',
            'filesystems.disks.catalog_private.root' => $this->storageRoot]);
        Storage::forgetDisk('catalog_private');
        $this->loginOwner();
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        $codes = array_values(array_unique(array_merge($codes, [
            'PERM-05', 'F07-API-001', 'F07-API-002', 'F07-API-003', 'F07-API-004',
            'F07-API-006', 'F07-API-007', 'F07-API-008', 'F07-API-009',
            'PERM-06', 'PERM-07', 'F07-API-010', 'F07-API-011', 'F07-API-012', 'F07-API-013',
            'F07-API-014', 'F07-API-015', 'F07-API-016', 'F07-API-017', 'F14-API-016', 'F14-API-017',
            'F14-API-034', 'F14-API-035', 'F14-API-036',
        ])));
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR)]);
    }

    protected function tearDown(): void
    {
        if ($this->ownerId !== null && isset($this->app)) {
            DB::transaction(function (): void {
                $poIds = DB::table('purchase_orders')->whereIn('created_by', array_merge([$this->ownerId], $this->staffIds))->pluck('id');
                if ($poIds->isNotEmpty()) {
                    $receiptIds = DB::table('goods_receipts')->whereIn('purchase_order_id', $poIds)->pluck('id');
                    if ($receiptIds->isNotEmpty()) {
                        $receiptLineIds = DB::table('receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->pluck('id');
                        $lotIds = DB::table('receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->pluck('lot_id');
                        DB::table('audit_events')->where('subject_type', 'goods_receipt')->whereIn('subject_id', $receiptIds)->delete();
                        DB::table('lot_active_holds')->whereIn('goods_receipt_id', $receiptIds)->delete();
                        // An unblock event references the block it lifts, so it is deleted first: one DELETE cannot
                        // remove a row another row in the same statement still points at.
                        DB::table('lot_hold_events')->whereIn('goods_receipt_id', $receiptIds)->where('action', 'unblock')->delete();
                        DB::table('lot_hold_events')->whereIn('goods_receipt_id', $receiptIds)->delete();
                        DB::table('qc_records')->whereIn('receipt_line_id', $receiptLineIds)->delete();
                        DB::table('stock_movements')->whereIn('lot_id', $lotIds)->delete();
                        DB::table('stock_movements')->whereIn('sku_id', $this->skuIds)->whereNull('lot_id')->delete();
                        DB::table('stock_balances')->whereIn('sku_id', $this->skuIds)->whereNull('lot_id')->delete();
                        DB::table('stock_balances')->whereIn('lot_id', $lotIds)->delete();
                        DB::table('receipt_pricing_costs')->whereIn('receipt_line_id', $receiptLineIds)->delete();
                        DB::table('receipt_lines')->whereIn('goods_receipt_id', $receiptIds)->delete();
                        DB::table('goods_receipts')->whereIn('id', $receiptIds)->delete();
                        DB::table('lots')->whereIn('id', $lotIds)->delete();
                    }
                    DB::table('audit_events')->where('subject_type', 'purchase_order')->whereIn('subject_id', $poIds)->delete();
                    DB::table('purchase_order_line_evidence_history')->whereIn('purchase_order_id', $poIds)->delete();
                    DB::table('purchase_order_revisions')->whereIn('purchase_order_id', $poIds)->delete();
                    DB::table('purchase_order_lines')->whereIn('purchase_order_id', $poIds)->delete();
                    DB::table('purchase_orders')->whereIn('id', $poIds)->update([
                        'status' => 'draft', 'owner_approval_id' => null, 'committed_at' => null, 'commitment_evidence_id' => null,
                    ]);
                    DB::table('approvals')->where('subject_type', 'purchase_order')->whereIn('subject_id', $poIds)->delete();
                    DB::table('purchase_orders')->whereIn('id', $poIds)->delete();
                }
                $quoteIds = DB::table('distributor_quotes')->whereIn('distributor_id', $this->distributorIds)->pluck('id');
                if ($quoteIds->isNotEmpty()) {
                    DB::table('audit_events')->where('subject_type', 'distributor_quote')->whereIn('subject_id', $quoteIds)->delete();
                }
                DB::table('distributor_quotes')->whereIn('distributor_id', $this->distributorIds)->delete();
                DB::table('distributors')->whereIn('id', $this->distributorIds)->delete();
                DB::table('procurement_evidence_staging')->where('actor_admin_id', $this->ownerId)->delete();
                if ($this->staffIds !== []) {
                    DB::table('procurement_evidence_staging')->whereIn('actor_admin_id', $this->staffIds)->delete();
                }
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->ownerId)
                    ->whereIn('operation', ['F07-API-003', 'F07-API-008', 'F07-API-012', 'F07-API-013',
                        'F07-API-014', 'F07-API-015', 'F07-API-016', 'F07-API-017', 'F14-API-034', 'F02-API-031', 'F02-API-032'])->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->delete();
                if ($this->staffIds !== []) {
                    DB::table('audit_events')->whereIn('actor_admin_id', $this->staffIds)->delete();
                    DB::table('document_evidence')->whereIn('provided_by_admin_id', $this->staffIds)->delete();
                    DB::table('idempotency_records')->whereIn('actor_scope', array_map(fn ($id) => 'admin:'.$id, $this->staffIds))->delete();
                    DB::table('admin_sessions')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_security_proofs')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('auth_factors')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_identity_replays')->whereIn('actor_id', $this->staffIds)->delete();
                    DB::table('admin_role_assignments')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_roles')->whereIn('id', $this->staffRoleIds)->delete();
                    DB::table('admin_users')->whereIn('id', $this->staffIds)->delete();
                }
                DB::table('document_evidence')->where('provided_by_admin_id', $this->ownerId)->delete();
                DB::table('skus')->whereIn('id', $this->skuIds)->delete();
                DB::table('categories')->whereIn('id', $this->categoryIds)->delete();
                DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_security_proofs')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('auth_factors')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_identity_replays')->where('actor_id', $this->ownerId)->delete();
                DB::table('admin_owner_bootstrap')->where('owner_id', $this->ownerId)->delete();
                DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_roles')->where('code', 'owner')->delete();
                DB::table('admin_users')->where('id', $this->ownerId)->delete();
            });
        }
        if ($this->storageRoot !== '' && is_dir($this->storageRoot)) {
            $this->removeTree($this->storageRoot);
        }
        parent::tearDown();
    }

    public function test_staged_quote_evidence_is_typed_private_immutable_and_comparison_is_explicitly_unknown(): void
    {
        $distributorId = $this->distributor();
        $sku = $this->sku();
        $this->assertSame('pending', DB::table('distributors')->where('id', $distributorId)->value('status'));

        $bytes = self::validPdf();
        $key = (string) Str::uuid();
        $upload = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'quote_terms'], UploadedFile::fake()->createWithContent('synthetic.pdf', $bytes),
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertCreated();
        $evidenceId = (string) $upload->json('data.id');
        $handle = (string) $upload->json('data.staging_handle');
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9_-]{43}\z/', $handle);
        $this->assertSame(hash('sha256', $handle, true), DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('handle_hash'));
        $this->assertSame('quote_terms', $upload->json('data.document_type'));
        $this->assertMatchesRegularExpression('/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\\.[0-9]{6}Z\\z/',
            (string) $upload->json('data.expires_at'));
        $this->assertSame((string) strlen($bytes), $upload->json('data.byte_size'));
        $this->assertArrayNotHasKey('storage_key', $upload->json('data'));
        $this->assertSame(1, DB::table('document_evidence')->where('id', $evidenceId)->count());

        $meta = $this->exchange('GET', self::BASE.'/procurement-evidence/staging/'.$handle)->assertOk();
        $this->assertSame(hash('sha256', $bytes), $meta->json('data.sha256'));
        $this->assertMatchesRegularExpression('/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\\.[0-9]{6}Z\\z/',
            (string) $meta->json('data.expires_at'));
        $replay = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'quote_terms'], UploadedFile::fake()->createWithContent('renamed.pdf', $bytes),
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertCreated();
        $this->assertSame($evidenceId, (string) $replay->json('data.id'));
        $this->assertNull($replay->json('data.staging_handle'));
        $this->assertSame('staged', $replay->json('data.state'));
        $this->assertArrayNotHasKey('original_name', $replay->json('data'));
        $this->assertCount(1, Storage::disk('catalog_private')->allFiles('evidence'));

        $quoteKey = (string) Str::uuid();
        $quoteBody = ['distributor_id' => $distributorId, 'sku_id' => $sku,
            'unit_cost' => '123456789012.340001', 'quote_date' => '2026-12-08',
            'valid_until' => null, 'terms_document_id' => $evidenceId, 'quality_document_id' => null,
            'pack_basis' => 'box of 10'];
        $created = $this->exchange('POST', self::BASE.'/distributor-quotes', $quoteBody,
            ['HTTP_IDEMPOTENCY_KEY' => $quoteKey]);
        $this->assertSame(201, $created->status(), 'Quote creation response: '.$created->getContent());
        $quoteId = (string) $created->json('data.id');
        $this->assertSame('123456789012.340001', $created->json('data.unit_cost'));
        $this->assertSame('EGP', $created->json('data.currency'));
        $this->assertSame($sku, $created->json('data.sku_id'));
        $this->assertSame($evidenceId, (string) $created->json('data.terms_document_id'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame('pending', DB::table('distributors')->where('id', $distributorId)->value('status'));
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.quote_recorded')
            ->where('subject_id', $quoteId)->count());

        $list = $this->exchange('GET', self::BASE.'/distributor-quotes?sort_by=unit_cost&sort_direction=desc&page=1&per_page=1')
            ->assertOk();
        $this->assertSame('1', (string) $list->json('pagination.current_page'));
        $this->assertSame(1, $list->json('pagination.per_page'));
        $this->assertSame($quoteId, (string) $list->json('data.0.id'));
        $auditBeforeDetail = DB::table('audit_events')->where('event_type', 'purchasing.quote_recorded')
            ->where('subject_id', $quoteId)->count();
        $this->exchange('GET', self::BASE.'/distributor-quotes/'.$quoteId)->assertOk()
            ->assertJsonPath('data.unit_cost', '123456789012.340001');
        $this->assertSame($auditBeforeDetail, DB::table('audit_events')->where('event_type', 'purchasing.quote_recorded')
            ->where('subject_id', $quoteId)->count());
        $compare = $this->exchange('GET', self::BASE.'/distributor-quotes/compare?sku_id='.$sku.'&page=1&per_page=1')->assertOk();
        $this->assertSame('unknown', $compare->json('data.0.comparison_status'));
        $this->assertSame('criteria_unapproved', $compare->json('data.0.comparison_reason'));
        $ownerCookies = $this->cookies;
        $this->cookies = [];
        $this->exchange('GET', self::BASE.'/procurement-evidence/999999999999/content')->assertUnauthorized();
        $this->cookies = $ownerCookies;
        $download = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk();
        $this->assertSame($bytes, $download->getContent());
        $download->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/i', (string) $download->headers->get('X-Request-ID'));
        $this->assertSame('attachment; filename="evidence.pdf"', $download->headers->get('Content-Disposition'));
        $this->assertEqualsCanonicalizing(['private', 'no-store'],
            array_map('trim', explode(',', (string) $download->headers->get('Cache-Control'))));
        $this->travel(13)->hours();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'procurement-owner', 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $cipher = DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext');
        $secret = base64_decode(Crypt::decryptString($cipher));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($secret)])->assertOk();
        $this->assertTrue(now()->toDateTimeString() > (string) DB::table('procurement_evidence_staging')
            ->where('evidence_id', $evidenceId)->value('expires_at'));
        $this->exchange('GET', self::BASE.'/procurement-evidence/staging/'.$handle)->assertNotFound();
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertNotFound();
        $this->assertCount(1, Storage::disk('catalog_private')->allFiles('evidence'));
    }

    public function test_quote_contract_rejects_unknown_fields_unapproved_review_and_unauthorized_evidence(): void
    {
        $this->multipart('POST', self::BASE.'/procurement-evidence/staging?unexpected=1',
            ['document_type' => 'quote_terms'], UploadedFile::fake()->createWithContent('ignored.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertBadRequest();
        $distributorId = $this->distributor();
        $sku = $this->sku();
        $body = ['distributor_id' => $distributorId, 'sku_id' => $sku, 'unit_cost' => '1.000000',
            'quote_date' => '2026-12-08', 'pack_basis' => 'single', 'currency' => 'USD'];
        $this->exchange('POST', self::BASE.'/distributor-quotes', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame(0, DB::table('distributor_quotes')->count());
        $this->exchange('POST', self::BASE.'/distributors/'.$distributorId.'/review', ['decision' => 'approved'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertNotFound();
        $this->exchange('GET', self::BASE.'/distributor-quotes?unexpected=1')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/distributor-quotes?sort_direction=sideways')->assertUnprocessable();
        $this->assertSame(0, DB::table('distributor_quotes')->count());

        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('terms.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = array_values(array_diff(json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR), ['F14-API-034']));
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR)]);
        $body = ['distributor_id' => $distributorId, 'sku_id' => $sku, 'unit_cost' => '1.000000',
            'quote_date' => '2026-12-08', 'pack_basis' => 'single', 'terms_document_id' => (string) $stage->json('data.id')];
        $this->exchange('POST', self::BASE.'/distributor-quotes', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, DB::table('distributor_quotes')->count());
    }

    public function test_distributor_terms_binding_is_atomic_and_same_id_patch_is_noop(): void
    {
        $uploaded = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'distributor_terms'], UploadedFile::fake()->createWithContent('terms.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $uploaded->json('data.id');
        $created = $this->exchange('POST', self::BASE.'/distributors',
            ['legal_name' => 'Synthetic terms distributor', 'terms_document_id' => $evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $this->distributorIds[] = $id;
        $this->assertSame($evidenceId, (string) DB::table('distributors')->where('id', $id)->value('terms_document_id'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->exchange('GET', self::BASE.'/distributors/'.$id)->assertOk()->assertJsonPath('data.terms_document_id', $evidenceId);
        $version = DB::table('distributors')->where('id', $id)->value('version');
        $same = $this->exchange('PATCH', self::BASE.'/distributors/'.$id, ['terms_document_id' => $evidenceId],
            ['HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $this->assertSame((string) $version, (string) $same->json('data.version'));
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk()
            ->assertContent(self::validPdf());
    }

    public function test_quote_rejects_duplicate_evidence_reference_before_consumption(): void
    {
        $distributorId = $this->distributor();
        $sku = $this->sku();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_quality'],
            UploadedFile::fake()->createWithContent('quality.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $stage->json('data.id');
        $this->exchange('POST', self::BASE.'/distributor-quotes', ['distributor_id' => $distributorId, 'sku_id' => $sku,
            'unit_cost' => '1.000000', 'quote_date' => '2026-12-09', 'pack_basis' => 'single',
            'terms_document_id' => $id, 'quality_document_id' => $id],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame(0, DB::table('distributor_quotes')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $id)->value('state'));
    }

    public function test_quote_evidence_fields_require_distinct_matching_typed_stages(): void
    {
        $distributorId = $this->distributor();
        $sku = $this->sku();
        $terms = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('terms.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $quality = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_quality'],
            UploadedFile::fake()->createWithContent('quality.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $termsId = (string) $terms->json('data.id');
        $qualityId = (string) $quality->json('data.id');
        $base = ['distributor_id' => $distributorId, 'sku_id' => $sku, 'unit_cost' => '3.000001',
            'quote_date' => '2026-12-09', 'pack_basis' => 'single'];
        $this->exchange('POST', self::BASE.'/distributor-quotes', $base + [
            'terms_document_id' => $qualityId, 'quality_document_id' => $termsId,
        ], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertNotFound();
        $this->exchange('POST', self::BASE.'/distributor-quotes', $base + [
            'terms_document_id' => $termsId, 'quality_document_id' => '9999999999999999999',
        ], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame(2, DB::table('procurement_evidence_staging')->whereIn('evidence_id', [$termsId, $qualityId])
            ->where('state', 'staged')->count());
        $this->exchange('POST', self::BASE.'/distributor-quotes', $base + [
            'terms_document_id' => $termsId, 'quality_document_id' => $qualityId,
        ], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->assertSame(2, DB::table('procurement_evidence_staging')->whereIn('evidence_id', [$termsId, $qualityId])
            ->where('state', 'consumed')->count());
    }

    public function test_purchase_order_create_list_detail_and_draft_patch_use_canonical_contract(): void
    {
        $distributor = $this->distributor();
        $sku = $this->sku();
        $body = ['distributor_id' => $distributor, 'currency' => 'USD', 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 2, 'unit_cost' => '12.340000',
        ]]];
        $this->exchange('POST', self::BASE.'/purchase-orders', $body,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame(0, DB::table('purchase_orders')->count());

        unset($body['currency']);
        $createKey = (string) Str::uuid();
        $created = $this->exchange('POST', self::BASE.'/purchase-orders', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $createKey]);
        $created->assertCreated()->assertHeader('Location')->assertHeader('ETag')
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.currency', 'EGP')
            ->assertJsonPath('data.items.0.unit_cost', '12.340000')->assertJsonPath('data.items.0.received_qty', 0);
        $id = (string) $created->json('data.id');
        $this->assertMatchesRegularExpression('/\APO-[A-Z0-9]{24}\z/', $created->json('data.po_number'));
        $this->assertSame(1, DB::table('purchase_orders')->where('id', $id)->where('owner_authored', 1)->count());
        $replay = $this->exchange('POST', self::BASE.'/purchase-orders', $body,
            ['HTTP_IDEMPOTENCY_KEY' => $createKey])->assertCreated();
        $this->assertSame($id, (string) $replay->json('data.id'));
        $this->assertSame($created->headers->get('ETag'), $replay->headers->get('ETag'));
        $changedIntent = $body;
        $changedIntent['items'][0]['ordered_qty'] = 3;
        $this->exchange('POST', self::BASE.'/purchase-orders', $changedIntent,
            ['HTTP_IDEMPOTENCY_KEY' => $createKey])->assertStatus(409);
        $this->assertSame(1, DB::table('purchase_orders')->where('id', $id)->count());

        $listed = $this->exchange('GET', self::BASE.'/purchase-orders?sort_by=id&page=1&per_page=1')->assertOk();
        $this->assertSame($id, (string) $listed->json('data.0.id'));
        $this->assertSame('1', (string) $listed->json('pagination.current_page'));
        $this->exchange('GET', self::BASE.'/purchase-orders/'.$id)->assertOk()
            ->assertHeader('ETag', $created->headers->get('ETag'));

        $auditBeforeNoop = DB::table('audit_events')->where('subject_type', 'purchase_order')->where('subject_id', $id)->count();
        $noop = $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id,
            ['items' => [['sku_id' => $sku, 'ordered_qty' => 2, 'unit_cost' => '12.340000']]],
            ['HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertOk();
        $this->assertSame($created->headers->get('ETag'), $noop->headers->get('ETag'));
        $this->assertSame($auditBeforeNoop, DB::table('audit_events')->where('subject_type', 'purchase_order')->where('subject_id', $id)->count());

        $patchBody = ['items' => [['sku_id' => $sku, 'ordered_qty' => 3, 'unit_cost' => '12.340001']]];
        $updated = $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id, $patchBody,
            ['HTTP_IF_MATCH' => $created->headers->get('ETag')]);
        $updated->assertOk()->assertHeader('ETag')->assertJsonPath('data.items.0.ordered_qty', 3)
            ->assertJsonPath('data.items.0.unit_cost', '12.340001');
        $second = $this->exchange('POST', self::BASE.'/purchase-orders', ['distributor_id' => $distributor, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 1, 'unit_cost' => '4.000000',
        ]]], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $descending = $this->exchange('GET', self::BASE.'/purchase-orders?sort_by=id&sort_direction=desc&page=1&per_page=20')->assertOk();
        $ascending = $this->exchange('GET', self::BASE.'/purchase-orders?sort_by=id&sort_direction=asc&page=1&per_page=20')->assertOk();
        $this->assertSame((string) $second->json('data.id'), (string) $descending->json('data.0.id'));
        $this->assertSame((string) $created->json('data.id'), (string) $ascending->json('data.0.id'));
        $this->assertArrayNotHasKey('commitment_evidence_id', $descending->json('data.0'));
        $this->exchange('GET', self::BASE.'/purchase-orders?sort_direction=sideways')->assertUnprocessable();
        $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id, $patchBody,
            ['HTTP_IF_MATCH' => $created->headers->get('ETag')])->assertStatus(412);
        $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id, ['currency' => 'USD'],
            ['HTTP_IF_MATCH' => $updated->headers->get('ETag')])->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/purchase-orders?unexpected=1')->assertBadRequest();
        $this->exchange('GET', self::BASE.'/purchase-orders/999999999999999999999')->assertUnprocessable();
    }

    public function test_purchase_order_submission_rejection_resubmission_preserves_revisions_and_checks_owner_self_approval_grant(): void
    {
        $distributor = $this->distributor();
        DB::table('distributors')->where('id', $distributor)->update(['status' => 'approved']); // isolated approved source fixture
        $sku = $this->sku();
        $proof = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'po_line_source'],
            UploadedFile::fake()->createWithContent('source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $proof->json('data.id');
        $poInput = ['distributor_id' => $distributor, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 2, 'unit_cost' => '12.340000', 'source_document_id' => $evidenceId,
        ]]];
        $failedKey = (string) Str::uuid();
        $failAudit = false;
        DB::connection()->beforeExecuting(static function (string $query) use (&$failAudit): void {
            if ($failAudit && str_contains(strtolower($query), 'insert into `audit_events`')) {
                $failAudit = false;
                throw new \RuntimeException('Synthetic PO audit fault');
            }
        });
        $beforeOrders = DB::table('purchase_orders')->count();
        $failAudit = true;
        $this->exchange('POST', self::BASE.'/purchase-orders', $poInput,
            ['HTTP_IDEMPOTENCY_KEY' => $failedKey])->assertStatus(500);
        $this->assertSame($beforeOrders, DB::table('purchase_orders')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(0, DB::table('purchase_order_line_evidence_history')->where('evidence_id', $evidenceId)->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F07-API-012')
            ->where('request_key', strtolower($failedKey))->count());

        $created = $this->exchange('POST', self::BASE.'/purchase-orders', $poInput,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $this->assertSame($evidenceId, (string) DB::table('purchase_order_lines')->where('purchase_order_id', $id)->value('source_document_id'));
        $this->assertSame(1, DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $id)->count());
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));

        $unproven = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/submit', [], [
            'HTTP_IF_MATCH' => $created->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ]);
        $unproven->assertOk();
        $this->assertSame(1, DB::table('purchase_order_revisions')->where('purchase_order_id', $id)->count());
        $first = DB::table('purchase_order_revisions')->where('purchase_order_id', $id)->first();
        $this->assertSame(hash('sha256', $first->canonical_content), $first->content_hash);
        $this->assertStringContainsString('"source_document_id":"'.$evidenceId.'"', $first->canonical_content);

        $rejected = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/reject', ['reason' => 'Synthetic correction'], [
            'HTTP_IF_MATCH' => $unproven->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertSame(1, DB::table('approvals')->where('subject_type', 'purchase_order')->where('decision', 'rejected')->count());
        $approval = DB::table('approvals')->where('subject_type', 'purchase_order')->where('decision', 'rejected')->first();
        $approvalList = $this->exchange('GET', self::BASE.'/approvals?subject_type=purchase_order&subject_id='.$id.'&page=1&per_page=20')->assertOk();
        $this->assertSame((string) $approval->id, (string) $approvalList->json('data.0.id'));
        $this->exchange('GET', self::BASE.'/approvals/'.$approval->id)->assertOk()
            ->assertJsonPath('data.evidence_id', null)->assertJsonPath('data.decision', 'rejected');

        // A rejected draft can remove and later restore the exact same-PO/SKU
        // immutable proof without restaging or requiring a second upload grant.
        $line = ['sku_id' => $sku, 'ordered_qty' => 2, 'unit_cost' => '12.340000', 'source_document_id' => null];
        $removed = $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id, ['items' => [$line]], [
            'HTTP_IF_MATCH' => $rejected->headers->get('ETag'),
        ])->assertOk();
        $this->assertNull(DB::table('purchase_order_lines')->where('purchase_order_id', $id)->value('source_document_id'));
        $this->assertSame(1, DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $id)->count());
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk()
            ->assertContent(self::validPdf()); // immutable PO history stays readable after line removal.
        $ownerRole = DB::table('admin_roles')->where('code', 'owner')->first();
        $ownerCodes = json_decode($ownerRole->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        DB::table('admin_roles')->where('id', $ownerRole->id)->update([
            'permission_codes' => json_encode(array_values(array_diff($ownerCodes, ['F14-API-034'])), JSON_THROW_ON_ERROR),
        ]);
        try {
            $line['source_document_id'] = $evidenceId;
            $restored = $this->exchange('PATCH', self::BASE.'/purchase-orders/'.$id, ['items' => [$line]], [
                'HTTP_IF_MATCH' => $removed->headers->get('ETag'),
            ])->assertOk();
            $this->assertSame($evidenceId, (string) DB::table('purchase_order_lines')->where('purchase_order_id', $id)->value('source_document_id'));
            $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
            $this->assertSame(1, DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $id)->count());
        } finally {
            DB::table('admin_roles')->where('id', $ownerRole->id)->update(['permission_codes' => json_encode($ownerCodes, JSON_THROW_ON_ERROR)]);
        }

        $resubmitted = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/submit', [], [
            'HTTP_IF_MATCH' => $restored->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->assertSame(2, DB::table('purchase_order_revisions')->where('purchase_order_id', $id)->count());
        $this->assertSame($first->canonical_content, DB::table('purchase_order_revisions')->where('purchase_order_id', $id)
            ->where('revision_no', 1)->value('canonical_content'));
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve', [], [
            'HTTP_IF_MATCH' => $resubmitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertUnprocessable();
        $exception = 'PERM-F07-OWNER-AUTHORED-APPROVAL';
        $this->assertContains($exception, $ownerCodes);
        $ownerCookies = $this->cookies;
        $this->loginStaff(AdminIdentity::OWNER_PO_APPROVAL);
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve', ['reason' => 'Synthetic staff decision'], [
            'HTTP_IF_MATCH' => $resubmitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertForbidden();
        $this->cookies = $ownerCookies;
        DB::table('admin_roles')->where('id', $ownerRole->id)->update([
            'permission_codes' => json_encode(array_values(array_diff($ownerCodes, [$exception])), JSON_THROW_ON_ERROR),
        ]);
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve', ['reason' => 'Synthetic owner decision'], [
            'HTTP_IF_MATCH' => $resubmitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertStatus(409);
        $this->assertSame('submitted', DB::table('purchase_orders')->where('id', $id)->value('status'));
        DB::table('admin_roles')->where('id', $ownerRole->id)->update(['permission_codes' => json_encode($ownerCodes, JSON_THROW_ON_ERROR)]);
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve', ['reason' => 'Synthetic owner decision'], [
            'HTTP_IF_MATCH' => $resubmitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $approval = DB::table('approvals')->where('id', DB::table('purchase_orders')->where('id', $id)->value('owner_approval_id'))->first();
        $this->assertSame((string) $this->ownerId, (string) $approval->approver_id);
        $this->assertSame((string) $this->ownerId, (string) $approval->requested_by);
        $this->assertSame(2, (int) $approval->subject_version);
        $migration = require database_path('migrations/2026_12_09_000001_create_purchase_order_tables.php');
        try {
            $migration->down();
            $this->fail('Populated PO history must refuse destructive rollback.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('prevents destructive rollback', $exception->getMessage());
        }
        $evidenceMigration = require database_path('migrations/2026_12_09_000002_extend_procurement_evidence_for_po.php');
        try {
            $evidenceMigration->down();
            $this->fail('The PO type constraint must refuse rollback while PO data exists.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertTrue(Schema::hasTable('purchase_order_revisions'));
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk()
            ->assertContent(self::validPdf());
    }

    public function test_distinct_staff_maker_owner_approval_and_factual_commitment(): void
    {
        $distributor = $this->distributor();
        DB::table('distributors')->where('id', $distributor)->update(['status' => 'approved']);
        $sku = $this->sku();
        $ownerCookies = $this->cookies;
        $this->loginStaff(['PERM-06', 'PERM-07', 'F07-API-010', 'F07-API-011', 'F07-API-012', 'F07-API-013',
            'F07-API-014', 'F07-API-017', 'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'po_line_source'],
            UploadedFile::fake()->createWithContent('maker-source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $created = $this->exchange('POST', self::BASE.'/purchase-orders', ['distributor_id' => $distributor, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 1, 'unit_cost' => '2.000001', 'source_document_id' => (string) $source->json('data.id'),
        ]]], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $this->assertSame(0, (int) DB::table('purchase_orders')->where('id', $id)->value('owner_authored'));
        $submitted = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/submit', [], [
            'HTTP_IF_MATCH' => $created->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'submitted');
        $makerCookies = $this->cookies;

        $this->cookies = $ownerCookies;
        $approvalBody = ['reason' => 'Synthetic owner approval'];
        $approvalKey = (string) Str::uuid();
        $approvalHeaders = ['HTTP_IF_MATCH' => $submitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $approvalKey];
        $approvePath = self::BASE.'/purchase-orders/'.$id.'/approve';
        $approvalRequest = ['method' => 'POST', 'path' => $approvePath, 'body' => $approvalBody,
            'headers' => $approvalHeaders, 'cookies' => $ownerCookies, 'csrf' => $ownerCookies[AdminIdentity::CSRF],
            'barrier_point' => 'session', 'private_root' => $this->storageRoot];
        $failApprovalReceipt = true;
        DB::connection()->beforeExecuting(static function (string $query) use (&$failApprovalReceipt): void {
            if ($failApprovalReceipt && str_contains(strtolower($query), 'update `idempotency_records`')) {
                $failApprovalReceipt = false;
                throw new \RuntimeException('Synthetic receipt completion fault.');
            }
        });
        $this->exchange('POST', $approvePath, $approvalBody, $approvalHeaders)->assertServerError();
        $this->assertSame('submitted', DB::table('purchase_orders')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('approvals')->where('subject_id', $id)->where('decision', 'approved')->count());
        $this->assertSame(0, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-015')
            ->where('subject_id', $id)->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F07-API-015')
            ->where('request_key', strtolower($approvalKey))->count());
        $approvalRequest['barrier_point'] = 'after-replay-probe';
        [$approvalFirst, $approvalSecond] = $this->replayProbeRace($approvalRequest, $approvalRequest);
        $approvalResults = [$approvalFirst, $approvalSecond];
        $this->assertSame([200, 200], collect($approvalResults)->pluck('status')->sort()->values()->all(), json_encode($approvalResults));
        $this->assertEquals($approvalResults[0]['body'], $approvalResults[1]['body']);
        $approved = $this->exchange('GET', self::BASE.'/purchase-orders/'.$id)->assertOk()
            ->assertJsonPath('data.status', 'approved');
        $approval = DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)
            ->where('decision', 'approved')->first();
        $this->assertNotNull($approval);
        $this->assertSame((string) $id, (string) $approval->subject_id);
        $this->assertSame(1, (int) $approval->subject_version);
        $this->assertSame(DB::table('purchase_orders')->where('id', $id)->value('owner_approval_id'), $approval->id);
        $this->assertSame(1, DB::table('approvals')->where('subject_id', $id)->where('decision', 'approved')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-015')->where('subject_id', $id)->count());

        $this->cookies = $makerCookies;
        $access = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertContains('F07-API-017', $access->json('data.purchasing_access.write_operations'));
        $this->assertNotContains('F07-API-017', $access->json('data.purchasing_access.read_operations'));
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        $commitProof = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'po_commitment'],
            UploadedFile::fake()->createWithContent('off-platform-commitment.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $commitProof->json('data.id');
        DB::table('approvals')->where('id', $approval->id)->update(['subject_hash' => str_repeat('0', 64)]);
        $tampered = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/commit', [
            'committed_at' => Carbon::parse($approval->decided_at, 'UTC')->addSecond()->format('Y-m-d\\TH:i:s.u\\Z'), 'evidence_id' => $evidenceId,
        ], ['HTTP_IF_MATCH' => $approved->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertConflict();
        $this->assertSame('approved', DB::table('purchase_orders')->where('id', $id)->value('status'));
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        DB::table('approvals')->where('id', $approval->id)->update(['subject_hash' => $approval->subject_hash]);
        $future = Carbon::parse(DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc, 'UTC')->addSecond()->format('Y-m-d\TH:i:s.u\Z');
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/commit', [
            'committed_at' => $future, 'evidence_id' => $evidenceId,
        ], ['HTTP_IF_MATCH' => $approved->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->travel(2)->seconds();
        $databaseNow = Carbon::parse(DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc, 'UTC');
        $committedAt = $databaseNow->copy()->subMilliseconds(100)->format('Y-m-d\TH:i:s.u\Z');
        $this->assertTrue($databaseNow->copy()->subMilliseconds(100)->gt(Carbon::parse($approval->decided_at, 'UTC')));
        $commitBody = ['committed_at' => $committedAt, 'evidence_id' => $evidenceId];
        $commitKey = (string) Str::uuid();
        $commitHeaders = ['HTTP_IF_MATCH' => $approved->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $commitKey];
        $commitPath = self::BASE.'/purchase-orders/'.$id.'/commit';
        $commitRequest = ['method' => 'POST', 'path' => $commitPath, 'body' => $commitBody,
            'headers' => $commitHeaders, 'cookies' => $makerCookies, 'csrf' => $makerCookies[AdminIdentity::CSRF],
            'barrier_point' => 'session', 'private_root' => $this->storageRoot];
        $failCommitReceipt = true;
        DB::connection()->beforeExecuting(static function (string $query) use (&$failCommitReceipt): void {
            if ($failCommitReceipt && str_contains(strtolower($query), 'update `idempotency_records`')) {
                $failCommitReceipt = false;
                throw new \RuntimeException('Synthetic receipt completion fault.');
            }
        });
        $this->exchange('POST', $commitPath, $commitBody, $commitHeaders)->assertServerError();
        $this->assertSame('approved', DB::table('purchase_orders')->where('id', $id)->value('status'));
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(0, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-017')
            ->where('subject_id', $id)->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F07-API-017')
            ->where('request_key', strtolower($commitKey))->count());
        $commitRequest['barrier_point'] = 'after-replay-probe';
        [$commitFirst, $commitSecond] = $this->replayProbeRace($commitRequest, $commitRequest);
        $commitResults = [$commitFirst, $commitSecond];
        $this->assertSame([200, 200], collect($commitResults)->pluck('status')->sort()->values()->all(), json_encode($commitResults));
        $this->assertEquals($commitResults[0]['body'], $commitResults[1]['body']);
        $committed = $this->exchange('GET', self::BASE.'/purchase-orders/'.$id)->assertOk()
            ->assertJsonPath('data.status', 'committed')->assertJsonPath('data.commitment_evidence_id', $evidenceId);
        $this->assertSame($evidenceId, (string) DB::table('purchase_orders')->where('id', $id)->value('commitment_evidence_id'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame((string) $this->staffIds[0], (string) DB::table('audit_events')
            ->where('event_type', 'purchasing.purchase_order_F07-API-017')->where('subject_id', $id)->value('actor_admin_id'));
        $this->assertTrue(Carbon::parse((string) DB::table('purchase_orders')->where('id', $id)->value('committed_at'), 'UTC')
            ->greaterThan(Carbon::parse((string) $approval->decided_at, 'UTC')));
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk()
            ->assertContent(self::validPdf());
        $this->assertSame('committed', $committed->json('data.status'));
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-017')->where('subject_id', $id)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-015')->where('request_key', strtolower($approvalKey))->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-017')->where('request_key', strtolower($commitKey))->count());

        $this->cookies = $makerCookies;
        $sameReplay = $this->exchange('POST', $commitPath, $commitBody, $commitHeaders)->assertOk();
        $this->assertEquals($commitResults[0]['body'], $sameReplay->json());
        $this->assertEquals($commitResults[1]['body'], $sameReplay->json());
        $changedIntent = ['committed_at' => Carbon::parse($committedAt, 'UTC')->addMicrosecond()->format('Y-m-d\\TH:i:s.u\\Z'),
            'evidence_id' => $evidenceId];
        $this->exchange('POST', $commitPath, $changedIntent, $commitHeaders)->assertConflict();
        $this->exchange('POST', $commitPath, $commitBody + ['unexpected' => true], $commitHeaders)->assertUnprocessable();
        $this->exchange('POST', $commitPath.'?unexpected=1', $commitBody, $commitHeaders)->assertBadRequest();
        $makerRoleId = $this->staffRoleIds[0];
        $makerRole = DB::table('admin_roles')->where('id', $makerRoleId)->first();
        $makerCodes = json_decode($makerRole->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        foreach (['F07-API-017', 'F14-API-034', 'PERM-06'] as $revokedCode) {
            DB::table('admin_roles')->where('id', $makerRoleId)->update([
                'permission_codes' => json_encode(array_values(array_diff($makerCodes, [$revokedCode])), JSON_THROW_ON_ERROR),
            ]);
            $deniedReplay = $this->exchange('POST', $commitPath, $commitBody, $commitHeaders);
            $this->assertSame(403, $deniedReplay->status(), $revokedCode.' must be checked before receipt disclosure.');
            $this->assertSame('FORBIDDEN', $deniedReplay->json('code'));
            DB::table('admin_roles')->where('id', $makerRoleId)->update([
                'permission_codes' => json_encode($makerCodes, JSON_THROW_ON_ERROR),
            ]);
        }
        $makerSession = DB::table('admin_sessions')->where('handle_hash', app(AdminIdentity::class)->digest(
            'session', $makerCookies[AdminIdentity::COOKIE]))->first();
        $mfaVerifiedAt = $makerSession->mfa_verified_at;
        DB::table('admin_sessions')->where('handle_hash', $makerSession->handle_hash)->update([
            'mfa_verified_at' => Carbon::now()->subDays(1)->format('Y-m-d H:i:s.u'),
        ]);
        $this->exchange('POST', $commitPath, $commitBody, $commitHeaders)
            ->assertStatus(403)->assertJsonPath('code', 'MFA_REQUIRED');
        DB::table('admin_sessions')->where('handle_hash', $makerSession->handle_hash)->update(['mfa_verified_at' => $mfaVerifiedAt]);
        DB::table('admin_sessions')->where('handle_hash', $makerSession->handle_hash)->update([
            'revoked_at' => Carbon::now()->format('Y-m-d H:i:s.u'),
        ]);
        $this->exchange('POST', $commitPath, $commitBody, $commitHeaders)->assertUnauthorized();
        DB::table('admin_sessions')->where('handle_hash', $makerSession->handle_hash)->update(['revoked_at' => null]);
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-017')
            ->where('subject_id', $id)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-017')
            ->where('request_key', strtolower($commitKey))->count());
    }

    public function test_po_commitment_evidence_projection_accepts_either_source_permission_in_one_role(): void
    {
        $this->loginStaff(['PERM-06', 'F07-API-011', 'F14-API-034', 'F14-API-035', 'F14-API-036']);

        $access = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-035'));
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-036'));
    }

    public function test_po_commitment_is_staged_without_the_parent_quote_read(): void
    {
        // PERM-06 alone carries po_commitment, and only the completion projection (036) also requires the
        // parent quote read. Demanding it on staging or reading would take the evidence away from a role
        // that may produce it, which is how a grant-table refactor narrowed access once already.
        $this->loginStaff(['PERM-06', 'F14-API-034', 'F14-API-035', 'F14-API-036']);

        $access = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        $this->assertContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-035'));
        $this->assertNotContains('po_commitment', $access->json('data.purchasing_access.procurement_evidence_types.F14-API-036'));
    }

    public function test_f06_projection_and_denials_are_exact_and_expired_evidence_handle_is_unreadable(): void
    {
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'PERM-F06-EVIDENCE-READ', 'F06-API-001', 'F06-API-002', 'F06-API-004', 'F06-API-005', 'F06-API-006', 'F06-API-023', 'F14-API-034', 'F14-API-035']);
        $projection = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertSame(['F06-API-001', 'F06-API-002', 'F06-API-004', 'F06-API-005', 'F06-API-023'],
            $projection->json('data.purchasing_access.receiving_access.read_operations'));
        $this->assertSame(['F06-API-006'], $projection->json('data.purchasing_access.receiving_access.write_operations'));
        $this->assertSame([], $projection->json('data.purchasing_access.receiving_access.evidence_read_types'));
        $this->assertContains('receipt_source_document', $projection->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        // Both F06 reads and the unblock route now, and this role holds none of the three operations: each is a
        // refusal by the gate rather than a missing path. The unblock is asked with an empty body on purpose - the
        // grant is decided before the body is judged, so a 422 here would mean the refusal came too late.
        $this->exchange('GET', self::BASE.'/stock-movements')->assertForbidden();
        $this->exchange('POST', self::BASE.'/inventory/lots/1/unblock', [])->assertForbidden();
        $staged = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('expired-source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $handle = (string) $staged->json('data.staging_handle');
        DB::table('procurement_evidence_staging')->where('evidence_id', $staged->json('data.id'))
            ->update(['created_at' => now()->subMinutes(16), 'expires_at' => now()->subSecond()]);
        $this->exchange('GET', self::BASE.'/procurement-evidence/staging/'.$handle)->assertNotFound();

    }

    public function test_f06_hold_fk_is_exact_and_checks_are_enforced_on_mysql(): void
    {
        $rows = DB::select("SELECT kcu.TABLE_NAME,kcu.COLUMN_NAME,kcu.ORDINAL_POSITION,c.COLUMN_TYPE,kcu.REFERENCED_TABLE_NAME,kcu.REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE kcu JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA=kcu.TABLE_SCHEMA AND c.TABLE_NAME=kcu.TABLE_NAME AND c.COLUMN_NAME=kcu.COLUMN_NAME WHERE kcu.CONSTRAINT_SCHEMA=DATABASE() AND kcu.CONSTRAINT_NAME='lot_active_holds_event_fk' ORDER BY kcu.ORDINAL_POSITION");
        $this->assertSame(['hold_event_id', 'action', 'lot_id', 'source_qc_record_id', 'goods_receipt_id', 'scope'], array_map(fn ($row) => $row->COLUMN_NAME, $rows));
        $this->assertSame(['id', 'action', 'lot_id', 'source_qc_record_id', 'goods_receipt_id', 'scope'], array_map(fn ($row) => $row->REFERENCED_COLUMN_NAME, $rows));
        $this->assertSame(['bigint unsigned', "enum('block','unblock')", 'bigint unsigned', 'bigint unsigned', 'bigint unsigned', "enum('lot','consignment')"], array_map(fn ($row) => strtolower($row->COLUMN_TYPE), $rows));
        $constraints = DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', 'lot_active_holds_event_fk')->get();
        $this->assertSame('YES', $constraints->first()->ENFORCED);
        $blockCheck = DB::selectOne("SELECT tc.ENFORCED,cc.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS tc JOIN information_schema.CHECK_CONSTRAINTS cc USING(CONSTRAINT_CATALOG,CONSTRAINT_SCHEMA,CONSTRAINT_NAME) WHERE tc.CONSTRAINT_SCHEMA=DATABASE() AND tc.TABLE_NAME='lot_active_holds' AND tc.CONSTRAINT_TYPE='CHECK' AND cc.CHECK_CLAUSE LIKE '%action%block%'");
        $this->assertSame('YES', $blockCheck->ENFORCED);
        $this->assertStringContainsString('block', strtolower($blockCheck->CHECK_CLAUSE));
        $unique = DB::table('information_schema.STATISTICS')->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'lot_hold_events')->where('INDEX_NAME', 'lot_hold_events_target_key')->orderBy('SEQ_IN_INDEX')->pluck('COLUMN_NAME')->all();
        $this->assertSame(['id', 'action', 'lot_id', 'source_qc_record_id', 'goods_receipt_id', 'scope'], $unique);
    }

    public function test_owner_receipt_intake_records_the_actor_and_does_not_release_stock(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('owner-receipt.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $body = ['purchase_order_id' => $poId, 'source_document_id' => (string) $stage->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format(DATE_ATOM),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]];
        $body['received_at'] = str_replace('+00:00', 'Z', $body['received_at']);
        $headers = ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        DB::table('admin_roles')->where('id', $role->id)->update([
            'permission_codes' => json_encode(array_values(array_diff($codes, ['PERM-08'])), JSON_THROW_ON_ERROR),
        ]);
        $this->exchange('POST', self::BASE.'/receipts', $body, $headers)->assertForbidden();
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => $role->permission_codes]);
        $receipt = $this->exchange('POST', self::BASE.'/receipts', $body, $headers)->assertCreated();
        $id = (string) $receipt->json('data.id');
        $this->assertSame($this->ownerId, (string) DB::table('goods_receipts')->where('id', $id)->value('received_by'));
        $sku = DB::table('purchase_order_lines')->where('id', $poLineId)->value('sku_id');
        $balance = DB::table('stock_balances')->where('sku_id', $sku)->whereNull('lot_id')->first();
        $this->assertNotNull($balance);
        $this->assertSame($this->ownerId, (string) DB::table('audit_events')
            ->where('event_type', 'inventory.receipt_recorded')->where('subject_id', $id)->value('actor_admin_id'));
        $this->assertSame(2, (int) $balance->quarantine_qty);
        $this->assertSame(0, (int) $balance->released_qty);

        // The owner reads the lots and the ledger: bootstrap() merges AdminIdentity::OWNER_INVENTORY_READ into
        // his role, and PurchasingAuthorization's F06 owner boundary carries the same constant. Reads only -
        // the receipt write above still needed PERM-08, and F06-API-009 stays outside the boundary.
        $this->exchange('GET', self::BASE.'/inventory/lots')->assertOk();
        $this->exchange('GET', self::BASE.'/stock-movements')->assertOk();
        // The constant widens the boundary; it does not replace the code the role row holds, so removing the
        // codes refuses the read again and the rest of the owner's F06 boundary is untouched.
        DB::table('admin_roles')->where('id', $role->id)->update([
            'permission_codes' => json_encode(array_values(array_diff($codes, AdminIdentity::OWNER_INVENTORY_READ)),
                JSON_THROW_ON_ERROR),
        ]);
        try {
            $this->exchange('GET', self::BASE.'/inventory/lots')->assertForbidden();
        } finally {
            DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => $role->permission_codes]);
        }
    }

    public function test_f06_receipt_projection_preserves_opaque_sku_source_evidence_and_idempotency(): void
    {
        [$poId, $poLineId, $skuPublicId, $orderedQty] = $this->committedReceivingOrder(5, tracked: true);
        $permissions = ['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE', 'F06-API-001', 'F06-API-004', 'F06-API-023', 'F06-API-006', 'F06-API-005', 'F14-API-034'];
        $this->loginStaff($permissions);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $po->assertJsonPath('data.lines.0.sku_id', $skuPublicId);
        $this->assertNotSame($this->skuIds[0], $po->json('data.lines.0.sku_id'));
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $this->assertSame(201, $stage->status(), $stage->getContent());
        $evidenceId = (string) $stage->json('data.id');
        $body = ['purchase_order_id' => $poId, 'source_document_id' => $evidenceId,
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]];
        $invalidInputs = [
            array_replace($body, ['received_at' => '2026-02-30T10:00:00Z']),
            array_replace($body, ['received_at' => now('UTC')->addMinute()->format('Y-m-d\\TH:i:s\\Z')]),
            array_replace($body, ['received_at' => '2026-01-01T10:00:00+00:00']),
            ['purchase_order_id' => $poId, 'source_document_id' => $evidenceId,
                'received_at' => $body['received_at'], 'items' => [['po_line_id' => $poLineId,
                    'received_qty' => 2, 'expiry_date' => '2025-02-30']]],
        ];
        foreach ($invalidInputs as $invalidInput) {
            $this->exchange('POST', self::BASE.'/receipts', $invalidInput, [
                'HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
            ])->assertUnprocessable();
        }
        $this->assertSame(0, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $key = (string) Str::uuid();
        $headers = ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key];
        $received = $this->exchange('POST', self::BASE.'/receipts', $body, $headers);
        $this->assertSame(201, $received->status(), $received->getContent());
        $received->assertJsonPath('data.source_document_id', $evidenceId)->assertJsonPath('data.items.0.received_qty', 2);
        $this->assertSame($received->json('data.id'), $this->exchange('POST', self::BASE.'/receipts', $body, $headers)->assertCreated()->json('data.id'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->exchange('GET', self::BASE.'/inventory/lots?sku_id='.$skuPublicId)->assertOk()
            ->assertJsonPath('data.0.sku_id', $skuPublicId)->assertJsonPath('data.0.stock.quarantine_qty', 2);
        $this->assertSame($orderedQty, (int) DB::table('purchase_order_lines')->where('id', $poLineId)->value('ordered_qty'));
        $freshPO = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $secondStage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt-overage.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $over = $body;
        $over['source_document_id'] = (string) $secondStage->json('data.id');
        $over['items'][0]['received_qty'] = 4;
        $this->exchange('POST', self::BASE.'/receipts', $over, ['HTTP_IF_MATCH' => $freshPO->headers->get('ETag'),
            'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(409)->assertJsonPath('code', 'ALLOCATION_EXCEEDED');
        $this->assertSame(1, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $secondStage->json('data.id'))->value('state'));
        $thirdStage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt-final.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $finalReceipt = $this->exchange('POST', self::BASE.'/receipts', array_replace($body, [
            'source_document_id' => (string) $thirdStage->json('data.id'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 3]],
        ]), ['HTTP_IF_MATCH' => $freshPO->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receiptIdsDefault = array_column($this->exchange('GET', self::BASE.'/receipts')->assertOk()->json('data'), 'id');
        $receiptIdsAsc = array_column($this->exchange('GET', self::BASE.'/receipts?sort_direction=asc')->assertOk()->json('data'), 'id');
        $this->assertSame([(string) $finalReceipt->json('data.id'), (string) $received->json('data.id')], $receiptIdsDefault);
        $this->assertSame(array_reverse($receiptIdsDefault), $receiptIdsAsc);
        $lotIdsDefault = array_column($this->exchange('GET', self::BASE.'/inventory/lots?sku_id='.$skuPublicId)->assertOk()->json('data'), 'id');
        $lotIdsAsc = array_column($this->exchange('GET', self::BASE.'/inventory/lots?sku_id='.$skuPublicId.'&sort_direction=asc')->assertOk()->json('data'), 'id');
        $this->assertSame([(string) $finalReceipt->json('data.items.0.lot_id'), (string) $received->json('data.items.0.lot_id')], $lotIdsDefault);
        $this->assertSame(array_reverse($lotIdsDefault), $lotIdsAsc);
    }

    public function test_owner_records_revisable_receipt_cost_and_below_cost_price_still_saves(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $skuId = DB::table('purchase_order_lines')->where('id', $poLineId)->value('sku_id');
        DB::table('skus')->where('id', $skuId)->update(['tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null]);
        $stage = fn (string $type): string => (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => $type], UploadedFile::fake()->createWithContent('cost-proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $stage('receipt_source_document');
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => $source, 'received_at' => now('UTC')->subSecond()->format('Y-m-d\TH:i:s\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 3]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $line = (string) $receipt->json('data.items.0.id');
        $empty = $this->exchange('GET', self::BASE.'/receipts/'.$receipt->json('data.id'))->assertOk()
            ->assertJsonPath('data.items.0.pricing_cost.unit_cost', null)->json('data.items.0.pricing_cost.etag');
        $path = self::BASE.'/receipt-lines/'.$line.'/pricing-cost';
        $headers = ['HTTP_IF_MATCH' => $empty, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $this->exchange('PATCH', $path, ['unit_cost' => '200.000000', 'evidence_id' => $source, 'reason' => 'Wrong type'], $headers)->assertNotFound();
        $proof = $stage('receipt_pricing_cost');
        $payload = ['unit_cost' => '120.250000', 'evidence_id' => $proof, 'reason' => 'Synthetic cost reviewed'];
        $result = $this->exchange('PATCH', $path, $payload, $headers)->assertOk()->assertJsonPath('data.version', 1);
        $this->exchange('PATCH', $path, $payload, $headers)->assertOk()->assertExactJson($result->json());
        $revision = ['unit_cost' => '140.500000', 'evidence_id' => $stage('receipt_pricing_cost'), 'reason' => 'Synthetic corrected cost'];
        $newKey = (string) Str::uuid();
        $this->exchange('PATCH', $path, $revision, ['HTTP_IF_MATCH' => $empty, 'HTTP_IDEMPOTENCY_KEY' => $newKey])->assertStatus(412);
        $this->exchange('PATCH', $path, $revision, ['HTTP_IF_MATCH' => $result->headers->get('ETag'),
            'HTTP_IDEMPOTENCY_KEY' => $newKey])->assertOk()->assertJsonPath('data.version', 2);
        self::assertSame(2, DB::table('receipt_pricing_costs')->where('receipt_line_id', $line)->count());
        self::assertSame(2, DB::table('audit_events')->where('event_type', 'receipt_pricing_cost.recorded')->where('subject_id', $line)->count());
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $second = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => $stage('receipt_source_document'), 'received_at' => now('UTC')->subSecond()->format('Y-m-d\TH:i:s\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $sku = DB::table('skus')->where('id', $skuId)->first();
        $pricePath = self::BASE.'/skus/'.$sku->public_id.'/price';
        $partial = $this->exchange('PATCH', $pricePath, ['price' => '100.00', 'compare_at_price' => null],
            ['HTTP_IF_MATCH' => '"sku-'.$sku->public_id.'-v'.$sku->version.'"', 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.cost_basis.unit_cost', null)->assertJsonPath('data.cost_basis.below_cost', false);
        $secondLine = (string) $second->json('data.items.0.id');
        $this->exchange('PATCH', self::BASE.'/receipt-lines/'.$secondLine.'/pricing-cost', ['unit_cost' => '115.500000',
            'evidence_id' => $stage('receipt_pricing_cost'), 'reason' => 'Synthetic second receipt'], [
                'HTTP_IF_MATCH' => '"receipt-cost-'.$secondLine.'-v0"', 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
            ])->assertOk();
        // Current versions only: (3 * 140.50 + 2 * 115.50) / 5 = 130.50 EGP.
        $tag = $partial->headers->get('ETag');
        $price = $this->exchange('PATCH', $pricePath, ['price' => '130.49', 'compare_at_price' => '150.00', 'reason' => 'Synthetic price'],
            ['HTTP_IF_MATCH' => $tag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.cost_basis.method', 'cumulative_approved_receipts')->assertJsonPath('data.cost_basis.unit_cost', '130.500000')
            ->assertJsonPath('data.cost_basis.below_cost', true)->assertJsonPath('data.compare_at_price', '150.00');
        $this->exchange('PATCH', $pricePath, ['price' => '130.50', 'compare_at_price' => null, 'reason' => 'Match synthetic cost'],
            ['HTTP_IF_MATCH' => $price->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.cost_basis.below_cost', false)->assertJsonPath('data.compare_at_price', null);
        $this->assertSame('130.50', (string) DB::table('skus')->where('id', $skuId)->value('current_price'));
    }

    public function test_batch_advisory_cost_weights_remaining_eligible_units_and_refuses_to_invent_missing_cost(): void
    {
        [$poId, $poLineId, $publicId] = $this->committedReceivingOrder(10);
        DB::table('skus')->where('public_id', $publicId)->update(['tracking_mode' => 'batch', 'expiry_required' => true, 'min_remaining_days' => 10]);
        $stage = fn (string $type): string => (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => $type], UploadedFile::fake()->createWithContent('batch-cost-proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $fixtures = [];
        foreach ([[4, 1], [6, 2]] as [$quantity, $reserved]) {
            $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
            $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
                'source_document_id' => $stage('receipt_source_document'), 'received_at' => now('UTC')->subSecond()->format('Y-m-d\TH:i:s\Z'),
                'items' => [['po_line_id' => $poLineId, 'received_qty' => $quantity, 'manufacturer_lot' => 'PRICE-'.$quantity,
                    'expiry_date' => now('UTC')->addDays(20)->toDateString()]]],
                ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
            $line = (string) $receipt->json('data.items.0.id');
            $lot = (string) $receipt->json('data.items.0.lot_id');
            $this->exchange('POST', self::BASE.'/receipts/'.$receipt->json('data.id').'/qc',
                ['items' => [['line_id' => $line, 'quantity' => $quantity, 'result' => 'release', 'evidence_id' => $stage('qc_inspection_record')]]],
                ['HTTP_IF_MATCH' => $receipt->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
            DB::table('stock_balances')->where('lot_id', $lot)->update(['reserved_qty' => $reserved]);
            $fixtures[] = [$line, $lot];
        }
        $saveCost = function (string $line, string $cost) use ($stage): void {
            $this->exchange('PATCH', self::BASE.'/receipt-lines/'.$line.'/pricing-cost',
                ['unit_cost' => $cost, 'evidence_id' => $stage('receipt_pricing_cost'), 'reason' => 'Synthetic batch cost'],
                ['HTTP_IF_MATCH' => '"receipt-cost-'.$line.'-v0"', 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        };
        $detail = self::BASE.'/skus/'.$publicId;
        $saveCost($fixtures[0][0], '10.000000');
        $this->exchange('GET', $detail)->assertOk()->assertJsonPath('data.cost_basis.unit_cost', null);
        $saveCost($fixtures[1][0], '17.000000');
        // 3 remaining at 10, and 4 remaining at 17. Received quantities would give 14.20 instead.
        $priced = $this->exchange('GET', $detail)->assertOk()->assertJsonPath('data.cost_basis.method', 'sellable_batch_weighted')
            ->assertJsonPath('data.cost_basis.unit_cost', '14.000000');
        $this->exchange('PATCH', $detail.'/price', ['price' => '13.99', 'compare_at_price' => null],
            ['HTTP_IF_MATCH' => $priced->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()
            ->assertJsonPath('data.cost_basis.below_cost', true);
        DB::table('lots')->where('id', $fixtures[1][1])->update(['expiry_date' => now('UTC')->addDays(9)->toDateString()]);
        $this->exchange('GET', $detail)->assertOk()->assertJsonPath('data.cost_basis.unit_cost', '10.000000')->assertJsonPath('data.cost_basis.below_cost', false);
    }

    public function test_owner_cannot_release_held_or_short_dated_stock_and_partial_dispositions_conserve_it(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $sku = DB::table('purchase_order_lines')->where('id', $poLineId)->value('sku_id');
        DB::table('skus')->where('id', $sku)->update([
            'tracking_mode' => 'batch', 'expiry_required' => true, 'min_remaining_days' => 10,
        ]);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = fn (string $type): string => (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => $type], UploadedFile::fake()->createWithContent('shelf-proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => $stage('receipt_source_document'), 'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 5, 'manufacturer_lot' => 'QC-PILOT-1',
                'expiry_date' => now('UTC')->addDays(9)->toDateString()]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $path = self::BASE.'/receipts/'.$receipt->json('data.id').'/qc';
        $line = (string) $receipt->json('data.items.0.id');
        $lot = (string) $receipt->json('data.items.0.lot_id');
        $proof = $stage('qc_inspection_record');
        $body = ['items' => [['line_id' => $line, 'quantity' => 2, 'result' => 'release', 'evidence_id' => $proof]]];
        $headers = ['HTTP_IF_MATCH' => $receipt->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $this->exchange('POST', $path, $body, $headers)->assertStatus(409)->assertJsonPath('code', 'QUALITY_HOLD');
        DB::table('lots')->where('id', $lot)->update(['expiry_date' => now('UTC')->addDays(10)->toDateString(),
            'blocked' => true, 'block_reason' => 'Synthetic lot hold']);
        $this->exchange('POST', $path, $body, $headers)->assertStatus(409)->assertJsonPath('code', 'QUALITY_HOLD');
        $this->assertSame(0, DB::table('qc_records')->where('receipt_line_id', $line)->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $proof)->value('state'));
        DB::table('lots')->where('id', $lot)->update(['blocked' => false, 'block_reason' => null]);
        $receiptId = (string) $receipt->json('data.id');
        DB::table('goods_receipts')->where('id', $receiptId)->update(['status' => 'received']);
        $this->exchange('POST', $path, $body, $headers)->assertStatus(409)->assertJsonPath('code', 'QUALITY_HOLD');
        DB::table('goods_receipts')->where('id', $receiptId)->update(['status' => 'qc_pending']);
        DB::table('skus')->where('id', $sku)->update(['tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null, 'near_expiry_days' => null]);
        $this->exchange('POST', $path, $body, $headers)->assertStatus(409)->assertJsonPath('code', 'QUALITY_HOLD');
        DB::table('skus')->where('id', $sku)->update(['tracking_mode' => 'batch', 'expiry_required' => true, 'min_remaining_days' => 10]);
        $released = $this->exchange('POST', $path, $body, $headers)->assertOk();
        $rejected = $this->exchange('POST', $path, ['items' => [['line_id' => $line, 'quantity' => 1,
            'result' => 'reject', 'reason' => 'Synthetic damaged unit']]], ['HTTP_IF_MATCH' => $released->headers->get('ETag'),
                'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        $rejected->assertJsonPath('data.items.0.qc_summary.accepted_qty', 2)
            ->assertJsonPath('data.items.0.qc_summary.rejected_qty', 1)
            ->assertJsonPath('data.items.0.qc_summary.uninspected_qty', 2);
        $balance = DB::table('stock_balances')->where('lot_id', $lot)->first();
        $this->assertSame([2, 2, 1], [(int) $balance->released_qty, (int) $balance->quarantine_qty, (int) $balance->blocked_qty]);
    }

    public function test_owner_releases_an_inspected_quantity_once_with_typed_evidence(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = fn (string $type): string => (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => $type], UploadedFile::fake()->createWithContent('proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => $stage('receipt_source_document'), 'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 5]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $receipt->json('data.id');
        $line = (string) $receipt->json('data.items.0.id');
        $path = self::BASE.'/receipts/'.$id.'/qc';
        $body = ['items' => [['line_id' => $line, 'quantity' => 2, 'result' => 'release']]];
        $headers = ['HTTP_IF_MATCH' => $receipt->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $this->exchange('POST', $path, $body, $headers)->assertUnprocessable();
        $body['items'][0]['evidence_id'] = $stage('qc_inspection_record');
        $ownerCookies = $this->cookies;
        $this->loginStaff(['PERM-09', 'F06-API-007', 'PERM-F06-OWNER-RELEASE']);
        $this->exchange('POST', $path, $body, $headers)->assertForbidden();
        $this->cookies = $ownerCookies;
        $released = $this->exchange('POST', $path, $body, $headers)->assertOk()->assertJsonPath('data.items.0.qc_summary.accepted_qty', 2);
        $this->exchange('POST', $path, $body, $headers)->assertOk()->assertExactJson($released->json());
        $qc = DB::table('qc_records')->where('receipt_line_id', $line)->first();
        $this->assertSame($this->ownerId, (string) $qc->inspected_by);
        $movement = DB::table('stock_movements')->where('source_type', 'qc_record')->where('source_id', $qc->id)->get();
        $this->assertCount(1, $movement);
        $this->assertSame(2, (int) $movement->first()->released_delta);
        $this->assertSame(-2, (int) $movement->first()->quarantine_delta);
        $this->assertSame($this->ownerId, (string) $movement->first()->actor_admin_id);
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        DB::table('admin_roles')->where('id', $role->id)->update([
            'permission_codes' => json_encode(array_values(array_diff($codes, ['PERM-F06-OWNER-RELEASE'])), JSON_THROW_ON_ERROR),
        ]);
        try {
            $this->exchange('POST', $path, $body, $headers)->assertForbidden();
        } finally {
            DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => $role->permission_codes]);
        }
    }

    public function test_f06_qc_projection_is_truthful_and_replay_returns_the_original_safe_result(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-004', 'F06-API-006', 'F06-API-005', 'F06-API-007', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('qc-projection-source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => (string) $source->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 5]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receiptId = (string) $receipt->json('data.id');
        $lineId = (string) $receipt->json('data.items.0.id');
        $originalEtag = $receipt->headers->get('ETag');
        $rejectTwo = ['items' => [['line_id' => $lineId, 'quantity' => 2, 'result' => 'reject', 'reason' => 'Two failed units']]];
        foreach ([
            ['items' => [['line_id' => $lineId, 'quantity' => 1, 'result' => 'reject']]],
            ['items' => [['line_id' => $lineId, 'quantity' => 1, 'result' => 'block', 'reason' => '   ']]],
        ] as $invalidQC) {
            $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', $invalidQC, [
                'HTTP_IF_MATCH' => $originalEtag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
            ])->assertUnprocessable();
        }
        $this->assertSame(0, DB::table('qc_records')->where('receipt_line_id', $lineId)->count());
        $firstKey = (string) Str::uuid();
        $first = $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', $rejectTwo, [
            'HTTP_IF_MATCH' => $originalEtag, 'HTTP_IDEMPOTENCY_KEY' => $firstKey,
        ])->assertOk();
        $this->assertSame(['accepted_qty' => 0, 'rejected_qty' => 2, 'blocked_pending_qty' => 0,
            'uninspected_qty' => 3, 'unresolved_qty' => 3], $first->json('data.items.0.qc_summary'));
        $this->assertSame(0, $first->json('data.items.0.accepted_qty'));
        $this->assertSame(2, $first->json('data.items.0.rejected_qty'));
        $this->assertArrayNotHasKey('qc_records', $first->json('data.items.0'));
        $detail = $this->exchange('GET', self::BASE.'/receipts/'.$receiptId)->assertOk();
        $this->assertSame($first->json('data.items.0.qc_summary'), $detail->json('data.items.0.qc_summary'));
        $this->assertCount(1, $detail->json('data.items.0.qc_records'));
        $this->assertArrayNotHasKey('qc_summary', $this->exchange('GET', self::BASE.'/receipts')->assertOk()->json('data.0.items.0'));

        $rejectThree = ['items' => [['line_id' => $lineId, 'quantity' => 3, 'result' => 'reject', 'reason' => 'Remaining failed units']]];
        $terminal = $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', $rejectThree, [
            'HTTP_IF_MATCH' => $detail->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame('completed', $terminal->json('data.status'));
        $this->assertSame(['accepted_qty' => 0, 'rejected_qty' => 5, 'blocked_pending_qty' => 0,
            'uninspected_qty' => 0, 'unresolved_qty' => 0], $terminal->json('data.items.0.qc_summary'));

        $replay = $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', $rejectTwo, [
            'HTTP_IF_MATCH' => $originalEtag, 'HTTP_IDEMPOTENCY_KEY' => $firstKey,
        ])->assertOk();
        $this->assertJsonStringEqualsJsonString($first->getContent(), $replay->getContent());
        $this->assertSame($first->headers->get('ETag'), $replay->headers->get('ETag'));
        $this->assertSame(2, DB::table('qc_records')->whereIn('receipt_line_id', [$lineId])->count());
        $this->assertSame(3, DB::table('stock_movements')->where('lot_id', $receipt->json('data.items.0.lot_id'))->count());
        $this->assertSame(5, (int) DB::table('stock_balances')->where('lot_id', $receipt->json('data.items.0.lot_id'))
            ->selectRaw('released_qty + quarantine_qty + blocked_qty AS total')->value('total'));

        DB::table('receipt_lines')->where('id', $lineId)->update(['rejected_qty' => 4]);
        $this->exchange('GET', self::BASE.'/receipts/'.$receiptId)->assertStatus(500);
    }

    public function test_f06_independent_receipt_race_cannot_exceed_the_committed_quantity(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stages = [];
        foreach (['race-a.pdf', 'race-b.pdf'] as $name) {
            $stages[] = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
                ['document_type' => 'receipt_source_document'], UploadedFile::fake()->createWithContent($name, self::validPdf()),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        }
        $requests = [];
        foreach ($stages as $index => $evidenceId) {
            $requests[] = ['method' => 'POST', 'path' => self::BASE.'/receipts', 'body' => [
                'purchase_order_id' => $poId, 'source_document_id' => (string) $evidenceId,
                // Workers may boot slowly during a full MySQL suite; keep the
                // actual arrival safely in the past to test the race, not clock drift.
                'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
                'items' => [['po_line_id' => $poLineId, 'received_qty' => 3]],
            ], 'headers' => ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()],
                'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => 'session',
                'private_root' => $this->storageRoot];
        }
        $workers = $this->startWorkers($requests);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([201, 412], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $this->assertSame(1, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $receiptLine = DB::table('receipt_lines')->where('po_line_id', $poLineId)->first();
        $this->assertSame(3, (int) $receiptLine->received_qty);
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'receipt_line')->where('source_id', $receiptLine->id)->count());
        $this->assertEqualsCanonicalizing(['consumed', 'staged'], DB::table('procurement_evidence_staging')
            ->whereIn('evidence_id', $stages)->pluck('state')->all());
    }

    public function test_f06_receipt_same_key_race_replays_after_proof_consumption(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('same-key-receipt.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $body = ['purchase_order_id' => $poId, 'source_document_id' => (string) $stage->json('data.id'),
            'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]];
        $key = (string) Str::uuid();
        $request = ['method' => 'POST', 'path' => self::BASE.'/receipts', 'body' => $body,
            'headers' => ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key],
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'private_root' => $this->storageRoot];
        [$first, $second] = $this->replayProbeRace($request, $request);
        $this->assertSame(201, $first['status'], json_encode($first));
        $this->assertSame($second['status'], $first['status']);
        $this->assertSame($second['headers'], $first['headers']);
        $this->assertJsonStringEqualsJsonString(json_encode($second['body'], JSON_THROW_ON_ERROR),
            json_encode($first['body'], JSON_THROW_ON_ERROR));
        $receiptId = (string) $second['body']['data']['id'];
        $this->assertSame(1, DB::table('goods_receipts')->where('id', $receiptId)->count());
        $this->assertSame(2, (int) DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->value('received_qty'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $body['source_document_id'])->value('state'));
        $this->assertSame(1, DB::table('stock_movements')->where('source_type', 'receipt_line')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'inventory.receipt_recorded')->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F06-API-006')->where('request_key', strtolower($key))->count());
    }

    public function test_f06_qc_same_key_race_replays_after_proof_consumption(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F06-API-004', 'F06-API-005', 'F06-API-007', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('qc-race-source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => (string) $source->json('data.id'),
            'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 5]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $qcEvidence = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'qc_inspection_record'],
            UploadedFile::fake()->createWithContent('qc-race-proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $lineId = (string) $receipt->json('data.items.0.id');
        $key = (string) Str::uuid();
        $body = ['items' => [['line_id' => $lineId, 'quantity' => 2, 'result' => 'reject', 'reason' => 'Concurrent proof-bound rejection',
            'evidence_id' => (string) $qcEvidence->json('data.id')]]];
        $request = ['method' => 'POST', 'path' => self::BASE.'/receipts/'.$receipt->json('data.id').'/qc', 'body' => $body,
            'headers' => ['HTTP_IF_MATCH' => $receipt->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key],
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'private_root' => $this->storageRoot,
            'barrier_point' => 'after-qc-replay-probe'];
        [$first, $second] = $this->replayProbeRace($request, $request);
        $this->assertSame(200, $first['status'], json_encode($first));
        $this->assertSame($second['status'], $first['status']);
        $this->assertSame($second['headers'], $first['headers']);
        $this->assertJsonStringEqualsJsonString(json_encode($second['body'], JSON_THROW_ON_ERROR), json_encode($first['body'], JSON_THROW_ON_ERROR));
        $this->assertJsonStringEqualsJsonString('{"accepted_qty":0,"rejected_qty":2,"blocked_pending_qty":0,"uninspected_qty":3,"unresolved_qty":3}',
            json_encode($first['body']['data']['items'][0]['qc_summary'], JSON_THROW_ON_ERROR));
        $this->assertSame(1, DB::table('qc_records')->where('receipt_line_id', $lineId)->count());
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $qcEvidence->json('data.id'))->value('state'));
        $this->assertSame(2, (int) DB::table('receipt_lines')->where('id', $lineId)->value('rejected_qty'));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'qc_reject')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'inventory.qc_recorded')->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F06-API-007')->where('request_key', strtolower($key))->count());
    }

    public function test_f06_competing_distinct_qc_commands_with_same_etag_consume_only_winner_proof(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5, tracked: true);
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F06-API-004', 'F06-API-005', 'F06-API-007', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('qc-compete-source.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => (string) $source->json('data.id'), 'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 5]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $lineId = (string) $receipt->json('data.items.0.id');
        $evidence = [];
        foreach (['compete-reject.pdf', 'compete-block.pdf'] as $file) {
            $evidence[] = (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'qc_inspection_record'],
                UploadedFile::fake()->createWithContent($file, self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        }
        $requests = [];
        foreach ([['reject', 'Concurrent rejection'], ['block', 'Concurrent block']] as $index => [$result, $reason]) {
            $requests[] = ['method' => 'POST', 'path' => self::BASE.'/receipts/'.$receipt->json('data.id').'/qc',
                'body' => ['items' => [['line_id' => $lineId, 'quantity' => 2, 'result' => $result, 'reason' => $reason, 'evidence_id' => $evidence[$index]]]],
                'headers' => ['HTTP_IF_MATCH' => $receipt->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()],
                'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'private_root' => $this->storageRoot];
        }
        $workers = $this->startWorkers($requests);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $statuses = collect($results)->pluck('status')->sort()->values()->all();
        $this->assertSame([200, 412], $statuses, json_encode($results));
        $winningIndex = array_search(200, array_column($results, 'status'), true);
        $losingIndex = 1 - $winningIndex;
        $winnerBody = $results[$winningIndex]['body'];
        $this->assertSame($evidence[$winningIndex], (string) DB::table('qc_records')->where('receipt_line_id', $lineId)->value('evidence_id'));
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidence[$winningIndex])->value('state'));
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidence[$losingIndex])->value('state'));
        $this->assertSame(1, DB::table('qc_records')->where('receipt_line_id', $lineId)->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'inventory.qc_recorded')->count());
        $summary = $winnerBody['data']['items'][0]['qc_summary'];
        $record = DB::table('qc_records')->where('receipt_line_id', $lineId)->first();
        $this->assertSame('qc_pending', $winnerBody['data']['status']);
        $detail = $this->exchange('GET', self::BASE.'/receipts/'.$receipt->json('data.id'))->assertOk();
        $this->assertSame($record->result, $detail->json('data.items.0.qc_records.0.result'));
        $this->assertSame($summary, $detail->json('data.items.0.qc_summary'));
        $this->assertSame(3, $summary['uninspected_qty']);
        $this->assertSame($record->result === 'block' ? 2 : 0, $summary['blocked_pending_qty']);
        $this->assertSame($record->result === 'reject' ? 2 : 0, $summary['rejected_qty']);
        $this->assertSame($record->result === 'block' ? 5 : 3, $summary['unresolved_qty']);
        $this->assertSame($record->result === 'reject' ? 1 : 0,
            DB::table('stock_movements')->where('movement_type', 'qc_reject')->count());
        $this->assertSame($record->result === 'block' ? 1 : 0,
            DB::table('lot_active_holds')->where('source_qc_record_id', DB::table('qc_records')->where('receipt_line_id', $lineId)->value('id'))->count());
        $this->assertSame(5, (int) DB::table('stock_balances')->where('lot_id', $receipt->json('data.items.0.lot_id'))
            ->selectRaw('released_qty + quarantine_qty + blocked_qty AS total')->value('total'));
    }

    public function test_f06_008_deferred_operation_is_not_projected_and_has_no_effect(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(2, tracked: true);
        $this->loginStaff(['PERM-02', 'PERM-08', 'PERM-09', 'PERM-10', 'PERM-F06-RECEIVING-PO-READ',
            'PERM-F06-EVIDENCE-STAGE', 'PERM-F06-EVIDENCE-READ', 'PERM-F06-LOT-BLOCK', 'F06-API-001', 'F06-API-002',
            'F06-API-004', 'F06-API-005', 'F06-API-006', 'F06-API-007', 'F06-API-008', 'F06-API-023',
            'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $projection = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertNotContains('F06-API-008', $projection->json('data.purchasing_access.write_operations'));
        $this->assertNotContains('F06-API-008', $projection->json('data.purchasing_access.receiving_access.write_operations'));
        $this->assertContains('F06-API-007', $projection->json('data.purchasing_access.write_operations'));
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('deferred-hold.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => (string) $source->json('data.id'), 'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $lotId = (string) $receipt->json('data.items.0.lot_id');
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'lot_hold_reason'],
            UploadedFile::fake()->createWithContent('hold-reason.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $stage->json('data.id'))->value('state'));
        $this->assertContains('lot_hold_reason', $projection->json('data.purchasing_access.procurement_evidence_types.F14-API-034'));
        $this->assertNotContains('lot_hold_reason', $projection->json('data.purchasing_access.procurement_evidence_types.F14-API-036') ?? []);
        $holdBefore = DB::table('lot_hold_events')->count();
        $movementBefore = DB::table('stock_movements')->count();
        $auditBefore = DB::table('audit_events')->where('event_type', 'inventory.lot_blocked')->count();
        $key = (string) Str::uuid();
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$lotId.'/block', [
            'source_qc_record_id' => '999999999999', 'reason' => 'Deferred source branch', 'evidence_id' => (string) $stage->json('data.id'),
        ], ['HTTP_IF_MATCH' => $this->exchange('GET', self::BASE.'/inventory/lots/'.$lotId)->headers->get('ETag'),
            'HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409)->assertJsonPath('code', 'POLICY_NOT_APPROVED');
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $stage->json('data.id'))->value('state'));
        $this->assertSame($holdBefore, DB::table('lot_hold_events')->count());
        $this->assertSame($movementBefore, DB::table('stock_movements')->count());
        $this->assertSame($auditBefore, DB::table('audit_events')->where('event_type', 'inventory.lot_blocked')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F06-API-008')->where('request_key', strtolower($key))->count());
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$stage->json('data.id').'/content')
            ->assertNotFound();
    }

    public function test_f06_receipt_rechecks_authorization_after_grant_revocation(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'receipt_source_document'], UploadedFile::fake()->createWithContent('revoked-receipt.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $key = (string) Str::uuid();
        $body = ['purchase_order_id' => $poId, 'source_document_id' => $evidenceId,
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 1]]];
        $revoked = false;
        DB::listen(function ($query) use (&$revoked): void {
            if (! $revoked && str_contains(strtolower($query->sql), 'insert ignore into `idempotency_records`')
                && in_array('F06-API-006', $query->bindings, true)) {
                $this->mutateRoleCodesSeparately($this->staffRoleIds[0],
                    fn (array $codes): array => array_values(array_diff($codes, ['F06-API-006'])));
                $revoked = true;
            }
        });

        $response = $this->exchange('POST', self::BASE.'/receipts', $body, [
            'HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key,
        ]);
        $this->assertTrue($revoked, 'The test must revoke the active grant after preflight and before transactional reauthorization.');
        $response->assertForbidden();
        $this->assertSame(0, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F06-API-006')
            ->where('request_key', strtolower($key))->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
    }

    public function test_f06_receipt_rechecks_typed_grant_during_actual_private_file_read(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(3);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('revoked-during-read.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $this->assertSame(strlen(self::validPdf()), (int) DB::table('document_evidence')->where('id', $evidenceId)->value('byte_size'));
        $roleId = (string) $this->staffRoleIds[0];
        $body = ['purchase_order_id' => $poId, 'source_document_id' => $evidenceId,
            'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 1]]];
        $key = (string) Str::uuid();
        $revoked = false;
        $response = null;
        $this->withFileReadRevocation(function () use ($roleId, &$revoked): void {
            $this->mutateRoleCodesSeparately($roleId,
                fn (array $current): array => array_values(array_diff($current, ['PERM-F06-EVIDENCE-STAGE'])));
            $revoked = true;
        }, function () use (&$response, $po, $key, $body): void {
            $response = $this->exchange('POST', self::BASE.'/receipts', $body,
                ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key]);
        });
        $this->assertTrue($revoked);
        $this->assertSame(403, $response->status());
        $this->assertStringNotContainsString(self::validPdf(), $response->getContent());
        $this->assertSame(0, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F06-API-006')->where('request_key', strtolower($key))->count());
        $this->assertSame(0, DB::table('audit_events')->where('event_type', 'inventory.receipt_recorded')->count());
    }

    public function test_f06_receipt_evidence_content_requires_bound_current_same_role_read_scope(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(2);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE', 'PERM-F06-EVIDENCE-READ',
            'F06-API-023', 'F06-API-006', 'F06-API-005', 'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('bound-receipt-evidence.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $receipt = $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => $evidenceId, 'received_at' => now('UTC')->subMinutes(2)->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]],
            ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $meta = $this->exchange('GET', self::BASE.'/procurement-evidence/staging/'.$stage->json('data.staging_handle'))->assertOk();
        $this->assertSame('receipt_source_document', $meta->json('data.document_type'));
        $this->assertSame((string) strlen(self::validPdf()), $meta->json('data.byte_size'));
        $download = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk();
        $this->assertSame(self::validPdf(), $download->getContent());
        $auditCount = DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')->where('subject_id', $evidenceId)->count();
        $this->assertSame(1, $auditCount);

        $roleId = (string) $this->staffRoleIds[0];
        $fullCodes = json_decode(DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode([
            'PERM-F06-EVIDENCE-READ', 'F14-API-036'], JSON_THROW_ON_ERROR)]);
        $parentRoleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-parent-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic F06 parent reader', 'permission_codes' => json_encode(['PERM-08', 'F06-API-005'], JSON_THROW_ON_ERROR),
            'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->staffRoleIds[] = $parentRoleId;
        DB::table('admin_role_assignments')->insert(['admin_user_id' => $this->staffIds[0], 'role_id' => $parentRoleId,
            'assigned_by' => $this->ownerId, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertNotFound();
        $this->assertSame($auditCount, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')->where('subject_id', $evidenceId)->count());
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode($fullCodes, JSON_THROW_ON_ERROR)]);

        $this->mutateRoleCodesSeparately($roleId, fn (array $codes): array => array_values(array_diff($codes, ['F06-API-005'])));
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertNotFound();
        $this->assertSame($auditCount, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')->where('subject_id', $evidenceId)->count());
        $codes = json_decode(DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
        $codes[] = 'F06-API-005';
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode(array_values(array_unique($codes)), JSON_THROW_ON_ERROR)]);
        $this->mutateRoleCodesSeparately($roleId, fn (array $current): array => array_values(array_diff($current, ['PERM-F06-EVIDENCE-READ'])));
        $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertForbidden();
        $codes = json_decode(DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
        $codes[] = 'PERM-F06-EVIDENCE-READ';
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode(array_values(array_unique($codes)), JSON_THROW_ON_ERROR)]);

        $this->withFileReadRevocation(function () use ($roleId): void {
            $this->mutateRoleCodesSeparately($roleId,
                fn (array $codes): array => array_values(array_diff($codes, ['PERM-F06-EVIDENCE-READ'])));
        }, function () use ($evidenceId): void {
            $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertForbidden();
        });
        $this->assertSame($auditCount, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')->where('subject_id', $evidenceId)->count());
        $this->assertSame('receipt_source_document', DB::table('document_evidence')->where('id', $evidenceId)->value('document_type'));
        $this->assertSame((string) $receipt->json('data.source_document_id'), $evidenceId);
    }

    public function test_f06_audit_failure_rolls_back_receipt_inventory_and_evidence_consumption(): void
    {
        [$poId, $poLineId] = $this->committedReceivingOrder(5);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-023', 'F06-API-006', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'receipt_source_document'], UploadedFile::fake()->createWithContent('fault-receipt.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $key = (string) Str::uuid();
        $body = ['purchase_order_id' => $poId, 'source_document_id' => $evidenceId,
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 2]]];
        DB::listen(function ($query): void {
            if (str_contains(strtolower($query->sql), 'insert into `audit_events`')
                && in_array('inventory.receipt_recorded', $query->bindings, true)) {
                throw new \RuntimeException('F06 audit fault-injection fixture');
            }
        });
        $this->exchange('POST', self::BASE.'/receipts', $body, [
            'HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key,
        ])->assertStatus(500);
        $this->assertSame('committed', DB::table('purchase_orders')->where('id', $poId)->value('status'));
        $this->assertSame(0, DB::table('goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame(0, DB::table('receipt_lines')->count());
        $this->assertSame(0, DB::table('stock_movements')->count());
        $this->assertSame(0, DB::table('stock_balances')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F06-API-006')
            ->where('request_key', strtolower($key))->count());
    }

    public function test_f06_lot_hold_overlap_and_systemic_qc_are_atomic_with_conserved_ledger(): void
    {
        [$poId, $firstLineId] = $this->committedReceivingOrder(2, tracked: true);
        $secondSkuPublicId = $this->sku();
        $secondSkuId = $this->skuIds[array_key_last($this->skuIds)];
        DB::table('skus')->where('id', $secondSkuId)->update(['tracking_mode' => 'batch']);
        $secondLineId = (string) DB::table('purchase_order_lines')->insertGetId([
            'created_at' => now(), 'updated_at' => now(), 'purchase_order_id' => $poId, 'sku_id' => $secondSkuId,
            'ordered_qty' => 2, 'unit_cost' => '2.000001', 'distributor_quote_id' => null, 'source_document_id' => null,
        ]);
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-001', 'F06-API-002', 'F06-API-005', 'F06-API-006', 'F06-API-007', 'F06-API-008', 'F06-API-023', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt-systemic.pdf', self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receipt = $this->exchange('POST', self::BASE.'/receipts', [
            'purchase_order_id' => $poId, 'source_document_id' => (string) $source->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $firstLineId, 'received_qty' => 2], ['po_line_id' => $secondLineId, 'received_qty' => 2]],
        ], ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receiptId = (string) $receipt->json('data.id');
        $first = $receipt->json('data.items.0');
        $second = $receipt->json('data.items.1');

        // This isolated policy fixture seeds already released stock with a matching
        // immutable movement and balance version before systemic QC protection.
        DB::table('stock_balances')->where('lot_id', $first['lot_id'])->update([
            'released_qty' => 1, 'quarantine_qty' => 1, 'version' => DB::raw('version + 1')]);
        DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $first['lot_id'], 'sku_id' => $this->skuIds[0],
            'movement_type' => 'fixture_release', 'released_delta' => 1, 'quarantine_delta' => -1, 'blocked_delta' => 0,
            'source_type' => 'receipt_line', 'source_id' => $first['id'], 'operation_key' => 'fixture:release:'.Str::uuid(),
            'actor_admin_id' => $this->staffIds[0], 'occurred_at' => now(), 'reason' => 'Approved isolated policy fixture']);
        $receiptRead = $this->exchange('GET', self::BASE.'/receipts/'.$receiptId)->assertOk();
        $qc = $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', ['items' => [
            ['line_id' => $second['id'], 'quantity' => 1, 'result' => 'block', 'reason' => 'Second line systemic finding'],
            ['line_id' => $first['id'], 'quantity' => 1, 'result' => 'block', 'reason' => 'First line systemic finding'],
        ]], ['HTTP_IF_MATCH' => $receiptRead->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        $systemQcIds = DB::table('qc_records')->whereIn('receipt_line_id', [$first['id'], $second['id']])->orderBy('id')->pluck('id')->map('strval');
        $this->assertSame(2, $systemQcIds->count());
        foreach ($systemQcIds as $systemQcId) {
            $this->assertSame(2, DB::table('lot_active_holds')->where('source_qc_record_id', $systemQcId)->count());
        }
        $this->assertSame(0, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('released_qty'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('blocked_qty'));
        $this->assertSame(1, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('quarantine_qty'));
        $this->assertSame(2, DB::table('lot_active_holds')->where('lot_id', $first['lot_id'])->count());
        $this->assertSame(2, DB::table('lot_active_holds')->where('lot_id', $second['lot_id'])->count());
        $this->assertSame('qc_pending', $qc->json('data.status'));
        $this->assertSame(1, $qc->json('data.items.0.qc_summary.blocked_pending_qty'));
        $this->assertSame(1, $qc->json('data.items.0.qc_summary.uninspected_qty'));
        $this->assertSame(2, $qc->json('data.items.0.qc_summary.unresolved_qty'));
        $this->assertSame(1, $qc->json('data.items.1.qc_summary.blocked_pending_qty'));
        $this->assertSame(1, $qc->json('data.items.1.qc_summary.uninspected_qty'));
        $this->assertSame(2, $qc->json('data.items.1.qc_summary.unresolved_qty'));
        $this->assertSame(4, DB::table('stock_movements')->whereIn('lot_id', [$first['lot_id'], $second['lot_id']])->count());
        $this->assertSame(4, (int) DB::table('stock_balances')->whereIn('lot_id', [$first['lot_id'], $second['lot_id']])
            ->selectRaw('SUM(released_qty + quarantine_qty + blocked_qty) AS total')->value('total'));
        $this->assertSame(3, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('version'));
        $this->assertSame(3, (int) DB::table('lots')->where('id', $first['lot_id'])->value('version'));
        $this->assertSame(3, (int) DB::table('lots')->where('id', $second['lot_id'])->value('version'));
        foreach ($systemQcIds as $systemQcId) {
            $lotRead = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk();
            $this->assertSame('"v3-s3-lot-'.$first['lot_id'].'-inventory-v1"', $lotRead->headers->get('ETag'));
            $holdCount = DB::table('lot_hold_events')->count();
            $movementCount = DB::table('stock_movements')->count();
            $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/block', [
                'source_qc_record_id' => (string) $systemQcId, 'reason' => 'Duplicate source reason',
            ], ['HTTP_IF_MATCH' => $lotRead->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
                ->assertStatus(409)->assertJsonPath('code', 'POLICY_NOT_APPROVED');
            $this->assertSame($holdCount, DB::table('lot_hold_events')->count());
            $this->assertSame($movementCount, DB::table('stock_movements')->count());
        }
        $this->assertSame(0, $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->json('data.stock.available_qty'));
        $this->assertSame(2, $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->json('data.stock.physical_qty'));
        $this->assertSame(26, strlen($secondSkuPublicId));
        $this->assertSame($secondSkuPublicId, $this->exchange('GET', self::BASE.'/inventory/lots/'.$second['lot_id'])->assertOk()->json('data.sku_id'));
    }

    public function test_f06_unblock_lifts_the_whole_consignment_group_into_quarantine(): void
    {
        [$receiptId, $first, $second] = $this->systemicallyHeldReceipt();
        $this->loginStaff(['PERM-08', 'PERM-09', 'F06-API-001', 'F06-API-002', 'F06-API-009']);
        $lotRead = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk();
        $etag = $lotRead->headers->get('ETag');
        // The number the screen warns him with, read before the press.
        $promised = $lotRead->json('data.active_holds.0.lot_count');
        self::assertSame(2, $promised);
        $key = (string) Str::uuid();
        $body = ['reason' => 'The supplier cleared the finding in writing.'];
        $lifted = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $key])->assertOk();
        // What the read promised and what the press lifted are one number: the warning depends on it.
        self::assertSame($promised, $lifted->json('data.hold_group.lot_count'));

        // One lot was asked for and the group was lifted: the hold covered every lot of that receipt, so the
        // response says how big the group was rather than letting the caller guess.
        self::assertSame(['scope' => 'consignment', 'lot_count' => 2], $lifted->json('data.hold_group'));
        self::assertFalse($lifted->json('data.blocked'));
        self::assertSame([], $lifted->json('data.active_holds'));
        self::assertSame(0, DB::table('lot_active_holds')->count());
        foreach ([$first['lot_id'], $second['lot_id']] as $lotId) {
            $balance = DB::table('stock_balances')->where('lot_id', $lotId)->first();
            // What the hold held is in quarantine and nothing was released: lifting a hold says the stock is no
            // longer suspect, not that it is saleable.
            self::assertSame(0, (int) $balance->released_qty);
            self::assertSame(2, (int) $balance->quarantine_qty);
            self::assertSame(0, (int) $balance->blocked_qty);
            self::assertSame(0, (int) DB::table('lots')->where('id', $lotId)->value('blocked'));
            self::assertNull(DB::table('lots')->where('id', $lotId)->value('block_reason'));
            $unblock = DB::table('stock_movements')->where('lot_id', $lotId)->where('movement_type', 'unblock')->first();
            self::assertNotNull($unblock, 'Every lot the group covered gets its own movement row.');
            self::assertSame(1, (int) $unblock->quarantine_delta);
            self::assertSame(-1, (int) $unblock->blocked_delta);
            self::assertSame(0, (int) $unblock->released_delta);
            self::assertSame($body['reason'], $unblock->reason);
        }
        // Two unblock events, each pointing at the block it lifts, and one audit row for the group.
        $unblockEvents = DB::table('lot_hold_events')->where('action', 'unblock')->orderBy('lot_id')->get();
        self::assertCount(2, $unblockEvents);
        foreach ($unblockEvents as $event) {
            self::assertSame('block', $event->target_action);
            self::assertNotNull($event->target_hold_event_id);
            self::assertSame($body['reason'], $event->reason);
        }
        $audit = DB::table('audit_events')->where('event_type', 'inventory.lot_unblocked')->get();
        self::assertCount(1, $audit, 'One audit row names the group, not one per lot.');
        self::assertSame($receiptId, (string) $audit->first()->subject_id);
        $metadata = json_decode((string) $audit->first()->safe_metadata, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(2, $metadata['lot_count']);
        self::assertSame('consignment', $metadata['scope']);
        self::assertSame($body['reason'], $metadata['reason']);
        $named = array_map('strval', $metadata['lot_ids']);
        $expected = [(string) $first['lot_id'], (string) $second['lot_id']];
        sort($named);
        sort($expected);
        self::assertSame($expected, $named);

        // The same key and body replay the recorded answer instead of lifting anything twice.
        $movements = DB::table('stock_movements')->count();
        $replay = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $key])->assertOk();
        // MySQL normalises the key order of a stored JSON document, so the replay is the same body by value rather
        // than byte for byte.
        self::assertEquals($lifted->json(), $replay->json());
        self::assertSame($movements, DB::table('stock_movements')->count());

        // The tag the first attempt used is stale now, and the lot is no longer held.
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');
        $fresh = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $fresh, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(409)->assertJsonPath('code', 'INVALID_STATE_TRANSITION');
    }

    public function test_f06_unblock_refuses_a_lot_past_its_shelf_life_and_the_same_lot_after_the_threshold(): void
    {
        [$receiptId, $first, $second] = $this->systemicallyHeldReceipt(expiry: now('UTC')->addDays(30)->format('Y-m-d'));
        $this->loginStaff(['PERM-08', 'PERM-09', 'F06-API-001', 'F06-API-002', 'F06-API-009']);
        // The SKU asks for more remaining life than the lot has left. The comparison is the same call QC release
        // makes, so this is the refusal a release would also hit.
        DB::table('skus')->where('id', DB::table('lots')->where('id', $first['lot_id'])->value('sku_id'))
            ->update(['min_remaining_days' => 60]);
        $etag = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');
        $holds = DB::table('lot_active_holds')->count();
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'Trying to lift a short-dated lot.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
            ->assertStatus(409)->assertJsonPath('code', 'QUALITY_HOLD');
        self::assertSame($holds, DB::table('lot_active_holds')->count(), 'A refused unblock must not lift anything.');

        // The same lot and the same request once the SKU's threshold allows it: the number comes from the SKU, not
        // from a rule this endpoint invented.
        DB::table('skus')->where('id', DB::table('lots')->where('id', $first['lot_id'])->value('sku_id'))
            ->update(['min_remaining_days' => 0]);
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'Threshold lowered for this shelf.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        self::assertSame(0, DB::table('lot_active_holds')->count());
    }

    public function test_f06_unblock_needs_the_operation_code_and_not_only_its_permission(): void
    {
        [$receiptId, $first] = $this->systemicallyHeldReceipt();
        // PERM-09 is the permission the contract names and the source permission the gate reads, so this role holds
        // everything except the operation itself: the refusal is the missing code and nothing else.
        $this->loginStaff(['PERM-08', 'PERM-09', 'F06-API-001', 'F06-API-002']);
        $etag = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');
        $refusal = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'Should not be allowed.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertForbidden();
        self::assertSame('FORBIDDEN', $refusal->json('code'));
        self::assertSame(2, DB::table('lot_active_holds')->count(), 'The refused request must leave the group held.');
    }

    public function test_f06_unblock_leaves_a_lot_blocked_when_another_hold_survives(): void
    {
        [$receiptId, $first] = $this->systemicallyHeldReceipt();
        // The QC operation is what places the second hold, and the receipt read is what carries its tag.
        $this->loginStaff(['PERM-08', 'PERM-09', 'F06-API-001', 'F06-API-002', 'F06-API-005', 'F06-API-007',
            'F06-API-009']);
        // A second QC record covers the same lots, so each lot is held twice: lifting one group has to leave the
        // other holding, or the stock would be freed while a hold is still on it.
        $receiptRead = $this->exchange('GET', self::BASE.'/receipts/'.$receiptId)->assertOk();
        $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', ['items' => [
            ['line_id' => $first['id'], 'quantity' => 1, 'result' => 'block', 'reason' => 'Second finding on the same lot'],
        ]], ['HTTP_IF_MATCH' => $receiptRead->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        self::assertSame(2, DB::table('lot_active_holds')->where('lot_id', $first['lot_id'])->count());
        $blockedBefore = (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('blocked_qty');
        self::assertSame(1, $blockedBefore);

        $etag = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');
        $lifted = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'The first finding was the supplier paperwork.'],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();

        // The survivor still holds the lot: it stays blocked, keeps its own reason, and nothing moved.
        self::assertTrue($lifted->json('data.blocked'));
        self::assertSame('Second finding on the same lot', $lifted->json('data.block_reason'));
        // The hold list is the same mapping F06-API-002 reads, asserted here with a hold still present.
        self::assertCount(1, $lifted->json('data.active_holds'));
        self::assertSame('Second finding on the same lot', $lifted->json('data.active_holds.0.reason'));
        self::assertSame('consignment', $lifted->json('data.active_holds.0.scope'));
        // The hold says how many lots it covers, from the same predicate the removal selects by: this consignment
        // hold covers both lots of the receipt, so a screen can warn with 2 without reading the receipt.
        self::assertSame(2, $lifted->json('data.active_holds.0.lot_count'));
        self::assertSame(2, DB::table('lot_active_holds')->where('goods_receipt_id', $lifted->json('data.active_holds.0.goods_receipt_id'))
            ->where('source_qc_record_id', $lifted->json('data.active_holds.0.source_qc_record_id'))->count());
        self::assertMatchesRegularExpression('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z\z/',
            (string) $lifted->json('data.active_holds.0.created_at'));
        self::assertSame(1, DB::table('lot_active_holds')->where('lot_id', $first['lot_id'])->count());
        self::assertSame($blockedBefore, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('blocked_qty'));
        self::assertSame(0, DB::table('stock_movements')->where('lot_id', $first['lot_id'])->where('movement_type', 'unblock')->count(),
            'A lot that is still held has nothing to move.');

        // Lifting the survivor frees it: only now does the quantity move, and the lot leaves the blocked state.
        $fresh = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');
        $freed = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'The second finding was closed too.'],
            ['HTTP_IF_MATCH' => $fresh, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        self::assertFalse($freed->json('data.blocked'));
        self::assertNull($freed->json('data.block_reason'));
        self::assertSame([], $freed->json('data.active_holds'));
        self::assertSame(0, (int) DB::table('stock_balances')->where('lot_id', $first['lot_id'])->value('blocked_qty'));
        self::assertSame(1, DB::table('stock_movements')->where('lot_id', $first['lot_id'])->where('movement_type', 'unblock')->count());
    }

    public function test_f06_unblock_consumes_the_typed_evidence_once_and_refuses_a_dead_stage(): void
    {
        [$receiptId, $first] = $this->systemicallyHeldReceipt();
        // A QC inspection record is staged under the QC operation's grant (F06-API-007), which is the operation
        // that produces one; the unblock only reads the evidence it is handed.
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-EVIDENCE-STAGE', 'F06-API-001', 'F06-API-002',
            'F06-API-007', 'F06-API-009', 'F14-API-034']);
        $stage = fn (): string => (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'qc_inspection_record'],
            UploadedFile::fake()->createWithContent('unblock-proof.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $etag = $this->exchange('GET', self::BASE.'/inventory/lots/'.$first['lot_id'])->assertOk()->headers->get('ETag');

        // A stage that has expired is refused before anything is lifted, and the group stays held.
        $expired = $stage();
        // A stage expires 15 minutes after it was created and the table checks that ordering, so the fixture
        // moves the creation back with it rather than writing an expiry before its own start.
        DB::table('procurement_evidence_staging')->where('evidence_id', $expired)
            ->update(['created_at' => now()->subMinutes(16), 'expires_at' => now()->subSecond()]);
        $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock',
            ['reason' => 'Expired proof.', 'evidence_id' => $expired],
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertNotFound();
        self::assertSame(2, DB::table('lot_active_holds')->count(), 'The refused request must leave the group held.');

        // A live stage is consumed exactly once, and the replay returns the recorded answer rather than reading it
        // again - which it could not, because the row is no longer staged.
        $proof = $stage();
        $key = (string) Str::uuid();
        $body = ['reason' => 'Finding closed against the inspection record.', 'evidence_id' => $proof];
        $lifted = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $key])->assertOk();
        self::assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $proof)->value('state'));
        self::assertSame(0, DB::table('lot_active_holds')->count());
        // The document attaches to one hold event - the table allows one per document - so it rides on the lot the
        // request named, and the audit row names it for the group.
        self::assertSame([$proof], DB::table('lot_hold_events')->where('action', 'unblock')->whereNotNull('evidence_id')
            ->pluck('evidence_id')->map(fn ($id): string => (string) $id)->all());
        self::assertSame((string) $first['lot_id'], (string) DB::table('lot_hold_events')->where('action', 'unblock')
            ->whereNotNull('evidence_id')->value('lot_id'));
        $metadata = json_decode((string) DB::table('audit_events')->where('event_type', 'inventory.lot_unblocked')
            ->value('safe_metadata'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($proof, $metadata['evidence_id']);
        $replay = $this->exchange('POST', self::BASE.'/inventory/lots/'.$first['lot_id'].'/unblock', $body,
            ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $key])->assertOk();
        self::assertEquals($lifted->json(), $replay->json());
    }

    /**
     * The per-SKU total is the sum of the lots the lot read states, and nothing else.
     *
     * Two receipts against one line make two lots of one SKU. The balances are then moved by fixture so the buckets
     * differ and one lot is blocked, which is where a total can go wrong: a blocked lot is on the shelf and not
     * sellable. The number is then read twice - from the stock read, and by adding up the lot read's own numbers -
     * and the two have to agree, because the screen shows the first and the owner can open the second.
     */
    public function test_sku_stock_total_is_the_sum_of_the_lots_the_lot_read_states(): void
    {
        // Batch-tracked: an untracked SKU is received without a lot, and this read is about lots.
        [$poId, $poLineId, $skuPublicId] = $this->committedReceivingOrder(4, tracked: true);
        $skuCode = (string) DB::table('skus')->where('public_id', $skuPublicId)->value('sku_code');
        $receive = function (int $quantity) use ($poId, $poLineId): array {
            $source = (string) $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
                ['document_type' => 'receipt_source_document'],
                UploadedFile::fake()->createWithContent('sku-stock.pdf', self::validPdf()),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
            $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();

            return $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
                'source_document_id' => $source, 'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
                'items' => [['po_line_id' => $poLineId, 'received_qty' => $quantity]]],
                ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
                ->assertCreated()->json('data.items.0');
        };
        $first = $receive(2);
        $second = $receive(2);

        // One lot released and partly reserved, the other blocked with its stock in quarantine: numbers that do not
        // follow from the received quantity, so a total taken from the receipts would be visibly wrong.
        DB::table('stock_balances')->where('lot_id', $first['lot_id'])->update(['released_qty' => 2,
            'quarantine_qty' => 0, 'blocked_qty' => 0, 'reserved_qty' => 1, 'version' => DB::raw('version + 1')]);
        DB::table('lots')->where('id', $second['lot_id'])->update(['blocked' => true,
            'block_reason' => 'Synthetic hold for the total.']);
        DB::table('stock_balances')->where('lot_id', $second['lot_id'])->update(['released_qty' => 0,
            'quarantine_qty' => 2, 'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => DB::raw('version + 1')]);

        // The page is built from the same rows the lot read states, so the fixture is checked before the read is:
        // a page that comes back empty says nothing about which of the two is wrong.
        self::assertSame(1, DB::table('skus')->count(), 'one SKU');
        self::assertSame(2, DB::table('lots')->count(), 'two lots of it');
        self::assertSame(2, DB::table('stock_balances')->count(), 'each lot has a balance');
        $page = $this->exchange('GET', self::BASE.'/inventory/stock')->assertOk();
        self::assertSame(1, $page->json('pagination.total'), $page->getContent());
        $row = $page->json('data.0');
        self::assertSame($skuPublicId, $row['sku_id'], $page->getContent());
        self::assertSame($skuCode, $row['sku_code'], $page->getContent());
        $quantities = ['released_qty' => 2, 'quarantine_qty' => 2, 'blocked_qty' => 0, 'reserved_qty' => 1,
            'physical_qty' => 4, 'available_qty' => 1];
        self::assertSame($quantities, array_intersect_key($row, $quantities));
        self::assertSame(2, $row['lot_count']);

        // The promise is compared to the rows it totals: the lot read's own numbers, added up.
        $lots = $this->exchange('GET', self::BASE.'/inventory/lots?sku_id='.$skuPublicId.'&per_page=100')
            ->assertOk()->json('data');
        self::assertCount(2, $lots);
        foreach (array_keys($quantities) as $quantity) {
            self::assertSame(array_sum(array_column(array_column($lots, 'stock'), $quantity)), $row[$quantity], $quantity);
        }
        self::assertSame(count($lots), $row['lot_count']);

        // The code the read itself states narrows the page to it, a search that matches nothing is an empty page
        // rather than every SKU, and a sort the row does not state is refused rather than ignored.
        self::assertSame(1, $this->exchange('GET', self::BASE.'/inventory/stock?search='.$row['sku_code'])
            ->assertOk()->json('pagination.total'));
        self::assertSame([], $this->exchange('GET', self::BASE.'/inventory/stock?search=NO-SUCH-SKU')
            ->assertOk()->json('data'));
        $this->exchange('GET', self::BASE.'/inventory/stock?sort_by=available_qty')->assertStatus(400);

        // The operation is its own grant: the receiving reads do not carry it, and holding it is enough.
        $this->loginStaff(['PERM-08', 'F06-API-001', 'F06-API-002', 'F06-API-003']);
        $this->exchange('GET', self::BASE.'/inventory/stock')->assertForbidden();
        $this->loginStaff(['PERM-08', 'F06-API-025']);
        $this->exchange('GET', self::BASE.'/inventory/stock')->assertOk()
            ->assertJsonPath('data.0.sku_code', $skuCode)->assertJsonPath('data.0.available_qty', 1);
    }

    /**
     * A receipt whose lots are covered by one QC systemic hold, with released stock for the hold to move.
     *
     * The block is placed through the QC endpoint rather than by inserting hold rows, so the fixture is the shape
     * the shop actually produces and the unblock is the only thing under test.
     *
     * @return array{0:string,1:array<string,mixed>,2:array<string,mixed>}
     */
    private function systemicallyHeldReceipt(?string $expiry = null): array
    {
        [$poId, $firstLineId] = $this->committedReceivingOrder(2, tracked: true);
        $secondSkuPublicId = $this->sku();
        $secondSkuId = $this->skuIds[array_key_last($this->skuIds)];
        DB::table('skus')->where('id', $secondSkuId)->update(['tracking_mode' => 'batch']);
        $secondLineId = (string) DB::table('purchase_order_lines')->insertGetId([
            'created_at' => now(), 'updated_at' => now(), 'purchase_order_id' => $poId, 'sku_id' => $secondSkuId,
            'ordered_qty' => 2, 'unit_cost' => '2.000001', 'distributor_quote_id' => null, 'source_document_id' => null,
        ]);
        if ($expiry !== null) {
            // A dated lot has to be receivable before it can be held: the threshold that refuses the unblock is set
            // after the receipt, so the refusal is the unblock's and not the receiving check's.
            DB::table('skus')->whereIn('id', [$this->skuIds[0], $secondSkuId])->update(['min_remaining_days' => 0]);
        }
        $this->loginStaff(['PERM-08', 'PERM-09', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE',
            'F06-API-001', 'F06-API-002', 'F06-API-005', 'F06-API-006', 'F06-API-007', 'F06-API-023', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt-unblock.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $item = fn (string $lineId): array => ['po_line_id' => $lineId, 'received_qty' => 2]
            + ($expiry === null ? [] : ['expiry_date' => $expiry]);
        $receipt = $this->exchange('POST', self::BASE.'/receipts', [
            'purchase_order_id' => $poId, 'source_document_id' => (string) $source->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [$item($firstLineId), $item($secondLineId)],
        ], ['HTTP_IF_MATCH' => $po->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $receiptId = (string) $receipt->json('data.id');
        $first = $receipt->json('data.items.0');
        $second = $receipt->json('data.items.1');

        // Released stock for the hold to move, with the immutable movement the ledger keeps for it.
        foreach ([$first, $second] as $line) {
            DB::table('stock_balances')->where('lot_id', $line['lot_id'])->update([
                'released_qty' => 1, 'quarantine_qty' => 1, 'version' => DB::raw('version + 1')]);
            DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $line['lot_id'],
                'sku_id' => DB::table('lots')->where('id', $line['lot_id'])->value('sku_id'),
                'movement_type' => 'fixture_release', 'released_delta' => 1, 'quarantine_delta' => -1, 'blocked_delta' => 0,
                'source_type' => 'receipt_line', 'source_id' => $line['id'], 'operation_key' => 'fixture:release:'.Str::uuid(),
                'actor_admin_id' => $this->staffIds[0], 'occurred_at' => now(), 'reason' => 'Approved isolated policy fixture']);
        }

        $receiptRead = $this->exchange('GET', self::BASE.'/receipts/'.$receiptId)->assertOk();
        $this->exchange('POST', self::BASE.'/receipts/'.$receiptId.'/qc', ['items' => [
            ['line_id' => $first['id'], 'quantity' => 1, 'result' => 'block', 'reason' => 'Systemic finding on the first line'],
        ]], ['HTTP_IF_MATCH' => $receiptRead->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk();
        self::assertSame(2, DB::table('lot_active_holds')->where('scope', 'consignment')->count(),
            'The systemic block covers every lot of the receipt.');

        return [$receiptId, $first, $second];
    }

    /** @return array{0:string,1:string,2:string,3:int} */
    public function test_f06_untracked_receipt_writes_the_aggregate_balance_row_and_no_lot(): void
    {
        // Batch-tracked: an untracked SKU is received without a lot, and this read is about lots.
        [$poId, $poLineId, $skuPublicId] = $this->committedReceivingOrder(4, tracked: true);
        $skuId = (string) DB::table('skus')->where('public_id', $skuPublicId)->value('id');
        // An untracked SKU is counted without a batch. Flipping the fixture after the order is committed is what the
        // receiving path reads at receipt time, and it is the input this check needs: the same receipt body that
        // produces a lot for a tracked SKU must produce none here.
        DB::table('skus')->where('id', $skuId)->update(['tracking_mode' => 'untracked', 'expiry_required' => false]);
        $this->loginStaff(['PERM-08', 'PERM-F06-RECEIVING-PO-READ', 'PERM-F06-EVIDENCE-STAGE', 'F06-API-001',
            'F06-API-004', 'F06-API-023', 'F06-API-006', 'F06-API-005', 'F14-API-034']);
        $po = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $body = ['purchase_order_id' => $poId, 'source_document_id' => (string) $stage->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 3]]];
        $this->exchange('POST', self::BASE.'/receipts', $body, ['HTTP_IF_MATCH' => $po->headers->get('ETag'),
            'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();

        $this->assertSame(0, DB::table('lots')->where('sku_id', $skuId)->count(), 'An untracked SKU has no lot to record.');
        $line = DB::table('receipt_lines')->where('po_line_id', $poLineId)->first();
        $this->assertNull($line->lot_id);
        $this->assertSame(3, (int) $line->received_qty);
        // One row for the SKU, with no lot, and it is where the reservation path reads stock from.
        $balances = DB::table('stock_balances')->where('sku_id', $skuId)->get();
        $this->assertCount(1, $balances);
        $this->assertNull($balances->first()->lot_id);
        $this->assertSame(3, (int) $balances->first()->quarantine_qty);
        $movement = DB::table('stock_movements')->where('sku_id', $skuId)->first();
        $this->assertNotNull($movement);
        $this->assertNull($movement->lot_id);
        $this->assertSame(3, (int) $movement->quarantine_delta);

        // A second delivery of the same untracked SKU adds to that one row instead of making a second one, which is
        // what the generated lot_key would refuse if the receiving path inserted instead of adding.
        $fresh = $this->exchange('GET', self::BASE.'/receiving/purchase-orders/'.$poId)->assertOk();
        $secondStage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'receipt_source_document'],
            UploadedFile::fake()->createWithContent('receipt-two.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->exchange('POST', self::BASE.'/receipts', ['purchase_order_id' => $poId,
            'source_document_id' => (string) $secondStage->json('data.id'),
            'received_at' => now('UTC')->subSecond()->format('Y-m-d\\TH:i:s\\Z'),
            'items' => [['po_line_id' => $poLineId, 'received_qty' => 1]]],
            ['HTTP_IF_MATCH' => $fresh->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->assertSame(0, DB::table('lots')->where('sku_id', $skuId)->count());
        $this->assertSame(1, DB::table('stock_balances')->where('sku_id', $skuId)->count());
        $this->assertSame(4, (int) DB::table('stock_balances')->where('sku_id', $skuId)->whereNull('lot_id')->value('quarantine_qty'));
    }

    private function committedReceivingOrder(int $quantity, bool $tracked = false): array
    {
        $distributorId = $this->distributor();
        DB::table('distributors')->where('id', $distributorId)->update(['status' => 'approved']);
        $skuPublicId = $this->sku();
        $skuId = $this->skuIds[array_key_last($this->skuIds)];
        if ($tracked) {
            DB::table('skus')->where('id', $skuId)->update(['tracking_mode' => 'batch']);
        }
        $now = now();
        $evidenceId = (string) DB::table('document_evidence')->insertGetId([
            'created_at' => $now, 'storage_key' => 'synthetic/commitment/'.Str::uuid(),
            'sha256' => hash('sha256', (string) Str::uuid()), 'mime_type' => 'application/pdf', 'byte_size' => 8,
            'document_type' => 'po_commitment', 'original_name' => 'fixture.pdf', 'provided_by_admin_id' => $this->ownerId,
            'provided_by_customer_id' => null, 'source_label' => 'synthetic fixture',
        ]);
        $poId = (string) DB::table('purchase_orders')->insertGetId([
            'created_at' => $now, 'updated_at' => $now, 'po_number' => 'F06-'.Str::upper(Str::random(14)),
            'distributor_id' => $distributorId, 'status' => 'draft', 'owner_approval_id' => null,
            'committed_at' => null, 'created_by' => $this->ownerId, 'currency' => 'EGP',
            'version' => 1, 'owner_authored' => false, 'commitment_evidence_id' => null,
        ]);
        $approvalId = (string) DB::table('approvals')->insertGetId([
            'created_at' => $now, 'subject_type' => 'purchase_order', 'subject_id' => $poId, 'subject_version' => 1,
            'subject_hash' => hash('sha256', (string) Str::uuid()), 'decision' => 'approved', 'approver_id' => $this->ownerId,
            'requested_by' => $this->ownerId, 'reason' => 'Synthetic receiving fixture', 'decided_at' => $now,
            'operation_key' => 'fixture:'.Str::uuid(), 'evidence_id' => null,
        ]);
        DB::table('purchase_orders')->where('id', $poId)->update(['status' => 'committed', 'owner_approval_id' => $approvalId,
            'committed_at' => $now->copy()->subSecond(), 'commitment_evidence_id' => $evidenceId, 'updated_at' => $now]);
        $lineId = (string) DB::table('purchase_order_lines')->insertGetId([
            'created_at' => $now, 'updated_at' => $now, 'purchase_order_id' => $poId, 'sku_id' => $skuId,
            'ordered_qty' => $quantity, 'unit_cost' => '2.000001', 'distributor_quote_id' => null, 'source_document_id' => null,
        ]);

        return [$poId, $lineId, $skuPublicId, $quantity];
    }

    public function test_independent_processes_create_one_purchase_order_for_same_idempotent_intent(): void
    {
        $distributor = $this->distributor();
        $sku = $this->sku();
        $key = (string) Str::uuid();
        $body = ['distributor_id' => $distributor, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 1, 'unit_cost' => '1.000001',
        ]]];
        $request = ['method' => 'POST', 'path' => self::BASE.'/purchase-orders', 'body' => $body,
            'headers' => ['HTTP_IDEMPOTENCY_KEY' => $key], 'cookies' => $this->cookies,
            'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => 'session'];
        $workers = $this->startWorkers([$request, $request]);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([201, 201], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $ids = array_map(fn (array $result): string => (string) $result['body']['data']['id'], $results);
        $this->assertSame($ids[0], $ids[1]);
        $this->assertSame(1, DB::table('purchase_orders')->where('id', $ids[0])->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-012')
            ->where('request_key', strtolower($key))->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-012')
            ->where('subject_id', $ids[0])->count());
    }

    public function test_independent_processes_with_same_po_etag_allow_only_one_patch_effect(): void
    {
        $distributor = $this->distributor();
        $sku = $this->sku();
        $created = $this->exchange('POST', self::BASE.'/purchase-orders', ['distributor_id' => $distributor, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 1, 'unit_cost' => '1.000001',
        ]]], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $request = ['method' => 'PATCH', 'path' => self::BASE.'/purchase-orders/'.$id,
            'body' => ['items' => [['sku_id' => $sku, 'ordered_qty' => 2, 'unit_cost' => '1.000001']]],
            'headers' => ['HTTP_IF_MATCH' => $created->headers->get('ETag')], 'cookies' => $this->cookies,
            'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => 'session'];
        $workers = $this->startWorkers([$request, $request]);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([200, 412], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $this->assertSame('2', (string) DB::table('purchase_order_lines')->where('purchase_order_id', $id)->value('ordered_qty'));
        $this->assertSame(2, DB::table('purchase_orders')->where('id', $id)->value('version'));
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-013')
            ->where('subject_id', $id)->count());
    }

    public function test_independent_approve_and_reject_can_transition_one_submitted_revision_once(): void
    {
        $fixture = $this->prepareSubmittedOrder();
        $id = $fixture['id'];
        $ownerCookies = $fixture['owner_cookies'];
        $etag = $fixture['submitted_etag'];
        $approveKey = (string) Str::uuid();
        $rejectKey = (string) Str::uuid();
        $approve = ['method' => 'POST', 'path' => self::BASE.'/purchase-orders/'.$id.'/approve',
            'body' => ['reason' => 'Synthetic approval race'],
            'headers' => ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $approveKey],
            'cookies' => $ownerCookies, 'csrf' => $ownerCookies[AdminIdentity::CSRF], 'private_root' => $this->storageRoot];
        $reject = ['method' => 'POST', 'path' => self::BASE.'/purchase-orders/'.$id.'/reject',
            'body' => ['reason' => 'Synthetic rejection race'],
            'headers' => ['HTTP_IF_MATCH' => $etag, 'HTTP_IDEMPOTENCY_KEY' => $rejectKey],
            'cookies' => $ownerCookies, 'csrf' => $ownerCookies[AdminIdentity::CSRF], 'private_root' => $this->storageRoot];

        $workers = $this->startWorkers([$approve, $reject]);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }

        $statuses = collect($results)->pluck('status')->sort()->values()->all();
        $this->assertSame(1, count(array_filter($statuses, fn (int $status): bool => $status === 200)), json_encode($results));
        $this->assertSame(1, count(array_filter($statuses, fn (int $status): bool => in_array($status, [409, 412], true))), json_encode($results));
        $po = DB::table('purchase_orders')->where('id', $id)->first();
        $decisions = DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)->get();
        $this->assertCount(1, $decisions);
        $this->assertSame(1, DB::table('purchase_order_revisions')->where('purchase_order_id', $id)->count());
        $this->assertSame(3, (int) $po->version);
        $this->assertContains($po->status, ['draft', 'approved']);
        if ($po->status === 'approved') {
            $this->assertSame('approved', $decisions[0]->decision);
            $this->assertSame((string) $decisions[0]->id, (string) $po->owner_approval_id);
            $event = 'purchasing.purchase_order_F07-API-015';
        } else {
            $this->assertSame('rejected', $decisions[0]->decision);
            $this->assertNull($po->owner_approval_id);
            $event = 'purchasing.purchase_order_F07-API-016';
        }
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'purchase_order')->where('subject_id', $id)
            ->whereIn('event_type', ['purchasing.purchase_order_F07-API-015', 'purchasing.purchase_order_F07-API-016'])->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', $event)->where('subject_id', $id)->count());
        $receipts = DB::table('idempotency_records')->whereIn('operation', ['F07-API-015', 'F07-API-016'])
            ->whereIn('request_key', [strtolower($approveKey), strtolower($rejectKey)])->get();
        $this->assertCount(1, $receipts);
        $this->assertSame('completed', $receipts[0]->state);
        $this->assertSame(1, DB::table('procurement_evidence_staging')->where('evidence_id', $fixture['source_id'])
            ->where('state', 'consumed')->count());
    }

    public function test_independent_distinct_commit_intents_commit_once_and_keep_losing_proof_staged(): void
    {
        $fixture = $this->prepareSubmittedOrder();
        $id = $fixture['id'];
        $this->cookies = $fixture['owner_cookies'];
        $approved = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve',
            ['reason' => 'Synthetic owner approval'], ['HTTP_IF_MATCH' => $fixture['submitted_etag'],
                'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.status', 'approved');
        $approval = DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)
            ->where('decision', 'approved')->first();
        $this->cookies = $fixture['maker_cookies'];
        $proofIds = [];
        foreach (['commit-one.pdf', 'commit-two.pdf'] as $name) {
            $proof = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'po_commitment'],
                UploadedFile::fake()->createWithContent($name, self::validPdf()), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])
                ->assertCreated();
            $proofIds[] = (string) $proof->json('data.id');
        }
        $decided = Carbon::parse($approval->decided_at, 'UTC');
        $times = [$decided->copy()->addMicrosecond()->format('Y-m-d\TH:i:s.u\Z'),
            $decided->copy()->addMicroseconds(2)->format('Y-m-d\TH:i:s.u\Z')];
        $requests = [];
        foreach ($proofIds as $index => $proofId) {
            $key = (string) Str::uuid();
            $requests[] = ['method' => 'POST', 'path' => self::BASE.'/purchase-orders/'.$id.'/commit',
                'body' => ['committed_at' => $times[$index], 'evidence_id' => $proofId],
                'headers' => ['HTTP_IF_MATCH' => $approved->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => $key],
                'cookies' => $fixture['maker_cookies'], 'csrf' => $fixture['maker_cookies'][AdminIdentity::CSRF],
                'private_root' => $this->storageRoot];
        }
        $workers = $this->startWorkers($requests);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $statuses = collect($results)->pluck('status')->all();
        $this->assertSame(1, count(array_filter($statuses, fn (int $status): bool => $status === 200)), json_encode($results));
        $this->assertSame(1, count(array_filter($statuses, fn (int $status): bool => in_array($status, [409, 412], true))), json_encode($results));
        $po = DB::table('purchase_orders')->where('id', $id)->first();
        $this->assertSame('committed', $po->status);
        $winner = (string) $po->commitment_evidence_id;
        $loser = $winner === $proofIds[0] ? $proofIds[1] : $proofIds[0];
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $winner)->value('state'));
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $loser)->value('state'));
        $this->assertSame(1, DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)
            ->where('decision', 'approved')->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-017')
            ->where('subject_id', $id)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-017')->where('state', 'completed')
            ->where('result_id', $id)->count());
    }

    public function test_typed_po_proof_rechecks_read_scope_after_private_io_and_allows_current_historical_reader(): void
    {
        $fixture = $this->prepareSubmittedOrder();
        $id = $fixture['id'];
        $sourceId = $fixture['source_id'];
        DB::table('admin_sessions')->where('admin_user_id', $this->staffIds[0])->update(['revoked_at' => now()]);
        DB::table('procurement_evidence_staging')->where('evidence_id', $sourceId)->update([
            'created_at' => Carbon::now()->subDays(2)->format('Y-m-d H:i:s.u'),
            'expires_at' => Carbon::now()->subDay()->format('Y-m-d H:i:s.u'),
        ]);

        // PO-bound proof is an immutable subject record. A current authorized
        // owner reader can retrieve it after the original uploader session and
        // staging expiry, without extending that exception to legacy types.
        $this->cookies = $fixture['owner_cookies'];
        $historical = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$sourceId.'/content')->assertOk();
        $this->assertSame(self::validPdf(), $historical->getContent());
        $downloadAudits = DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')
            ->where('subject_id', $sourceId)->count();
        $ownerRole = DB::table('admin_roles')->where('code', 'owner')->first();
        $originalCodes = json_decode($ownerRole->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        $ownerSession = DB::table('admin_sessions')->where('handle_hash', app(AdminIdentity::class)->digest(
            'session', $fixture['owner_cookies'][AdminIdentity::COOKIE]))->first();
        $originalMfaAt = $ownerSession->mfa_verified_at;

        foreach (['F14-API-036', 'F07-API-011', 'PERM-06'] as $revokedCode) {
            $this->withFileReadRevocation(function () use ($ownerRole, $revokedCode): void {
                $this->mutateRoleCodesSeparately((string) $ownerRole->id,
                    fn (array $codes): array => array_values(array_diff($codes, [$revokedCode])));
            }, function () use ($sourceId, $revokedCode, $downloadAudits): void {
                $denied = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$sourceId.'/content');
                $this->assertContains($denied->status(), $revokedCode === 'F14-API-036' ? [403] : [404]);
                $this->assertNotSame(self::validPdf(), $denied->getContent());
                $this->assertSame($downloadAudits, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')
                    ->where('subject_id', $sourceId)->count());
            });
            DB::table('admin_roles')->where('id', $ownerRole->id)->update(['permission_codes' => json_encode($originalCodes, JSON_THROW_ON_ERROR)]);
        }

        $this->withFileReadRevocation(function () use ($ownerSession): void {
            $this->mutateSessionSeparately((string) $ownerSession->handle_hash, ['revoked_at' => Carbon::now()->format('Y-m-d H:i:s.u')]);
        }, function () use ($sourceId, $downloadAudits): void {
            $denied = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$sourceId.'/content');
            $this->assertSame(401, $denied->status(), $denied->getContent());
            $this->assertNotSame(self::validPdf(), $denied->getContent());
            $this->assertSame($downloadAudits, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')
                ->where('subject_id', $sourceId)->count());
        });
        DB::table('admin_sessions')->where('handle_hash', $ownerSession->handle_hash)->update(['revoked_at' => null]);

        $this->withFileReadRevocation(function () use ($ownerSession): void {
            $this->mutateSessionSeparately((string) $ownerSession->handle_hash, [
                'mfa_verified_at' => Carbon::now()->subDays(1)->format('Y-m-d H:i:s.u'),
            ]);
        }, function () use ($sourceId, $downloadAudits): void {
            $denied = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$sourceId.'/content');
            $this->assertSame(403, $denied->status());
            $this->assertSame('MFA_REQUIRED', $denied->json('code'));
            $this->assertNotSame(self::validPdf(), $denied->getContent());
            $this->assertSame($downloadAudits, DB::table('audit_events')->where('event_type', 'procurement.evidence_downloaded')
                ->where('subject_id', $sourceId)->count());
        });
        DB::table('admin_sessions')->where('handle_hash', $ownerSession->handle_hash)->update(['mfa_verified_at' => $originalMfaAt]);

        $approvalKey = (string) Str::uuid();
        $approvePath = self::BASE.'/purchase-orders/'.$id.'/approve';
        $this->withFileReadRevocation(function () use ($ownerRole): void {
            $this->mutateRoleCodesSeparately((string) $ownerRole->id,
                fn (array $codes): array => array_values(array_diff($codes, ['F07-API-011'])));
        }, function () use ($approvePath, $fixture, $approvalKey, $id, $sourceId): void {
            $denied = $this->exchange('POST', $approvePath, ['reason' => 'Synthetic revocation check'], [
                'HTTP_IF_MATCH' => $fixture['submitted_etag'], 'HTTP_IDEMPOTENCY_KEY' => $approvalKey,
            ]);
            $this->assertSame(403, $denied->status());
            $this->assertSame('submitted', DB::table('purchase_orders')->where('id', $id)->value('status'));
            $this->assertSame(0, DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)->count());
            $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $sourceId)->value('state'));
            $this->assertSame(0, DB::table('audit_events')->where('event_type', 'purchasing.purchase_order_F07-API-015')
                ->where('subject_id', $id)->count());
            $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F07-API-015')
                ->where('request_key', strtolower($approvalKey))->count());
        });
        DB::table('admin_roles')->where('id', $ownerRole->id)->update(['permission_codes' => json_encode($originalCodes, JSON_THROW_ON_ERROR)]);
    }

    public function test_distributor_terms_wrong_type_and_missing_evidence_grant_have_no_effect(): void
    {
        $quoteEvidence = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_quality'],
            UploadedFile::fake()->createWithContent('quality.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Wrong typed evidence',
            'terms_document_id' => (string) $quoteEvidence->json('data.id')],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertNotFound();
        $typed = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'distributor_terms'],
            UploadedFile::fake()->createWithContent('terms.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $role = DB::table('admin_roles')->where('code', 'owner')->first();
        $codes = array_values(array_diff(json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR), ['F14-API-034']));
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR)]);
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Denied evidence grant',
            'terms_document_id' => (string) $typed->json('data.id')],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, DB::table('distributors')->where('legal_name', 'Wrong typed evidence')->orWhere('legal_name', 'Denied evidence grant')->count());
        $this->assertSame(2, DB::table('procurement_evidence_staging')->whereIn('evidence_id', [
            (string) $quoteEvidence->json('data.id'), (string) $typed->json('data.id'),
        ])->where('state', 'staged')->count());
    }

    public function test_procurement_upload_scanner_and_corrupt_content_fail_closed_without_false_effects(): void
    {
        $beforeFiles = Storage::disk('catalog_private')->allFiles('evidence');
        $beforeEvidence = DB::table('document_evidence')->count();
        $beforeStage = DB::table('procurement_evidence_staging')->count();
        $beforeReceipts = DB::table('idempotency_records')->where('operation', 'F14-API-034')->count();
        $beforeAudits = DB::table('audit_events')->where('event_type', 'procurement.evidence_staged')->count();
        foreach ([['unavailable', 503], ['rejected', 422]] as [$outcome, $status]) {
            config(['catalog_evidence.synthetic_scanner_outcome' => $outcome]);
            $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
                UploadedFile::fake()->createWithContent('scanner.pdf', self::validPdf()),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus($status);
            $this->assertSame($beforeEvidence, DB::table('document_evidence')->count());
            $this->assertSame($beforeStage, DB::table('procurement_evidence_staging')->count());
            $this->assertSame($beforeReceipts, DB::table('idempotency_records')->where('operation', 'F14-API-034')->count());
            $this->assertSame($beforeAudits, DB::table('audit_events')->where('event_type', 'procurement.evidence_staged')->count());
            $this->assertSame($beforeFiles, Storage::disk('catalog_private')->allFiles('evidence'));
        }
        config(['catalog_evidence.synthetic_scanner_outcome' => 'clean']);
        $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('bad.pdf', '%PDF-1.4 malformed'),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame($beforeEvidence, DB::table('document_evidence')->count());

        $distributor = $this->distributor();
        $sku = $this->sku();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('corruptible.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $this->exchange('POST', self::BASE.'/distributor-quotes', ['distributor_id' => $distributor, 'sku_id' => $sku,
            'unit_cost' => '1.000000', 'quote_date' => '2026-12-09', 'pack_basis' => 'single',
            'terms_document_id' => $evidenceId], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $storageKey = (string) DB::table('document_evidence')->where('id', $evidenceId)->value('storage_key');
        $path = Storage::disk('catalog_private')->path($storageKey);
        $storedBytes = (string) file_get_contents($path);
        $marker = 'Synthetic terms fixture';
        $corruptBytes = str_replace($marker, str_repeat('X', strlen($marker)), $storedBytes);
        $this->assertNotSame($storedBytes, $corruptBytes);
        $this->assertSame(strlen($storedBytes), strlen($corruptBytes));
        $this->assertSame(strlen($corruptBytes), file_put_contents($path, $corruptBytes));
        clearstatcache(true, $path);
        $this->assertNotSame(DB::table('document_evidence')->where('id', $evidenceId)->value('sha256'), hash_file('sha256', $path));
        $missing = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content');
        $this->assertGreaterThanOrEqual(500, $missing->status());
        $this->assertNotSame(self::validPdf(), $missing->getContent());
        Storage::disk('catalog_private')->put($storageKey, self::validPdf());
        Storage::disk('catalog_private')->delete($storageKey);
        $missingAgain = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content');
        $this->assertGreaterThanOrEqual(500, $missingAgain->status());
        $this->assertNotSame(self::validPdf(), $missingAgain->getContent());
    }

    public function test_procurement_transaction_audit_fault_rolls_back_upload_and_typed_parent_binding(): void
    {
        $beforeFiles = Storage::disk('catalog_private')->allFiles('evidence');
        $failNextAudit = false;
        DB::connection()->beforeExecuting(static function (string $query) use (&$failNextAudit): void {
            if ($failNextAudit && str_contains(strtolower($query), 'insert into `audit_events`')) {
                $failNextAudit = false;
                throw new \RuntimeException('Synthetic procurement audit fault');
            }
        });
        $failNextAudit = true;
        $key = (string) Str::uuid();
        $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'distributor_terms'],
            UploadedFile::fake()->createWithContent('rollback.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(500);
        $this->assertSame(0, DB::table('document_evidence')->count());
        $this->assertSame(0, DB::table('procurement_evidence_staging')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F14-API-034')
            ->where('request_key', strtolower($key))->count());
        $this->assertSame($beforeFiles, Storage::disk('catalog_private')->allFiles('evidence'));

        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'distributor_terms'],
            UploadedFile::fake()->createWithContent('pending-rollback.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $priorMatchingDistributors = DB::table('distributors')->where('legal_name', 'Must roll back')->count();
        $failNextAudit = true;
        $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Must roll back', 'terms_document_id' => $evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(500);
        $this->assertSame($priorMatchingDistributors, DB::table('distributors')->where('legal_name', 'Must roll back')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(1, DB::table('document_evidence')->where('id', $evidenceId)->count());

        $quoteDistributor = $this->distributor();
        $quoteSku = $this->sku();
        $quoteStage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('quote-rollback.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $quoteEvidenceId = (string) $quoteStage->json('data.id');
        $beforeQuotes = DB::table('distributor_quotes')->count();
        $quoteKey = (string) Str::uuid();
        $failNextAudit = true;
        $this->exchange('POST', self::BASE.'/distributor-quotes', ['distributor_id' => $quoteDistributor,
            'sku_id' => $quoteSku, 'unit_cost' => '1.000000', 'quote_date' => '2026-12-09',
            'pack_basis' => 'single', 'terms_document_id' => $quoteEvidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => $quoteKey])->assertStatus(500);
        $this->assertSame($beforeQuotes, DB::table('distributor_quotes')->count());
        $this->assertSame('staged', DB::table('procurement_evidence_staging')->where('evidence_id', $quoteEvidenceId)->value('state'));
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F07-API-008')
            ->where('request_key', strtolower($quoteKey))->count());
    }

    public function test_independent_processes_replay_one_quote_intent_once(): void
    {
        $distributorId = $this->distributor();
        $sku = $this->sku();
        $key = (string) Str::uuid();
        $body = ['distributor_id' => $distributorId, 'sku_id' => $sku, 'unit_cost' => '9.000001',
            'quote_date' => '2026-12-09', 'valid_until' => null, 'terms_document_id' => null,
            'quality_document_id' => null, 'pack_basis' => 'single'];
        $request = ['method' => 'POST', 'path' => self::BASE.'/distributor-quotes', 'body' => $body,
            'headers' => ['HTTP_IDEMPOTENCY_KEY' => $key], 'cookies' => $this->cookies,
            'csrf' => $this->cookies[AdminIdentity::CSRF], 'barrier_point' => 'session'];
        $workers = $this->startWorkers([$request, $request]);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([201, 201], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $quoteId = (string) $results[0]['body']['data']['id'];
        $this->assertSame($quoteId, (string) $results[1]['body']['data']['id']);
        $this->assertSame(1, DB::table('distributor_quotes')->where('id', $quoteId)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-008')
            ->where('request_key', strtolower($key))->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.quote_recorded')
            ->where('subject_id', $quoteId)->count());
        $this->assertSame('9.000001', DB::table('distributor_quotes')->where('id', $quoteId)->value('unit_cost'));
    }

    public function test_independent_processes_replay_identical_upload_without_duplicate_blob_or_evidence(): void
    {
        $key = (string) Str::uuid();
        $bytes = self::validPdf();
        mkdir($this->storageRoot, 0777, true);
        $firstFile = $this->storageRoot.DIRECTORY_SEPARATOR.'upload-a.pdf';
        $secondFile = $this->storageRoot.DIRECTORY_SEPARATOR.'upload-b.pdf';
        $objectRoot = $this->storageRoot.DIRECTORY_SEPARATOR.'objects';
        config(['filesystems.disks.catalog_private.root' => $objectRoot]);
        Storage::forgetDisk('catalog_private');
        file_put_contents($firstFile, $bytes);
        file_put_contents($secondFile, $bytes);
        $base = ['method' => 'POST', 'path' => self::BASE.'/procurement-evidence/staging',
            'body' => ['document_type' => 'quote_terms'], 'headers' => ['HTTP_IDEMPOTENCY_KEY' => $key],
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF], 'private_root' => $objectRoot];
        $workers = $this->startWorkers([
            $base + ['file_path' => $firstFile, 'file_name' => 'terms-a.pdf', 'mime_type' => 'application/pdf'],
            $base + ['file_path' => $secondFile, 'file_name' => 'terms-b.pdf', 'mime_type' => 'application/pdf'],
        ]);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([201, 201], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $ids = array_map(fn (array $result): string => (string) $result['body']['data']['id'], $results);
        $this->assertSame($ids[0], $ids[1]);
        $handles = array_values(array_filter(array_map(fn (array $result) => $result['body']['data']['staging_handle'] ?? null, $results)));
        $this->assertCount(1, $handles);
        $this->assertSame(1, DB::table('document_evidence')->where('id', $ids[0])->count());
        $this->assertSame(1, DB::table('procurement_evidence_staging')->where('evidence_id', $ids[0])->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F14-API-034')
            ->where('request_key', strtolower($key))->count());
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'procurement.evidence_staged')
            ->where('subject_id', $ids[0])->count());
        $stored = Storage::disk('catalog_private')->allFiles('evidence');
        $this->assertCount(1, $stored);
        $this->assertSame(hash('sha256', $bytes), hash_file('sha256', Storage::disk('catalog_private')->path($stored[0])));
        $changedBytes = str_replace('Synthetic terms fixture', 'Different terms fixture', $bytes);
        $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('changed.pdf', $changedBytes),
            ['HTTP_IDEMPOTENCY_KEY' => $key])->assertStatus(409);
        $this->assertSame(1, DB::table('document_evidence')->count());
        $this->assertCount(1, Storage::disk('catalog_private')->allFiles('evidence'));
    }

    public function test_independent_quote_intents_cannot_consume_one_staged_evidence_twice(): void
    {
        $distributorA = $this->distributor();
        $distributorB = $this->distributor();
        $skuA = $this->sku();
        $skuB = $this->sku();
        $stage = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'quote_terms'],
            UploadedFile::fake()->createWithContent('shared-terms.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $stage->json('data.id');
        $requests = [];
        foreach ([[$distributorA, $skuA], [$distributorB, $skuB]] as [$distributor, $sku]) {
            $requests[] = ['method' => 'POST', 'path' => self::BASE.'/distributor-quotes',
                'body' => ['distributor_id' => $distributor, 'sku_id' => $sku, 'unit_cost' => '8.000001',
                    'quote_date' => '2026-12-09', 'pack_basis' => 'single', 'terms_document_id' => $evidenceId],
                'headers' => ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()], 'cookies' => $this->cookies,
                'csrf' => $this->cookies[AdminIdentity::CSRF]];
        }
        $workers = $this->startWorkers($requests);
        try {
            file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $results = $this->collectWorkers($workers);
        } catch (Throwable $exception) {
            $this->releaseWorkers($workers);
            throw $exception;
        }
        $this->assertSame([201, 404], collect($results)->pluck('status')->sort()->values()->all(), json_encode($results));
        $this->assertSame(1, DB::table('distributor_quotes')->where('terms_document_id', $evidenceId)->count());
        $this->assertSame('consumed', DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->value('state'));
        $this->assertSame(1, DB::table('audit_events')->where('event_type', 'purchasing.quote_recorded')->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F07-API-008')->count());
    }

    /**
     * Pause request one after its committed empty receipt probe, let request
     * two complete the identical command, then resume request one into the
     * actual preflight failure/fallback-replay path.
     *
     * @return array{0:array,1:array}
     */
    private function replayProbeRace(array $firstRequest, array $secondRequest): array
    {
        $firstRequest['barrier_point'] = 'after-replay-probe';
        $first = $this->startWorkers([$firstRequest]);
        file_put_contents($first['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
        $this->waitForWorkerMarker($first, '1.after-replay-probe');

        $secondRequest['barrier_point'] = 'session';
        $second = $this->startWorkers([$secondRequest]);
        file_put_contents($second['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
        $secondResult = $this->collectWorkers($second)[0];

        file_put_contents($first['barrierPath'].DIRECTORY_SEPARATOR.'release-probe', 'release', LOCK_EX);
        $firstResult = $this->collectWorkers($first)[0];

        return [$firstResult, $secondResult];
    }

    /**
     * Waits for the worker's marker to carry its content, not merely to exist.
     *
     * The worker writes the marker with `file_put_contents(..., LOCK_EX)`, which creates the file and then
     * writes into it, so a reader that stops at the file's existence can read zero bytes and call a
     * scheduling hiccup a failure. This waits for the value and, on a timeout, says what it waited for and
     * for how long, which is what makes a stall distinguishable from a slow machine.
     */
    private function waitForWorkerMarker(array $workers, string $marker, string $expected = 'committed'): void
    {
        $timeout = 120.0;
        $deadline = microtime(true) + $timeout;
        $path = $workers['barrierPath'].DIRECTORY_SEPARATOR.$marker;
        $content = '';
        while (microtime(true) < $deadline) {
            $content = is_file($path) ? (string) file_get_contents($path) : '';
            if ($content === $expected) {
                return;
            }
            usleep(2000);
        }
        $this->releaseWorkers($workers);
        $this->fail(sprintf('Waited %.0fs for %s to read "%s"; it read "%s".', $timeout, $path, $expected, $content));
    }

    private function withFileReadRevocation(callable $revoke, callable $request): void
    {
        $filesystem = app('filesystem');
        $disk = $filesystem->disk('catalog_private');
        $wrappedDisk = \Mockery::mock($disk)->makePartial();
        $wrappedDisk->shouldReceive('readStream')->once()->andReturnUsing(function (string $path) use ($disk, $revoke) {
            $bytes = $disk->get($path);
            $stream = fopen('php://temp', 'w+b');
            if (! is_resource($stream)) {
                throw new \RuntimeException('Synthetic read barrier could not create a byte stream.');
            }
            fwrite($stream, $bytes);
            rewind($stream);
            $revoke();

            return $stream;
        });
        $manager = \Mockery::mock($filesystem)->makePartial();
        $manager->shouldReceive('disk')->with('catalog_private')->andReturn($wrappedDisk);
        Storage::swap($manager);
        try {
            $request();
        } finally {
            Storage::swap($filesystem);
        }
    }

    private function mutateRoleCodesSeparately(string $roleId, callable $mutate): void
    {
        $this->withSeparateMySqlConnection(function ($connection) use ($roleId, $mutate): void {
            $role = $connection->table('admin_roles')->where('id', $roleId)->first();
            $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            $connection->table('admin_roles')->where('id', $roleId)->update([
                'permission_codes' => json_encode($mutate($codes), JSON_THROW_ON_ERROR),
            ]);
        });
    }

    private function mutateSessionSeparately(string $sessionHandleHash, array $fields): void
    {
        if (array_diff(array_keys($fields), ['revoked_at', 'mfa_verified_at']) !== []) {
            throw new \InvalidArgumentException('Unsupported synthetic session mutation.');
        }
        $this->withSeparateMySqlConnection(fn ($connection) => $connection->table('admin_sessions')
            ->where('handle_hash', $sessionHandleHash)->update($fields));
    }

    private function withSeparateMySqlConnection(callable $callback): void
    {
        config(['database.connections.procurement_revoker' => config('database.connections.mysql')]);
        DB::purge('procurement_revoker');
        try {
            $callback(DB::connection('procurement_revoker'));
        } finally {
            DB::disconnect('procurement_revoker');
            DB::purge('procurement_revoker');
        }
    }

    private function startWorkers(array $requests): array
    {
        $input = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f07-procurement-input-'.bin2hex(random_bytes(8)).'.json';
        $barrierPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f07-procurement-barrier-'.bin2hex(random_bytes(8));
        mkdir($barrierPath);
        file_put_contents($input, json_encode(['workers' => array_combine(range(1, count($requests)), $requests)], JSON_THROW_ON_ERROR));
        $processes = [];
        $pipes = [];
        foreach (array_keys($requests) as $index => $_) {
            $id = $index + 1;
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/procurement_worker.php', $input, $barrierPath, (string) $id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $workerPipes, dirname(__DIR__, 2));
            $this->assertIsResource($process);
            fclose($workerPipes[0]);
            $processes[$id] = $process;
            $pipes[$id] = $workerPipes;
        }
        // Laravel worker startup can exceed 30s in a full isolated MySQL run.
        // Keep the barrier bounded while allowing both independent processes to boot.
        $deadline = microtime(true) + 120;
        do {
            if (count(glob($barrierPath.DIRECTORY_SEPARATOR.'*.session') ?: []) === count($requests)) {
                return compact('input', 'barrierPath', 'processes', 'pipes');
            }
            foreach ($processes as $process) {
                if (! proc_get_status($process)['running']) {
                    break 2;
                }
            }
            usleep(1000);
        } while (microtime(true) < $deadline);
        $workers = compact('input', 'barrierPath', 'processes', 'pipes');
        $diagnostics = $this->releaseWorkers($workers);
        $this->fail('Independent procurement workers did not reach the session barrier: '.json_encode($diagnostics));
    }

    private function collectWorkers(array $workers): array
    {
        $results = [];
        try {
            foreach ($workers['processes'] as $id => $process) {
                $stdout = stream_get_contents($workers['pipes'][$id][1]);
                $stderr = stream_get_contents($workers['pipes'][$id][2]);
                fclose($workers['pipes'][$id][1]);
                fclose($workers['pipes'][$id][2]);
                $this->assertSame(0, proc_close($process), 'Worker '.$id.' failed: '.$stderr.' '.$stdout);
                $results[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            }
        } finally {
            @unlink($workers['input']);
            foreach (glob($workers['barrierPath'].DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
                @unlink($path);
            }
            @rmdir($workers['barrierPath']);
        }

        return $results;
    }

    private function releaseWorkers(array $workers): array
    {
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release-probe', 'release', LOCK_EX);
        $diagnostics = [];
        foreach ($workers['processes'] as $id => $process) {
            $stdout = stream_get_contents($workers['pipes'][$id][1]);
            $stderr = stream_get_contents($workers['pipes'][$id][2]);
            $diagnostics[$id] = ['stdout' => $stdout, 'stderr' => $stderr];
            fclose($workers['pipes'][$id][1]);
            fclose($workers['pipes'][$id][2]);
            proc_close($process);
        }
        @unlink($workers['input']);
        foreach (glob($workers['barrierPath'].DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
            @unlink($path);
        }
        @rmdir($workers['barrierPath']);

        return $diagnostics;
    }

    /** @return array{id:string,source_id:string,submitted_etag:string,owner_cookies:array,maker_cookies:array} */
    private function prepareSubmittedOrder(): array
    {
        $distributorId = $this->distributor();
        DB::table('distributors')->where('id', $distributorId)->update(['status' => 'approved']);
        $sku = $this->sku();
        $ownerCookies = $this->cookies;
        $this->loginStaff(['PERM-06', 'PERM-07', 'F07-API-010', 'F07-API-011', 'F07-API-012', 'F07-API-013',
            'F07-API-014', 'F07-API-017', 'F14-API-034', 'F14-API-035', 'F14-API-036']);
        $source = $this->multipart('POST', self::BASE.'/procurement-evidence/staging', ['document_type' => 'po_line_source'],
            UploadedFile::fake()->createWithContent('race-source.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $sourceId = (string) $source->json('data.id');
        $created = $this->exchange('POST', self::BASE.'/purchase-orders', ['distributor_id' => $distributorId, 'items' => [[
            'sku_id' => $sku, 'ordered_qty' => 1, 'unit_cost' => '2.000001', 'source_document_id' => $sourceId,
        ]]], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $created->json('data.id');
        $submitted = $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/submit', [], [
            'HTTP_IF_MATCH' => $created->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertOk()->assertJsonPath('data.status', 'submitted');
        $makerCookies = $this->cookies;

        return ['id' => $id, 'source_id' => $sourceId, 'submitted_etag' => $submitted->headers->get('ETag'),
            'owner_cookies' => $ownerCookies, 'maker_cookies' => $makerCookies];
    }

    public function test_a_handover_document_is_staged_for_the_dispatch_grant_and_not_for_a_session_without_it(): void
    {
        // F05-API-009 requires a document of this type, so the console has to be able to stage one: the session offers
        // it (DR-F05-DISPATCH-EVIDENCE-GRANT-001) and this asserts the endpoint accepts it, and that a session without
        // the pick write cannot write one even when it asks directly.
        // A role that may dispatch and stage: the type is accepted and the row is written as that type. The owner is
        // not used here because `bootstrap()` refuses to provision a second one, and this class already has one.
        $this->loginStaff(['PERM-F05-PICK-WRITE', 'F14-API-034']);
        $upload = $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
            ['document_type' => 'dispatch_handover'],
            UploadedFile::fake()->createWithContent('handover.pdf', self::validPdf()),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $upload->json('data.id');
        self::assertSame('dispatch_handover', $upload->json('data.document_type'));
        self::assertSame('dispatch_handover',
            DB::table('document_evidence')->where('id', $evidenceId)->value('document_type'));

        // A session holding the order read and not the pick write: the same upload is refused by the grant, and no
        // second row is written. This harness surfaces the refusal as the exception the abort raised rather than as a
        // rendered response, so the status is read from it; the refusal itself is what is being asserted.
        $this->loginStaff(['PERM-F04-ORDER-READ', 'F04-API-010', 'F04-API-011']);
        $refusal = null;
        try {
            $this->multipart('POST', self::BASE.'/procurement-evidence/staging',
                ['document_type' => 'dispatch_handover'],
                UploadedFile::fake()->createWithContent('handover.pdf', self::validPdf()),
                ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        } catch (HttpExceptionInterface $exception) {
            $refusal = $exception->getStatusCode();
        }
        self::assertSame(403, $refusal, 'a session without the pick write must not stage a handover document');
        self::assertSame(1, DB::table('document_evidence')->where('document_type', 'dispatch_handover')->count());
    }

    private function loginOwner(): void
    {
        app(AdminIdentity::class)->bootstrap('procurement-owner', 'Synthetic Procurement Owner', self::PASSWORD);
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'procurement-owner', 'password' => self::PASSWORD])->assertOk();
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $cipher = DB::table('auth_factors')->where('enrollment_state', 'pending')->value('secret_ciphertext');
        $secret = base64_decode(Crypt::decryptString($cipher));
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $this->totp($secret)])->assertOk();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'procurement-owner', 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $cipher = DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext');
        $secret = base64_decode(Crypt::decryptString($cipher));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($secret)])->assertOk();
        $this->ownerId = (string) DB::table('admin_owner_bootstrap')->value('owner_id');
    }

    private function loginStaff(array $permissions): void
    {
        $now = now();
        $staffId = (string) DB::table('admin_users')->insertGetId(['username' => 'po-maker-'.Str::lower(Str::random(8)),
            'display_name' => 'Synthetic PO Maker', 'password_hash' => password_hash('Synthetic PO maker phrase 2026', PASSWORD_ARGON2ID),
            'status' => 'active', 'version' => 1, 'auth_version' => 1, 'mfa_initialized_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        $this->staffIds[] = $staffId;
        $roleId = (string) DB::table('admin_roles')->insertGetId(['code' => 'fixture-po-'.Str::lower(Str::random(8)),
            'name' => 'Synthetic PO Maker', 'permission_codes' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR),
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
            'password' => 'Synthetic PO maker phrase 2026'])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($secret)])->assertOk();
    }

    private function distributor(): string
    {
        $result = $this->exchange('POST', self::BASE.'/distributors', ['legal_name' => 'Synthetic distributor'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $id = (string) $result->json('data.id');
        $this->distributorIds[] = $id;

        return $id;
    }

    private function sku(): string
    {
        $now = now();
        DB::table('categories')->insert(['name_ar' => 'صنف تجريبي', 'name_en' => 'Synthetic category',
            'active' => false, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $category = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        $this->categoryIds[] = $category;
        $publicId = (string) Str::ulid();
        DB::table('skus')->insert(['sku_code' => 'PROC-'.Str::upper(Str::random(10)),
            'public_id' => $publicId, 'category_id' => $category, 'name_ar' => 'صنف اختبار', 'name_en' => 'Synthetic SKU',
            'pack_variant' => 'single', 'pack_units' => 1, 'tracking_mode' => 'untracked', 'expiry_required' => false,
            'publication_status' => 'draft', 'currency' => 'EGP', 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        $this->skuIds[] = $id;

        return $publicId;
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            in_array($method, ['GET', 'HEAD'], true) ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        $this->captureCookies($response);

        return $response;
    }

    private function multipart(string $method, string $path, array $fields, UploadedFile $file, array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '',
            'CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic-test-boundary'];
        $response = $this->call($method, $path, $fields, $this->cookies, ['file' => $file], $server);
        if ($response->exception instanceof QueryException) {
            // Never echo query bindings or a connection string into CI.
            $error = $response->exception;
            $detail = (string) ($error->errorInfo[2] ?? '');
            preg_match("/(?:constraint|column| key) ['`]?([A-Za-z0-9_]+)['`]?/i", $detail, $identifier);
            self::fail('Synthetic evidence SQLSTATE '.($error->errorInfo[0] ?? 'unknown').'/'.($error->errorInfo[1] ?? 'unknown')
                .' on '.($identifier[1] ?? 'unnamed constraint').' for '.($fields['document_type'] ?? 'unspecified type'));
        }
        $this->captureCookies($response);

        return $response;
    }

    private function captureCookies(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }
    }

    private function totp(string $secret): string
    {
        return AdminIdentity::totpForStep($secret, intdiv(now()->timestamp, 30));
    }

    private static function validPdf(): string
    {
        $prefix = "%PDF-1.4\n% Synthetic terms fixture\n";
        $body = $prefix."1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $xref = strlen($body);
        $body .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', strlen($prefix))." 00000 n \n";

        return $body."trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    private function removeTree(string $path): void
    {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $entry) {
            $child = $path.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($child) && ! is_link($child)) {
                $this->removeTree($child);
            } else {
                @unlink($child);
            }
        }
        @rmdir($path);
    }
}
