<?php

namespace App\Purchasing;

use App\Catalog\CatalogPrivateStorage;
use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class PurchaseOrderController
{
    private const STATUSES = ['draft', 'submitted', 'approved', 'committed', 'partially_received', 'received', 'cancelled'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly CatalogPrivateStorage $storage,
    ) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $filters = $this->filters($request);

        return DB::transaction(function () use ($request, $filters): Response {
            $this->authorization->authorize($request, 'F07-API-010');
            $query = DB::table('purchase_orders as po');
            foreach (['distributor_id', 'status'] as $field) {
                if (isset($filters[$field])) {
                    $query->where('po.'.$field, $filters[$field]);
                }
            }
            if (isset($filters['search'])) {
                $query->where('po.po_number', 'like', '%'.addcslashes($filters['search'], '%_\\').'%');
            }
            $sort = $filters['sort_by'] ?? 'id';
            $dir = $filters['sort_direction'] ?? 'desc';
            $query->orderBy('po.'.$sort, $dir);
            if ($sort !== 'id') {
                $query->orderBy('po.id', $dir);
            }
            $page = $query->paginate($filters['per_page'], ['po.*'], 'page', $filters['page']);

            return $this->successList(array_map(fn ($r) => $this->dto($r, true), $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->id($id, 'id');

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F07-API-011');
            $po = DB::table('purchase_orders')->where('id', $id)->first();
            abort_unless($po, 404);

            return $this->success($this->dto($po))->header('ETag', $this->etag($po));
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->noQuery($request);
        $data = $this->input($this->body($request), false);
        $this->noMatch($request);
        $key = $this->key($request);

        return $this->command($request, 'F07-API-012', $key, $data, null, function ($user, $session) use ($request, $data): array {
            $distributor = DB::table('distributors')->where('id', $data['distributor_id'])->lockForUpdate()->first();
            abort_unless($distributor, 404);
            $owner = (bool) $request->attributes->get('purchasingOwner', false);
            $number = $this->newNumber();
            DB::table('purchase_orders')->insert(['created_at' => now(), 'updated_at' => now(), 'po_number' => $number,
                'distributor_id' => $data['distributor_id'], 'status' => 'draft', 'owner_approval_id' => null,
                'committed_at' => null, 'created_by' => (string) $user->id, 'currency' => 'EGP', 'version' => 1,
                'owner_authored' => $owner ? 1 : 0, 'commitment_evidence_id' => null]);
            $poId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            $skuIds = $this->resolveSkus($data['items']);
            $skus = DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($s) => (string) $s->public_id);
            abort_unless($skus->count() === count($data['items']), 404);
            $quoteIds = array_values(array_filter(array_map(fn ($i) => $i['distributor_quote_id'] ?? null, $data['items'])));
            usort($quoteIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            if ($quoteIds !== []) {
                DB::table('distributor_quotes')->whereIn('id', $quoteIds)->orderBy('id')->lockForUpdate()->get();
            }
            $stages = $this->lockLineEvidence($request, $user, $session, $data['items']);
            $this->writeLines($request, $user, $poId, $data['items'], $skus, $stages);
            $po = DB::table('purchase_orders')->where('id', $poId)->first();
            $this->audit($request, $user, 'F07-API-012', $poId, ['version' => 1]);

            return ['row' => $po, 'status' => 201, 'etag' => $this->etag($po), 'location' => '/api/v1/admin/purchase-orders/'.$poId];
        });
    }

    public function update(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->noQuery($request);
        $id = $this->id($id, 'id');
        $data = $this->input($this->body($request), true);
        $etag = $this->match($request, $id);

        return DB::transaction(function () use ($request, $id, $data, $etag): Response {
            [$user, $session] = $this->authorization->authorize($request, 'F07-API-013');
            $request->attributes->set('purchasingOwner', $this->identity()->currentOwner($user));
            // Resolve public SKU IDs before comparing proof lineage. Public IDs are
            // opaque strings; database PKs remain decimal strings and are never cast.
            $observed = DB::table('purchase_orders')->where('id', $id)->first();
            abort_unless($observed, 404);
            $distIds = array_values(array_unique([(string) $observed->distributor_id, (string) ($data['distributor_id'] ?? $observed->distributor_id)]));
            sort($distIds, SORT_STRING);
            $dists = DB::table('distributors')->whereIn('id', $distIds)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($d) => (string) $d->id);
            $po = DB::table('purchase_orders')->where('id', $id)->lockForUpdate()->first();
            abort_unless($po, 404);
            $this->assertEtag($etag, $po);
            abort_unless($po->status === 'draft', 409);
            abort_unless(isset($dists[(string) $po->distributor_id]) && isset($dists[(string) ($data['distributor_id'] ?? $po->distributor_id)]), 404);
            $lineInputs = $data['items'] ?? null;
            $oldLines = DB::table('purchase_order_lines')->where('purchase_order_id', $id)->orderBy('id')->get();
            $skuIds = $lineInputs === null ? [] : $this->resolveSkus($lineInputs);
            foreach ($oldLines as $line) {
                $skuIds[] = (string) $line->sku_id;
            }
            $skuIds = array_values(array_unique($skuIds));
            usort($skuIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            $skus = DB::table('skus')->whereIn('id', $skuIds ?: ['0'])->orderBy('id')->lockForUpdate()->get()
                ->keyBy(fn ($sku) => (string) $sku->public_id);
            foreach ($lineInputs ?? [] as $line) {
                abort_unless($skus->has($line['sku_id']), 404);
            }
            foreach ($oldLines as $line) {
                abort_unless($skus->contains(fn ($sku) => (string) $sku->id === (string) $line->sku_id), 404);
            }
            $quoteIds = $oldLines->pluck('distributor_quote_id')->filter()->map(fn ($v) => (string) $v)->all();
            if ($lineInputs !== null) {
                foreach ($lineInputs as $line) {
                    if (($line['distributor_quote_id'] ?? null) !== null) {
                        $quoteIds[] = (string) $line['distributor_quote_id'];
                    }
                }
            }
            $quoteIds = array_values(array_unique($quoteIds));
            usort($quoteIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            if ($quoteIds !== []) {
                DB::table('distributor_quotes')->whereIn('id', $quoteIds)->orderBy('id')->lockForUpdate()->get();
            }
            $itemsToStage = [];
            if ($lineInputs !== null) {
                foreach ($lineInputs as $line) {
                    $sku = $skus->get($line['sku_id']);
                    $existing = $sku?->id === null ? null : $oldLines->first(fn ($old) => (string) $old->sku_id === (string) $sku->id);
                    if (($line['source_document_id'] ?? null) !== null && (! $existing || (string) $existing->source_document_id !== (string) $line['source_document_id'])) {
                        $itemsToStage[] = $line;
                    }
                }
            }
            if ($itemsToStage !== []) {
                // Only genuinely new staged evidence needs upload authority. A
                // same-PO/SKU immutable history restore is checked below.
                $newStageItems = array_values(array_filter($itemsToStage, function (array $line) use ($skus, $id): bool {
                    $sku = $skus->get($line['sku_id']);
                    if (! $sku) {
                        return true;
                    }
                    $history = DB::table('purchase_order_line_evidence_history')
                        ->where('purchase_order_id', $id)->where('sku_id', (string) $sku->id)
                        ->where('evidence_id', $line['source_document_id'])->first();

                    return $history === null;
                }));
                if ($newStageItems !== []) {
                    $this->authorization->authorize($request, 'F14-API-034', ['PERM-06'], [], false, true);
                }
                $itemsToStage = $newStageItems;
            }
            $stages = $itemsToStage === [] ? [] : $this->lockLineEvidence($request, $user, $session, $itemsToStage);
            $lineRows = DB::table('purchase_order_lines')->where('purchase_order_id', $id)->orderBy('id')->lockForUpdate()->get();
            if ($lineInputs !== null) {
                DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $id)->orderBy('id')->lockForUpdate()->get();
            }
            $skusByPublicId = $skus;
            if (! $this->material($data, $po, $lineRows, $skusByPublicId)) {
                return $this->mutation($this->dto($po), 200, $this->etag($po), null);
            }
            if ($lineInputs !== null) {
                $this->writeLines($request, $user, $id, $lineInputs,
                    $skusByPublicId, $stages, true);
            }
            $patch = ['updated_at' => now(), 'version' => (int) $po->version + 1];
            if (array_key_exists('distributor_id', $data)) {
                $patch['distributor_id'] = $data['distributor_id'];
            }
            if ((bool) $request->attributes->get('purchasingOwner', false)) {
                $patch['owner_authored'] = 1;
            }
            DB::table('purchase_orders')->where('id', $id)->update($patch);
            $po = DB::table('purchase_orders')->where('id', $id)->first();
            $this->audit($request, $user, 'F07-API-013', $id, ['version' => (int) $po->version]);

            return $this->mutation($this->dto($po), 200, $this->etag($po), null);
        }, 3);
    }

    public function submit(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->body($request);
        $submitted = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
        abort_unless($submitted instanceof stdClass && get_object_vars($submitted) === [], 422);

        return $this->transition($request, $id, 'F07-API-014', [], function ($user, $session, $po, $lines): array {
            $distributor = DB::table('distributors')->where('id', $po->distributor_id)->lockForUpdate()->first();
            abort_unless($distributor && $distributor->status === 'approved', 409);
            abort_unless($lines !== [], 409);
            foreach ($lines as $line) {
                abort_unless($line->source_document_id !== null, 409); // fail closed until exact unit/provenance is established
                abort_if($line->distributor_quote_id !== null && ! $this->quoteMatches($line, $po), 409);
                $evidence = DB::table('document_evidence')->where('id', $line->source_document_id)->lockForUpdate()->first();
                abort_unless($evidence && $evidence->document_type === 'po_line_source', 409);
            }
            $revisionNo = (int) DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)->max('revision_no') + 1;
            $canonical = $this->revision($po, $lines, $distributor, $revisionNo);
            $hash = hash('sha256', $canonical);
            DB::table('purchase_order_revisions')->insert(['created_at' => now(), 'purchase_order_id' => (string) $po->id,
                'revision_no' => $revisionNo, 'submitted_by' => (string) $user->id, 'canonical_content' => $canonical, 'content_hash' => $hash]);
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'submitted', 'version' => (int) $po->version + 1, 'updated_at' => now()]);
            $updated = DB::table('purchase_orders')->where('id', $po->id)->first();

            return ['row' => $updated, 'effect' => ['revision_no' => $revisionNo, 'hash' => $hash]];
        });
    }

    public function approve(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $input = $this->decision($this->body($request));
        $id = $this->id($id, 'id');
        $this->bodyAlreadyRead($request);
        $etag = $this->match($request, $id);
        if (($replay = $this->completedReplay($request, 'F07-API-015', $etag, true)) !== null) {
            return $replay;
        }
        $proofFingerprints = $this->preflightPoProofs($request, $this->id($id, 'id'), 'F07-API-015', 'submitted');

        return $this->transition($request, $id, 'F07-API-015', $input, function ($user, $session, $po, $lines) use ($input, $request, $proofFingerprints): array {
            abort_unless($po->status === 'submitted', 409);
            abort_if((bool) $po->owner_authored, 409); // DEP-014 independent review path is not accepted.
            $revision = $this->currentRevision($po, $lines);
            $this->reconstruct($po, $lines, $revision);
            $this->assertProofFingerprints($request, $proofFingerprints, $po, $lines);
            $evidenceId = $input['evidence_id'] ?? null;
            if ($evidenceId !== null) {
                $this->consumeEvidence($request, $user, $session, $evidenceId, 'po_owner_decision');
            }
            $approvalId = $this->insertApproval($po, $revision, $user, 'approved', $input['reason'] ?? null, $evidenceId, 'F07-API-015');
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'approved', 'owner_approval_id' => $approvalId,
                'version' => (int) $po->version + 1, 'updated_at' => now()]);

            return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
        }, true);
    }

    public function reject(Request $request, string $id): Response
    {
        $input = $this->decision($this->body($request));

        return $this->transition($request, $id, 'F07-API-016', $input, function ($user, $session, $po, $lines) use ($input, $request): array {
            abort_unless($po->status === 'submitted', 409);
            $revision = $this->currentRevision($po, $lines);
            $this->assertHistoricalRevision($po, $revision);
            $evidenceId = $input['evidence_id'] ?? null;
            if ($evidenceId !== null) {
                $this->consumeEvidence($request, $user, $session, $evidenceId, 'po_owner_decision');
            }
            $this->insertApproval($po, $revision, $user, 'rejected', $input['reason'] ?? null, $evidenceId, 'F07-API-016');
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'draft', 'owner_approval_id' => null,
                'version' => (int) $po->version + 1, 'updated_at' => now()]);

            return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
        }, true);
    }

    public function commit(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $input = $this->commitInput($this->body($request));
        $id = $this->id($id, 'id');
        $this->bodyAlreadyRead($request);
        $etag = $this->match($request, $id);
        if (($replay = $this->completedReplay($request, 'F07-API-017', $etag)) !== null) {
            return $replay;
        }
        $proofFingerprints = $this->preflightPoProofs($request, $this->id($id, 'id'), 'F07-API-017', 'approved');

        return $this->transition($request, $id, 'F07-API-017', $input, function ($user, $session, $po, $lines) use ($input, $request, $proofFingerprints): array {
            abort_unless($po->status === 'approved' && $po->owner_approval_id !== null, 409);
            $approval = DB::table('approvals')->where('id', $po->owner_approval_id)->lockForUpdate()->first();
            abort_unless($approval && $approval->decision === 'approved' && $approval->subject_type === 'purchase_order'
                && (string) $approval->subject_id === (string) $po->id, 409);
            $revision = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)
                ->where('revision_no', $approval->subject_version)->lockForUpdate()->first();
            $latestRevision = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)->max('revision_no');
            abort_unless($revision && (string) $approval->subject_id === (string) $po->id
                && (int) $approval->subject_version === (int) $latestRevision
                && hash_equals((string) $revision->content_hash, (string) $approval->subject_hash), 409);
            $this->reconstruct($po, $lines, $revision);
            $this->assertProofFingerprints($request, $proofFingerprints, $po, $lines);
            $when = $this->strictUtc($input['committed_at']);
            $decidedAt = Carbon::createFromFormat('!Y-m-d H:i:s.u', $approval->decided_at, 'UTC');
            $databaseNow = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
            $now = Carbon::createFromFormat('!Y-m-d H:i:s.u', $databaseNow, 'UTC');
            abort_unless($decidedAt && $now && $when->gt($decidedAt) && $when->lte($now), 422);
            $evidence = $this->consumeEvidence($request, $user, $session, $input['evidence_id'], 'po_commitment');
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => 'committed', 'committed_at' => $when->format('Y-m-d H:i:s.u'),
                'commitment_evidence_id' => $evidence, 'version' => (int) $po->version + 1,
                'updated_at' => $now->format('Y-m-d H:i:s.u')]);

            return ['row' => DB::table('purchase_orders')->where('id', $po->id)->first()];
        });
    }

    public function approvalIndex(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $f = $this->approvalFilters($request);

        return DB::transaction(function () use ($request, $f): Response {
            $this->authorization->authorize($request, 'F14-API-016', ['PERM-06', 'PERM-07'], ['F07-API-011'], false, true);
            $po = DB::table('purchase_orders')->where('id', $f['subject_id'])->first();
            abort_unless($po, 404);
            $q = DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $f['subject_id']);
            if (isset($f['decision'])) {
                $q->where('decision', $f['decision']);
            }
            $sort = $f['sort_by'] ?? 'id';
            $direction = $f['sort_direction'] ?? 'desc';
            $q->orderBy($sort, $direction);
            if ($sort !== 'id') {
                $q->orderBy('id', $direction);
            }
            $p = $q->paginate($f['per_page'], ['*'], 'page', $f['page']);

            return $this->successList(array_map(fn ($r) => $this->approvalDto($r, false), $p->items()), $p);
        }, 3);
    }

    public function approvalShow(Request $request, string $approvalId): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $approvalId = $this->id($approvalId, 'id');

        return DB::transaction(function () use ($request, $approvalId): Response {
            $this->authorization->authorize($request, 'F14-API-017', ['PERM-06', 'PERM-07'], ['F07-API-011'], false, true);
            $row = DB::table('approvals')->where('id', $approvalId)->first();
            abort_unless($row && $row->subject_type === 'purchase_order', 404);
            abort_unless(DB::table('purchase_orders')->where('id', $row->subject_id)->exists(), 404);

            return $this->success($this->approvalDto($row, true));
        }, 3);
    }

    private function transition(Request $request, string $rawId, string $operation, array $input, callable $effect, bool $ownerOnly = false): Response
    {
        $this->identity()->ensureSynthetic();
        $this->noQuery($request);
        $id = $this->id($rawId, 'id');
        $this->bodyAlreadyRead($request);
        $key = $this->key($request);
        $etag = $this->match($request, $id);

        return $this->command($request, $operation, $key, $input, $etag, function ($user, $session) use ($request, $operation, $id, $etag, $effect): array {
            $pre = DB::table('purchase_orders')->where('id', $id)->first();
            abort_unless($pre, 404);
            $distributor = DB::table('distributors')->where('id', $pre->distributor_id)->lockForUpdate()->first();
            abort_unless($distributor, 404);
            $po = DB::table('purchase_orders')->where('id', $id)->lockForUpdate()->first();
            abort_unless($po, 404);
            $this->assertEtag($etag, $po);
            abort_unless((string) $po->distributor_id === (string) $pre->distributor_id, 409);
            $refs = DB::table('purchase_order_lines')->where('purchase_order_id', $id)->orderBy('sku_id')->get();
            $skuIds = $refs->pluck('sku_id')->map(fn ($v) => (string) $v)->all();
            usort($skuIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            if ($skuIds !== []) {
                DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()->get();
            }
            $quoteIds = $refs->pluck('distributor_quote_id')->filter()->map(fn ($v) => (string) $v)->unique()->all();
            usort($quoteIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            if ($quoteIds !== []) {
                DB::table('distributor_quotes')->whereIn('id', $quoteIds)->orderBy('id')->lockForUpdate()->get();
            }
            $proofIds = $refs->pluck('source_document_id')->filter()->map(fn ($v) => (string) $v)->unique()->all();
            $quoteRows = $quoteIds === [] ? collect() : DB::table('distributor_quotes')->whereIn('id', $quoteIds)->orderBy('id')->get();
            foreach ($quoteRows as $quote) {
                foreach (['terms_document_id', 'quality_document_id'] as $field) {
                    if ($quote->{$field} !== null) {
                        $proofIds[] = (string) $quote->{$field};
                    }
                }
            }
            if ($distributor->terms_document_id !== null) {
                $proofIds[] = (string) $distributor->terms_document_id;
            }
            usort($proofIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            $commandInput = IdentityInput::read($request, 65536);
            if (isset($commandInput['evidence_id']) && $commandInput['evidence_id'] !== null) {
                $proofIds[] = (string) $commandInput['evidence_id'];
            }
            $proofIds = array_values(array_unique($proofIds));
            usort($proofIds, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
            if ($proofIds !== []) {
                DB::table('procurement_evidence_staging')->whereIn('evidence_id', $proofIds)->orderBy('id')->lockForUpdate()->get();
                DB::table('document_evidence')->whereIn('id', $proofIds)->orderBy('id')->lockForUpdate()->get();
            }
            $lines = DB::table('purchase_order_lines')->where('purchase_order_id', $id)->orderBy('id')->lockForUpdate()->get()->all();
            if (in_array($operation, ['F07-API-015', 'F07-API-016', 'F07-API-017'], true)) {
                DB::table('purchase_order_revisions')->where('purchase_order_id', $id)->orderBy('revision_no')->lockForUpdate()->get();
                DB::table('approvals')->where('subject_type', 'purchase_order')->where('subject_id', $id)->orderBy('id')->lockForUpdate()->get();
            }
            $result = $effect($user, $session, $po, $lines);
            $row = $result['row'];
            $this->audit($request, $user, $operation, $id, ['version' => (int) $row->version] + ($result['effect'] ?? []));

            return ['row' => $row, 'status' => 200, 'etag' => $this->etag($row)];
        }, $ownerOnly);
    }

    private function command(Request $request, string $operation, string $key, array $input, ?string $etag, callable $effect, bool $ownerOnly = false): Response
    {
        $observed = $this->identity()->session($request);
        abort_unless($observed, 401);
        $scope = 'admin:'.$observed->admin_user_id;
        $requestBody = IdentityInput::read($request, 65536);
        $hash = hash('sha256', $this->canonical([$operation, '/'.$request->path(), $requestBody, $etag]));
        $response = DB::transaction(function () use ($request, $operation, $key, $scope, $hash, $effect, $ownerOnly, $input): Response {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => $operation, 'request_key' => $key,
                'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($receipt, 500);
            [$user,$session] = $this->authorization->authorize($request, $operation, null, [], $ownerOnly);
            $request->attributes->set('purchasingOwner', $this->identity()->currentOwner($user));
            $this->authorizeCommandEvidence($request, $operation, $input, $ownerOnly);
            if (! hash_equals($receipt->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($receipt->state === 'completed') {
                $saved = json_decode($receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);
                abort_unless(isset($saved['data'],$saved['etag']), 404);

                return $this->mutation($saved['data'], (int) $receipt->response_status, $saved['etag'], $saved['location'] ?? null);
            }
            if ($receipt->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }
            $result = $effect($user, $session);
            $row = $result['row'];
            $dto = $this->dto($row);
            $status = $result['status'] ?? 200;
            $etag = $result['etag'] ?? $this->etag($row);
            $location = $result['location'] ?? null;
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)->where('request_key', $key)->update([
                'state' => 'completed', 'result_type' => 'purchase_order', 'result_id' => (string) $row->id, 'response_status' => $status,
                'safe_result' => json_encode(['id' => (string) $row->id, 'data' => $dto, 'etag' => $etag, 'location' => $location], JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->mutation($dto, $status, $etag, $location);
        }, 3);

        return $response;
    }

    /** Idempotent approve/commit replay is checked before state-sensitive file preflight. */
    private function completedReplay(Request $request, string $operation, ?string $etag, bool $ownerOnly = false): ?Response
    {
        $observed = $this->identity()->session($request);
        abort_unless($observed, 401);
        [$user] = $this->authorization->authorize($request, $operation, null, [], $ownerOnly);
        $input = IdentityInput::read($request, 65536);
        abort_unless(is_array($input), 422);
        $this->authorizeCommandEvidence($request, $operation, $input, $ownerOnly);
        $key = $this->key($request);
        $scope = 'admin:'.$observed->admin_user_id;
        $hash = hash('sha256', $this->canonical([$operation, '/'.$request->path(), $input, $etag]));
        $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', $key)->first();
        if (! $receipt || $receipt->state !== 'completed') {
            return null;
        }
        if (! hash_equals((string) $receipt->request_hash, $hash)) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }
        $saved = json_decode((string) $receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(isset($saved['data'], $saved['etag']), 404);

        return $this->mutation($saved['data'], (int) $receipt->response_status, $saved['etag'], $saved['location'] ?? null);
    }

    private function authorizeCommandEvidence(Request $request, string $operation, array $input, bool $ownerOnly): void
    {
        if ($operation === 'F07-API-012' && collect($input['items'] ?? [])->contains(fn ($line) => is_array($line) && ($line['source_document_id'] ?? null) !== null)) {
            $this->authorization->authorize($request, 'F14-API-034', ['PERM-06'], [], false, true);
        }
        if (in_array($operation, ['F07-API-015', 'F07-API-016'], true) && ($input['evidence_id'] ?? null) !== null) {
            $this->authorization->authorize($request, 'F14-API-034', ['PERM-07'], [], true, true);
        }
        if ($operation === 'F07-API-017' && ($input['evidence_id'] ?? null) !== null) {
            $this->authorization->authorize($request, 'F14-API-034', ['PERM-06', 'PERM-07'], [], false, true);
        }
    }

    private function lockLineEvidence(Request $request, stdClass $user, stdClass $session, array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            if (($item['source_document_id'] ?? null) !== null) {
                $ids[] = $item['source_document_id'];
            }
        }
        if ($ids === []) {
            return [];
        }
        $this->authorization->authorize($request, 'F14-API-034', ['PERM-06'], [], false, true);
        abort_if(count(array_unique($ids)) !== count($ids), 422);
        usort($ids, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
        $stages = DB::table('procurement_evidence_staging')->whereIn('evidence_id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($s) => (string) $s->evidence_id);
        abort_unless($stages->count() === count($ids), 404);
        $documents = DB::table('document_evidence')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()
            ->keyBy(fn ($e) => (string) $e->id);
        foreach ($ids as $id) {
            $s = $stages[$id];
            abort_unless($s->document_type === 'po_line_source' && $s->state === 'staged'
                && (string) $s->actor_admin_id === (string) $user->id && hash_equals($s->session_binding, $session->handle_hash)
                && Carbon::parse($s->expires_at)->gt(now()), 404);
            $e = $documents[$id] ?? null;
            abort_unless($e && $e->document_type === 'po_line_source' && (string) $e->provided_by_admin_id === (string) $user->id
                && preg_match('/\A[a-f0-9]{64}\z/i', (string) $e->sha256), 404);
        }

        return $stages->all();
    }

    private function writeLines(Request $request, stdClass $user, string $poId, array $items, $skus, array $stages, bool $replace = false): void
    {
        foreach ($items as $item) {
            $sku = $skus[$item['sku_id']] ?? null;
            abort_unless($sku, 404);
            $skuId = (string) $sku->id;
            $prior = DB::table('purchase_order_lines')->where('purchase_order_id', $poId)->where('sku_id', $skuId)->first();
            $evidenceId = $item['source_document_id'] ?? null;
            $quoteId = $item['distributor_quote_id'] ?? null;
            if ($evidenceId !== null && ! isset($stages[$evidenceId])) {
                $history = DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $poId)->where('sku_id', $skuId)->where('evidence_id', $evidenceId)->first();
                $doc = DB::table('document_evidence')->where('id', $evidenceId)->first();
                $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->first();
                abort_unless($history && $doc && $stage && $stage->document_type === 'po_line_source'
                    && $stage->state === 'consumed' && $doc->document_type === 'po_line_source'
                    && (string) $doc->provided_by_admin_id === (string) $history->bound_by
                    && hash_equals((string) $history->evidence_sha256, (string) $doc->sha256), 404);
            }
            $attrs = ['updated_at' => now(), 'ordered_qty' => $item['ordered_qty'], 'unit_cost' => $item['unit_cost'],
                'distributor_quote_id' => $quoteId, 'source_document_id' => $evidenceId];
            if ($prior) {
                DB::table('purchase_order_lines')->where('id', $prior->id)->update($attrs);
            } else {
                DB::table('purchase_order_lines')->insert(['created_at' => now(), 'updated_at' => now(), 'purchase_order_id' => $poId,
                    'sku_id' => $skuId, 'ordered_qty' => $item['ordered_qty'], 'unit_cost' => $item['unit_cost'],
                    'distributor_quote_id' => $quoteId, 'source_document_id' => $evidenceId]);
            }
            if ($evidenceId !== null && isset($stages[$evidenceId])) {
                $doc = DB::table('document_evidence')->where('id', $evidenceId)->first();
                DB::table('purchase_order_line_evidence_history')->insertOrIgnore(['created_at' => now(), 'purchase_order_id' => $poId,
                    'sku_id' => $skuId, 'evidence_id' => $evidenceId, 'evidence_sha256' => $doc->sha256, 'bound_by' => (string) $user->id, 'bound_at' => now()]);
                DB::table('procurement_evidence_staging')->where('id', $stages[$evidenceId]->id)->update(['state' => 'consumed', 'consumed_at' => now()]);
            }
        }
        if ($replace) {
            $keep = [];
            foreach ($items as $item) {
                $keep[] = (string) $skus[$item['sku_id']]->id;
            }
            DB::table('purchase_order_lines')->where('purchase_order_id', $poId)->whereNotIn('sku_id', $keep)->delete();
        }
    }

    private function resolveSkus(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[] = (string) (DB::table('skus')->where('public_id', $item['sku_id'])->value('id') ?? '0');
        }
        usort($ids, fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));

        return array_values(array_unique($ids));
    }

    private function dto(stdClass $po, bool $list = false): array
    {
        $items = DB::table('purchase_order_lines as l')->join('skus as s', 's.id', '=', 'l.sku_id')->where('l.purchase_order_id', $po->id)->orderBy('l.sku_id')->get();

        $dto = ['id' => (string) $po->id, 'po_number' => $po->po_number, 'distributor_id' => (string) $po->distributor_id, 'status' => $po->status,
            'owner_approval_id' => $po->owner_approval_id === null ? null : (string) $po->owner_approval_id, 'committed_at' => $po->committed_at === null ? null : Carbon::parse($po->committed_at, 'UTC')->toISOString(),
            'currency' => 'EGP', 'version' => (int) $po->version, 'items' => array_map(fn ($l) => ['id' => (string) $l->id, 'sku_id' => $l->public_id,
                'ordered_qty' => (int) $l->ordered_qty, 'unit_cost' => $this->cost((string) $l->unit_cost), 'received_qty' => 0,
                'distributor_quote_id' => $l->distributor_quote_id === null ? null : (string) $l->distributor_quote_id,
                'source_document_id' => $l->source_document_id === null ? null : (string) $l->source_document_id], $items->all())];
        if (! $list) {
            $dto['commitment_evidence_id'] = $po->commitment_evidence_id === null ? null : (string) $po->commitment_evidence_id;
        }

        return $dto;
    }

    private function revision(stdClass $po, array $lines, stdClass $dist, int $revisionNo): string
    {
        $terms = null;
        $termsHash = null;
        if ($dist->terms_document_id !== null) {
            $terms = (string) $dist->terms_document_id;
            $termsDocument = DB::table('document_evidence')->where('id', $terms)->first();
            abort_unless($termsDocument && $termsDocument->document_type === 'distributor_terms'
                && preg_match('/\A[a-f0-9]{64}\z/i', (string) $termsDocument->sha256), 409);
            $termsHash = (string) $termsDocument->sha256;
        }
        $items = [];
        foreach ($lines as $line) {
            $source = $line->source_document_id === null ? null : (string) $line->source_document_id;
            $sourceHash = null;
            if ($source !== null) {
                $sourceDocument = DB::table('document_evidence')->where('id', $source)->first();
                $history = DB::table('purchase_order_line_evidence_history')->where('purchase_order_id', $po->id)
                    ->where('sku_id', (string) $line->sku_id)->where('evidence_id', $source)->first();
                abort_unless($sourceDocument && $sourceDocument->document_type === 'po_line_source' && $history
                    && hash_equals((string) $history->evidence_sha256, (string) $sourceDocument->sha256)
                    && preg_match('/\A[a-f0-9]{64}\z/i', (string) $sourceDocument->sha256), 409);
                $sourceHash = (string) $sourceDocument->sha256;
            }
            $quote = $line->distributor_quote_id === null ? null : DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();
            if ($quote) {
                $quote = (array) $quote;
            }
            $items[] = ['sku_id' => (string) $line->sku_id, 'ordered_qty' => (int) $line->ordered_qty, 'unit_cost' => $this->cost((string) $line->unit_cost),
                'distributor_quote_id' => $line->distributor_quote_id === null ? null : (string) $line->distributor_quote_id,
                'source_document_id' => $source, 'source_document_sha256' => $sourceHash,
                'quote_source' => $quote === null ? null : ['id' => (string) $quote['id'], 'distributor_id' => (string) $quote['distributor_id'], 'sku_id' => (string) $quote['sku_id'],
                    'currency' => $quote['currency'], 'quote_date' => (string) $quote['quote_date'], 'valid_until' => $quote['valid_until'] === null ? null : (string) $quote['valid_until'],
                    'unit_cost' => $this->cost((string) $quote['unit_cost']), 'pack_basis' => $quote['pack_basis'],
                    'terms_document_id' => $quote['terms_document_id'] === null ? null : (string) $quote['terms_document_id'],
                    'terms_sha256' => $this->typedEvidenceHash($quote['terms_document_id'], 'quote_terms'),
                    'quality_document_id' => $quote['quality_document_id'] === null ? null : (string) $quote['quality_document_id'],
                    'quality_sha256' => $this->typedEvidenceHash($quote['quality_document_id'], 'quote_quality')]];
        }
        usort($items, fn ($a, $b) => strlen($a['sku_id']) <=> strlen($b['sku_id']) ?: strcmp($a['sku_id'], $b['sku_id']));
        $object = ['schema' => 'F07-PO-REVISION-2', 'purchase_order_id' => (string) $po->id, 'revision_no' => $revisionNo, 'po_number' => $po->po_number,
            'currency' => 'EGP', 'distributor' => ['id' => (string) $dist->id, 'status' => $dist->status, 'terms_document_id' => $terms, 'terms_sha256' => $termsHash],
            'owner_authored' => (bool) $po->owner_authored, 'items' => $items];

        return $this->canonicalRevision($object);
    }

    private function canonicalRevision(array $object): string
    {
        abort_unless(array_keys($object) === ['schema', 'purchase_order_id', 'revision_no', 'po_number', 'currency', 'distributor', 'owner_authored', 'items']
            && array_keys($object['distributor'] ?? []) === ['id', 'status', 'terms_document_id', 'terms_sha256']
            && is_array($object['items'] ?? null), 500);
        foreach ($object['items'] as $item) {
            abort_unless(is_array($item) && array_keys($item) === ['sku_id', 'ordered_qty', 'unit_cost', 'distributor_quote_id', 'source_document_id', 'source_document_sha256', 'quote_source'], 500);
            if ($item['quote_source'] !== null) {
                abort_unless(is_array($item['quote_source']) && array_keys($item['quote_source']) === ['id', 'distributor_id', 'sku_id', 'currency', 'quote_date', 'valid_until', 'unit_cost', 'pack_basis', 'terms_document_id', 'terms_sha256', 'quality_document_id', 'quality_sha256'], 500);
            }
        }

        return json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function currentRevision(stdClass $po, array $lines): stdClass
    {
        $r = DB::table('purchase_order_revisions')->where('purchase_order_id', $po->id)->orderByDesc('revision_no')->lockForUpdate()->first();
        abort_unless($r, 409);

        return $r;
    }

    private function reconstruct(stdClass $po, array $lines, ?stdClass $revision): void
    {
        abort_unless($revision && hash_equals($revision->content_hash, hash('sha256', $revision->canonical_content)), 409);
        $dist = DB::table('distributors')->where('id', $po->distributor_id)->first();
        abort_unless($dist && $dist->status === 'approved', 409);
        $current = $this->revision($po, $lines, $dist, (int) $revision->revision_no);
        abort_unless(hash_equals($revision->canonical_content, $current), 409);
    }

    private function assertHistoricalRevision(stdClass $po, ?stdClass $revision): void
    {
        abort_unless($revision && (string) $revision->purchase_order_id === (string) $po->id
            && hash_equals((string) $revision->content_hash, hash('sha256', (string) $revision->canonical_content)), 409);
        try {
            $content = json_decode($revision->canonical_content, true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(409);
        }
        abort_unless(is_array($content) && ($content['schema'] ?? null) === 'F07-PO-REVISION-2'
            && (string) ($content['purchase_order_id'] ?? '') === (string) $po->id
            && (int) ($content['revision_no'] ?? 0) === (int) $revision->revision_no, 409);
    }

    /** Read source bytes before business locks; the command rechecks these immutable fingerprints under lock. */
    private function preflightPoProofs(Request $request, string $id, string $operation, string $expectedStatus): array
    {
        $refs = DB::transaction(function () use ($request, $id, $operation, $expectedStatus): array {
            $ownerOnly = $operation === 'F07-API-015';
            $this->authorization->authorize($request, $operation, null, [], $ownerOnly, true);
            $po = DB::table('purchase_orders')->where('id', $id)->first();
            abort_unless($po && $po->status === $expectedStatus && ! (bool) $po->owner_authored, 409);
            $lines = DB::table('purchase_order_lines')->where('purchase_order_id', $id)->orderBy('sku_id')->get()->all();
            $dist = DB::table('distributors')->where('id', $po->distributor_id)->first();
            abort_unless($dist && $dist->status === 'approved', 409);
            $refs = $this->proofReferences($po, $lines, $dist);
            foreach ($refs as $proof) {
                $permissions = $this->proofPermissions($proof['type']);
                $this->authorization->authorize($request, 'F14-API-036', $permissions, ['F07-API-011'], false, true);
                $this->assertProofBinding($proof, $po);
            }

            return $refs;
        }, 3);

        foreach ($refs as $proof) {
            $row = $proof['row'];
            [$bytes, $digest] = $this->storage->openRead((string) $row->storage_key, 10 * 1024 * 1024);
            abort_unless(strlen($bytes) === (int) $row->byte_size && hash_equals((string) $row->sha256, $digest), 409);
            $proof['bytes_sha256'] = $digest;
            $proof['byte_size'] = (string) $row->byte_size;
            $proof['storage_key'] = (string) $row->storage_key;
            $refs[$proof['id']] = $proof;
        }

        return $refs;
    }

    private function proofReferences(stdClass $po, array $lines, stdClass $dist): array
    {
        $refs = [];
        $add = function (?string $rawId, string $type, array $binding) use (&$refs): void {
            if ($rawId === null) {
                return;
            }
            $id = $this->id($rawId, 'evidence_id');
            if (isset($refs[$id])) {
                abort_unless($refs[$id]['type'] === $type && $refs[$id]['binding'] === $binding, 409);

                return;
            }
            $row = DB::table('document_evidence')->where('id', $id)->first();
            abort_unless($row && $row->document_type === $type && preg_match('/\A[a-f0-9]{64}\z/i', (string) $row->sha256), 409);
            $refs[$id] = ['id' => $id, 'type' => $type, 'binding' => $binding, 'row' => $row];
        };
        $add($dist->terms_document_id === null ? null : (string) $dist->terms_document_id,
            'distributor_terms', ['distributor_id' => (string) $dist->id]);
        foreach ($lines as $line) {
            $add($line->source_document_id === null ? null : (string) $line->source_document_id,
                'po_line_source', ['purchase_order_id' => (string) $po->id, 'sku_id' => (string) $line->sku_id]);
            if ($line->distributor_quote_id === null) {
                continue;
            }
            $quote = DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();
            abort_unless($quote && (string) $quote->distributor_id === (string) $po->distributor_id
                && (string) $quote->sku_id === (string) $line->sku_id && $quote->currency === 'EGP'
                && $this->cost((string) $quote->unit_cost) === $this->cost((string) $line->unit_cost), 409);
            $add($quote->terms_document_id === null ? null : (string) $quote->terms_document_id,
                'quote_terms', ['quote_id' => (string) $quote->id]);
            $add($quote->quality_document_id === null ? null : (string) $quote->quality_document_id,
                'quote_quality', ['quote_id' => (string) $quote->id]);
        }
        uksort($refs, fn (string $a, string $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b));

        return $refs;
    }

    private function proofPermissions(string $type): array
    {
        return match ($type) {
            'distributor_terms', 'quote_terms', 'quote_quality' => ['PERM-05'],
            'po_line_source' => ['PERM-06'],
            default => abort(409),
        };
    }

    private function assertProofBinding(array $proof, stdClass $po): void
    {
        $id = $proof['id'];
        $row = $proof['row'];
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $id)->first();
        abort_unless($stage && $stage->state === 'consumed' && $stage->document_type === $proof['type']
            && $row->provided_by_admin_id !== null, 409);
        if (! str_starts_with($proof['type'], 'po_')) {
            $now = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
            $expires = Carbon::createFromFormat('!Y-m-d H:i:s.u', $stage->expires_at, 'UTC');
            $current = Carbon::createFromFormat('!Y-m-d H:i:s.u', $now, 'UTC');
            abort_unless($expires && $current && $expires->gt($current), 409);
        }
        abort_unless(match ($proof['type']) {
            'distributor_terms' => DB::table('distributors')->where('id', $proof['binding']['distributor_id'])->where('terms_document_id', $id)->exists(),
            'quote_terms' => DB::table('distributor_quotes')->where('id', $proof['binding']['quote_id'])->where('terms_document_id', $id)->exists(),
            'quote_quality' => DB::table('distributor_quotes')->where('id', $proof['binding']['quote_id'])->where('quality_document_id', $id)->exists(),
            'po_line_source' => DB::table('purchase_order_line_evidence_history as h')->join('document_evidence as e', 'e.id', '=', 'h.evidence_id')
                ->where('h.purchase_order_id', $po->id)->where('h.sku_id', $proof['binding']['sku_id'])->where('h.evidence_id', $id)
                ->where('h.evidence_sha256', $row->sha256)->whereColumn('e.provided_by_admin_id', 'h.bound_by')->exists(),
            default => false,
        }, 409);
    }

    private function assertProofFingerprints(Request $request, array $expected, stdClass $po, array $lines): void
    {
        $dist = DB::table('distributors')->where('id', $po->distributor_id)->first();
        abort_unless($dist, 409);
        $current = $this->proofReferences($po, $lines, $dist);
        abort_unless(array_keys($current) === array_keys($expected), 409);
        foreach ($current as $id => $proof) {
            $this->authorization->authorize($request, 'F14-API-036', $this->proofPermissions($proof['type']), ['F07-API-011'], false, true);
            $this->assertProofBinding($proof, $po);
            $row = $proof['row'];
            abort_unless(hash_equals($expected[$id]['bytes_sha256'], (string) $row->sha256)
                && $expected[$id]['byte_size'] === (string) $row->byte_size
                && hash_equals($expected[$id]['storage_key'], (string) $row->storage_key)
                && $expected[$id]['type'] === $row->document_type, 409);
        }
    }

    private function quoteMatches(stdClass $line, stdClass $po): bool
    {
        $q = DB::table('distributor_quotes')->where('id', $line->distributor_quote_id)->first();

        return $q && $q->currency === 'EGP' && (string) $q->distributor_id === (string) $po->distributor_id && (string) $q->sku_id === (string) $line->sku_id
            && $this->cost((string) $q->unit_cost) === $this->cost((string) $line->unit_cost) && $line->source_document_id !== null;
    }

    private function typedEvidenceHash(?string $id, string $type): ?string
    {
        if ($id === null) {
            return null;
        }
        $document = DB::table('document_evidence')->where('id', $id)->first();
        abort_unless($document && $document->document_type === $type
            && preg_match('/\A[a-f0-9]{64}\z/i', (string) $document->sha256), 409);

        return (string) $document->sha256;
    }

    private function consumeEvidence(Request $request, stdClass $user, stdClass $session, string $id, string $type): string
    {
        $op = $type === 'po_owner_decision' ? 'F07-API-015' : 'F07-API-017';
        $sources = $type === 'po_owner_decision' ? ['PERM-07'] : ['PERM-06', 'PERM-07'];
        $this->authorization->authorize($request, 'F14-API-034', $sources, [], $type === 'po_owner_decision', true);
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $id)->orderBy('id')->lockForUpdate()->first();
        abort_unless($stage && $stage->document_type === $type && $stage->state === 'staged' && Carbon::parse($stage->expires_at)->gt(now())
            && (string) $stage->actor_admin_id === (string) $user->id && hash_equals($stage->session_binding, $session->handle_hash), 404);
        $document = DB::table('document_evidence')->where('id', $id)->lockForUpdate()->first();
        abort_unless($document && $document->document_type === $type
            && (string) $document->provided_by_admin_id === (string) $user->id
            && preg_match('/\A[a-f0-9]{64}\z/i', (string) $document->sha256), 404);
        DB::table('procurement_evidence_staging')->where('id', $stage->id)->update(['state' => 'consumed', 'consumed_at' => now()]);

        return $id;
    }

    private function insertApproval(stdClass $po, stdClass $revision, stdClass $user, string $decision, ?string $reason, ?string $evidence, string $operation): string
    {
        $decidedAt = DB::selectOne('SELECT UTC_TIMESTAMP(6) AS current_utc')->current_utc;
        $id = DB::table('approvals')->insertGetId(['created_at' => now(), 'subject_type' => 'purchase_order', 'subject_id' => (string) $po->id,
            'subject_version' => (int) $revision->revision_no, 'subject_hash' => $revision->content_hash, 'decision' => $decision, 'approver_id' => (string) $user->id,
            'requested_by' => (string) $revision->submitted_by, 'reason' => $reason, 'decided_at' => $decidedAt, 'operation_key' => $operation.':'.Str::uuid(),
            'evidence_id' => $evidence]);

        return (string) $id;
    }

    private function input(array $input, bool $patch): array
    {
        $allowed = ['distributor_id', 'items'];
        if (array_diff(array_keys($input), $allowed)) {
            throw ValidationException::withMessages(['input' => [__('api.VALIDATION_ERROR')]]);
        }
        if ($patch) {
            if ($input === []) {
                throw ValidationException::withMessages(['input' => [__('api.VALIDATION_ERROR')]]);
            }
        } else {
            abort_unless(isset($input['distributor_id'],$input['items']), 422);
        }
        if (array_key_exists('distributor_id', $input)) {
            abort_unless(is_string($input['distributor_id']), 422);
            $input['distributor_id'] = $this->id($input['distributor_id'], 'distributor_id');
        }
        if (array_key_exists('items', $input)) {
            abort_unless(is_array($input['items']) && array_is_list($input['items']) && count($input['items']) > 0 && count($input['items']) <= 100, 422);
            $seen = [];
            foreach ($input['items'] as &$item) {
                abort_unless(is_array($item), 422);
                $allowedLine = ['sku_id', 'ordered_qty', 'unit_cost', 'distributor_quote_id', 'source_document_id'];
                if (array_diff(array_keys($item), $allowedLine)) {
                    throw ValidationException::withMessages(['items' => [__('api.VALIDATION_ERROR')]]);
                }
                abort_unless(isset($item['sku_id'],$item['ordered_qty'],$item['unit_cost']) && is_string($item['sku_id'])
                    && preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/i', $item['sku_id']), 422);
                abort_unless(is_int($item['ordered_qty']) && $item['ordered_qty'] > 0 && $item['ordered_qty'] <= 4294967295, 422);
                abort_unless(is_string($item['unit_cost']) && preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{6}\z/', $item['unit_cost']), 422);
                $item['sku_id'] = strtoupper($item['sku_id']);
                abort_if(isset($seen[$item['sku_id']]), 422);
                $seen[$item['sku_id']] = true;
                foreach (['distributor_quote_id', 'source_document_id'] as $field) {
                    if (array_key_exists($field, $item) && $item[$field] !== null) {
                        abort_unless(is_string($item[$field]), 422);
                        $item[$field] = $this->id($item[$field], $field);
                    } else {
                        $item[$field] = null;
                    }
                }
            }
            unset($item);
        }

        return $input;
    }

    private function decision(array $i): array
    {
        if (array_diff(array_keys($i), ['reason', 'evidence_id'])) {
            throw ValidationException::withMessages(['input' => [__('api.VALIDATION_ERROR')]]);
        } if (! array_key_exists('reason', $i) || ! is_string($i['reason']) || mb_strlen($i['reason']) > 500) {
            abort(422);
        } if (array_key_exists('evidence_id', $i) && $i['evidence_id'] !== null) {
            abort_unless(is_string($i['evidence_id']), 422);
            $i['evidence_id'] = $this->id($i['evidence_id'], 'evidence_id');
        }

        return $i;
    }

    private function commitInput(array $i): array
    {
        if (array_diff(array_keys($i), ['evidence_id', 'committed_at']) || ! isset($i['evidence_id'],$i['committed_at'])) {
            abort(422);
        } abort_unless(is_string($i['evidence_id']), 422);
        $i['evidence_id'] = $this->id($i['evidence_id'], 'evidence_id');
        abort_unless(is_string($i['committed_at']), 422);
        $this->strictUtc($i['committed_at']);

        return $i;
    }

    private function body(Request $r): array
    {
        abort_if($r->headers->has('Authorization'), 401);
        abort_if($r->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($r->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_if(strlen($r->getContent()) > 65536, 413);
        abort_unless(preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $r->header('Content-Type')), 415);

        return IdentityInput::read($r, 65536);
    }

    private function bodyAlreadyRead(Request $r): void
    {
        $this->body($r);
    }

    private function readBoundary(Request $r): void
    {
        abort_if($r->headers->has('Authorization'), 401);
        abort_if($r->getContent() !== '' || $r->headers->has('Idempotency-Key') || $r->headers->has('If-Match'), 400);
        abort_if($r->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $o = $r->headers->get('Origin');
        abort_if($o !== null && $o !== config('admin_identity.origin'), 419);
    }

    private function noQuery(Request $r): void
    {
        abort_unless($r->query->all() === [], 400);
    }

    private function strictUtc(string $value): Carbon
    {
        if (! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/', $value)) {
            abort(422);
        }
        $normalized = preg_match('/\.(\d{1,6})Z\z/', $value, $fraction)
            ? preg_replace('/\.\d{1,6}Z\z/', '.'.str_pad($fraction[1], 6, '0').'Z', $value)
            : substr($value, 0, -1).'.000000Z';
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $normalized, new \DateTimeZone('UTC'));
        $errors = \DateTimeImmutable::getLastErrors();
        abort_unless($parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
            && $parsed->format('Y-m-d\TH:i:s.u\Z') === $normalized, 422);

        return Carbon::instance($parsed);
    }

    private function noMatch(Request $r): void
    {
        abort_if($r->headers->has('If-Match'), 400);
    }

    private function key(Request $r): string
    {
        $k = $r->header('Idempotency-Key');
        abort_unless(is_string($k) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $k), 400);

        return strtolower($k);
    }

    private function match(Request $r, string $id): string
    {
        $m = $r->header('If-Match');
        abort_unless(is_string($m), 428);
        abort_unless(preg_match('/\A"purchase-order-([1-9][0-9]{0,19})-v([1-9][0-9]*)"\z/', $m, $x), 400);
        abort_unless($x[1] === $id, 412);

        return $m;
    }

    private function assertEtag(string $m, stdClass $p): void
    {
        abort_unless(hash_equals($this->etag($p), $m), 412);
    }

    private function etag(stdClass $p): string
    {
        return '"purchase-order-'.$p->id.'-v'.$p->version.'"';
    }

    private function filters(Request $r): array
    {
        $this->uniqueQuery($r);
        $i = $r->query->all();
        $allowed = ['distributor_id', 'status', 'search', 'sort_by', 'sort_direction', 'page', 'per_page'];
        if (array_diff(array_keys($i), $allowed)) {
            abort(400);
        } if (isset($i['distributor_id'])) {
            abort_unless(is_string($i['distributor_id']), 422);
            $i['distributor_id'] = $this->id($i['distributor_id'], 'distributor_id');
        } if (isset($i['status']) && ! in_array($i['status'], self::STATUSES, true)) {
            abort(422);
        } if (isset($i['search']) && (! is_string($i['search']) || mb_strlen($i['search']) > 100)) {
            abort(422);
        } if (isset($i['sort_by']) && ! in_array($i['sort_by'], ['id', 'created_at'], true)) {
            abort(422);
        } if (isset($i['sort_direction']) && ! in_array($i['sort_direction'], ['asc', 'desc'], true)) {
            abort(422);
        } $i['page'] = $this->pos((string) ($i['page'] ?? 1), 2147483647);
        $i['per_page'] = $this->pos((string) ($i['per_page'] ?? 20), 100);

        return $i;
    }

    private function approvalFilters(Request $r): array
    {
        $this->uniqueQuery($r);
        $i = $r->query->all();
        if (array_diff(array_keys($i), ['subject_type', 'subject_id', 'decision', 'sort_by', 'sort_direction', 'page', 'per_page'])) {
            abort(400);
        } abort_unless(($i['subject_type'] ?? null) === 'purchase_order' && isset($i['subject_id']), 422);
        $i['subject_id'] = $this->id((string) $i['subject_id'], 'subject_id');
        if (isset($i['decision']) && ! in_array($i['decision'], ['approved', 'rejected'], true)) {
            abort(422);
        } if (isset($i['sort_by']) && ! in_array($i['sort_by'], ['id', 'decided_at'], true)) {
            abort(422);
        } if (isset($i['sort_direction']) && ! in_array($i['sort_direction'], ['asc', 'desc'], true)) {
            abort(422);
        } $i['page'] = $this->pos((string) ($i['page'] ?? 1), 2147483647);
        $i['per_page'] = $this->pos((string) ($i['per_page'] ?? 20), 100);

        return $i;
    }

    private function uniqueQuery(Request $r): void
    {
        $keys = [];
        foreach (explode('&', (string) $r->server->get('QUERY_STRING', '')) as $p) {
            if ($p === '') {
                continue;
            }[$k] = array_pad(explode('=', $p, 2), 2, '');
            $k = urldecode($k);
            if (isset($keys[$k])) {
                abort(422);
            }$keys[$k] = true;
        }
    }

    private function pos(string $v, int $max): int
    {
        abort_unless(preg_match('/\A[1-9][0-9]*\z/', $v) && strlen($v) <= strlen((string) $max) && (int) $v <= $max, 422);

        return (int) $v;
    }

    private function id(string $v, string $field): string
    {
        if (! preg_match('/\A[1-9][0-9]{0,19}\z/', $v) || (strlen($v) === 20 && strcmp($v, '18446744073709551615') > 0)) {
            throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return $v;
    }

    private function cost(string $v): string
    {
        abort_unless(preg_match('/\A([0-9]+)(?:\.([0-9]{1,6}))?\z/', $v, $m), 503);

        return $m[1].'.'.str_pad($m[2] ?? '', 6, '0');
    }

    private function material(array $data, stdClass $po, $lines, $skus): bool
    {
        if (isset($data['distributor_id']) && (string) $data['distributor_id'] !== (string) $po->distributor_id) {
            return true;
        }
        if (! array_key_exists('items', $data)) {
            return false;
        }
        if (count($data['items']) !== $lines->count()) {
            return true;
        }
        foreach ($data['items'] as $item) {
            $sku = $skus[$item['sku_id']] ?? null;
            if (! $sku) {
                return true;
            }
            $line = $lines->first(fn ($current) => (string) $current->sku_id === (string) $sku->id);
            if (! $line || (int) $line->ordered_qty !== $item['ordered_qty']
                || $this->cost((string) $line->unit_cost) !== $this->cost($item['unit_cost'])
                || ($line->distributor_quote_id === null ? null : (string) $line->distributor_quote_id)
                    !== ($item['distributor_quote_id'] ?? null)
                || ($line->source_document_id === null ? null : (string) $line->source_document_id)
                    !== ($item['source_document_id'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function newNumber(): string
    {
        return 'PO-'.strtoupper(Str::random(24));
    }

    private function approvalDto(stdClass $r, bool $withEvidence): array
    {
        $d = ['id' => (string) $r->id, 'subject_type' => $r->subject_type, 'subject_id' => (string) $r->subject_id, 'subject_version' => (int) $r->subject_version, 'decision' => $r->decision, 'approver_id' => (string) $r->approver_id, 'reason' => $r->reason, 'decided_at' => Carbon::parse($r->decided_at, 'UTC')->toISOString()];
        if ($withEvidence) {
            $d['evidence_id'] = $r->evidence_id === null ? null : (string) $r->evidence_id;
        }

        return $d;
    }

    private function audit(Request $r, stdClass $u, string $op, string $id, array $meta): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => (string) $u->id, 'event_type' => 'purchasing.purchase_order_'.$op, 'subject_type' => 'purchase_order', 'subject_id' => $id, 'correlation_id' => $r->attributes->get('requestId') ?? (string) Str::uuid(), 'safe_metadata' => json_encode($meta, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function canonical(mixed $v): string
    {
        if (is_array($v)) {
            if (! array_is_list($v)) {
                ksort($v);
            }foreach ($v as &$x) {
                $x = json_decode($this->canonical($x), true);
            }unset($x);
        }

        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function success(array $data): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])->header('Cache-Control', 'no-store');
    }

    private function successList(array $data, $page): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data, 'pagination' => [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages()]])->header('Cache-Control', 'no-store');
    }

    private function mutation(array $data, int $status, string $etag, ?string $location): Response
    {
        $r = $this->success($data)->header('ETag', $etag);
        if ($location) {
            $r->header('Location', $location);
        }

        return $r->setStatusCode($status);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
