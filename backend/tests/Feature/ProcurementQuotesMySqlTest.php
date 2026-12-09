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

final class ProcurementQuotesMySqlTest extends TestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic procurement phrase 2026';

    private array $cookies = [];

    private ?string $ownerId = null;

    private array $distributorIds = [];

    private array $skuIds = [];

    private array $categoryIds = [];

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
            'F14-API-034', 'F14-API-035', 'F14-API-036',
        ])));
        DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode($codes, JSON_THROW_ON_ERROR)]);
    }

    protected function tearDown(): void
    {
        if ($this->ownerId !== null && isset($this->app)) {
            DB::transaction(function (): void {
                $quoteIds = DB::table('distributor_quotes')->whereIn('distributor_id', $this->distributorIds)->pluck('id');
                if ($quoteIds->isNotEmpty()) {
                    DB::table('audit_events')->where('subject_type', 'distributor_quote')->whereIn('subject_id', $quoteIds)->delete();
                }
                DB::table('distributor_quotes')->whereIn('distributor_id', $this->distributorIds)->delete();
                DB::table('distributors')->whereIn('id', $this->distributorIds)->delete();
                DB::table('procurement_evidence_staging')->where('actor_admin_id', $this->ownerId)->delete();
                DB::table('idempotency_records')->where('actor_scope', 'admin:'.$this->ownerId)
                    ->whereIn('operation', ['F07-API-003', 'F07-API-008', 'F14-API-034'])->delete();
                DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->delete();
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
        $this->assertSame((string) strlen($bytes), $upload->json('data.byte_size'));
        $this->assertArrayNotHasKey('storage_key', $upload->json('data'));
        $this->assertSame(1, DB::table('document_evidence')->where('id', $evidenceId)->count());

        $meta = $this->exchange('GET', self::BASE.'/procurement-evidence/staging/'.$handle)->assertOk();
        $this->assertSame(hash('sha256', $bytes), $meta->json('data.sha256'));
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
        $this->exchange('GET', self::BASE.'/distributor-quotes/'.$quoteId)->assertOk()
            ->assertJsonPath('data.unit_cost', '123456789012.340001');
        $compare = $this->exchange('GET', self::BASE.'/distributor-quotes/compare?sku_id='.$sku.'&page=1&per_page=1')->assertOk();
        $this->assertSame('unknown', $compare->json('data.0.comparison_status'));
        $this->assertSame('criteria_unapproved', $compare->json('data.0.comparison_reason'));
        $download = $this->exchange('GET', self::BASE.'/procurement-evidence/'.$evidenceId.'/content')->assertOk();
        $this->assertSame($bytes, $download->getContent());
        $download->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertEqualsCanonicalizing(['private', 'no-store'],
            array_map('trim', explode(',', (string) $download->headers->get('Cache-Control'))));
    }

    public function test_quote_contract_rejects_unknown_fields_unapproved_review_and_unauthorized_evidence(): void
    {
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
        $deadline = microtime(true) + 30;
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
