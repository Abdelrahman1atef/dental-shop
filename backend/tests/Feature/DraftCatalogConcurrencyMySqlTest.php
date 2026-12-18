<?php

namespace Tests\Feature;

use App\Catalog\CatalogPrivateStorage;
use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\MySqlSuiteTestCase;

final class DraftCatalogConcurrencyMySqlTest extends MySqlSuiteTestCase
{
    private const BASE = '/api/v1/admin';

    private const PASSWORD = 'Synthetic phrase with spaces 2026';

    private array $cookies = [];

    private ?int $ownerId = null;

    private array $skuIds = [];

    private array $categoryIds = [];

    private array $evidenceIds = [];

    private array $temporaryFiles = [];

    private const OWNER_USERNAME = 'catalog-race-owner';

    // Every category and SKU this test creates carries one of these, so a run that was killed before its cleanup
    // can still be found from a fresh instance that knows none of its ids.
    private const CATEGORY_PREFIX = 'Race fixture ';

    private const SKU_PREFIX = 'race-fixture-';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('DENTAL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Set the explicit isolated MySQL test profile.');
        }
        config(['app.key' => 'base64:'.base64_encode(str_repeat('r', 32)), 'cache.default' => 'array']);
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame('dental_shop_test', DB::getDatabaseName());
        $this->assertSame('dental_test', config('database.connections.mysql.username'));
        $this->assertFalse((bool) config('admin_identity.owner_preview'));
        // A run that is killed outright never reaches tearDown, and the owner it bootstrapped is what makes the next
        // run's bootstrap answer 409 in the middle of a race, which reads like a product failure. This test is the
        // only writer of the username it bootstraps, so a row carrying that username is this test's own leftover and
        // is cleared here. Nothing else is touched, and the assertion below names whatever remains.
        $leftover = DB::table('admin_users')->where('username', self::OWNER_USERNAME)->value('id');
        if ($leftover !== null) {
            $this->ownerId = (int) $leftover;
            $this->deleteOwnedRows($this->ownerIds());
            $this->ownerId = null;
        }
        // The owner is not the whole of a killed run: the categories and SKUs it created are unreachable from a fresh
        // instance whose id arrays are empty, and they surface later as a count or a listing that reads like a product
        // failure. Every row this test writes carries one of its two prefixes, so the sweep finds them by name and code
        // without touching anything another test made.
        $this->sweepFixtures();
        $this->assertSame(0, DB::table('admin_owner_bootstrap')->count(), 'This test requires a clean synthetic identity schema.');
    }

    protected function tearDown(): void
    {
        // The rows this test commits are what make the next run see a previous run's state, so the cleanup sits in
        // `finally`: a failing assertion, a deadlock or one delete that trips a foreign key must not strand the rest.
        // It is keyed on the ids the test created, resolved from the markers it wrote, and never on a table-wide
        // truncate, which would take another test's rows with it.
        // The class skips itself on any profile but the isolated MySQL one, and a skipped test still reaches this
        // method: on the SQLite run the schema is an empty in-memory database, so the cleanup must not query it.
        $ownerIds = $this->cleanupApplies() ? $this->ownerIds() : [];
        try {
            if ($ownerIds !== []) {
                $objectKeys = DB::table('document_evidence')->whereIn('id', $this->ownedEvidenceIds($ownerIds))->pluck('storage_key')->all();
                DB::transaction(function () use ($ownerIds): void {
                    $this->deleteOwnedRows($ownerIds);
                });
                foreach ($objectKeys as $key) {
                    app(CatalogPrivateStorage::class)->deleteIfUnreferenced((string) $key);
                }
            }
        } finally {
            foreach ($this->temporaryFiles as $path) {
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            parent::tearDown();
        }
    }

    /**
     * Delete the categories and SKUs a killed run left behind, by the prefixes this test alone writes.
     *
     * SKUs go first: a SKU names its category, and the foreign key would refuse the other order.
     */
    private function sweepFixtures(): void
    {
        $skuIds = DB::table('skus')->where('sku_code', 'like', self::SKU_PREFIX.'%')->pluck('id')->all();
        if ($skuIds !== []) {
            DB::table('audit_events')->where('subject_type', 'sku')
                ->whereIn('subject_id', array_map('strval', $skuIds))->delete();
            DB::table('skus')->whereIn('id', $skuIds)->delete();
        }
        $categoryIds = DB::table('categories')->where('name_en', 'like', self::CATEGORY_PREFIX.'%')->pluck('id')->all();
        if ($categoryIds !== []) {
            DB::table('audit_events')->where('subject_type', 'category')
                ->whereIn('subject_id', array_map('strval', $categoryIds))->delete();
            DB::table('categories')->whereIn('id', $categoryIds)->update(['parent_id' => null]);
            DB::table('categories')->whereIn('id', $categoryIds)->delete();
        }
    }

    /**
     * The evidence rows this test wrote, whether or not the test read their ids back.
     *
     * The races run in child processes. A child can commit an evidence row under the owner this
     * test bootstrapped while the id never reaches $evidenceIds - the losing side of a race, or a
     * winner whose body the test does not parse - and that row then holds the owner down when the
     * cleanup deletes it: document_evidence_ibfk_1 refuses `delete from admin_users`. Every row the
     * test writes carries its owner in provided_by_admin_id, so the owner is the key that finds
     * them all, and no other test's row can be reached from it.
     *
     * @param  list<int>  $ownerIds
     * @return list<string>
     */
    private function ownedEvidenceIds(array $ownerIds): array
    {
        $ids = $this->evidenceIds;
        if ($ownerIds !== []) {
            foreach (DB::table('document_evidence')->whereIn('provided_by_admin_id', $ownerIds)->pluck('id')->all() as $id) {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** The cleanup only has a schema to work on under the profile this class runs in. */
    private function cleanupApplies(): bool
    {
        return isset($this->app) && DB::getDriverName() === 'mysql'
            && DB::getDatabaseName() === 'dental_shop_test';
    }

    /** @return list<int> the owners this test created: the id it recorded, and the username only it bootstraps */
    private function ownerIds(): array
    {
        $ids = $this->ownerId !== null && $this->ownerId > 0 ? [$this->ownerId] : [];
        $marked = DB::table('admin_users')->where('username', self::OWNER_USERNAME)->value('id');
        if ($marked !== null) {
            $ids[] = (int) $marked;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Delete every row this test wrote, by id. Each one hangs off the owner it bootstrapped or off a category or SKU
     * it asked for, so an id another test owns cannot be reached from here.
     *
     * @param  list<int>  $ownerIds
     */
    private function deleteOwnedRows(array $ownerIds): void
    {
        $evidenceIds = $this->ownedEvidenceIds($ownerIds);
        if ($evidenceIds !== []) {
            DB::table('product_documents')->whereIn('document_id', $evidenceIds)->delete();
            DB::table('document_evidence')->whereIn('id', $evidenceIds)->delete();
        }
        if ($this->categoryIds !== []) {
            $ownedSkuIds = DB::table('skus')->whereIn('category_id', $this->categoryIds)->pluck('id')->all();
            if ($ownedSkuIds !== []) {
                DB::table('audit_events')->where('subject_type', 'sku')
                    ->whereIn('subject_id', array_map('strval', $ownedSkuIds))->delete();
                DB::table('skus')->whereIn('id', $ownedSkuIds)->delete();
            }
        }
        foreach ($this->skuIds as $id) {
            DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', (string) $id)->delete();
            DB::table('skus')->where('id', $id)->delete();
        }
        foreach ($this->categoryIds as $id) {
            DB::table('audit_events')->where('subject_type', 'category')->where('subject_id', (string) $id)->delete();
            DB::table('categories')->where('id', $id)->update(['parent_id' => null]);
        }
        DB::table('categories')->whereIn('id', $this->categoryIds)->delete();
        if ($ownerIds === []) {
            return;
        }
        $scopes = array_map(static fn (int $id): string => 'admin:'.$id, $ownerIds);
        // The owner's own trail. Every operation this test called committed an idempotency row and an audit row under
        // the owner's scope, and those are what a later run would see if only the user row were removed.
        DB::table('idempotency_records')->whereIn('actor_scope', $scopes)->delete();
        DB::table('audit_events')->whereIn('actor_admin_id', array_map('strval', $ownerIds))->delete();
        DB::table('admin_sessions')->whereIn('admin_user_id', $ownerIds)->delete();
        DB::table('admin_security_proofs')->whereIn('admin_user_id', $ownerIds)->delete();
        DB::table('auth_factors')->whereIn('admin_user_id', $ownerIds)->delete();
        DB::table('admin_owner_bootstrap')->whereIn('owner_id', $ownerIds)->delete();
        DB::table('admin_role_assignments')->whereIn('admin_user_id', $ownerIds)->delete();
        DB::table('admin_roles')->where('code', 'owner')
            ->whereNotIn('id', DB::table('admin_role_assignments')->select('role_id'))->delete();
        DB::table('admin_users')->whereIn('id', $ownerIds)->delete();
    }

    public function test_list_omitted_search_and_explicit_empty_search_are_distinct(): void
    {
        $this->loginOwner();
        $this->exchange('GET', self::BASE.'/categories')->assertOk();
        $this->exchange('GET', self::BASE.'/categories?search=')->assertUnprocessable()
            ->assertJsonPath('errors.search.0', 'The search field must be a string.');
        $this->exchange('GET', self::BASE.'/categories?search=%20%20')->assertUnprocessable();
        $this->exchange('GET', self::BASE.'/skus')->assertOk();
    }

    public function test_independent_mysql_processes_serialize_catalog_conflicts_and_current_authorization(): void
    {
        $this->loginOwner();
        $categoryA = $this->createCategory('Parent A');
        $categoryB = $this->createCategory('Parent B');
        $aTag = $this->exchange('GET', self::BASE.'/categories/'.$categoryA)->assertOk()->headers->get('ETag');
        $bTag = $this->exchange('GET', self::BASE.'/categories/'.$categoryB)->assertOk()->headers->get('ETag');
        $opposing = $this->race([
            $this->worker('PATCH', self::BASE.'/categories/'.$categoryA, ['parent_id' => (string) $categoryB], ['HTTP_IF_MATCH' => $aTag]),
            $this->worker('PATCH', self::BASE.'/categories/'.$categoryB, ['parent_id' => (string) $categoryA], ['HTTP_IF_MATCH' => $bTag]),
        ]);
        $this->assertSame([200, 422], collect($opposing)->pluck('status')->sort()->values()->all());
        $parentMap = DB::table('categories')->whereIn('id', [$categoryA, $categoryB])->pluck('parent_id', 'id');
        $this->assertFalse((string) $parentMap[$categoryA] === (string) $categoryB && (string) $parentMap[$categoryB] === (string) $categoryA);

        $duplicateKey = ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
        $sameCode = $this->race([
            $this->worker('POST', self::BASE.'/skus', $this->skuBody($categoryA, 'CaseRace-1'), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]),
            $this->worker('POST', self::BASE.'/skus', $this->skuBody($categoryA, 'caserace-1'), ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]),
        ]);
        $this->assertSame([201, 409], collect($sameCode)->pluck('status')->sort()->values()->all());
        $duplicateFailure = collect($sameCode)->firstWhere('status', 409);
        $this->assertSame('DUPLICATE_REFERENCE', $duplicateFailure['body']['code']);
        $this->assertSame(1, DB::table('skus')->whereRaw('sku_code = ?', [self::SKU_PREFIX.'caserace-1'])->count());

        $sameIntentKey = (string) Str::uuid();
        $sameBody = $this->skuBody($categoryA, 'SameIntent-1');
        $sameIntent = $this->race([
            $this->worker('POST', self::BASE.'/skus', $sameBody, ['HTTP_IDEMPOTENCY_KEY' => $sameIntentKey]),
            $this->worker('POST', self::BASE.'/skus', $sameBody, ['HTTP_IDEMPOTENCY_KEY' => $sameIntentKey]),
        ]);
        $this->assertSame([201, 201], collect($sameIntent)->pluck('status')->sort()->values()->all());
        $this->assertSame($sameIntent[0]['body']['data']['id'], $sameIntent[1]['body']['data']['id']);
        $this->assertSame('/api/v1/admin/skus/'.$sameIntent[0]['body']['data']['id'], $sameIntent[1]['headers']['Location']);
        $this->assertSame($sameIntent[0]['headers']['Location'], $sameIntent[1]['headers']['Location']);
        $this->assertSame($sameIntent[0]['headers']['ETag'], $sameIntent[1]['headers']['ETag']);
        $this->assertSame($sameIntent[0]['headers']['ETag'], $sameIntent[1]['headers']['ETag']);
        $this->assertSame(1, DB::table('skus')->where('sku_code', self::SKU_PREFIX.'SameIntent-1')->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('request_key', strtolower($sameIntentKey))->count());
        $replayedId = $sameIntent[0]['body']['data']['id'];
        $replayedRow = DB::table('skus')->where('public_id', $replayedId)->first();
        $this->skuIds[] = $replayedRow->id;
        $currentTag = $this->exchange('GET', self::BASE.'/skus/'.$replayedId)->assertOk()->headers->get('ETag');
        $this->exchange('PATCH', self::BASE.'/skus/'.$replayedId, ['name_en' => 'Edited after create'], ['HTTP_IF_MATCH' => $currentTag])->assertOk();
        $replayAfterEdit = $this->exchange('POST', self::BASE.'/skus', $sameBody, ['HTTP_IDEMPOTENCY_KEY' => $sameIntentKey])->assertCreated();
        $currentDetail = $this->exchange('GET', self::BASE.'/skus/'.$replayedId)->assertOk();
        $this->assertSame($replayedId, $replayAfterEdit->json('data.id'));
        $this->assertSame('Edited after create', $replayAfterEdit->json('data.name_en'));
        $this->assertSame($currentDetail->headers->get('ETag'), $replayAfterEdit->headers->get('ETag'));
        $this->assertSame(1, DB::table('idempotency_records')->where('request_key', strtolower($sameIntentKey))->count());
        $createAuditCount = DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', (string) $replayedRow->id)
            ->whereIn('event_type', ['catalog.sku_created', 'catalog.sku_updated'])->count();
        $this->assertSame(2, $createAuditCount, 'One create and one explicit patch audit exist; replay adds none.');
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', (string) $replayedRow->id)
            ->where('event_type', 'catalog.sku_created')->count());
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', (string) $replayedRow->id)
            ->where('event_type', 'catalog.sku_updated')->count());

        $conflictKey = (string) Str::uuid();
        $conflict = $this->race([
            $this->worker('POST', self::BASE.'/skus', $this->skuBody($categoryA, 'Conflict-A'), ['HTTP_IDEMPOTENCY_KEY' => $conflictKey]),
            $this->worker('POST', self::BASE.'/skus', $this->skuBody($categoryA, 'Conflict-B'), ['HTTP_IDEMPOTENCY_KEY' => $conflictKey]),
        ]);
        $this->assertSame([201, 409], collect($conflict)->pluck('status')->sort()->values()->all());
        $this->assertSame(1, collect($conflict)->where('status', 409)->first()['body']['code'] === 'IDEMPOTENCY_CONFLICT' ? 1 : 0);

        $target = $this->createSku($categoryA, 'StaleRace-1');
        $targetBody = $this->exchange('GET', self::BASE.'/skus/'.$target)->assertOk();
        $etag = $targetBody->headers->get('ETag');
        $stale = $this->race([
            $this->worker('PATCH', self::BASE.'/skus/'.$target, ['name_en' => 'Patch A'], ['HTTP_IF_MATCH' => $etag]),
            $this->worker('PATCH', self::BASE.'/skus/'.$target, ['name_en' => 'Patch B'], ['HTTP_IF_MATCH' => $etag]),
        ]);
        $this->assertSame([200, 412], collect($stale)->pluck('status')->sort()->values()->all());
        $this->assertSame(2, DB::table('skus')->where('public_id', $target)->value('version'));

        $this->assertLockTimeGrantRevocationDeniesWaitingCreate($categoryA);
    }

    public function test_independent_processes_serialize_stage_b_uploads_and_child_preconditions(): void
    {
        $this->loginOwner();
        $category = $this->createCategory('Stage B races');
        $sku = $this->createSku($category, 'StageB-Race-1');
        $skuInternal = (string) DB::table('skus')->where('public_id', $sku)->value('id');
        $beforeFiles = count(Storage::disk('catalog_private')->allFiles('evidence'));
        $samePath = $this->temporaryUpload('same-process-race.pdf', $this->validPdf('same upload race'));
        $sameKey = (string) Str::uuid();
        $same = $this->race([
            $this->uploadWorker('/api/v1/admin/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'same'], $sameKey, $samePath),
            $this->uploadWorker('/api/v1/admin/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'same'], $sameKey, $samePath),
        ]);
        $this->assertSame([201, 201], collect($same)->pluck('status')->sort()->values()->all(), json_encode($same, JSON_THROW_ON_ERROR));
        $sameId = $same[0]['body']['data']['id'];
        $this->assertSame($sameId, $same[1]['body']['data']['id']);
        $this->assertSame($same[0]['headers']['Location'], $same[1]['headers']['Location']);
        $this->assertSame(1, DB::table('document_evidence')->where('id', $sameId)->count());
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F14-API-022')->where('request_key', strtolower($sameKey))->count());
        $this->assertSame(1, DB::table('audit_events')->where('subject_type', 'document_evidence')->where('subject_id', (string) $sameId)
            ->where('event_type', 'catalog.evidence_uploaded')->count());
        $sameRow = DB::table('document_evidence')->where('id', $sameId)->first();
        $this->evidenceIds[] = (string) $sameId;
        $this->assertFileExists(Storage::disk('catalog_private')->path($sameRow->storage_key));
        $this->assertSame($beforeFiles + 1, count(Storage::disk('catalog_private')->allFiles('evidence')));

        $changedKey = (string) Str::uuid();
        $changed = $this->race([
            $this->uploadWorker('/api/v1/admin/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'changed'], $changedKey,
                $this->temporaryUpload('changed-a.pdf', $this->validPdf('different A'))),
            $this->uploadWorker('/api/v1/admin/documents', ['document_type' => 'catalog_product_evidence', 'source_label' => 'changed'], $changedKey,
                $this->temporaryUpload('changed-b.pdf', $this->validPdf('different B'))),
        ]);
        $this->assertSame([201, 409], collect($changed)->pluck('status')->sort()->values()->all());
        $conflict = collect($changed)->firstWhere('status', 409);
        $this->assertSame('IDEMPOTENCY_CONFLICT', $conflict['body']['code']);
        $winner = collect($changed)->firstWhere('status', 201);
        $this->evidenceIds[] = (string) $winner['body']['data']['id'];
        $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F14-API-022')->where('request_key', strtolower($changedKey))->count());
        $this->assertSame(2, DB::table('document_evidence')->count());
        $this->assertSame(2, DB::table('audit_events')->where('subject_type', 'document_evidence')->where('event_type', 'catalog.evidence_uploaded')->count());
        $this->assertSame($beforeFiles + 2, count(Storage::disk('catalog_private')->allFiles('evidence')));

        $evidence = (string) $sameId;
        $skuResponse = $this->exchange('GET', self::BASE.'/skus/'.$sku)->assertOk();
        $oldTag = (string) $skuResponse->headers->get('ETag');
        $attachKey = (string) Str::uuid();
        $beforeChild = [
            'links' => DB::table('product_documents')->count(),
            'receipts' => DB::table('idempotency_records')->where('operation', 'F02-API-018')->count(),
            'audit' => DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', $skuInternal)->count(),
            'evidence_files' => count(Storage::disk('catalog_private')->allFiles('evidence')),
            'media_files' => count(Storage::disk('catalog_private')->allFiles('media')),
        ];
        $contenders = $this->race([
            $this->worker('POST', self::BASE.'/skus/'.$sku.'/documents', ['document_id' => $evidence],
                ['HTTP_IDEMPOTENCY_KEY' => $attachKey, 'HTTP_IF_MATCH' => $oldTag]),
            $this->worker('PATCH', self::BASE.'/skus/'.$sku, ['name_en' => 'Concurrent parent edit'], ['HTTP_IF_MATCH' => $oldTag]),
        ]);
        $statuses = collect($contenders)->pluck('status')->sort()->values()->all();
        $this->assertTrue(in_array($statuses, [[200, 412], [201, 412]], true), json_encode($contenders, JSON_THROW_ON_ERROR));
        $this->assertSame(2, DB::table('skus')->where('public_id', $sku)->value('version'));
        $link = DB::table('product_documents')->where('sku_id', DB::table('skus')->where('public_id', $sku)->value('id'))
            ->where('document_id', $evidence)->first();
        $attachResult = collect($contenders)->firstWhere('status', 201);
        if ($attachResult !== null) {
            $this->assertSame(201, $attachResult['status']);
            $this->assertNotNull($link);
            $this->assertSame(1, DB::table('idempotency_records')->where('operation', 'F02-API-018')->where('request_key', strtolower($attachKey))->count());
        } else {
            $attachFailure = collect($contenders)->firstWhere('status', 412);
            $this->assertNotNull($attachFailure, json_encode($contenders, JSON_THROW_ON_ERROR));
            $this->assertNull($link);
            $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F02-API-018')->where('request_key', strtolower($attachKey))->count());
        }
        $attachWon = $attachResult !== null;
        $this->assertSame($beforeChild['links'] + ($attachWon ? 1 : 0), DB::table('product_documents')->count());
        $this->assertSame($beforeChild['receipts'] + ($attachWon ? 1 : 0), DB::table('idempotency_records')->where('operation', 'F02-API-018')->count());
        $this->assertSame($beforeChild['audit'] + ($attachWon ? 0 : 1),
            DB::table('audit_events')->where('subject_type', 'sku')->where('subject_id', $skuInternal)->count());
        $this->assertSame($beforeChild['evidence_files'], count(Storage::disk('catalog_private')->allFiles('evidence')));
        $this->assertSame($beforeChild['media_files'], count(Storage::disk('catalog_private')->allFiles('media')));
    }

    public function test_stage_b_upload_is_denied_when_owner_grant_and_session_are_revoked_while_waiting(): void
    {
        $this->loginOwner();
        $file = $this->temporaryUpload('revoked-stage-b.pdf', $this->validPdf('revoked while waiting'));
        $roleId = DB::table('admin_role_assignments')->where('admin_user_id', $this->ownerId)->value('role_id');
        $permissions = json_decode((string) DB::table('admin_roles')->where('id', $roleId)->value('permission_codes'), true, flags: JSON_THROW_ON_ERROR);
        $before = [
            'documents' => DB::table('document_evidence')->count(),
            'receipts' => DB::table('idempotency_records')->count(),
            'audit' => DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count(),
            'files' => count(Storage::disk('catalog_private')->allFiles('evidence')),
        ];
        $key = (string) Str::uuid();
        DB::beginTransaction();
        DB::table('admin_users')->where('id', $this->ownerId)->lockForUpdate()->first();
        $workers = $this->startWorkers([
            $this->uploadWorker('/api/v1/admin/documents', ['document_type' => 'catalog_product_evidence'], $key, $file),
        ]);
        try {
            $role = DB::table('admin_roles')->where('id', $roleId)->lockForUpdate()->first();
            DB::table('admin_roles')->where('id', $role->id)->update([
                'permission_codes' => json_encode(array_values(array_diff($permissions, ['F14-API-022'])), JSON_THROW_ON_ERROR),
            ]);
            DB::table('admin_users')->where('id', $this->ownerId)->increment('auth_version');
            DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::commit();
            file_put_contents($workers['barrier'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $result = $this->collectWorkers($workers)[0];
            $this->assertSame(401, $result['status']);
            $this->assertSame('UNAUTHENTICATED', $result['body']['code']);
            $this->assertSame($before['documents'], DB::table('document_evidence')->count());
            $this->assertSame($before['receipts'], DB::table('idempotency_records')->count());
            $this->assertSame($before['audit'], DB::table('audit_events')->where('actor_admin_id', $this->ownerId)->count());
            $this->assertSame($before['files'], count(Storage::disk('catalog_private')->allFiles('evidence')));
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            DB::table('admin_roles')->where('id', $roleId)->update(['permission_codes' => json_encode($permissions, JSON_THROW_ON_ERROR)]);
            $this->releaseWorkers($workers);
        }
    }

    private function assertLockTimeGrantRevocationDeniesWaitingCreate(string $categoryId): void
    {
        $this->app->make(AdminIdentity::class)->ensureSynthetic();
        DB::beginTransaction();
        DB::table('admin_users')->where('id', $this->ownerId)->lockForUpdate()->first();
        $workers = $this->startWorkers([
            $this->worker('POST', self::BASE.'/categories', ['name_ar' => 'مرفوض', 'name_en' => 'Denied while waiting'], ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]),
        ]);
        try {
            $this->waitForSessionSnapshots($workers['barrier']);
            $role = DB::table('admin_roles')->where('code', 'owner')->lockForUpdate()->first();
            $codes = json_decode($role->permission_codes, true, flags: JSON_THROW_ON_ERROR);
            DB::table('admin_roles')->where('id', $role->id)->update(['permission_codes' => json_encode(array_values(array_diff($codes, ['F02-API-009'])), JSON_THROW_ON_ERROR)]);
            DB::table('admin_users')->where('id', $this->ownerId)->increment('auth_version');
            DB::table('admin_sessions')->where('admin_user_id', $this->ownerId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            DB::table('audit_events')->insert(['created_at' => now(), 'occurred_at' => now(), 'actor_type' => 'system',
                'subject_type' => 'admin', 'subject_id' => (string) $this->ownerId, 'event_type' => 'test.grant_revoked',
                'correlation_id' => (string) Str::uuid(), 'safe_metadata' => json_encode(['operation' => 'F02-API-009'])]);
            DB::commit();
            file_put_contents($workers['barrier'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $result = $this->collectWorkers($workers);
            $this->assertSame(401, $result[0]['status']);
            $this->assertSame(0, DB::table('categories')->where('name_en', 'Denied while waiting')->count());
            $this->assertSame(0, DB::table('idempotency_records')->where('operation', 'F02-API-009')->where('request_key', $workers['request_keys'][0])->count());
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            $this->releaseWorkers($workers);
        }
    }

    public function test_a_run_that_dies_between_the_bootstrap_and_the_id_leaves_nothing_for_the_next_one(): void
    {
        // The state a throw between `bootstrap()` and the id lookup leaves behind, which is what produced the 59
        // failures: the owner exists in the database and the test knows nothing about it. Bootstrapping directly and
        // leaving the field alone reproduces exactly that, and the next bootstrap answers 409 because the marker row
        // is still there.
        $identity = $this->app->make(AdminIdentity::class);
        $identity->bootstrap(self::OWNER_USERNAME, 'Catalog Race Owner', self::PASSWORD);
        $this->assertNull($this->ownerId, 'The leak under test is an owner the test never recorded.');
        $this->assertSame(1, DB::table('admin_owner_bootstrap')->count());

        try {
            $identity->bootstrap(self::OWNER_USERNAME, 'Catalog Race Owner', self::PASSWORD);
            $this->fail('A leftover owner must refuse the next bootstrap; that 409 is the failure this test reproduces.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }

        // The cleanup resolves the owner from the username this test alone bootstraps, so it reaches a row it was
        // never told the id of, and the next bootstrap in the same process finds a clean identity schema.
        $this->deleteOwnedRows($this->ownerIds());
        $this->assertSame(0, DB::table('admin_owner_bootstrap')->count());
        $identity->bootstrap(self::OWNER_USERNAME, 'Catalog Race Owner', self::PASSWORD);
        $this->assertSame(1, DB::table('admin_owner_bootstrap')->count());
    }

    public function test_supplier_scope_replay_and_review_are_atomic(): void
    {
        $this->loginOwner();
        DB::beginTransaction();
        try {
            $path = '/api/v1/supplier/submissions';
            $accounts = self::BASE.'/supplier-accounts';
            $queue = self::BASE.'/supplier-submissions';
            $this->exchange('POST', $accounts, ['name' => 'Denied', 'key_digest' => hash('sha256', 'test')], ['HTTP_X_ADMIN_CSRF' => 'wrong'])->assertForbidden();
            $this->assertDatabaseMissing('supplier_accounts', ['name' => 'Denied']);
            $keys = [bin2hex(random_bytes(32)), bin2hex(random_bytes(32))];
            foreach ($keys as $key) {
                $input = ['name' => 'Synthetic lab', 'key_digest' => hash('sha256', $key)];
                $id = $this->exchange('POST', $accounts, $input)->assertCreated()->json('data.id');
                $this->exchange('POST', $accounts, $input)->assertCreated()->assertJsonPath('data.id', $id);
            }
            $this->exchange('GET', $accounts)->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.key_digest');
            $this->get($path)->assertUnauthorized();
            $headers = ['Authorization' => 'Bearer '.$keys[1], 'Idempotency-Key' => (string) Str::uuid()];
            $product = ['name_ar' => 'مرآة', 'name_en' => 'Mirror', 'sku_code' => 'DM-5', 'pack_variant' => 'Single', 'brand' => 'Synthetic'];
            $this->postJson($path, $product + ['current_price' => '1.00'], $headers)->assertUnprocessable();
            $this->postJson($path, $product + ['supplier_id' => '1'], $headers)->assertUnprocessable();
            $row = $this->postJson($path, $product, $headers)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
            $this->postJson($path, $product, $headers)->assertCreated()->assertJsonPath('data.id', $row);
            $this->postJson($path, ['sku_code' => 'OTHER'] + $product, $headers)->assertConflict();
            $this->get($path, ['Authorization' => 'Bearer '.$keys[0]])->assertOk()->assertJsonCount(0, 'data');
            $this->get($queue, $headers)->assertUnauthorized();
            $this->exchange('GET', $queue)->assertOk()->assertJsonPath('data.0.id', $row);
            $body = ['supplier_submission_id' => $row] + $this->skuBody($this->createCategory('supplier'), 'accepted');
            $intent = ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()];
            $sku = $this->exchange('POST', self::BASE.'/skus', $body, $intent)->assertCreated()->assertJsonPath('data.publication_status', 'draft')->json('data.id');
            $this->exchange('POST', self::BASE.'/skus', $body, $intent)->assertCreated()->assertJsonPath('data.id', $sku);
            $this->exchange('POST', self::BASE.'/skus', ['sku_code' => 'rollback'] + $body, ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'SUBMISSION_REVIEWED');
            $this->assertDatabaseMissing('skus', ['sku_code' => 'rollback']);
            $this->exchange('POST', $queue.'/'.$row.'/decline')->assertConflict();
            $this->get($path, $headers)->assertOk()->assertJsonPath('data.0.status', 'accepted');
            $second = $this->postJson($path, $product, ['Idempotency-Key' => (string) Str::uuid()] + $headers)->assertCreated()->json('data.id');
            $this->exchange('POST', $queue.'/'.$second.'/decline')->assertOk();
            $this->get($path, $headers)->assertOk()->assertJsonPath('data.0.status', 'declined');
            $this->exchange('GET', $queue)->assertOk()->assertJsonCount(0, 'data');
            $this->exchange('POST', $accounts.'/'.$id.'/revoke')->assertOk();
            $this->get($path, $headers)->assertUnauthorized();
            $this->postJson($path, $product, $headers)->assertUnauthorized();
        } finally {
            DB::rollBack();
        }
    }

    private function loginOwner(): void
    {
        $this->app->make(AdminIdentity::class)->bootstrap(self::OWNER_USERNAME, 'Catalog Race Owner', self::PASSWORD);
        $this->ownerId = (int) DB::table('admin_users')->where('username', self::OWNER_USERNAME)->value('id');
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => self::OWNER_USERNAME, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'enrollment_required');
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment/start')->assertOk();
        $encrypted = DB::table('auth_factors')->where('enrollment_state', 'pending')->value('secret_ciphertext');
        $raw = base64_decode(Crypt::decryptString($encrypted));
        $proof = $this->totp($raw);
        $this->exchange('POST', self::BASE.'/auth/mfa/enrollment', ['proof' => $proof])->assertOk();
        $this->travel(30)->seconds();
        $this->exchange('GET', '/sanctum/admin/csrf-cookie')->assertNoContent();
        $this->exchange('POST', self::BASE.'/auth/login', ['username' => self::OWNER_USERNAME, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.stage', 'mfa_required');
        $challenge = $this->exchange('POST', self::BASE.'/auth/mfa/challenges')->assertOk()->json('data.challenge_id');
        $encrypted = DB::table('auth_factors')->where('enrollment_state', 'active')->value('secret_ciphertext');
        $raw = base64_decode(Crypt::decryptString($encrypted));
        $this->exchange('POST', self::BASE.'/auth/mfa/challenges/'.$challenge.'/verify', ['proof' => $this->totp($raw)])->assertOk();
    }

    private function createCategory(string $name): string
    {
        $response = $this->exchange('POST', self::BASE.'/categories', ['name_ar' => 'فئة '.$name, 'name_en' => self::CATEGORY_PREFIX.$name],
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        // The id is recorded before the assertion: a request that succeeded and then failed its assertion has still
        // committed a row, and the cleanup can only reach it through an id it was told about.
        $id = (string) $response->json('data.id');
        $this->categoryIds[] = $id;
        $response->assertCreated();

        return $id;
    }

    private function createSku(string $categoryId, string $code): string
    {
        $response = $this->exchange('POST', self::BASE.'/skus', $this->skuBody($categoryId, $code),
            ['HTTP_IDEMPOTENCY_KEY' => (string) Str::uuid()]);
        $publicId = (string) $response->json('data.id');
        $created = $publicId === '' ? null : DB::table('skus')->where('public_id', $publicId)->value('id');
        if ($created !== null) {
            $this->skuIds[] = (string) $created;
        }
        $response->assertCreated();

        return $publicId;
    }

    private function skuBody(string $categoryId, string $code): array
    {
        return ['sku_code' => self::SKU_PREFIX.$code, 'category_id' => (string) $categoryId, 'name_ar' => 'صنف اختبار', 'name_en' => 'Race SKU',
            'description_ar' => null, 'description_en' => null, 'brand' => null, 'shade' => null, 'pack_variant' => 'Single',
            'pack_units' => 1, 'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
            'low_stock_threshold' => 0, 'near_expiry_days' => null];
    }

    private function worker(string $method, string $path, array $body, array $headers = []): array
    {
        return ['method' => $method, 'path' => $path, 'body' => $body, 'headers' => $headers,
            'cookies' => $this->cookies, 'csrf' => $this->cookies[AdminIdentity::CSRF]];
    }

    private function uploadWorker(string $path, array $fields, string $key, string $file): array
    {
        return ['method' => 'POST', 'path' => $path, 'body' => $fields,
            'headers' => ['HTTP_IDEMPOTENCY_KEY' => $key], 'cookies' => $this->cookies,
            'csrf' => $this->cookies[AdminIdentity::CSRF], 'upload_file' => $file,
            'upload_name' => basename($file), 'upload_mime' => 'application/pdf'];
    }

    private function temporaryUpload(string $name, string $bytes): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f02-stage-b-'.bin2hex(random_bytes(12)).'-'.$name;
        file_put_contents($path, $bytes, LOCK_EX);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function validPdf(string $text): string
    {
        $prefix = "%PDF-1.4\n% ".$text."\n";
        $object = "1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $body = $prefix.$object;
        $offset = strlen($body);
        $body .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', strlen($prefix))." 00000 n \n";
        $body .= "trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$offset."\n%%EOF\n";

        return $body;
    }

    private function race(array $requests): array
    {
        $workers = $this->startWorkers($requests);
        file_put_contents($workers['barrier'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);

        return $this->collectWorkers($workers);
    }

    private function startWorkers(array $requests): array
    {
        if (! function_exists('proc_open')) {
            $this->fail('Independent PHP processes are required for catalog race acceptance.');
        }
        $input = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f02-catalog-input-'.bin2hex(random_bytes(8)).'.json';
        $barrier = sys_get_temp_dir().DIRECTORY_SEPARATOR.'f02-catalog-barrier-'.bin2hex(random_bytes(8));
        mkdir($barrier);
        file_put_contents($input, json_encode(['workers' => array_combine(range(1, count($requests)), $requests)], JSON_THROW_ON_ERROR));
        $processes = [];
        $pipes = [];
        foreach (array_keys($requests) as $index => $_request) {
            $id = $index + 1;
            $process = proc_open([PHP_BINARY, __DIR__.'/../Support/draft_catalog_worker.php', $input, $barrier, (string) $id],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $workerPipes, dirname(__DIR__, 2));
            $this->assertIsResource($process);
            fclose($workerPipes[0]);
            $processes[$id] = $process;
            $pipes[$id] = $workerPipes;
        }
        try {
            $this->waitForSessionSnapshots($barrier, count($requests));
        } catch (\Throwable $exception) {
            file_put_contents($barrier.DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            $diagnostics = [];
            foreach ($processes as $id => $process) {
                $stdout = stream_get_contents($pipes[$id][1]);
                $stderr = stream_get_contents($pipes[$id][2]);
                $diagnostics[] = 'worker '.$id.' stdout='.$stdout.' stderr='.$stderr;
            }
            $this->releaseWorkers(['barrier' => $barrier, 'input' => $input, 'processes' => $processes, 'pipes' => $pipes]);
            throw new \RuntimeException($exception->getMessage().' '.implode(' | ', $diagnostics), 0, $exception);
        }

        return ['barrier' => $barrier, 'input' => $input, 'processes' => $processes, 'pipes' => $pipes,
            'request_keys' => array_map(static fn (array $request): string => strtolower((string) ($request['headers']['HTTP_IDEMPOTENCY_KEY'] ?? '')), $requests)];
    }

    private function waitForSessionSnapshots(string $barrier, int $count = 1): void
    {
        $deadline = microtime(true) + 30;
        do {
            $ready = glob($barrier.DIRECTORY_SEPARATOR.'*.session-read') ?: [];
            if (count($ready) >= $count) {
                return;
            }
            usleep(1000);
        } while (microtime(true) < $deadline);
        $this->fail('Workers did not reach the post-session-read transaction barrier.');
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
                $status = proc_close($process);
                $this->assertSame(0, $status, 'Worker '.$id.' failed: '.$stderr);
                $results[] = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            $this->releaseWorkers($workers);
        }
    }

    private function releaseWorkers(array $workers): void
    {
        if (isset($workers['barrier']) && is_dir($workers['barrier'])) {
            file_put_contents($workers['barrier'].DIRECTORY_SEPARATOR.'release', 'release', LOCK_EX);
            foreach ($workers['pipes'] ?? [] as $id => $pipes) {
                foreach ([1, 2] as $index) {
                    if (isset($pipes[$index]) && is_resource($pipes[$index])) {
                        fclose($pipes[$index]);
                    }
                }
                if (isset($workers['processes'][$id]) && is_resource($workers['processes'][$id])) {
                    proc_terminate($workers['processes'][$id]);
                }
            }
            foreach (glob($workers['barrier'].DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($workers['barrier']);
        }
        if (isset($workers['input'])) {
            @unlink($workers['input']);
        }
    }

    private function exchange(string $method, string $path, array $body = [], array $extra = []): TestResponse
    {
        $server = $extra + ['HTTP_ORIGIN' => config('admin_identity.origin'), 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ADMIN_CSRF' => $this->cookies[AdminIdentity::CSRF] ?? '', 'CONTENT_TYPE' => 'application/json'];
        $response = $this->call($method, $path, [], $this->cookies, [], $server,
            $method === 'GET' ? null : json_encode((object) $body, JSON_THROW_ON_ERROR));
        foreach ($response->headers->getCookies() as $cookie) {
            $value = $cookie->getValue();
            if ($value === null || $value === '') {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = $value;
            }
        }

        return $response;
    }

    private function totp(string $raw): string
    {
        $digest = hash_hmac('sha1', pack('J', intdiv(now()->timestamp, 30)), $raw, true);
        $binary = unpack('N', substr($digest, ord($digest[19]) & 15, 4))[1];

        return sprintf('%06d', ($binary & 0x7FFFFFFF) % 1000000);
    }
}
