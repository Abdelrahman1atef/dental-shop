<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use App\Purchasing\PurchaseOrderRevisionService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ProcurementQuotesMySqlTest extends TestCase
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
                        'F07-API-014', 'F07-API-015', 'F07-API-016', 'F07-API-017', 'F14-API-034'])->delete();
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

    public function test_purchase_order_submission_rejection_resubmission_preserves_revisions_and_denies_owner_self_approval(): void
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
        $this->exchange('POST', self::BASE.'/purchase-orders/'.$id.'/approve', ['reason' => 'Synthetic owner decision'], [
            'HTTP_IF_MATCH' => $resubmitted->headers->get('ETag'), 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(),
        ])->assertStatus(409); // owner-authored order remains DEP-014 blocked
        $this->assertSame('submitted', DB::table('purchase_orders')->where('id', $id)->value('status'));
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
        $now = Carbon::parse(DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc, 'UTC');
        $times = [$now->copy()->subMilliseconds(100)->format('Y-m-d\TH:i:s.u\Z'),
            $now->copy()->subMilliseconds(50)->format('Y-m-d\TH:i:s.u\Z')];
        $this->assertGreaterThan(Carbon::parse($approval->decided_at, 'UTC'), Carbon::parse($times[0], 'UTC'));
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

    private function waitForWorkerMarker(array $workers, string $marker): void
    {
        $deadline = microtime(true) + 120;
        $path = $workers['barrierPath'].DIRECTORY_SEPARATOR.$marker;
        while (! is_file($path) && microtime(true) < $deadline) {
            usleep(1000);
        }
        if (! is_file($path)) {
            $this->releaseWorkers($workers);
            $this->fail('Procurement worker missed the deterministic marker '.$marker.'.');
        }
        $this->assertSame('committed', file_get_contents($path), 'First receipt probe committed before the competitor ran.');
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
            usleep(1000);
        } while (microtime(true) < $deadline);
        $workers = compact('input', 'barrierPath', 'processes', 'pipes');
        $this->releaseWorkers($workers);
        $this->fail('Independent procurement workers did not reach the session barrier.');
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

    private function releaseWorkers(array $workers): void
    {
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
        file_put_contents($workers['barrierPath'].DIRECTORY_SEPARATOR.'release-probe', 'release', LOCK_EX);
        foreach ($workers['processes'] as $id => $process) {
            stream_get_contents($workers['pipes'][$id][1]);
            stream_get_contents($workers['pipes'][$id][2]);
            fclose($workers['pipes'][$id][1]);
            fclose($workers['pipes'][$id][2]);
            proc_close($process);
        }
        @unlink($workers['input']);
        foreach (glob($workers['barrierPath'].DIRECTORY_SEPARATOR.'*') ?: [] as $path) {
            @unlink($path);
        }
        @rmdir($workers['barrierPath']);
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
