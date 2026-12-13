<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PreparedCatalogFile;
use App\Identity\AdminIdentity;
use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebasePrincipal;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\FakeCustomerFirebaseAuth;
use Tests\TestCase;

final class CatalogEvidenceMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic evidence phrase 2026';

    private array $cookies = [];

    private ?string $ownerId = null;

    private array $skuIds = [];

    private array $categoryIds = [];

    private array $staffIds = [];

    private array $customerUids = [];

    private string $storageRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicit isolated MySQL test profile.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('e', 32)), 'cache.default' => 'array',
            'catalog_evidence.synthetic_scanner_enabled' => true, 'catalog_evidence.synthetic_scanner_outcome' => 'clean']);
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        $this->assertSame('dental_test', config('database.connections.mysql.username'));
        $this->assertFalse((bool) config('admin_identity.owner_preview'));
        $this->assertSame(0, DB::table('admin_owner_bootstrap')->count());
        $this->storageRoot = storage_path('framework/testing/catalog-evidence/'.Str::uuid());
        config(['filesystems.disks.catalog_private.root' => $this->storageRoot]);
        Storage::forgetDisk('catalog_private');
        $this->loginOwner();
    }

    protected function tearDown(): void
    {
        if ($this->ownerId !== null && isset($this->app)) {
            DB::transaction(function (): void {
                $skuRows = DB::table('skus')->whereIn('id', $this->skuIds)->get(['id']);
                $internal = $skuRows->pluck('id')->map('strval')->all();
                DB::table('product_documents')->whereIn('sku_id', $internal)->delete();
                DB::table('sku_media')->whereIn('sku_id', $internal)->delete();
                DB::table('document_evidence')->where('provided_by_admin_id', $this->ownerId)->delete();
                DB::table('skus')->whereIn('id', $internal)->delete();
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->ownerId)->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->delete();
                DB::table('categories')->whereIn('id', $this->categoryIds)->delete();
                DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_security_proofs')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_security_proofs')->where('issued_by', $this->ownerId)->delete();
                DB::table('auth_factors')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_identity_replays')->where('actor_id', $this->ownerId)->delete();
                DB::table('admin_owner_bootstrap')->where('owner_id', $this->ownerId)->delete();
                DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_role_assignments')->where('assigned_by', $this->ownerId)->delete();
                if ($this->staffIds !== []) {
                    DB::table('audit_events')->whereIn('actor_admin_id', $this->staffIds)->delete();
                    DB::table('audit_events')->where('subject_type', 'admin')->whereIn('subject_id', $this->staffIds)->delete();
                    DB::table('admin_security_proofs')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_security_proofs')->whereIn('issued_by', $this->staffIds)->delete();
                    DB::table('admin_sessions')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('auth_factors')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_identity_replays')->whereIn('actor_id', $this->staffIds)->delete();
                    DB::table('admin_role_assignments')->whereIn('admin_user_id', $this->staffIds)->delete();
                    DB::table('admin_role_assignments')->whereIn('assigned_by', $this->staffIds)->delete();
                    DB::table('admin_users')->whereIn('id', $this->staffIds)->delete();
                }
                DB::table('admin_roles')->where('code', 'owner')->delete();
                DB::table('admin_users')->where('id', $this->ownerId)->delete();
                if ($this->customerUids !== []) {
                    $customerIds = DB::table('customers')->whereIn('firebase_uid', $this->customerUids)->pluck('id')->all();
                    DB::table('audit_events')->whereIn('actor_customer_id', $customerIds)->delete();
                    DB::table('customer_identity_idempotency')->whereIn('firebase_uid', $this->customerUids)->delete();
                    DB::table('customers')->whereIn('firebase_uid', $this->customerUids)->delete();
                }
            });
        }
        $this->removeTree($this->storageRoot);
        parent::tearDown();
    }

    public function test_the_preview_refuses_an_object_that_is_not_an_image(): void
    {
        // The public route and this preview now share CatalogPrivateStorage::openImage, so the refusal is
        // one definition; this is the test that keeps the preview's own path to it alive.
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة', 'name_en' => 'Broken media'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->skuIds[] = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $etag = (string) $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->headers->get('ETag');

        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $this->assertIsString($png);
        $mediaId = (string) $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media',
            ['alt_en' => 'Broken image', 'sort_order' => '0'],
            UploadedFile::fake()->createWithContent('image.png', $png),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertCreated()->json('data.id');
        // The row and its key are legitimate; the bytes are not an image, which is what a corrupt or
        // hostile object looks like once it is past the upload rules.
        Storage::disk('catalog_private')->put(
            (string) DB::table('sku_media')->where('id', $mediaId)->value('storage_key'), 'not an image at all');

        $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$mediaId.'/preview')->assertStatus(503);
    }

    public function test_private_evidence_media_link_preview_unlink_and_replay_contract(): void
    {
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة الأدلة', 'name_en' => 'Evidence category'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $internalSku = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $this->skuIds[] = $internalSku;
        $detail = $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk();
        $etag = (string) $detail->headers->get('ETag');

        $pdfBytes = self::validPdf('synthetic evidence');
        $pdf = UploadedFile::fake()->createWithContent('proof.pdf', $pdfBytes);
        $uploadKey = (string) Str::uuid();
        $upload = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'Synthetic source'], $pdf,
            ['HTTP_IDEMPOTENCY_KEY' => $uploadKey])->assertCreated();
        $evidenceId = (string) $upload->json('data.id');
        $this->assertSame('/api/v1/admin/documents/'.$evidenceId, $upload->headers->get('Location'));
        $this->assertSame('catalog_product_evidence', $upload->json('data.document_type'));
        $this->assertArrayNotHasKey('storage_key', $upload->json('data'));
        $this->assertSame(1, DB::table('document_evidence')->where('id', $evidenceId)->count());
        $evidenceRow = DB::table('document_evidence')->where('id', $evidenceId)->first();
        $storedBytes = file_get_contents(Storage::disk('catalog_private')->path($evidenceRow->storage_key));
        $this->assertSame($pdfBytes, $storedBytes);
        $this->assertSame(hash('sha256', $storedBytes), $evidenceRow->sha256);
        $this->assertSame(strlen($storedBytes), (int) $evidenceRow->byte_size);
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F14-API-022')->where('request_key', strtolower($uploadKey))->count());
        $replayed = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'Synthetic source'],
            UploadedFile::fake()->createWithContent('same-name.pdf', $pdfBytes), ['HTTP_IDEMPOTENCY_KEY' => $uploadKey])->assertCreated();
        $this->assertSame($evidenceId, (string) $replayed->json('data.id'));
        $this->assertSame($upload->headers->get('Location'), $replayed->headers->get('Location'));
        $this->assertSame(1, DB::table('document_evidence')->count());
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'Synthetic source'],
            UploadedFile::fake()->createWithContent('different.pdf', self::validPdf('different evidence')),
            ['HTTP_IDEMPOTENCY_KEY' => $uploadKey])->assertStatus(409)->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        $this->assertSame(1, DB::table('document_evidence')->count());
        $this->assertCount(1, Storage::disk('catalog_private')->allFiles('evidence'));
        $this->exchange('GET', self::BASE.'/documents/'.$evidenceId)->assertOk()->assertJsonPath('data.id', $evidenceId);
        $download = $this->exchange('GET', self::BASE.'/documents/'.$evidenceId.'/download')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($pdfBytes, $download->streamedContent());
        $this->assertSame((string) strlen($pdfBytes), $download->headers->get('Content-Length'));
        $this->assertEqualsCanonicalizing(['private', 'no-store'], array_map('trim', explode(',', (string) $download->headers->get('Cache-Control'))));
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('truncated.pdf', "%PDF-1.4\ntruncated %%EOF"),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertUnprocessable();
        $this->assertSame(1, DB::table('document_evidence')->count());

        $attached = $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertCreated();
        $this->assertSame('pending', $attached->json('data.approval_state'));
        $this->assertNull($attached->json('data.reviewed_at'));
        $this->assertSame(2, $attached->headers->get('ETag') ? (int) substr((string) $attached->headers->get('ETag'), strrpos((string) $attached->headers->get('ETag'), 'v') + 1, -1) : 0);
        $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => (string) $attached->headers->get('ETag')])
            ->assertStatus(409)->assertJsonPath('code', 'DUPLICATE_REFERENCE');

        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $this->assertIsString($png);
        $png = self::addPngTextChunk($png, 'SYNTHETIC-METADATA');
        $media = $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_ar' => 'صورة', 'alt_en' => 'Image', 'sort_order' => '0'],
            UploadedFile::fake()->createWithContent('image.png', $png),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => (string) $attached->headers->get('ETag')])->assertCreated();
        $mediaId = (string) $media->json('data.id');
        $mediaStorageKey = DB::table('sku_media')->where('id', $mediaId)->value('storage_key');
        $storedMedia = file_get_contents(Storage::disk('catalog_private')->path($mediaStorageKey));
        $this->assertIsString($storedMedia);
        $this->assertStringNotContainsString('SYNTHETIC-METADATA', $storedMedia);
        $current = $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk();
        $this->assertSame($mediaId, $current->json('data.images.0.id'));
        $this->assertSame(1, DB::table('sku_media')->where('id', $mediaId)->whereNull('unlinked_at')->count());
        $preview = $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$mediaId.'/preview')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertContains($preview->headers->get('Content-Type'), ['image/png', 'image/jpeg']);
        $this->assertEqualsCanonicalizing(['private', 'no-store'], array_map('trim', explode(',', (string) $preview->headers->get('Cache-Control'))));
        $this->assertStringNotContainsString('storage', (string) $current->json('data.images.0.url'));
        $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$mediaId.'/preview', [],
            ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden();
        $orphanKey = 'evidence/'.Str::random(48).'.pdf';
        Storage::disk('catalog_private')->put($orphanKey, self::validPdf('orphan'));
        $this->assertSame(0, Artisan::call('catalog:recover-orphans'));
        $this->assertStringContainsString('Removed 1 unreferenced', Artisan::output());
        $this->assertFileExists(Storage::disk('catalog_private')->path(DB::table('document_evidence')->where('id', $evidenceId)->value('storage_key')));
        $this->assertFileExists(Storage::disk('catalog_private')->path(DB::table('sku_media')->where('id', $mediaId)->value('storage_key')));
        $this->assertFileDoesNotExist(Storage::disk('catalog_private')->path($orphanKey));
        $unlinked = $this->exchange('DELETE', self::BASE.'/skus/'.$sku.'/media/'.$mediaId, [],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => (string) $current->headers->get('ETag')])->assertOk();
        $this->assertNull($unlinked->json('data'));
        $this->assertSame(1, DB::table('sku_media')->where('id', $mediaId)->whereNotNull('unlinked_at')->count());
        $this->assertFileExists(Storage::disk('catalog_private')->path($mediaStorageKey));
        $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$mediaId.'/preview')->assertNotFound();
        $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->assertJsonCount(0, 'data.images');
        $this->assertSame(0, Artisan::call('catalog:recover-orphans'));
        $this->assertFileExists(Storage::disk('catalog_private')->path($mediaStorageKey));

        $evidenceFilesBeforeScannerFailures = Storage::disk('catalog_private')->allFiles('evidence');
        $badKey = (string) Str::uuid();
        config(['catalog_evidence.synthetic_scanner_outcome' => 'unavailable']);
        $failedFile = UploadedFile::fake()->createWithContent('fail.pdf', self::validPdf('scanner unavailable'));
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'], $failedFile,
            ['HTTP_IDEMPOTENCY_KEY' => $badKey])->assertStatus(503);
        $this->assertSame(0, DB::table('document_evidence')->where('original_name', 'fail.pdf')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($badKey))->count());
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'document_evidence')->where('event_type', 'catalog.evidence_uploaded')->count());

        config(['catalog_evidence.synthetic_scanner_outcome' => 'rejected']);
        $rejectedKey = (string) Str::uuid();
        $rejectedFile = UploadedFile::fake()->createWithContent('rejected.pdf', self::validPdf('rejected'));
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'], $rejectedFile,
            ['HTTP_IDEMPOTENCY_KEY' => $rejectedKey])->assertUnprocessable();
        $this->assertSame(0, DB::table('document_evidence')->where('original_name', 'rejected.pdf')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($rejectedKey))->count());
        $this->assertSame($evidenceFilesBeforeScannerFailures, Storage::disk('catalog_private')->allFiles('evidence'));

        $beforeInvalidMedia = DB::table('sku_media')->count();
        Cache::flush();
        $invalidMediaKey = (string) Str::uuid();
        $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'not an image'],
            UploadedFile::fake()->createWithContent('not-image.pdf', self::validPdf('not image')),
            ['HTTP_IDEMPOTENCY_KEY' => $invalidMediaKey, 'HTTP_IF_MATCH' => (string) $current->headers->get('ETag')])
            ->assertUnprocessable();
        $this->assertSame($beforeInvalidMedia, DB::table('sku_media')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($invalidMediaKey))->count());
    }

    public function test_evidence_audit_failure_rolls_back_receipt_and_removes_unlinked_file(): void
    {
        DB::connection()->beforeExecuting(static function (string $query): void {
            if (str_starts_with(strtolower(ltrim($query)), 'insert into `audit_events`')) {
                throw new \RuntimeException('Synthetic evidence audit failure');
            }
        });
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('rollback.pdf', self::validPdf('rollback')),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertStatus(500);
        $this->assertSame(0, DB::table('document_evidence')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F14-API-022')->count());
        $this->assertSame([], Storage::disk('catalog_private')->allFiles('evidence'));
    }

    public function test_catalog_evidence_reads_and_writes_require_the_exact_owner_grant(): void
    {
        $roleId = DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->value('role_id');
        $permissions = json_decode((string) DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
        $permissions = array_values(array_diff($permissions, ['F14-API-023', 'F02-API-018']));
        DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        $this->exchange('GET', self::BASE.'/documents/999999999999')->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN')->assertJsonPath('data', null);
        $me = $this->exchange('GET', self::BASE.'/me')->assertOk();
        $this->assertNotContains('F14-API-023', $me->json('data.catalog_draft_access.read_operations'));

        $skuId = (string) Str::ulid();
        $key = (string) Str::uuid();
        $this->exchange('POST', self::BASE.'/skus/'.$skuId.'/documents', ['document_id' => '999999999999'], [
            'HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => '"sku-'.$skuId.'-v1"',
        ])->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')->assertJsonPath('data', null);
        $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F02-API-018')->where('request_key', strtolower($key))->count());
        $this->assertSame(0, DB::table('product_documents')->count());
    }

    public function test_all_seven_stage_b_routes_deny_without_the_exact_grant_and_have_no_effect(): void
    {
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'اختبار', 'name_en' => 'Grant matrix'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $internalSku = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $this->skuIds[] = $internalSku;
        $etag = (string) $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->headers->get('ETag');
        $evidence = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('grant-matrix.pdf', self::validPdf('grant matrix')),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        $media = $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'grant matrix'],
            UploadedFile::fake()->createWithContent('grant-matrix.png', $png),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertCreated()->json('data.id');

        $roleId = DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->value('role_id');
        $grantCases = [
            'F14-API-022' => fn (array $extra = []) => $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
                UploadedFile::fake()->createWithContent('denied.pdf', self::validPdf('denied')),
                $extra + ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]),
            'F14-API-023' => fn (array $extra = []) => $this->exchange('GET', self::BASE.'/documents/'.$evidence, [], $extra),
            'F14-API-024' => fn (array $extra = []) => $this->exchange('GET', self::BASE.'/documents/'.$evidence.'/download', [], $extra),
            'F02-API-018' => fn (array $extra = []) => $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidence],
                $extra + ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]),
            'F02-API-020' => fn (array $extra = []) => $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'denied'],
                UploadedFile::fake()->createWithContent('denied.png', $png),
                $extra + ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]),
            'F02-API-021' => fn (array $extra = []) => $this->exchange('DELETE', self::BASE.'/skus/'.$sku.'/media/'.$media, [],
                $extra + ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag]),
            'F02-API-026' => fn (array $extra = []) => $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$media.'/preview', [], $extra),
        ];

        foreach ($grantCases as $permission => $request) {
            $before = [
                'evidence' => DB::table('document_evidence')->count(),
                'links' => DB::table('product_documents')->count(),
                'media' => DB::table('sku_media')->count(),
                'receipts' => DB::table('idempotency_records')->count(),
                'audit' => DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(),
                'version' => DB::table('skus')->where('id', $internalSku)->value('version'),
                'files' => count(Storage::disk('catalog_private')->allFiles()),
            ];
            $permissions = json_decode((string) DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
            DB::table('admin_roles')->where('id', $roleId)->update([
                'permission_codes' => json_encode(array_values(array_diff($permissions, [$permission])), JSON_THROW_ON_ERROR),
            ]);
            try {
                $response = $request();
                $response->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')->assertJsonPath('data', null);
            } finally {
                DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode($permissions, JSON_THROW_ON_ERROR)]);
            }
            $this->assertSame($before['evidence'], DB::table('document_evidence')->count(), $permission.' evidence effect');
            $this->assertSame($before['links'], DB::table('product_documents')->count(), $permission.' link effect');
            $this->assertSame($before['media'], DB::table('sku_media')->count(), $permission.' media effect');
            $this->assertSame($before['receipts'], DB::table('idempotency_records')->count(), $permission.' receipt effect');
            $this->assertSame($before['audit'], DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(), $permission.' audit effect');
            $this->assertSame($before['version'], DB::table('skus')->where('id', $internalSku)->value('version'), $permission.' version effect');
            $this->assertSame($before['files'], count(Storage::disk('catalog_private')->allFiles()), $permission.' storage effect');
        }

        $ownerCookies = $this->cookies;
        $this->cookies = [];
        try {
            foreach ($grantCases as $operation => $request) {
                $beforeReceipts = DB::table('idempotency_records')->count();
                $beforeFiles = count(Storage::disk('catalog_private')->allFiles());
                $beforeAudit = DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count();
                $response = $request();
                $response->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')->assertJsonPath('data', null);
                $this->assertSame($beforeReceipts, DB::table('idempotency_records')->count(), $operation.' anonymous receipt effect');
                $this->assertSame($beforeFiles, count(Storage::disk('catalog_private')->allFiles()), $operation.' anonymous storage effect');
                $this->assertSame($beforeAudit, DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(), $operation.' anonymous audit effect');
            }
        } finally {
            $this->cookies = $ownerCookies;
        }

        $this->assertAllStageBRoutesDenyForAuthenticatedStaff($grantCases, $internalSku);
        $this->assertAllStageBRoutesDenyForValidCustomerBearer($grantCases, $internalSku);

        DB::table('admin_users')->where('id', $this->ownerId)->increment('auth_version');
        DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        foreach ($grantCases as $operation => $request) {
            $before = [
                'evidence' => DB::table('document_evidence')->count(),
                'links' => DB::table('product_documents')->count(),
                'media' => DB::table('sku_media')->count(),
                'receipts' => DB::table('idempotency_records')->count(),
                'audit' => DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(),
                'version' => DB::table('skus')->where('id', $internalSku)->value('version'),
                'files' => count(Storage::disk('catalog_private')->allFiles()),
            ];
            $response = $request();
            $response->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')->assertJsonPath('data', null);
            $this->assertSame($before['evidence'], DB::table('document_evidence')->count(), $operation.' revoked evidence effect');
            $this->assertSame($before['links'], DB::table('product_documents')->count(), $operation.' revoked link effect');
            $this->assertSame($before['media'], DB::table('sku_media')->count(), $operation.' revoked media effect');
            $this->assertSame($before['receipts'], DB::table('idempotency_records')->count(), $operation.' revoked receipt effect');
            $this->assertSame($before['audit'], DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(), $operation.' revoked audit effect');
            $this->assertSame($before['version'], DB::table('skus')->where('id', $internalSku)->value('version'), $operation.' revoked version effect');
            $this->assertSame($before['files'], count(Storage::disk('catalog_private')->allFiles()), $operation.' revoked storage effect');
        }
    }

    private function assertAllStageBRoutesDenyForAuthenticatedStaff(array $grantCases, string $internalSku): void
    {
        $ownerCookies = $this->cookies;
        $username = 'catalog-staff-'.Str::lower(Str::random(8));
        $creation = $this->exchange('POST', self::BASE.'/users', ['username' => $username, 'display_name' => 'Synthetic catalog staff'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $staffId = (string) $creation->json('data.user.id');
        $this->staffIds[] = $staffId;
        $ownerRole = DB::table('admin_roles')->where('code', 'owner')->first();
        $this->assertNotNull($ownerRole);
        $grantedCodes = json_decode($ownerRole->permission_codes, true, flags: JSON_THROW_ON_ERROR);
        foreach (['F14-API-022', 'F14-API-023', 'F14-API-024', 'F02-API-018', 'F02-API-020', 'F02-API-021', 'F02-API-026'] as $operation) {
            $this->assertContains($operation, $grantedCodes);
        }
        DB::table('admin_role_assignments')->insert([
            'admin_user_id' => $staffId, 'role_id' => $ownerRole->id, 'assigned_by' => $this->ownerId,
            'assigned_at' => now(), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->cookies = [];
        try {
            $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
            $this->exchange('POST', self::BASE.'/auth/activate', [
                'username' => $username,
                'activation_code' => $creation->json('data.activation_code'),
                'password' => self::PASSWORD,
            ])->assertOk();
            $this->exchange('POST', self::BASE.'/auth/login', ['username' => $username, 'password' => self::PASSWORD])
                ->assertOk()->assertJsonPath('data.stage', 'active');
            $this->exchange('GET', self::BASE.'/me')->assertOk()
                ->assertJsonPath('data.user.id', $staffId)
                ->assertJsonPath('data.user.role_codes', ['owner'])
                ->assertJsonPath('data.mfa_required', false)
                ->assertJsonPath('data.mfa_verified', false);
            $this->assertSame(0, DB::table('admin_owner_bootstrap')->where('owner_id', $staffId)->count(),
                'Role grant alone does not confer the independent named-owner bootstrap marker.');

            foreach ($grantCases as $operation => $request) {
                $before = $this->stageBEffects($internalSku);
                $response = $request();
                $response->assertForbidden()->assertJsonPath('code', 'FORBIDDEN')->assertJsonPath('data', null);
                $this->assertSame($before, $this->stageBEffects($internalSku), $operation.' authenticated staff must have no Stage B effect');
            }
        } finally {
            $this->cookies = $ownerCookies;
        }
    }

    private function assertAllStageBRoutesDenyForValidCustomerBearer(array $grantCases, string $internalSku): void
    {
        config([
            'customer_identity.enabled' => true,
            'customer_identity.project_id' => 'synthetic-dental-project',
            'customer_identity.secure_cookies' => false,
            'customer_identity.web_origin' => 'http://127.0.0.1:5175',
        ]);
        $firebase = new FakeCustomerFirebaseAuth;
        $this->app->instance(CustomerFirebaseAuth::class, $firebase);
        $uid = 'catalog-audience-'.Str::uuid();
        $this->customerUids[] = $uid;
        $principal = new FirebasePrincipal('synthetic-dental-project', $uid, $uid.'@example.test', $uid.'@example.test',
            true, false, 'password', now()->timestamp, now()->timestamp);
        $token = $firebase->issue($principal);
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $registered = $this->call('POST', '/api/v1/auth/register', [], [], [], $headers,
            json_encode((object) ['mobile' => '+201012345678', 'display_name' => 'Synthetic customer', 'locale' => 'en'], JSON_THROW_ON_ERROR));
        $registered->assertCreated();
        $this->call('GET', '/api/v1/me', [], [], [], $headers)->assertOk();

        $ownerCookies = $this->cookies;
        $this->cookies = [];
        try {
            foreach ($grantCases as $operation => $request) {
                $before = $this->stageBEffects($internalSku);
                $response = $request(['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
                $response->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED')->assertJsonPath('data', null);
                $this->assertSame($before, $this->stageBEffects($internalSku), $operation.' customer audience must have no Stage B effect');
            }
        } finally {
            $this->cookies = $ownerCookies;
        }
    }

    private function stageBEffects(string $internalSku): array
    {
        return [
            'evidence' => DB::table('document_evidence')->count(),
            'links' => DB::table('product_documents')->count(),
            'media' => DB::table('sku_media')->count(),
            'receipts' => DB::table('idempotency_records')->count(),
            'catalog_audits' => DB::table('audit_events')->where('event_type', 'like', 'catalog.%')->count(),
            'version' => DB::table('skus')->where('id', $internalSku)->value('version'),
            'files' => count(Storage::disk('catalog_private')->allFiles()),
        ];
    }

    public function test_catalog_private_root_persists_across_app_instances_and_rejects_a_mismatched_profile(): void
    {
        $storage = app(CatalogPrivateStorage::class);
        $bytes = 'synthetic durable object';
        $lease = $storage->store('evidence', new PreparedCatalogFile(
            $bytes, hash('sha256', $bytes), 'application/pdf', 'pdf', (string) strlen($bytes), 'fixture.pdf'));
        $key = $lease->key;
        $lease->release();

        $secondAppService = new CatalogPrivateStorage;
        [$reopened] = $secondAppService->openRead($key, 1024);
        $this->assertSame($bytes, $reopened);

        $storageProfile = config('catalog_evidence.storage_profile');
        config(['catalog_evidence.storage_profile' => 'another-database-profile']);
        try {
            $secondAppService->openRead($key, 1024);
            $this->fail('A different storage profile must not read this profile’s objects.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        } finally {
            config(['catalog_evidence.storage_profile' => $storageProfile]);
            $storage->deleteIfUnreferenced($key);
        }
    }

    public function test_independent_recovery_process_waits_for_upload_lease_then_removes_only_orphan(): void
    {
        config(['filesystems.disks.catalog_private.root' => (string) getenv('CATALOG_PRIVATE_ROOT')]);
        Storage::forgetDisk('catalog_private');
        $payload = 'synthetic object held by active upload lease';
        $lease = app(CatalogPrivateStorage::class)->store('evidence', new PreparedCatalogFile(
            $payload, hash('sha256', $payload), 'application/pdf', 'pdf', (string) strlen($payload), 'lease-fixture.pdf'));
        $path = Storage::disk('catalog_private')->path($lease->key);
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f02-storage-lease-'.bin2hex(random_bytes(8));
        mkdir($barrier);
        $command = [PHP_BINARY, __DIR__.'/../Support/catalog_recovery_worker.php', $barrier];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $this->assertIsResource($process);
        fclose($pipes[0]);
        try {
            $deadline = microtime(true) + 10;
            while (! is_file($barrier.DIRECTORY_SEPARATOR.'started') && microtime(true) < $deadline) {
                usleep(1000);
            }
            $this->assertFileExists($barrier.DIRECTORY_SEPARATOR.'started', 'Recovery worker did not reach its explicit start barrier.');
            $this->assertFileExists($path, 'An active lease must prevent cleanup from deleting the in-flight object.');
            $this->assertTrue(proc_get_status($process)['running'], 'Recovery must wait while the upload lease holds the per-object lock.');
            $lease->release();
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $stderr);
            $this->assertSame(['removed' => 1], json_decode($stdout, true, flags: JSON_THROW_ON_ERROR));
            $this->assertFileDoesNotExist($path, 'The now-unreferenced object is removed after the lease closes.');
        } finally {
            $lease->release();
            if (is_resource($process)) {
                proc_terminate($process);
                foreach ([1, 2] as $pipe) {
                    if (isset($pipes[$pipe]) && is_resource($pipes[$pipe])) {
                        fclose($pipes[$pipe]);
                    }
                }
                proc_close($process);
            }
            foreach (glob($barrier.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($barrier);
        }
    }

    public function test_stage_b_mysql_constraints_reject_duplicate_fk_and_check_writes(): void
    {
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'قيود', 'name_en' => 'Constraints'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $skuInternal = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $this->skuIds[] = $skuInternal;
        $evidenceId = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('constraint.pdf', self::validPdf('constraint fixture')),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidenceId],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => (string) $this->exchange('GET', self::BASE.'/skus/'.$sku)->headers->get('ETag')])
            ->assertCreated();
        $row = DB::table('document_evidence')->where('id', $evidenceId)->first();
        $baseEvidence = ['created_at' => now(), 'storage_key' => $row->storage_key, 'sha256' => str_repeat('a', 64),
            'mime_type' => 'application/pdf', 'byte_size' => 1, 'document_type' => 'catalog_product_evidence',
            'provided_by_admin_id' => $this->ownerId];
        $baseLink = ['created_at' => now(), 'updated_at' => now(), 'sku_id' => $skuInternal,
            'document_id' => $evidenceId, 'approval_state' => 'pending'];
        $baseMedia = ['created_at' => now(), 'updated_at' => now(), 'sku_id' => $skuInternal,
            'storage_key' => 'media/'.Str::random(48).'.png', 'sort_order' => 0];

        $this->assertMysqlEvidenceConstraint(1062, fn () => DB::table('document_evidence')->insert($baseEvidence));
        $this->assertMysqlEvidenceConstraint(3819, fn () => DB::table('document_evidence')->insert(array_replace($baseEvidence,
            ['storage_key' => 'evidence/'.Str::random(48).'.pdf', 'byte_size' => 0])));
        $this->assertMysqlEvidenceConstraint(1452, fn () => DB::table('product_documents')->insert(array_replace($baseLink,
            ['sku_id' => '999999999999'])));
        $this->assertMysqlEvidenceConstraint(1452, fn () => DB::table('sku_media')->insert(array_replace($baseMedia,
            ['sku_id' => '999999999999'])));
        $this->assertMysqlEvidenceConstraint(1062, fn () => DB::table('product_documents')->insert($baseLink));
        $this->assertMysqlEvidenceConstraint(1451, fn () => DB::table('document_evidence')->where('id', $evidenceId)->delete());
        $this->assertSame(1, DB::table('document_evidence')->where('id', $evidenceId)->count());
        $this->assertSame(1, DB::table('product_documents')->where('document_id', $evidenceId)->count());
        $this->assertSame(0, DB::table('sku_media')->where('sku_id', '999999999999')->count());
    }

    private function assertMysqlEvidenceConstraint(int $errno, callable $write): void
    {
        try {
            $write();
            $this->fail('Expected MySQL constraint errno '.$errno.' was not raised.');
        } catch (QueryException $exception) {
            $this->assertSame($errno, $exception->errorInfo[1] ?? null, $exception->getMessage());
        }
    }

    public function test_evidence_read_uses_normal_mfa_while_writes_require_fresh_mfa_and_csrf(): void
    {
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'أدلة', 'name_en' => 'Proofs'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $internalSku = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $this->skuIds[] = $internalSku;
        $evidence = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('normal-mfa.pdf', self::validPdf('normal mfa')),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $etag = (string) $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->headers->get('ETag');
        $key = (string) Str::uuid();

        $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidence], [
            'HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $etag, 'HTTP_X_ADMIN_CSRF' => '',
        ])->assertForbidden()->assertJsonPath('code', 'CSRF_FAILED');
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($key))->count());

        DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->whereNull('revoked_at')
            ->update(['mfa_verified_at' => now()->subSeconds(config('admin_identity.fresh') + 1)]);
        $this->exchange('GET', self::BASE.'/documents/'.$evidence)->assertOk()->assertJsonPath('data.id', (string) $evidence);
        $this->exchange('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidence], [
            'HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => $etag,
        ])->assertForbidden()->assertJsonPath('code', 'MFA_REQUIRED');
        $this->assertSame(0, DB::table('product_documents')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($key))->count());
    }

    public function test_catalog_upload_size_and_image_decode_boundary_corpus_has_no_rejected_effects(): void
    {
        $category = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'حدود', 'name_en' => 'Boundaries'],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $this->categoryIds[] = (string) $category;
        $sku = $this->exchange('POST', self::BASE.'/skus', $this->skuBody((string) $category),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated()->json('data.id');
        $internalSku = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $this->skuIds[] = $internalSku;
        $etag = (string) $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->headers->get('ETag');
        $maximumEvidence = 10 * 1024 * 1024;
        $maximumMedia = 5 * 1024 * 1024;

        $emptyKey = (string) Str::uuid();
        $this->clearUploadRateLimit();
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('empty.pdf', ''), ['HTTP_IDEMPOTENCY_KEY' => $emptyKey])->assertUnprocessable();
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($emptyKey))->count());

        $tooLargeEvidenceKey = (string) Str::uuid();
        $tooLargeEvidence = self::validPdfOfSize($maximumEvidence + 1);
        $this->clearUploadRateLimit();
        $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            UploadedFile::fake()->createWithContent('too-large.pdf', $tooLargeEvidence),
            ['HTTP_IDEMPOTENCY_KEY' => $tooLargeEvidenceKey])->assertStatus(413);
        $this->assertSame(0, DB::table('document_evidence')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($tooLargeEvidenceKey))->count());
        $this->assertSame([], Storage::disk('catalog_private')->allFiles('evidence'));

        $exactBytes = self::validPdfOfSize($maximumEvidence);
        $this->assertSame($maximumEvidence, strlen($exactBytes));
        $exactFile = UploadedFile::fake()->createWithContent('exact-limit.pdf', $exactBytes);
        $this->assertSame($maximumEvidence, $exactFile->getSize());
        $this->clearUploadRateLimit();
        $exact = $this->multipart('POST', self::BASE.'/documents', ['document_type' => 'catalog_product_evidence'],
            $exactFile,
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertCreated();
        $evidenceId = (string) $exact->json('data.id');
        $evidenceRow = DB::table('document_evidence')->where('id', $evidenceId)->first();
        $this->assertSame((string) $maximumEvidence, (string) $evidenceRow->byte_size);
        $this->assertSame(hash('sha256', $exactBytes), $evidenceRow->sha256);
        $download = $this->exchange('GET', self::BASE.'/documents/'.$evidenceId.'/download')->assertOk();
        $this->assertSame((string) $maximumEvidence, $download->headers->get('Content-Length'));
        $this->assertSame($exactBytes, $download->streamedContent());

        $oversizedMediaKey = (string) Str::uuid();
        $this->clearUploadRateLimit();
        $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'Too large'],
            UploadedFile::fake()->createWithContent('oversized.png', str_repeat('x', $maximumMedia + 1)),
            ['HTTP_IDEMPOTENCY_KEY' => $oversizedMediaKey, 'HTTP_IF_MATCH' => $etag])->assertStatus(413);
        $this->assertSame(0, DB::table('sku_media')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($oversizedMediaKey))->count());

        $disallowedKey = (string) Str::uuid();
        $this->clearUploadRateLimit();
        $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', [],
            UploadedFile::fake()->createWithContent('not-an-image.pdf', self::validPdf('wrong media type')),
            ['HTTP_IDEMPOTENCY_KEY' => $disallowedKey, 'HTTP_IF_MATCH' => $etag])->assertUnprocessable();
        $this->assertSame(0, DB::table('sku_media')->count());
        $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($disallowedKey))->count());

        $exactPng = self::validPngOfSize($maximumMedia);
        $this->assertSame($maximumMedia, strlen($exactPng));
        $decodedExactPng = imagecreatefromstring($exactPng);
        $this->assertNotFalse($decodedExactPng, 'The exact-limit input must be a valid decodable PNG before upload.');
        $this->assertSame(2, imagesx($decodedExactPng));
        $this->assertSame(2, imagesy($decodedExactPng));
        imagedestroy($decodedExactPng);
        $this->clearUploadRateLimit();
        $exactMedia = $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'Exact input size'],
            UploadedFile::fake()->createWithContent('exact-limit.png', $exactPng),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => $etag])->assertCreated();
        $exactMediaRow = DB::table('sku_media')->where('id', $exactMedia->json('data.id'))->first();
        $encodedExactMedia = file_get_contents(Storage::disk('catalog_private')->path($exactMediaRow->storage_key));
        $this->assertIsString($encodedExactMedia);
        $this->assertLessThan($maximumMedia, strlen($encodedExactMedia), 'The accepted media must be safely re-encoded, not store its metadata padding.');
        $decodedOutput = imagecreatefromstring($encodedExactMedia);
        $this->assertNotFalse($decodedOutput);
        imagedestroy($decodedOutput);

        $beforeMalformed = $this->stageBEffects($internalSku);
        $invalidImages = [
            'corrupt-png.png' => self::invalidPngDecode(),
            'truncated-jpeg.jpg' => self::truncatedJpegDecode(),
        ];
        foreach ($invalidImages as $filename => $invalidBytes) {
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($invalidBytes);
            $this->assertContains($mime, ['image/png', 'image/jpeg'], $filename.' should retain a recognizable image MIME.');
            $this->assertFalse(@imagecreatefromstring($invalidBytes), $filename.' fixture must fail a real image decode.');
            $key = (string) Str::uuid();
            $this->clearUploadRateLimit();
            $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'Invalid decode'],
                UploadedFile::fake()->createWithContent($filename, $invalidBytes),
                ['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => (string) $exactMedia->headers->get('ETag')])
                ->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR');
            $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($key))->count());
            $this->assertSame($beforeMalformed, $this->stageBEffects($internalSku), $filename.' must leave no catalog or storage effect.');
        }

        foreach ([[4097, 1], [4000, 3001]] as $dimensions) {
            $image = imagecreatetruecolor($dimensions[0], $dimensions[1]);
            ob_start();
            imagepng($image);
            $png = ob_get_clean();
            imagedestroy($image);
            $this->assertIsString($png);
            $key = (string) Str::uuid();
            $beforeDimensions = $this->stageBEffects($internalSku);
            $this->clearUploadRateLimit();
            $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', [],
                UploadedFile::fake()->createWithContent('oversized-dimensions.png', $png),
                ['HTTP_IDEMPOTENCY_KEY' => $key, 'HTTP_IF_MATCH' => (string) $exactMedia->headers->get('ETag')])->assertUnprocessable();
            $this->assertSame(0, DB::table('idempotency_records')->where('request_key', strtolower($key))->count());
            $this->assertSame($beforeDimensions, $this->stageBEffects($internalSku));
        }

        $jpegImage = imagecreatetruecolor(2, 2);
        ob_start();
        imagejpeg($jpegImage, null, 90);
        $jpeg = ob_get_clean();
        imagedestroy($jpegImage);
        $this->assertIsString($jpeg);
        $metadata = "Exif\0\0SYNTHETIC-JPEG-METADATA";
        $jpegWithMetadata = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($metadata) + 2).$metadata.substr($jpeg, 2);
        $this->clearUploadRateLimit();
        $media = $this->multipart('POST', self::BASE.'/skus/'.$sku.'/media', ['alt_en' => 'JPEG'],
            UploadedFile::fake()->createWithContent('metadata.jpg', $jpegWithMetadata),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid(), 'HTTP_IF_MATCH' => (string) $exactMedia->headers->get('ETag')])->assertCreated();
        $mediaRow = DB::table('sku_media')->where('id', $media->json('data.id'))->first();
        $storedJpeg = file_get_contents(Storage::disk('catalog_private')->path($mediaRow->storage_key));
        $this->assertIsString($storedJpeg);
        $this->assertStringNotContainsString('SYNTHETIC-JPEG-METADATA', $storedJpeg);
        $this->assertSame(1, DB::table('sku_media')->where('id', $mediaRow->id)->count());
    }

    private function loginOwner(): void
    {
        $this->app->make(AdminIdentity::class)->bootstrap('catalog-evidence-owner', 'Catalog Evidence Owner', self::PASSWORD);
        $this->ownerId = (string) DB::table('admin_users')->where('username', 'catalog-evidence-owner')->value('id');
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'catalog-evidence-owner', 'password' => self::PASSWORD])->assertOk();
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $raw = $this->factorSecret('pending');
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $this->totp($raw)])->assertOk();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => 'catalog-evidence-owner', 'password' => self::PASSWORD])->assertOk();
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($this->factorSecret('active'))])->assertOk();
    }

    private function factorSecret(string $state): string
    {
        $cipher = DB::table('auth_factors')->where('enrollment_state', $state)->value('secret_ciphertext');

        return base64_decode(Crypt::decryptString($cipher));
    }

    private function skuBody(string $category): array
    {
        return ['sku_code' => 'EVIDENCE-'.Str::upper(Str::random(8)), 'category_id' => $category,
            'name_ar' => 'صنف تجريبي', 'name_en' => 'Evidence SKU', 'description_ar' => null, 'description_en' => null,
            'brand' => null, 'shade' => null, 'pack_variant' => 'Single', 'pack_units' => 1, 'tracking_mode' => 'untracked',
            'expiry_required' => false, 'min_remaining_days' => null, 'low_stock_threshold' => 0, 'near_expiry_days' => null];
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
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'multipart/form-data; boundary=synthetic-test-boundary'];
        $response = $this->call($method, $path, $fields, $this->cookies, ['file' => $file], $server);
        $this->captureCookies($response);

        return $response;
    }

    private function captureCookies(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if (! $cookie->getValue()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $cookie->getValue();
            }
        }
    }

    private function totp(string $raw): string
    {
        $digest = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $raw, true);
        $binary = unpack('N', substr($digest, ord($digest[19]) & 15, 4))[1];

        return sprintf('%06d', ($binary & 0x7FFFFFFF) % 1000000);
    }

    private static function validPdf(string $comment): string
    {
        $prefix = "%PDF-1.4\n% ".$comment."\n";
        $object = "1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $body = $prefix.$object;
        $xrefOffset = strlen($body);
        $body .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', strlen($prefix))." 00000 n \n";
        $body .= "trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF\n";

        return $body;
    }

    private static function validPdfOfSize(int $size): string
    {
        $minimum = strlen(self::validPdf(''));
        if ($size < $minimum) {
            throw new \InvalidArgumentException('Target PDF fixture size is below its valid envelope.');
        }

        $padding = $size - $minimum;
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $bytes = self::validPdf(str_repeat('x', $padding));
            $difference = $size - strlen($bytes);
            if ($difference === 0) {
                return $bytes;
            }
            $padding += $difference;
        }

        throw new \RuntimeException('Exact-size PDF fixture did not converge.');
    }

    private static function validPngOfSize(int $size): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        if (! is_string($png) || strlen($png) + 20 >= $size) {
            throw new \RuntimeException('The exact-size PNG fixture could not be created.');
        }
        $paddingLength = $size - strlen($png) - 20;
        $result = self::addPngTextChunk($png, str_repeat('P', $paddingLength));
        if (strlen($result) !== $size) {
            throw new \RuntimeException('Exact-size PNG metadata fixture has an unexpected length.');
        }

        return $result;
    }

    private static function invalidPngDecode(): string
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        if (! is_string($png)) {
            throw new \RuntimeException('PNG decode fixture creation failed.');
        }
        $ihdr = substr($png, 8, 25);
        $data = 'not-a-zlib-stream';
        $idatBody = 'IDAT'.$data;
        $idat = pack('N', strlen($data)).$idatBody.pack('N', crc32($idatBody));
        $iendBody = 'IEND';
        $iend = pack('N', 0).$iendBody.pack('N', crc32($iendBody));

        return "\x89PNG\r\n\x1A\n".$ihdr.$idat.$iend;
    }

    private static function truncatedJpegDecode(): string
    {
        return "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
    }

    private static function addPngTextChunk(string $png, string $text): string
    {
        $marker = "\x00\x00\x00\x00IEND";
        $offset = strrpos($png, $marker);
        if ($offset === false) {
            throw new \RuntimeException('PNG fixture has no IEND chunk.');
        }
        $chunkData = "tEXtComment\0".$text;
        $chunk = pack('N', strlen($chunkData) - 4).$chunkData.pack('N', crc32($chunkData));

        return substr($png, 0, $offset).$chunk.substr($png, $offset);
    }

    private function removeTree(string $path): void
    {
        if ($path === '' || ! is_dir($path)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($path);
    }

    private function clearUploadRateLimit(): void
    {
        $key = bin2hex(app(AdminIdentity::class)->digest('catalog-upload-rate-limit', '127.0.0.1|'.$this->ownerId));
        RateLimiter::clear($key);
    }
}
