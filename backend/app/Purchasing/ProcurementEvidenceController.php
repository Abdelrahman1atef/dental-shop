<?php

namespace App\Purchasing;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\CatalogUploadProcessor;
use App\Identity\AdminIdentity;
use App\Identity\ProvidesAdminIdentity;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class ProcurementEvidenceController
{
    use ProvidesAdminIdentity;

    /**
     * The document types this endpoint stages, and the second list of types in the system.
     *
     * `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES` is what the session offers a picker; this is what the endpoint
     * accepts. A type in the first and not the second is offered and then refused, which is a form nobody can submit,
     * so `F05PickGrantMySqlTest` asserts the offered list is a subset of this one.
     */
    private const TYPES = [
        AdminIdentity::DISTRIBUTOR_TERMS, AdminIdentity::QUOTE_TERMS, AdminIdentity::QUOTE_QUALITY,
        AdminIdentity::PO_LINE_SOURCE, AdminIdentity::PO_OWNER_DECISION, AdminIdentity::PO_COMMITMENT,
        AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON,
        AdminIdentity::LANDED_COST_DOCUMENT, AdminIdentity::PAYMENT_QR, AdminIdentity::RECEIPT_PRICING_COST,
        AdminIdentity::DISPATCH_HANDOVER, AdminIdentity::EXPENSE_EVIDENCE,
        // The receipt F08-API-006 requires. It was in both CHECKs and in no allowlist, so a collection could not
        // be recorded at all: the write demanded a type the only staging path refused (#335).
        AdminIdentity::COD_COLLECTION_RECEIPT,
    ];

    /** The two types a phone camera reads. Anything else is not a QR, whatever it is called. */
    private const QR_MIMES = ['image/png', 'image/jpeg'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly CatalogUploadProcessor $uploads,
        private readonly CatalogPrivateStorage $storage,
    ) {}

    public function stage(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->multipart($request);
        $type = $request->input('document_type');
        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['document_type' => [__('api.VALIDATION_ERROR')]]);
        }
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            throw ValidationException::withMessages(['file' => [__('api.VALIDATION_ERROR')]]);
        }
        $key = $this->idempotencyKey($request);
        [$preflightUser, $preflightSession] = DB::transaction(fn () => $this->authorizeType($request, 'F14-API-034', $type), 3);
        $this->identity()->limitProcurementEvidenceUpload($request, $preflightUser);
        $prepared = $this->uploads->prepare($file, 'evidence', false);
        if (str_starts_with($prepared->mimeType, 'image/') && (int) $prepared->byteSize > 5 * 1024 * 1024) {
            abort(413);
        }
        if ($type === AdminIdentity::PAYMENT_QR && ! in_array($prepared->mimeType, self::QR_MIMES, true)) {
            // A QR is drawn by the buyer's phone, so it is an image or it is nothing. The pipeline
            // would store a PDF happily, the id would attach, and the storefront read would decode
            // nothing and show no QR at all while the panel said it had been uploaded.
            throw ValidationException::withMessages(['file' => [__('api.VALIDATION_ERROR')]]);
        }
        $normalized = ['document_type' => $type, 'sha256' => $prepared->sha256,
            'mime_type' => $prepared->mimeType, 'byte_size' => (string) $prepared->byteSize];
        $hash = hash('sha256', $this->canonical(['F14-API-034', '/'.$request->path(), $normalized]));
        $replay = $this->replayStageIfPresent($request, $key, $hash, $preflightUser, $preflightSession, $type);
        if ($replay !== null) {
            return $replay;
        }
        $this->uploads->scan($prepared);
        $lease = $this->storage->store('evidence', $prepared);
        $storageKey = $lease->key;
        $rawHandle = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $result = null;
        try {
            $result = DB::transaction(function () use ($request, $key, $hash, $type, $prepared, $storageKey,
                $rawHandle, $preflightUser, $preflightSession): array {
                $scope = 'admin:'.$preflightUser->id;
                $inserted = DB::table('idempotency_records')->insertOrIgnore([
                    'actor_scope' => $scope, 'operation' => 'F14-API-034', 'request_key' => $key,
                    'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
                ]);
                $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F14-API-034')
                    ->where('request_key', $key)->lockForUpdate()->first();
                abort_unless($receipt, 500);
                [$user, $session] = $this->authorizeType($request, 'F14-API-034', $type);
                abort_unless((string) $user->id === (string) $preflightUser->id
                    && hash_equals($session->handle_hash, $preflightSession->handle_hash), 401);
                if (! hash_equals($receipt->request_hash, $hash)) {
                    $this->error(409, 'IDEMPOTENCY_CONFLICT');
                }
                if ($receipt->state === 'completed') {
                    $safe = json_decode($receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);
                    $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $safe['id'])->lockForUpdate()->first();
                    abort_unless($stage && (string) $stage->actor_admin_id === (string) $user->id
                        && hash_equals($stage->session_binding, $session->handle_hash), 404);
                    $state = $stage->state === 'consumed' ? 'consumed'
                        : (Carbon::parse($stage->expires_at)->lte(now()) ? 'expired' : 'staged');

                    return ['replay' => true, 'body' => ['id' => (string) $stage->evidence_id,
                        'staging_handle' => null, 'state' => $state]];
                }
                if ($receipt->state !== 'processing' || (int) $inserted !== 1) {
                    $this->error(409, 'REQUEST_IN_PROGRESS');
                }
                DB::table('document_evidence')->insert([
                    'created_at' => now(), 'storage_key' => $storageKey, 'sha256' => $prepared->sha256,
                    'mime_type' => $prepared->mimeType, 'byte_size' => (string) $prepared->byteSize,
                    'document_type' => $type, 'original_name' => $prepared->originalName,
                    'provided_by_admin_id' => (string) $user->id, 'provided_by_customer_id' => null, 'source_label' => null,
                ]);
                $evidenceId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                DB::table('procurement_evidence_staging')->insert([
                    'created_at' => now(), 'evidence_id' => $evidenceId,
                    'handle_hash' => hash('sha256', $rawHandle, true), 'actor_admin_id' => (string) $user->id,
                    'session_binding' => $session->handle_hash, 'document_type' => $type,
                    // Stage access cannot outlive the session that owns it; no separate retention period is inferred.
                    'expires_at' => $session->absolute_expires_at, 'state' => 'staged', 'consumed_at' => null,
                ]);
                $this->audit($request, $user, 'procurement.evidence_staged', $evidenceId,
                    ['operation' => 'F14-API-034', 'document_type' => $type, 'mime_type' => $prepared->mimeType,
                        'byte_size' => (string) $prepared->byteSize]);
                DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F14-API-034')
                    ->where('request_key', $key)->update(['state' => 'completed', 'result_type' => 'procurement_evidence',
                        'result_id' => $evidenceId, 'response_status' => 201,
                        'safe_result' => json_encode(['id' => $evidenceId], JSON_THROW_ON_ERROR), 'updated_at' => now()]);

                return ['replay' => false, 'body' => ['id' => $evidenceId, 'staging_handle' => $rawHandle,
                    'document_type' => $type, 'mime_type' => $prepared->mimeType,
                    'byte_size' => (string) $prepared->byteSize, 'sha256' => $prepared->sha256,
                    'original_name' => $prepared->originalName, 'expires_at' => $this->utc($session->absolute_expires_at)]];
            }, 3);
        } catch (\Throwable $exception) {
            $this->storage->release($lease);
            $this->storage->deleteIfUnreferenced($storageKey);
            throw $exception;
        }
        $this->storage->release($lease);
        if ($result['replay']) {
            $this->storage->deleteIfUnreferenced($storageKey);
        }

        return response()->json(['status' => true, 'message' => '', 'data' => $result['body']], 201)
            ->header('Cache-Control', 'no-store');
    }

    public function metadata(Request $request, string $opaqueHandle): Response
    {
        $this->identity()->ensureReachable();
        $this->readRequest($request);
        $this->noQuery($request);
        abort_unless(preg_match('/\\A[A-Za-z0-9_-]{43}\\z/', $opaqueHandle), 404);

        return DB::transaction(function () use ($request, $opaqueHandle): Response {
            $stage = DB::table('procurement_evidence_staging')->where('handle_hash', hash('sha256', $opaqueHandle, true))
                ->lockForUpdate()->first();
            abort_unless($stage, 404);
            [$user, $session] = $this->authorizeType($request, 'F14-API-035', $stage->document_type);
            abort_unless($stage && (string) $stage->actor_admin_id === (string) $user->id
                && hash_equals($stage->session_binding, $session->handle_hash), 404);
            abort_unless(Carbon::parse($stage->expires_at)->gt(now()), 404);
            $evidence = DB::table('document_evidence')->where('id', $stage->evidence_id)->first();
            abort_unless($evidence && $evidence->document_type === $stage->document_type, 404);

            return $this->success(['document_type' => $stage->document_type, 'state' => $stage->state,
                'mime_type' => $evidence->mime_type, 'byte_size' => (string) $evidence->byte_size,
                'sha256' => $evidence->sha256, 'expires_at' => $this->utc($stage->expires_at)]);
        }, 3);
    }

    public function content(Request $request, string $evidenceId): Response
    {
        $this->identity()->ensureReachable();
        $this->readRequest($request);
        $this->noQuery($request);
        $evidenceId = $this->decimalId($evidenceId);
        [$row, $initialStage] = DB::transaction(function () use ($request, $evidenceId): array {
            // Establish an authenticated, currently granted finance read before
            // probing whether this evidence ID exists. The candidate type and
            // parent scope are checked only after this non-enumerating boundary.
            $this->authorization->authorize($request, 'F14-API-036', ['PERM-05', 'PERM-06', 'PERM-07', 'PERM-F06-EVIDENCE-READ'], [], false, true);
            $evidence = DB::table('document_evidence')->where('id', $evidenceId)->first();
            abort_unless($evidence && in_array($evidence->document_type, self::TYPES, true), 404);
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->first();
            $poType = str_starts_with($evidence->document_type, 'po_');
            abort_unless($stage && $stage->state === 'consumed'
                && ($poType || Carbon::parse($stage->expires_at)->gt(now())), 404);
            abort_unless($this->boundParent($evidenceId, $evidence->document_type), 404);
            $parentRead = $this->parentReadOperation($evidence->document_type);
            $this->authorizeContentScope($request, $evidence->document_type, $parentRead);
            $this->assertLegacyContentSession($request, $evidence->document_type, $stage);

            return [$evidence, $stage];
        }, 3);
        [$bytes, $digest] = $this->storage->openRead($row->storage_key, 10 * 1024 * 1024);
        abort_unless(strlen($bytes) === (int) $row->byte_size && hash_equals($row->sha256, $digest), 503);
        // Revalidate after the filesystem read so a revoked grant/session does not deliver bytes.
        DB::transaction(function () use ($request, $evidenceId, $row, $initialStage): void {
            $this->authorization->authorize($request, 'F14-API-036', ['PERM-05', 'PERM-06', 'PERM-07', 'PERM-F06-EVIDENCE-READ'], [], false, true);
            $current = DB::table('document_evidence')->where('id', $evidenceId)->first();
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->first();
            abort_unless($current && hash_equals($current->sha256, $row->sha256)
                && $current->storage_key === $row->storage_key
                && $stage && $stage->state === 'consumed'
                && (str_starts_with($current->document_type, 'po_') || Carbon::parse($stage->expires_at)->gt(now()))
                && $stage->document_type === $current->document_type
                && (str_starts_with($current->document_type, 'po_') || ((string) $stage->actor_admin_id === (string) $initialStage->actor_admin_id
                    && hash_equals($stage->session_binding, $initialStage->session_binding)))
                && $this->boundParent($evidenceId, $current->document_type), 404);
            $parentRead = $this->parentReadOperation($current->document_type);
            $this->authorizeContentScope($request, $current->document_type, $parentRead);
            $this->assertLegacyContentSession($request, $current->document_type, $stage);
            $this->audit($request, request()->attributes->get('purchasingUser'),
                'procurement.evidence_downloaded', $evidenceId,
                ['operation' => 'F14-API-036', 'mime_type' => $current->mime_type]);
        }, 3);
        $extension = match ($row->mime_type) {
            'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', default => abort(404)
        };

        return response($bytes, 200, ['Content-Type' => $row->mime_type, 'Content-Length' => (string) strlen($bytes),
            'Content-Disposition' => 'attachment; filename="evidence.'.$extension.'"', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Pragma' => 'no-cache']);
    }

    private function boundParent(string $id, string $type): bool
    {
        if ($type === AdminIdentity::DISTRIBUTOR_TERMS) {
            return DB::table('distributors')->where('terms_document_id', $id)->exists();
        }
        if ($type === AdminIdentity::PO_LINE_SOURCE) {
            $matches = DB::table('purchase_order_line_evidence_history as history')
                ->join('document_evidence as evidence', 'evidence.id', '=', 'history.evidence_id')
                ->where('history.evidence_id', $id)
                ->where('evidence.document_type', AdminIdentity::PO_LINE_SOURCE)
                ->whereColumn('history.evidence_sha256', 'evidence.sha256')
                ->whereColumn('history.bound_by', 'evidence.provided_by_admin_id')
                ->count();

            // A single immutable parent/SKU binding authorizes historical proof
            // after the editable current line no longer references that ID.
            return $matches === 1;
        }
        if ($type === AdminIdentity::PO_OWNER_DECISION) {
            return DB::table('approvals')->where('evidence_id', $id)->where('subject_type', 'purchase_order')->exists();
        }
        if ($type === AdminIdentity::PO_COMMITMENT) {
            return DB::table('purchase_orders')->where('commitment_evidence_id', $id)->exists();
        }
        if ($type === AdminIdentity::RECEIPT_SOURCE_DOCUMENT) {
            return DB::table('goods_receipts')->where('source_document_id', $id)->exists();
        }
        if ($type === AdminIdentity::QC_INSPECTION_RECORD) {
            return DB::table('qc_records')->where('evidence_id', $id)->exists();
        }
        if ($type === AdminIdentity::LOT_HOLD_REASON) {
            return DB::table('lot_hold_events')->where('evidence_id', $id)->where('action', 'block')->exists();
        }
        $column = $type === AdminIdentity::QUOTE_TERMS ? 'terms_document_id' : 'quality_document_id';

        return DB::table('distributor_quotes')->where($column, $id)->exists();
    }

    /** Resolve type from trusted persisted evidence before returning metadata or protected bytes. */
    private function authorizeType(Request $request, string $operation, string $type, ?string $parentRead = null): array
    {
        if ($type === AdminIdentity::PAYMENT_QR) {
            // The shop's payment QR is a settings value, not procurement evidence. It is staged here
            // because this is the pipeline that already carries a document into the evidence table,
            // and it is authorized exactly as F14-API-042 is: the same permission, the same operation,
            // and the same owner check the settings write makes after it. A staff role holding the
            // permission is not the owner, and the picture the buyer pays from is the owner's.
            //
            // This returns before the purchasing path on purpose: that path would have asked for a
            // purchasing grant and finance MFA, which the person who owns the shop does not hold, so
            // the owner could not have changed his own QR. It also sits before the F06 branch below,
            // which refuses the owner outright for receipt evidence, because a QR is not a receipt.
            [$user, $session] = $this->authorization->authorize($request, 'F14-API-042',
                ['PERM-F03-STOREFRONT-TEXT-WRITE']);
            abort_unless($this->identity()->owner($user), 403);

            return [$user, $session];
        }
        if ($type === AdminIdentity::RECEIPT_PRICING_COST) {
            abort_unless($operation === 'F14-API-034', 404);

            return $this->authorization->authorize($request, $operation, ['PERM-F02-RECEIPT-PRICING-COST'],
                ['F02-API-032', 'F06-API-005'], true, true);
        }
        $permissions = match ($type) {
            AdminIdentity::DISTRIBUTOR_TERMS, AdminIdentity::QUOTE_TERMS, AdminIdentity::QUOTE_QUALITY => ['PERM-05'],
            AdminIdentity::PO_LINE_SOURCE => ['PERM-06'],
            AdminIdentity::PO_OWNER_DECISION => ['PERM-07'],
            AdminIdentity::PO_COMMITMENT => ['PERM-06', 'PERM-07'],
            AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON => $this->f06EvidencePermissions($operation, $type),
            // The handover document F05-API-009 requires, staged and read back by the admin who may dispatch. Without
            // this arm the type reaches the `default` below and every upload of it answers 404, which is the state
            // `test_every_declared_upload_type_reaches_authentication_not_the_default_refusal` exists to catch: a type
            // in TYPES and not in this match is offered and then refused as though it were not a type at all.
            AdminIdentity::DISPATCH_HANDOVER => ['PERM-F05-PICK-WRITE'],
            // The receipt behind a cost or an expense (F11-API-006 and 008). Staged by whoever may record one, and
            // offered for staging only: the cost screens show the figure and the document id, never the document, so
            // there is no read of it to grant.
            AdminIdentity::EXPENSE_EVIDENCE => ['PERM-19'],
            // The receipt F08-API-006 requires, staged by whoever may record a collection. Without this arm the type
            // reaches the `default` below and every upload of it answers 404, which is the state
            // `test_every_declared_upload_type_reaches_authentication_not_the_default_refusal` exists to catch.
            AdminIdentity::COD_COLLECTION_RECEIPT => ['PERM-15'],
            AdminIdentity::LANDED_COST_DOCUMENT => $operation === 'F14-API-034'
                ? ['PERM-F07-LANDED-COST-WRITE'] : ['PERM-F07-LANDED-COST-READ'],
            default => abort(404),
        };
        $parentOperations = $type === AdminIdentity::LANDED_COST_DOCUMENT
            ? [$operation === 'F14-API-034' ? 'F07-API-019' : 'F07-API-018']
            : (in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON], true)
            ? ($type === AdminIdentity::RECEIPT_SOURCE_DOCUMENT
                ? [$operation === 'F14-API-034' ? 'F06-API-006' : 'F06-API-005']
                : ($type === AdminIdentity::QC_INSPECTION_RECORD ? [$operation === 'F14-API-034' ? 'F06-API-007' : 'F06-API-005']
                    : [$operation === 'F14-API-034' ? 'F06-API-008' : 'F06-API-002']))
            : ($parentRead === null ? [] : [$parentRead]));

        [$user, $session] = $this->authorization->authorize($request, $operation, $permissions,
            $parentOperations, $type === AdminIdentity::PO_OWNER_DECISION, true, in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON], true));
        if ($this->identity()->owner($user)
            && in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON], true)) {
            abort_unless($operation === 'F14-API-034'
                && in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD], true)
                && $this->identity()->currentPurchasingGrant($user, $operation, $permissions,
                    $parentOperations, true, true), 403);
        }

        return [$user, $session];
    }

    private function authorizeContentScope(Request $request, string $type, string $parentRead): void
    {
        $permissions = match ($type) {
            AdminIdentity::DISTRIBUTOR_TERMS, AdminIdentity::QUOTE_TERMS, AdminIdentity::QUOTE_QUALITY => ['PERM-05'],
            AdminIdentity::PO_LINE_SOURCE => ['PERM-06'],
            AdminIdentity::PO_OWNER_DECISION => ['PERM-07'],
            AdminIdentity::PO_COMMITMENT => ['PERM-06', 'PERM-07'],
            AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON => ['PERM-F06-EVIDENCE-READ', 'PERM-08'],
            // `dispatch_handover` is deliberately absent. Reading a handover document back needs a parent binding, and
            // its parent is the shipment that names it, which `parentReadOperation` and `boundParent` do not define:
            // they would fall to the quote-read default and a binding that does not exist. F14-API-036 is therefore not
            // offered for the type either (see `EVIDENCE_GRANT_RULES`), and this arm stays missing on purpose until
            // the shipment binding is written. Adding one without the other puts a type in the session's read list
            // that answers 404 here.
            default => abort(404),
        };
        $ownerOnly = $type === AdminIdentity::PO_OWNER_DECISION;
        $user = $request->attributes->get('purchasingUser');
        if (in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON], true)) {
            abort_if($user && $this->identity()->owner($user), 404);
        }
        abort_unless($user && $this->identity()->currentPurchasingGrant($user, 'F14-API-036', $permissions,
            [$parentRead], $ownerOnly, in_array($type, [AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD, AdminIdentity::LOT_HOLD_REASON], true)), 404);
    }

    private function assertLegacyContentSession(Request $request, string $type, stdClass $stage): void
    {
        if (str_starts_with($type, 'po_')) {
            return;
        }
        $user = $request->attributes->get('purchasingUser');
        $session = $request->attributes->get('purchasingSession');
        abort_unless($user && $session
            && (string) $stage->actor_admin_id === (string) $user->id
            && hash_equals((string) $stage->session_binding, (string) $session->handle_hash), 404);
    }

    private function f06EvidencePermissions(string $operation, string $type): array
    {
        $evidencePermission = $operation === 'F14-API-034' ? 'PERM-F06-EVIDENCE-STAGE' : 'PERM-F06-EVIDENCE-READ';
        $parentPermission = $operation === 'F14-API-034'
            ? ($type === AdminIdentity::RECEIPT_SOURCE_DOCUMENT ? 'PERM-08' : 'PERM-09')
            : 'PERM-08';

        return [$evidencePermission, $parentPermission];
    }

    private function parentReadOperation(string $type): string
    {
        return match ($type) {
            AdminIdentity::DISTRIBUTOR_TERMS => 'F07-API-002',
            AdminIdentity::QUOTE_TERMS, AdminIdentity::QUOTE_QUALITY => 'F07-API-007',
            AdminIdentity::RECEIPT_SOURCE_DOCUMENT, AdminIdentity::QC_INSPECTION_RECORD => 'F06-API-005',
            AdminIdentity::LOT_HOLD_REASON => 'F06-API-002',
            AdminIdentity::LANDED_COST_DOCUMENT => 'F07-API-018',
            default => 'F07-API-011',
        };
    }

    private function multipart(Request $request): void
    {
        $this->noQuery($request);
        abort_if($request->headers->has('Authorization'), 401);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_if($request->headers->has('If-Match'), 400);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && str_starts_with(strtolower((string) $request->header('Content-Type')), 'multipart/form-data; boundary='), 415);
        $keys = array_keys($request->all());
        sort($keys);
        abort_unless($keys === ['document_type', 'file'] && array_keys($request->allFiles()) === ['file'], 400);
        abort_if(strlen($request->getContent()) > 10 * 1024 * 1024 + 65536, 413);
    }

    private function replayStageIfPresent(Request $request, string $key, string $hash, stdClass $preflightUser,
        stdClass $preflightSession, string $type): ?Response
    {
        return DB::transaction(function () use ($request, $key, $hash, $preflightUser, $preflightSession, $type): ?Response {
            // Preserve S03 rank: scoped I receipt is locked before current actor/session/grant rows.
            $receipt = DB::table('idempotency_records')->where('actor_scope', 'admin:'.$preflightUser->id)
                ->where('operation', 'F14-API-034')->where('request_key', $key)->lockForUpdate()->first();
            if (! $receipt) {
                return null;
            }
            [$user, $session] = $this->authorizeType($request, 'F14-API-034', $type);
            abort_unless((string) $user->id === (string) $preflightUser->id
                && hash_equals($session->handle_hash, $preflightSession->handle_hash), 401);
            if (! hash_equals($receipt->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($receipt->state !== 'completed') {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $receipt->result_id)->first();
            abort_unless($stage && (string) $stage->actor_admin_id === (string) $user->id
                && hash_equals($stage->session_binding, $session->handle_hash), 404);
            $state = $stage->state === 'consumed' ? 'consumed'
                : (Carbon::parse($stage->expires_at)->lte(now()) ? 'expired' : 'staged');
            $body = ['status' => true, 'message' => '', 'data' => ['id' => (string) $stage->evidence_id,
                'staging_handle' => null, 'state' => $state]];
            $this->authorization->touch($session);

            return response()->json($body, 201)->header('Cache-Control', 'no-store');
        }, 1);
    }

    private function utc(string $value): string
    {
        return Carbon::parse($value, 'UTC')->utc()->format('Y-m-d\\TH:i:s.u\\Z');
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\\z/i', $key), 400);

        return strtolower($key);
    }

    private function decimalId(string $id): string
    {
        if (! preg_match('/\\A[1-9][0-9]{0,19}\\z/', $id) || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw ValidationException::withMessages(['id' => [__('api.VALIDATION_ERROR')]]);
        }

        return $id;
    }

    private function readRequest(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->getContent() !== '' || $request->headers->has('Idempotency-Key') || $request->headers->has('If-Match'), 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function canonical(array $value): string
    {
        ksort($value);

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function success(array $data): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])->header('Cache-Control', 'no-store');
    }

    private function audit(Request $request, stdClass $user, string $event, string $id, array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => (string) $user->id,
            'event_type' => $event, 'subject_type' => 'document_evidence', 'subject_id' => $id,
            'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
