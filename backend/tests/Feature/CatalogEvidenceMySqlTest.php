<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PreparedCatalogFile;
use App\Identity\AdminIdentity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CatalogEvidenceMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic evidence phrase 2026';

    private array $cookies = [];

    private ?string $ownerId = null;

    private array $skuIds = [];

    private array $categoryIds = [];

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
                DB::table('auth_factors')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_owner_bootstrap')->where('owner_id', $this->ownerId)->delete();
                DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->delete();
                DB::table('admin_roles')->where('code', 'owner')->delete();
                DB::table('admin_users')->where('id', $this->ownerId)->delete();
            });
        }
        $this->removeTree($this->storageRoot);
        parent::tearDown();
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
        $this->exchange('GET', self::BASE.'/skus/'.$sku.'/media/'.$mediaId.'/preview')->assertNotFound();
        $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk()->assertJsonCount(0, 'data.images');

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

        config(['catalog_evidence.storage_profile' => 'another-database-profile']);
        try {
            $secondAppService->openRead($key, 1024);
            $this->fail('A different storage profile must not read this profile’s objects.');
        } catch (HttpException $exception) {
            $this->assertSame(503, $exception->getStatusCode());
        } finally {
            config(['catalog_evidence.storage_profile' => 'application']);
            $storage->deleteIfUnreferenced($key);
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
}
