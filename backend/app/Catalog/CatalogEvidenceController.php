<?php

namespace App\Catalog;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CatalogEvidenceController
{
    private const EVIDENCE_TYPE = 'catalog_product_evidence';

    public function __construct(
        private readonly AdminIdentity $identity,
        private readonly CatalogUploadProcessor $uploads,
    ) {}

    public function uploadEvidence(Request $request): Response
    {
        $input = $this->multipart($request, ['file', 'document_type', 'source_label']);
        if (($input['document_type'] ?? null) !== self::EVIDENCE_TYPE) {
            $this->invalid('document_type');
        }
        $sourceLabel = $input['source_label'] ?? null;
        if ($sourceLabel !== null && (! is_string($sourceLabel) || mb_strlen($sourceLabel) > 180)) {
            $this->invalid('source_label');
        }
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            $this->invalid('file');
        }
        $key = $this->idempotencyKey($request);
        $this->preflight($request, 'F14-API-022', true, true);
        $prepared = $this->uploads->prepare($file, 'evidence', false);
        $normalized = ['document_type' => self::EVIDENCE_TYPE, 'source_label' => $sourceLabel,
            'sha256' => $prepared->sha256, 'mime_type' => $prepared->mimeType, 'byte_size' => $prepared->byteSize];
        $replay = $this->replayUploadIfPresent($request, 'F14-API-022', $key, $normalized, null);
        if ($replay) {
            return $replay;
        }
        $this->uploads->scan($prepared);
        $lease = $this->store('evidence', $prepared);
        $storageKey = $lease->key;

        return $this->write($request, 'F14-API-022', $key, $normalized, null, function (stdClass $user) use ($request, $prepared, $storageKey, $sourceLabel): array {
            DB::table('document_evidence')->insert([
                'created_at' => now(), 'storage_key' => $storageKey, 'sha256' => $prepared->sha256,
                'mime_type' => $prepared->mimeType, 'byte_size' => $prepared->byteSize, 'document_type' => self::EVIDENCE_TYPE,
                'original_name' => $prepared->originalName, 'provided_by_admin_id' => (string) $user->id,
                'provided_by_customer_id' => null, 'source_label' => $sourceLabel,
            ]);
            $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            $row = DB::table('document_evidence')->where('id', $id)->first();
            $this->audit($request, $user, 'catalog.evidence_uploaded', 'document_evidence', $id,
                ['operation' => 'F14-API-022', 'mime_type' => $prepared->mimeType, 'byte_size' => $prepared->byteSize]);

            return ['data' => $this->evidence($row), 'id' => $id, 'type' => 'evidence', 'parent_sku_id' => null,
                'status' => 201, 'etag' => null, 'location' => '/api/v1/admin/documents/'.$id];
        }, function () use ($storageKey): void {
            $this->deleteIfUnreferenced($storageKey);
        }, $lease);
    }

    public function evidenceDetail(Request $request, string $id): Response
    {
        $id = $this->decimalId($id, 'id');

        return $this->read($request, 'F14-API-023', function () use ($id): Response {
            $row = DB::table('document_evidence')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row && $row->document_type === self::EVIDENCE_TYPE, 404);

            return $this->success($this->evidence($row));
        });
    }

    public function downloadEvidence(Request $request, string $id): Response
    {
        $id = $this->decimalId($id, 'id');
        $row = $this->read($request, 'F14-API-024', function (Request $request, stdClass $user) use ($id): stdClass {
            $row = DB::table('document_evidence')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row && $row->document_type === self::EVIDENCE_TYPE, 404);
            $this->audit($request, $user, 'catalog.evidence_downloaded', 'document_evidence', (string) $row->id,
                ['operation' => 'F14-API-024', 'mime_type' => $row->mime_type]);

            return $row;
        });
        if (! $row instanceof stdClass) {
            return $row;
        }
        [$bytes, $sha256] = app(CatalogPrivateStorage::class)->openRead($row->storage_key, 10 * 1024 * 1024);
        abort_unless(hash_equals((string) $row->sha256, $sha256)
            && (string) $row->byte_size === (string) strlen($bytes), 503);
        $extension = match ($row->mime_type) {
            'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', default => 'bin',
        };

        return $this->stream($this->memoryStream($bytes), $row->mime_type,
            'attachment; filename="evidence-'.$id.'.'.$extension.'"', (string) strlen($bytes));
    }

    public function attachEvidence(Request $request, string $skuId): Response
    {
        $skuId = $this->publicSkuId($skuId);
        $input = $this->json($request, ['document_id']);
        if (array_keys($input) !== ['document_id']) {
            $this->invalid('document_id');
        }
        $documentId = $this->decimalId($input['document_id'], 'document_id');
        $key = $this->idempotencyKey($request);
        $etag = $this->ifMatch($request);

        return $this->write($request, 'F02-API-018', $key, ['document_id' => $documentId], $etag,
            function (stdClass $user) use ($request, $skuId, $documentId, $etag): array {
                $sku = $this->lockedDraftSku($skuId, $etag);
                if (DB::table('product_documents')->where('sku_id', (string) $sku->id)->count() >= 20) {
                    $this->invalid('document_id');
                }
                $evidence = DB::table('document_evidence')->where('id', $documentId)->lockForUpdate()->first();
                abort_unless($evidence && $evidence->document_type === self::EVIDENCE_TYPE, 404);
                try {
                    DB::table('product_documents')->insert([
                        'created_at' => now(), 'updated_at' => now(), 'sku_id' => (string) $sku->id,
                        'document_id' => $documentId, 'approval_state' => 'pending', 'reviewed_by' => null, 'reviewed_at' => null,
                    ]);
                } catch (QueryException $exception) {
                    $this->throwIfDuplicate($exception, 'product_documents_sku_document_unique');
                    throw $exception;
                }
                $documentRowId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                $sku = $this->bumpSku($sku);
                $row = DB::table('product_documents')->where('id', $documentRowId)->first();
                $this->audit($request, $user, 'catalog.evidence_attached', 'product_document', $documentRowId,
                    ['operation' => 'F02-API-018', 'sku_id' => (string) $sku->public_id,
                        'before_version' => (int) $sku->version - 1, 'after_version' => (int) $sku->version]);

                return ['data' => $this->productDocument($row, $sku), 'id' => $documentRowId, 'type' => 'product_document',
                    'parent_sku_id' => (string) $sku->id, 'status' => 201, 'etag' => $this->skuEtag($sku),
                    'location' => null];
            });
    }

    public function uploadMedia(Request $request, string $skuId): Response
    {
        $skuId = $this->publicSkuId($skuId);
        $input = $this->multipart($request, ['file', 'alt_ar', 'alt_en', 'sort_order']);
        $metadata = $this->mediaMetadata($input);
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            $this->invalid('file');
        }
        $key = $this->idempotencyKey($request);
        $etag = $this->ifMatch($request);
        $this->preflight($request, 'F02-API-020', true, true);
        $prepared = $this->uploads->prepare($file, 'media', false);
        $normalized = $metadata + ['sha256' => $prepared->sha256, 'mime_type' => $prepared->mimeType,
            'byte_size' => $prepared->byteSize];
        $replay = $this->replayUploadIfPresent($request, 'F02-API-020', $key, $normalized, $etag);
        if ($replay) {
            return $replay;
        }
        $this->uploads->scan($prepared);
        $lease = $this->store('media', $prepared);
        $storageKey = $lease->key;

        return $this->write($request, 'F02-API-020', $key, $normalized, $etag,
            function (stdClass $user) use ($request, $skuId, $etag, $storageKey, $metadata): array {
                $sku = $this->lockedMediaSku($skuId, $etag);
                if (DB::table('sku_media')->where('sku_id', (string) $sku->id)->whereNull('unlinked_at')->count() >= 20) {
                    $this->invalid('file');
                }
                DB::table('sku_media')->insert([
                    'created_at' => now(), 'updated_at' => now(), 'sku_id' => (string) $sku->id, 'storage_key' => $storageKey,
                    'alt_ar' => $metadata['alt_ar'], 'alt_en' => $metadata['alt_en'], 'sort_order' => $metadata['sort_order'],
                    'unlinked_at' => null,
                ]);
                $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                $sku = $this->bumpSku($sku);
                $media = DB::table('sku_media')->where('id', $id)->first();
                $this->audit($request, $user, 'catalog.media_added', 'sku_media', $id,
                    ['operation' => 'F02-API-020', 'sku_id' => (string) $sku->public_id,
                        'before_version' => (int) $sku->version - 1, 'after_version' => (int) $sku->version]);

                return ['data' => $this->media($media, $sku), 'id' => $id, 'type' => 'sku_media',
                    'parent_sku_id' => (string) $sku->id, 'status' => 201, 'etag' => $this->skuEtag($sku),
                    'location' => null];
            }, function () use ($storageKey): void {
                $this->deleteIfUnreferenced($storageKey);
            }, $lease);
    }

    public function unlinkMedia(Request $request, string $skuId, string $mediaId): Response
    {
        $skuId = $this->publicSkuId($skuId);
        $mediaId = $this->decimalId($mediaId, 'media_id');
        $input = $this->json($request, []);
        if ($input !== []) {
            $this->invalid('request');
        }
        $key = $this->idempotencyKey($request);
        $etag = $this->ifMatch($request);

        return $this->write($request, 'F02-API-021', $key, [], $etag, function (stdClass $user) use ($request, $skuId, $mediaId, $etag): array {
            $sku = $this->lockedMediaSku($skuId, $etag);
            $media = DB::table('sku_media')->where('id', $mediaId)->where('sku_id', (string) $sku->id)
                ->whereNull('unlinked_at')->lockForUpdate()->first();
            abort_unless($media, 404);
            // Publish requires an image (DR-F02-PUBLISH-001), so the rule is held as an invariant
            // rather than a one-time check: a published product cannot be left with no picture, and
            // the owner unpublishes first if he wants it stripped.
            if ($sku->publication_status === 'published'
                && DB::table('sku_media')->where('sku_id', (string) $sku->id)->whereNull('unlinked_at')->count() <= 1) {
                throw new HttpResponseException(response()->json([
                    'status' => false, 'message' => __('api.LAST_IMAGE_REQUIRED'), 'code' => 'LAST_IMAGE_REQUIRED', 'data' => null,
                ], 409));
            }
            DB::table('sku_media')->where('id', $mediaId)->whereNull('unlinked_at')->update(['unlinked_at' => now(), 'updated_at' => now()]);
            $sku = $this->bumpSku($sku);
            $this->audit($request, $user, 'catalog.media_unlinked', 'sku_media', $mediaId,
                ['operation' => 'F02-API-021', 'sku_id' => (string) $sku->public_id,
                    'before_version' => (int) $sku->version - 1, 'after_version' => (int) $sku->version]);

            return ['data' => null, 'id' => $mediaId, 'type' => 'deleted_media', 'parent_sku_id' => (string) $sku->id,
                'status' => 200, 'etag' => $this->skuEtag($sku), 'location' => null];
        });
    }

    public function preview(Request $request, string $skuId, string $mediaId): Response
    {
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin')
            || $request->headers->get('Sec-Fetch-Site') === 'same-origin', 403);
        $skuId = $this->publicSkuId($skuId);
        $mediaId = $this->decimalId($mediaId, 'media_id');
        $key = $this->read($request, 'F02-API-026', function () use ($skuId, $mediaId): string {
            $sku = DB::table('skus')->where('public_id', $skuId)->lockForUpdate()->first();
            abort_unless($sku, 404);
            $media = DB::table('sku_media')->where('id', $mediaId)->where('sku_id', (string) $sku->id)
                ->whereNull('unlinked_at')->lockForUpdate()->first();
            abort_unless($media, 404);
            abort_if($sku->publication_status === 'disabled', 404);

            return $media->storage_key;
        });
        if (! is_string($key)) {
            return $key;
        }
        [$stream, $mime] = $this->openImage($key);

        return $this->stream($stream, $mime, 'inline; filename="preview.'.($mime === 'image/jpeg' ? 'jpg' : 'png').'"');
    }

    private function write(Request $request, string $operation, string $key, array $normalized, ?string $etag,
        callable $effect, ?callable $cleanup = null, ?CatalogStorageLease $lease = null): Response
    {
        $path = '/'.$request->path();
        $hash = hash('sha256', $this->canonical([$operation, $path, $normalized, $etag]));
        $replayed = false;
        try {
            $response = DB::transaction(function () use ($request, $operation, $key, $effect, $hash, &$replayed): Response {
                [$user, $session] = $this->authorize($request, $operation, true);
                if (! in_array($operation, ['F14-API-022', 'F02-API-020'], true)) {
                    $this->limit($request, $user, 20);
                }
                $scope = 'admin:'.$user->id;
                $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
                    ->where('request_key', $key)->lockForUpdate()->first();
                if ($receipt) {
                    if (! hash_equals($receipt->request_hash, $hash)) {
                        $this->error(409, 'IDEMPOTENCY_CONFLICT');
                    }
                    if ($receipt->state !== 'completed') {
                        $this->error(409, 'REQUEST_IN_PROGRESS');
                    }
                    $replayed = true;

                    return $this->replay($receipt);
                }
                DB::table('idempotency_records')->insert([
                    'actor_scope' => $scope, 'operation' => $operation, 'request_key' => $key, 'request_hash' => $hash,
                    'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $result = $effect($user);
                DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)->where('request_key', $key)->update([
                    'state' => 'completed', 'result_type' => $result['type'], 'result_id' => $result['id'],
                    'response_status' => $result['status'],
                    'safe_result' => json_encode(['id' => $result['id'], 'parent_sku_id' => $result['parent_sku_id']], JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
                DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);
                $body = ['status' => true, 'message' => '', 'data' => $result['data']];
                $response = response()->json($body, $result['status'])->header('Cache-Control', 'no-store');
                if ($result['etag']) {
                    $response->header('ETag', $result['etag']);
                }
                if ($result['location']) {
                    $response->header('Location', $result['location']);
                }

                return $response;
            }, 3);
        } catch (\Throwable $exception) {
            $lease?->release();
            try {
                if ($cleanup) {
                    $cleanup();
                }
            } finally {
                // The lease is released before reference-checked cleanup.
            }
            throw $exception;
        }
        try {
            if ($cleanup && $replayed) {
                $lease?->release();
                $cleanup();
            }
        } finally {
            $lease?->release();
        }

        return $response;
    }

    private function replay(stdClass $receipt): JsonResponse
    {
        $safe = json_decode($receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);
        $type = $receipt->result_type;
        $data = match ($type) {
            'evidence' => $this->evidence(DB::table('document_evidence')->where('id', (string) $receipt->result_id)->lockForUpdate()->first()
                ?? abort(404)),
            'product_document' => $this->replayProductDocument((string) $receipt->result_id),
            'sku_media' => $this->replayMedia((string) $receipt->result_id, (string) ($safe['parent_sku_id'] ?? '')),
            'deleted_media' => null,
            default => abort(500),
        };
        $response = response()->json(['status' => true, 'message' => '', 'data' => $data], (int) $receipt->response_status)
            ->header('Cache-Control', 'no-store');
        $parentId = $safe['parent_sku_id'] ?? null;
        if ($parentId !== null) {
            $sku = DB::table('skus')->where('id', (string) $parentId)->lockForUpdate()->first();
            abort_unless($sku, 404);
            $response->header('ETag', $this->skuEtag($sku));
        }
        if ($type === 'evidence') {
            $response->header('Location', '/api/v1/admin/documents/'.(string) $receipt->result_id);
        }

        return $response;
    }

    private function replayProductDocument(string $id): array
    {
        $row = DB::table('product_documents')->where('id', $id)->lockForUpdate()->first();
        abort_unless($row, 404);
        $sku = DB::table('skus')->where('id', (string) $row->sku_id)->lockForUpdate()->first();
        abort_unless($sku, 404);

        return $this->productDocument($row, $sku);
    }

    private function replayMedia(string $id, string $parentId): array
    {
        $row = DB::table('sku_media')->where('id', $id)->lockForUpdate()->first();
        abort_unless($row && (string) $row->sku_id === $parentId && $row->unlinked_at === null, 404);
        $sku = DB::table('skus')->where('id', $parentId)->lockForUpdate()->first();
        abort_unless($sku, 404);

        return $this->media($row, $sku);
    }

    private function preflight(Request $request, string $operation, bool $write, bool $uploadLimit): void
    {
        DB::transaction(function () use ($request, $operation, $write, $uploadLimit): void {
            [$user] = $this->authorize($request, $operation, $write);
            if ($uploadLimit) {
                $this->limit($request, $user, 10);
            }
        }, 1);
    }

    private function replayUploadIfPresent(Request $request, string $operation, string $key, array $normalized, ?string $etag): ?Response
    {
        $hash = hash('sha256', $this->canonical([$operation, '/'.$request->path(), $normalized, $etag]));

        return DB::transaction(function () use ($request, $operation, $key, $hash): ?Response {
            [$user] = $this->authorize($request, $operation, true);
            $receipt = DB::table('idempotency_records')->where('actor_scope', 'admin:'.$user->id)
                ->where('operation', $operation)->where('request_key', $key)->lockForUpdate()->first();
            if (! $receipt) {
                return null;
            }
            if (! hash_equals($receipt->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($receipt->state !== 'completed') {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            return $this->replay($receipt);
        }, 1);
    }

    private function read(Request $request, string $operation, callable $effect): mixed
    {
        app(AdminIdentity::class)->ensureSynthetic();
        $this->origin($request, false);
        abort_if($request->getContent() !== '' || $request->headers->has('Authorization'), 400);

        return DB::transaction(function () use ($request, $operation, $effect): mixed {
            [$user, $session] = $this->authorize($request, $operation, false);
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);

            return $effect($request, $user);
        }, 1);
    }

    /** Lock-time order: current user, session, marker/role/assignment grant, receipt, then SKU/evidence rows. */
    private function authorize(Request $request, string $operation, bool $write): array
    {
        $observed = $this->identity->session($request);
        abort_unless($observed, 401);
        $user = $this->identity->lockedCurrentUser($observed);
        abort_unless($user, 401);
        $session = $this->identity->session($request, true);
        abort_unless($session && (string) $session->admin_user_id === (string) $user->id
            && (string) $session->auth_version === (string) $user->auth_version, 401);
        if ($write) {
            $this->identity->csrf($request, $session);
        }
        abort_unless($this->identity->currentOwnerPermission($user, $operation), 403);
        if (! $this->identity->proof($session, $write ? 'fresh' : 'mfa')) {
            $this->identity->mfaRequired();
        }

        return [$user, $session];
    }

    private function origin(Request $request, bool $write): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
        if ($write) {
            abort_unless($origin === config('admin_identity.origin'), 419);
        }
    }

    private function json(Request $request, array $allowed): array
    {
        $this->origin($request, true);
        abort_if($request->headers->has('Authorization'), 400);
        abort_if(strlen($request->getContent()) > 65536, 413);
        abort_if($request->query->all() !== [], 400);
        $contentType = strtolower(trim((string) $request->header('Content-Type')));
        abort_unless(preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/', $contentType), 415);
        $input = IdentityInput::read($request, 65536);
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }

        return $input;
    }

    private function multipart(Request $request, array $allowed): array
    {
        $this->origin($request, true);
        abort_if($request->headers->has('Authorization') || $request->query->all() !== [], 400);
        $contentType = strtolower((string) $request->header('Content-Type'));
        abort_unless(str_starts_with($contentType, 'multipart/form-data; boundary='), 415);
        $fields = $request->request->all();
        $unknown = array_diff(array_merge(array_keys($fields), array_keys($request->files->all())), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $fields['file'] = $request->file('file');

        return $fields;
    }

    private function mediaMetadata(array $input): array
    {
        $result = [];
        foreach (['alt_ar', 'alt_en'] as $field) {
            $value = $input[$field] ?? null;
            if ($value !== null && (! is_string($value) || mb_strlen($value) > 255)) {
                $this->invalid($field);
            }
            $result[$field] = $value === '' ? null : $value;
        }
        $order = $input['sort_order'] ?? '0';
        if (! is_string($order) || ! preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $order) || (float) $order > 4294967295) {
            $this->invalid('sort_order');
        }
        $result['sort_order'] = (int) $order;

        return $result;
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    private function ifMatch(Request $request): string
    {
        $etag = $request->header('If-Match');
        abort_unless(is_string($etag), 428);
        abort_if(count($request->headers->all('If-Match')) !== 1
            || ! preg_match('/\A"sku-[0-9A-HJKMNP-TV-Z]{26}-v[1-9][0-9]*"\z/', $etag), 400);

        return $etag;
    }

    /**
     * Media may be added to, removed from and previewed for a product a buyer can see.
     *
     * Documents stay draft-only (`lockedDraftSku`), because they are the evidence a publication decision
     * rests on and rewriting them after the fact is a different act. A picture is not: the owner
     * publishes a product and then discovers the photo is wrong, and forcing him to unpublish to fix it
     * would take the product off the storefront for a bad jpeg. `disabled` is still refused, because a
     * withdrawn product is not being edited for sale.
     */
    private function lockedMediaSku(string $publicId, string $etag): stdClass
    {
        $sku = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
        abort_unless($sku, 404);
        abort_unless(hash_equals($this->skuEtag($sku), $etag), 412);
        if ($sku->publication_status === 'disabled') {
            throw new HttpResponseException(response()->json([
                'status' => false, 'message' => __('api.INVALID_STATE_TRANSITION'), 'code' => 'INVALID_STATE_TRANSITION', 'data' => null,
            ], 409));
        }

        return $sku;
    }

    private function lockedDraftSku(string $publicId, string $etag): stdClass
    {
        $sku = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
        abort_unless($sku, 404);
        abort_unless(hash_equals($this->skuEtag($sku), $etag), 412);
        if ($sku->publication_status !== 'draft') {
            throw new HttpResponseException(response()->json([
                'status' => false, 'message' => __('api.INVALID_STATE_TRANSITION'), 'code' => 'INVALID_STATE_TRANSITION', 'data' => null,
            ], 409));
        }

        return $sku;
    }

    private function bumpSku(stdClass $sku): stdClass
    {
        $version = (int) $sku->version + 1;
        DB::table('skus')->where('id', (string) $sku->id)->update(['version' => $version, 'updated_at' => now()]);

        return DB::table('skus')->where('id', (string) $sku->id)->lockForUpdate()->first();
    }

    private function publicSkuId(string $value): string
    {
        if (! preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $value)) {
            abort(404);
        }

        return $value;
    }

    private function decimalId(mixed $value, string $field): string
    {
        if (! is_string($value) || ! preg_match('/\A[1-9][0-9]{0,19}\z/', $value)
            || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
            throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return $value;
    }

    private function evidence(stdClass $row): array
    {
        abort_unless($row->document_type === self::EVIDENCE_TYPE, 404);

        return ['id' => (string) $row->id, 'mime_type' => $row->mime_type, 'byte_size' => (string) $row->byte_size,
            'document_type' => $row->document_type, 'original_name' => $row->original_name,
            'created_at' => Carbon::parse($row->created_at)->toISOString()];
    }

    private function productDocument(stdClass $row, stdClass $sku): array
    {
        return ['id' => (string) $row->id, 'sku_id' => (string) $sku->public_id, 'document_id' => (string) $row->document_id,
            'approval_state' => $row->approval_state, 'reviewed_at' => $row->reviewed_at === null
                ? null : Carbon::parse($row->reviewed_at)->toISOString()];
    }

    private function media(stdClass $row, stdClass $sku): array
    {
        return ['id' => (string) $row->id, 'alt_ar' => $row->alt_ar, 'alt_en' => $row->alt_en,
            'sort_order' => (int) $row->sort_order,
            'url' => '/api/v1/admin/skus/'.$sku->public_id.'/media/'.$row->id.'/preview'];
    }

    private function skuEtag(stdClass $sku): string
    {
        return '"sku-'.$sku->public_id.'-v'.$sku->version.'"';
    }

    private function store(string $purpose, PreparedCatalogFile $file): CatalogStorageLease
    {
        return app(CatalogPrivateStorage::class)->store($purpose, $file);
    }

    private function deleteIfUnreferenced(string $key): void
    {
        app(CatalogPrivateStorage::class)->deleteIfUnreferenced($key);
    }

    /** @return array{resource,string} */
    private function openImage(string $key): array
    {
        [$bytes] = app(CatalogPrivateStorage::class)->openRead($key, 5 * 1024 * 1024);
        $mime = is_string($bytes) ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : false;
        abort_unless(in_array($mime, ['image/jpeg', 'image/png'], true), 503);
        $dimensions = @getimagesizefromstring($bytes);
        abort_unless(is_array($dimensions) && $dimensions[0] <= 4096 && $dimensions[1] <= 4096
            && $dimensions[0] * $dimensions[1] <= 12_000_000, 503);

        return [$this->memoryStream($bytes), $mime];
    }

    private function memoryStream(string $bytes)
    {
        $stream = fopen('php://temp/maxmemory:5242880', 'w+b');
        abort_unless(is_resource($stream), 503);
        abort_unless(fwrite($stream, $bytes) === strlen($bytes), 503);
        rewind($stream);

        return $stream;
    }

    private function stream(mixed $stream, string $mime, string $disposition, ?string $length = null): StreamedResponse
    {
        $headers = ['Content-Type' => $mime, 'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($length !== null) {
            $headers['Content-Length'] = $length;
        }

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }, 200, $headers);
    }

    private function success(array $data): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])->header('Cache-Control', 'no-store');
    }

    private function audit(Request $request, stdClass $user, string $event, string $subjectType, string $subjectId, array $metadata): void
    {
        DB::table('audit_events')->insert([
            'actor_type' => 'admin', 'actor_admin_id' => (string) $user->id, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'event_type' => $event, 'safe_metadata' => json_encode(['outcome' => 'success'] + $metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
        ]);
    }

    private function limit(Request $request, stdClass $user, int $maximum): void
    {
        $key = bin2hex($this->identity->digest('catalog-upload-rate-limit', (string) $request->ip().'|'.$user->id));
        if (RateLimiter::tooManyAttempts($key, $maximum)) {
            abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);
    }

    private function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                $value[$key] = json_decode($this->canonical($item), true) ?? $item;
            }
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function throwIfDuplicate(QueryException $exception, string $constraint): void
    {
        if (($exception->errorInfo[1] ?? null) === 1062 && str_contains((string) ($exception->errorInfo[2] ?? ''), $constraint)) {
            $this->error(409, 'DUPLICATE_REFERENCE');
        }
    }

    private function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
    }

    private function error(int $status, string $code): never
    {
        throw new HttpResponseException(response()->json([
            'status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null,
        ], $status));
    }
}
