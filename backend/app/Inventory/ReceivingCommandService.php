<?php

namespace App\Inventory;

use App\Catalog\CatalogPrivateStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/** Owns receiving and QC inventory effects under deterministic MySQL locks. */
final class ReceivingCommandService
{
    public function __construct(private readonly InventoryProjection $projection, private readonly CatalogPrivateStorage $storage) {}

    public function receive(array $input, string $etag, string $key, string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-006', '/api/v1/admin/receipts', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-006', $key, $hash, $actorId, $reauthorize, true,
            ['receipt_source_document']);
        if ($replay !== null) {
            return $replay;
        }
        try {
            $fingerprint = $this->preflightEvidence($input['source_document_id'], 'receipt_source_document', $reauthorize);
        } catch (\Throwable $failure) {
            if (! $this->isReplayRelevantEvidenceFailure($failure)) {
                throw $failure;
            }
            $replay = $this->replayIfPresent($scope, 'F06-API-006', $key, $hash, $actorId, $reauthorize, true,
                ['receipt_source_document'], completedOnly: true);
            if ($replay !== null) {
                return $replay;
            }
            throw $failure;
        }

        return DB::transaction(function () use ($input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId, $fingerprint): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F06-API-006',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-006')
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            [$user, $session] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            [$typedUser, $typedSession] = $reauthorize('receipt_source_document');
            abort_unless((string) $typedUser->id === (string) $user->id
                && hash_equals($typedSession->handle_hash, $session->handle_hash), 401);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return $this->mutation($saved['data'], (int) $idem->response_status, $saved['etag'], $saved['location']);
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            // Aggregate root first, followed by numeric SKU IDs and stable detail IDs.
            $po = DB::table('purchase_orders')->where('id', $input['purchase_order_id'])->lockForUpdate()->first();
            abort_unless($po && in_array($po->status, ['committed', 'partially_received'], true), 404);
            if (! hash_equals($this->poEtag((string) $po->id, (int) $po->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $lineIds = array_column($input['items'], 'po_line_id');
            $lines = DB::table('purchase_order_lines')->where('purchase_order_id', $po->id)->whereIn('id', $lineIds)
                ->orderBy('sku_id')->orderBy('id')->get()->keyBy(fn ($line) => (string) $line->id);
            abort_unless($lines->count() === count($lineIds), 404);
            $skuIds = $lines->pluck('sku_id')->map(fn ($id) => (string) $id)->unique()->sort(fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b))->values()->all();
            $tracking = DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()
                ->get(['id', 'tracking_mode'])
                ->mapWithKeys(fn ($sku) => [(string) $sku->id => (string) $sku->tracking_mode])->all();
            $lockedLines = DB::table('purchase_order_lines')->whereIn('id', $lineIds)->orderBy('sku_id')->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($line) => (string) $line->id);
            foreach ($input['items'] as $item) {
                $line = $lockedLines->get($item['po_line_id']);
                abort_unless($line && (string) $line->purchase_order_id === (string) $po->id, 404);
                $already = (int) DB::table('receipt_lines as rl')->join('goods_receipts as gr', 'gr.id', '=', 'rl.goods_receipt_id')
                    ->where('rl.po_line_id', $line->id)->whereIn('gr.status', ['received', 'qc_pending', 'completed', 'disputed'])->sum('rl.received_qty');
                if ($already + $item['received_qty'] > (int) $line->ordered_qty) {
                    $this->error(409, 'ALLOCATION_EXCEEDED');
                }
            }
            $evidenceId = $input['source_document_id'];
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->lockForUpdate()->first();
            $evidence = DB::table('document_evidence')->where('id', $evidenceId)->lockForUpdate()->first();
            abort_unless($stage && $evidence && $stage->document_type === 'receipt_source_document'
                && $evidence->document_type === 'receipt_source_document' && $stage->state === 'staged'
                && (string) $stage->actor_admin_id === (string) $user->id
                && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
                && Carbon::parse($stage->expires_at)->gt(now())
                && $this->sameStage($stage, $fingerprint['stage'])
                && $this->sameEvidence($evidence, $fingerprint['evidence']), 404);

            $receiptNumber = 'GRN-'.strtoupper(Str::random(16));
            DB::table('goods_receipts')->insert(['created_at' => now(), 'updated_at' => now(), 'receipt_number' => $receiptNumber,
                'purchase_order_id' => (string) $po->id, 'source_document_id' => $evidenceId, 'received_by' => (string) $user->id,
                'received_at' => $input['received_at'], 'status' => 'qc_pending', 'version' => 1]);
            $receiptId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            DB::table('procurement_evidence_staging')->where('id', $stage->id)->where('state', 'staged')
                ->update(['state' => 'consumed', 'consumed_at' => now()]);
            $orderedItems = $input['items'];
            usort($orderedItems, fn ($a, $b) => strlen($a['po_line_id']) <=> strlen($b['po_line_id']) ?: strcmp($a['po_line_id'], $b['po_line_id']));
            foreach ($orderedItems as $index => $item) {
                $line = $lockedLines->get($item['po_line_id']);
                // An untracked SKU is counted without a batch, so it has no lot to name: what arrived goes straight to
                // the one aggregate balance row the reservation path reads, and the receipt line records the delivery
                // without one. A tracked SKU is unchanged, one lot and one balance row per delivery.
                $tracked = ($tracking[(string) $line->sku_id] ?? null) === 'batch';
                $lotId = null;
                if ($tracked) {
                    DB::table('lots')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => (string) $line->sku_id,
                        'internal_code' => 'LOT-'.strtoupper(Str::random(20)), 'manufacturer_lot' => $item['manufacturer_lot'],
                        'expiry_date' => $item['expiry_date'], 'manufactured_date' => $item['manufactured_date'],
                        'blocked' => 0, 'block_reason' => null, 'version' => 1]);
                    $lotId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                }
                DB::table('receipt_lines')->insert(['created_at' => now(), 'updated_at' => now(), 'goods_receipt_id' => $receiptId,
                    'po_line_id' => (string) $line->id, 'lot_id' => $lotId, 'received_qty' => $item['received_qty'],
                    'unit_cost' => $line->unit_cost, 'accepted_qty' => 0, 'rejected_qty' => 0]);
                $receiptLineId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                if ($tracked) {
                    DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'lot_id' => $lotId,
                        'sku_id' => (string) $line->sku_id,
                        'released_qty' => 0, 'quarantine_qty' => $item['received_qty'], 'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => 1]);
                } else {
                    // Locked before it is read, like every other path that writes it: two receipts for one SKU arriving
                    // together would otherwise both see no row and both insert one, which the generated lot_key refuses
                    // with a duplicate-key error instead of a clean result.
                    $aggregate = DB::table('stock_balances')->where('sku_id', (string) $line->sku_id)
                        ->whereNull('lot_id')->lockForUpdate()->first();
                    if ($aggregate === null) {
                        DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'lot_id' => null,
                            'sku_id' => (string) $line->sku_id, 'released_qty' => 0, 'quarantine_qty' => $item['received_qty'],
                            'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => 1]);
                    } else {
                        DB::table('stock_balances')->where('id', $aggregate->id)->update([
                            'quarantine_qty' => DB::raw('quarantine_qty + '.(int) $item['received_qty']),
                            'version' => (int) $aggregate->version + 1, 'updated_at' => now()]);
                    }
                }
                DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $lotId, 'sku_id' => (string) $line->sku_id,
                    'movement_type' => 'receipt_arrival', 'released_delta' => 0, 'quarantine_delta' => $item['received_qty'],
                    'blocked_delta' => 0, 'source_type' => 'receipt_line', 'source_id' => $receiptLineId,
                    'operation_key' => 'F06-006:'.$key.':'.$receiptLineId, 'actor_admin_id' => (string) $user->id,
                    'occurred_at' => now(), 'reason' => null]);
            }

            $newStatus = 'partially_received';
            $allLines = DB::table('purchase_order_lines')->where('purchase_order_id', $po->id)->get();
            $allReceived = true;
            foreach ($allLines as $line) {
                $received = (int) DB::table('receipt_lines as rl')->join('goods_receipts as gr', 'gr.id', '=', 'rl.goods_receipt_id')
                    ->where('rl.po_line_id', $line->id)->whereIn('gr.status', ['received', 'qc_pending', 'completed', 'disputed'])->sum('rl.received_qty');
                if ($received < (int) $line->ordered_qty) {
                    $allReceived = false;
                }
            }
            if ($allReceived) {
                $newStatus = 'received';
            }
            DB::table('purchase_orders')->where('id', $po->id)->update(['status' => $newStatus, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            $dto = $this->receiptDto($receiptId);
            $receiptEtag = $this->receiptEtag($receiptId, 1);
            $location = '/api/v1/admin/receipts/'.$receiptId;
            $this->audit($user, 'inventory.receipt_recorded', 'goods_receipt', $receiptId, $requestId,
                ['operation' => 'F06-API-006', 'purchase_order_id' => (string) $po->id, 'line_count' => count($input['items'])]);
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-006')->where('request_key', $key)
                ->update(['state' => 'completed', 'result_type' => 'goods_receipt', 'result_id' => $receiptId, 'response_status' => 201,
                    'safe_result' => json_encode(['data' => $dto, 'etag' => $receiptEtag, 'location' => $location], JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->mutation($dto, 201, $receiptEtag, $location);
        }, 3);
    }

    public function inspect(string $receiptId, array $input, string $etag, string $key, string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-007', '/api/v1/admin/receipts/'.$receiptId.'/qc', $input, $etag]));
        $evidenceIds = collect($input['items'])->pluck('evidence_id')->filter()->unique()->sort(
            fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b))->values();
        $replay = $this->replayIfPresent($scope, 'F06-API-007', $key, $hash, $actorId, $reauthorize, false,
            $evidenceIds->isNotEmpty() ? ['qc_inspection_record'] : []);
        if ($replay !== null) {
            return $replay;
        }
        $fingerprints = [];
        try {
            foreach ($evidenceIds as $evidenceId) {
                $fingerprints[(string) $evidenceId] = $this->preflightEvidence((string) $evidenceId, 'qc_inspection_record', $reauthorize);
            }
        } catch (\Throwable $failure) {
            if (! $this->isReplayRelevantEvidenceFailure($failure)) {
                throw $failure;
            }
            $replay = $this->replayIfPresent($scope, 'F06-API-007', $key, $hash, $actorId, $reauthorize, false,
                ['qc_inspection_record'], completedOnly: true);
            if ($replay !== null) {
                return $replay;
            }
            throw $failure;
        }

        return DB::transaction(function () use ($receiptId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId, $fingerprints): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F06-API-007',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-007')
                ->where('request_key', $key)->lockForUpdate()->first();
            [$user, $session] = $reauthorize();
            abort_unless($idem && (string) $user->id === $actorId, 401);
            if (collect($input['items'])->contains(fn ($item) => $item['evidence_id'] !== null)) {
                [$typedUser, $typedSession] = $reauthorize('qc_inspection_record');
                abort_unless((string) $typedUser->id === (string) $user->id
                    && hash_equals($typedSession->handle_hash, $session->handle_hash), 401);
            }
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return $this->mutation($saved['data'], (int) $idem->response_status, $saved['etag'], null);
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }
            $receiptProbe = DB::table('goods_receipts')->where('id', $receiptId)->first();
            abort_unless($receiptProbe, 404);
            DB::table('purchase_orders')->where('id', $receiptProbe->purchase_order_id)->lockForUpdate()->first();
            $receipt = DB::table('goods_receipts')->where('id', $receiptId)->lockForUpdate()->first();
            abort_unless($receipt, 404);
            abort_unless((string) $receipt->purchase_order_id === (string) $receiptProbe->purchase_order_id, 409);
            $lineIds = array_column($input['items'], 'line_id');
            $receiptLines = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->orderBy('id')->get();
            $lines = $receiptLines->whereIn('id', $lineIds)->values();
            abort_unless($lines->count() === count($lineIds), 404);
            // The SKU of a line comes from the purchase order line, not from its lot: an untracked SKU's receipt line
            // has no lot, and reading the SKU set through `lots` would leave those lines out of the locks below.
            $poLines = DB::table('purchase_order_lines')->whereIn('id', $receiptLines->pluck('po_line_id'))
                ->get(['id', 'sku_id'])->keyBy(fn ($line) => (string) $line->id);
            $skuIds = $poLines->pluck('sku_id')->map(fn ($id) => (string) $id)->unique()
                ->sort(fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b))->values()->all();
            $skuRows = DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()
                ->get(['id', 'tracking_mode', 'expiry_required', 'min_remaining_days'])->keyBy('id');
            $tracking = $skuRows->mapWithKeys(fn ($sku) => [(string) $sku->id => (string) $sku->tracking_mode])->all();
            $lotIds = $receiptLines->pluck('lot_id')->filter()->map(fn ($id) => (string) $id)->values()->all();
            $lots = $lotIds === [] ? collect() : DB::table('lots')->whereIn('id', $lotIds)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($lot) => (string) $lot->id);
            $balances = $lotIds === [] ? collect() : DB::table('stock_balances')->whereIn('lot_id', $lotIds)->orderBy('lot_id')->lockForUpdate()->get()->keyBy(fn ($b) => (string) $b->lot_id);
            $untrackedSkus = collect($tracking)->filter(fn ($mode) => $mode !== 'batch')->keys()->map(fn ($id) => (string) $id)->values()->all();
            $aggregateBalances = $untrackedSkus === [] ? collect() : DB::table('stock_balances')
                ->whereIn('sku_id', $untrackedSkus)->whereNull('lot_id')->orderBy('sku_id')->lockForUpdate()
                ->get()->keyBy(fn ($balance) => (string) $balance->sku_id);
            $lockedReceiptLines = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($line) => (string) $line->id);
            $lines = collect($lineIds)->map(fn ($lineId) => $lockedReceiptLines->get($lineId));
            $records = DB::table('qc_records')->whereIn('receipt_line_id', $lineIds)->orderBy('receipt_line_id')->orderBy('id')->lockForUpdate()->get()->groupBy('receipt_line_id');
            if (! hash_equals($this->receiptEtag($receiptId, (int) $receipt->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $stages = [];
            $changedBalances = [];
            $lotVersions = $lots->mapWithKeys(fn ($lot, $id) => [(string) $id => (int) $lot->version])->all();
            foreach ($input['items'] as $item) {
                $line = $lines->firstWhere('id', $item['line_id']);
                $current = $records->get($item['line_id'], collect());
                $used = (int) $current->sum('quantity');
                if ($used + $item['quantity'] > (int) $line->received_qty) {
                    $this->error(409, 'ALLOCATION_EXCEEDED');
                }
                if ($item['evidence_id'] !== null) {
                    $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $item['evidence_id'])->lockForUpdate()->first();
                    $evidence = DB::table('document_evidence')->where('id', $item['evidence_id'])->lockForUpdate()->first();
                    abort_unless($stage && $evidence && $stage->document_type === 'qc_inspection_record'
                        && $evidence->document_type === 'qc_inspection_record' && $stage->state === 'staged'
                        && (string) $stage->actor_admin_id === (string) $user->id
                        && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
                        && Carbon::parse($stage->expires_at)->gt(now())
                        && isset($fingerprints[(string) $item['evidence_id']])
                        && $this->sameStage($stage, $fingerprints[(string) $item['evidence_id']]['stage'])
                        && $this->sameEvidence($evidence, $fingerprints[(string) $item['evidence_id']]['evidence']), 404);
                    $stages[$item['line_id']] = $stage;
                }
            }

            foreach ($input['items'] as $item) {
                $line = $lines->firstWhere('id', $item['line_id']);
                $lineSku = (string) $poLines->get((string) $line->po_line_id)->sku_id;
                $lot = $line->lot_id === null ? null : $lots->get((string) $line->lot_id);
                $balance = $line->lot_id === null ? $aggregateBalances->get($lineSku) : $balances->get((string) $line->lot_id);
                // The key the balance is versioned and changed under: a lot for a tracked line, the SKU for the one
                // aggregate row an untracked line moves.
                $balanceKey = $line->lot_id === null ? 'sku:'.$lineSku : (string) $line->lot_id;
                $qty = $item['quantity'];
                $operationKey = 'F06-007:'.$key.':'.$line->id;
                DB::table('qc_records')->insert(['created_at' => now(), 'receipt_line_id' => (string) $line->id,
                    'return_line_id' => null, 'quantity' => $qty, 'result' => $item['result'], 'reason' => $item['reason'],
                    'inspected_by' => (string) $user->id, 'inspected_at' => now(), 'operation_key' => $operationKey,
                    'evidence_id' => $item['evidence_id']]);
                $qcId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                if (isset($stages[$item['line_id']])) {
                    DB::table('procurement_evidence_staging')->where('id', $stages[$item['line_id']]->id)->where('state', 'staged')
                        ->update(['state' => 'consumed', 'consumed_at' => now()]);
                }
                if ($item['result'] === 'release') {
                    $sku = $skuRows->get($lineSku);
                    abort_unless($sku && $balance && (string) $balance->sku_id === $lineSku
                        && (int) $balance->quarantine_qty >= $qty, 409);
                    $required = (bool) $sku->expiry_required;
                    $minimum = $sku->min_remaining_days === null ? null : (int) $sku->min_remaining_days;
                    $tracked = $sku->tracking_mode === 'batch';
                    if ($tracked !== ($lot !== null)
                        || ($lot !== null && ((string) $lot->sku_id !== $lineSku || (bool) $lot->blocked
                            || DB::table('lot_active_holds')->where('lot_id', $lot->id)->exists()))
                        || $receipt->status !== 'qc_pending'
                        || ! LotShelfLife::allows($lot?->expiry_date, $required, $minimum, CarbonImmutable::now('UTC'))) {
                        $this->error(409, 'QUALITY_HOLD');
                    }
                    $firstBalanceChange = ! isset($changedBalances[$balanceKey]);
                    DB::table('stock_balances')->where('id', $balance->id)->update([
                        'quarantine_qty' => DB::raw('quarantine_qty - '.$qty), 'released_qty' => DB::raw('released_qty + '.$qty),
                        ...($firstBalanceChange ? ['version' => DB::raw('version + 1')] : []), 'updated_at' => now()]);
                    $balance->quarantine_qty = (int) $balance->quarantine_qty - $qty;
                    $balance->released_qty = (int) $balance->released_qty + $qty;
                    $changedBalances[$balanceKey] = true;
                    DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $line->lot_id, 'sku_id' => $lineSku,
                        'movement_type' => 'qc_release', 'released_delta' => $qty, 'quarantine_delta' => -$qty, 'blocked_delta' => 0,
                        'source_type' => 'qc_record', 'source_id' => $qcId, 'operation_key' => 'F06-007:release:'.$key.':'.$line->id,
                        'actor_admin_id' => (string) $user->id, 'occurred_at' => now(), 'reason' => $item['reason']]);
                } elseif ($item['result'] === 'reject') {
                    abort_if($balance === null, 409);
                    abort_if((int) $balance->quarantine_qty < $qty || (int) $balance->reserved_qty > 0, 409);
                    $firstBalanceChange = ! isset($changedBalances[$balanceKey]);
                    DB::table('stock_balances')->where('id', $balance->id)->update(['quarantine_qty' => DB::raw('quarantine_qty - '.$qty),
                        'blocked_qty' => DB::raw('blocked_qty + '.$qty),
                        ...($firstBalanceChange ? ['version' => DB::raw('version + 1')] : []), 'updated_at' => now()]);
                    $balance->quarantine_qty = (int) $balance->quarantine_qty - $qty;
                    $balance->blocked_qty = (int) $balance->blocked_qty + $qty;
                    $changedBalances[$balanceKey] = true;
                    DB::table('receipt_lines')->where('id', $line->id)->update(['rejected_qty' => DB::raw('rejected_qty + '.$qty), 'updated_at' => now()]);
                    DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $line->lot_id, 'sku_id' => $lineSku,
                        'movement_type' => 'qc_reject', 'released_delta' => 0, 'quarantine_delta' => -$qty, 'blocked_delta' => $qty,
                        'source_type' => 'qc_record', 'source_id' => $qcId, 'operation_key' => 'F06-007:reject:'.$key.':'.$line->id,
                        'actor_admin_id' => (string) $user->id, 'occurred_at' => now(), 'reason' => $item['reason']]);
                } elseif ($item['result'] === 'block') {
                    // A consignment block is a hold on lots. An untracked SKU has none, so a receipt carrying one
                    // cannot be blocked as a consignment: refusing is the only answer that does not half apply it.
                    abort_if($lockedReceiptLines->contains(fn ($member) => $member->lot_id === null), 409);
                    $receiptLots = $lockedReceiptLines->sortBy('lot_id')->values();
                    $allLotIds = $receiptLots->pluck('lot_id')->map(fn ($id) => (string) $id)->all();
                    abort_unless(count($allLotIds) === count(array_unique($allLotIds)) && count($allLotIds) > 0, 409);
                    $systemicBalances = $balances;
                    abort_unless($systemicBalances->count() === count($allLotIds), 409);
                    foreach ($receiptLots as $member) {
                        $memberLot = $lots->get((string) $member->lot_id);
                        $memberBalance = $systemicBalances->get((string) $member->lot_id);
                        abort_unless($memberLot, 409);
                        abort_if((int) $memberBalance->reserved_qty !== 0, 409);
                        $version = ++$lotVersions[(string) $memberLot->id];
                        DB::table('lot_hold_events')->insert(['lot_id' => (string) $memberLot->id, 'source_qc_record_id' => $qcId,
                            'goods_receipt_id' => $receiptId, 'scope' => 'consignment', 'action' => 'block', 'target_action' => null,
                            'target_hold_event_id' => null, 'reason' => $item['reason'] ?? 'QC block', 'evidence_id' => null,
                            'actor_admin_id' => (string) $user->id, 'lot_version' => $version,
                            'operation_key' => 'F06-007:hold:'.$key.':'.$memberLot->id.':'.$qcId, 'created_at' => now()]);
                        $holdId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                        DB::table('lot_active_holds')->insert(['hold_event_id' => $holdId, 'action' => 'block', 'lot_id' => (string) $memberLot->id,
                            'source_qc_record_id' => $qcId, 'goods_receipt_id' => $receiptId, 'scope' => 'consignment', 'created_at' => now()]);
                        if ((int) $memberBalance->released_qty > 0) {
                            $released = (int) $memberBalance->released_qty;
                            $firstBalanceChange = ! isset($changedBalances[(string) $memberLot->id]);
                            DB::table('stock_balances')->where('id', $memberBalance->id)->update(['released_qty' => 0,
                                'blocked_qty' => DB::raw('blocked_qty + '.$released),
                                ...($firstBalanceChange ? ['version' => DB::raw('version + 1')] : []), 'updated_at' => now()]);
                            $memberBalance->released_qty = 0;
                            $memberBalance->blocked_qty = (int) $memberBalance->blocked_qty + $released;
                            $changedBalances[(string) $memberLot->id] = true;
                            DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => (string) $memberLot->id,
                                'sku_id' => (string) $memberLot->sku_id, 'movement_type' => 'consignment_hold',
                                'released_delta' => -$released, 'quarantine_delta' => 0, 'blocked_delta' => $released,
                                'source_type' => 'lot_hold_event', 'source_id' => $holdId,
                                'operation_key' => 'F06-007:hold-move:'.$key.':'.$memberLot->id.':'.$qcId,
                                'actor_admin_id' => (string) $user->id, 'occurred_at' => now(), 'reason' => $item['reason']]);
                        }
                        $firstReason = DB::table('lot_hold_events')->where('lot_id', $memberLot->id)->where('action', 'block')->orderBy('id')->value('reason');
                        DB::table('lots')->where('id', $memberLot->id)->update(['blocked' => 1, 'block_reason' => $firstReason,
                            'version' => $version, 'updated_at' => now()]);
                        $memberLot->version = $version;
                    }
                }
            }
            $receipt->version++;
            $this->updateReceiptState($receiptId, $receipt);
            $dto = $this->receiptDto($receiptId);
            $newEtag = $this->receiptEtag($receiptId, (int) $receipt->version);
            $this->audit($user, 'inventory.qc_recorded', 'goods_receipt', $receiptId, $requestId,
                ['operation' => 'F06-API-007', 'item_count' => count($input['items'])]);
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-007')->where('request_key', $key)
                ->update(['state' => 'completed', 'result_type' => 'goods_receipt', 'result_id' => $receiptId, 'response_status' => 200,
                    'safe_result' => json_encode(['data' => $dto, 'etag' => $newEtag], JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->mutation($dto, 200, $newEtag, null);
        }, 3);
    }

    public function blockLot(string $lotId, array $input, string $etag, string $key, string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-008', '/api/v1/admin/inventory/lots/'.$lotId.'/block', $input, $etag]));
        [$user] = $reauthorize();
        abort_unless((string) $user->id === $actorId, 401);
        $replay = $this->replayIfPresent($scope, 'F06-API-008', $key, $hash, $actorId, $reauthorize, false);
        if ($replay !== null) {
            return $replay;
        }

        // Current F06-007 already creates the exact QC/lot active pair required
        // by the proposed protective source. No distinct authorized source
        // branch exists, so F06-008 stays fail-closed pending owner disposition.
        $this->error(409, 'POLICY_NOT_APPROVED');
    }

    private function updateReceiptState(string $receiptId, object $receipt): void
    {
        $lines = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->get();
        $complete = $lines->isNotEmpty();
        foreach ($lines as $line) {
            $qc = DB::table('qc_records')->where('receipt_line_id', $line->id)->get();
            $total = (int) $qc->sum('quantity');
            $accepted = (int) $qc->where('result', 'release')->sum('quantity');
            $rejected = (int) $qc->where('result', 'reject')->sum('quantity');
            $blocks = (int) $qc->where('result', 'block')->sum('quantity');
            DB::table('receipt_lines')->where('id', $line->id)->update(['accepted_qty' => $accepted, 'rejected_qty' => $rejected, 'updated_at' => now()]);
            if ($total !== (int) $line->received_qty || $blocks > 0) {
                $complete = false;
            }
        }
        DB::table('goods_receipts')->where('id', $receiptId)->update(['status' => $complete ? 'completed' : 'qc_pending',
            'version' => (int) $receipt->version, 'updated_at' => now()]);
    }

    private function receiptDto(string $receiptId): array
    {
        $receipt = DB::table('goods_receipts')->where('id', $receiptId)->first();
        abort_unless($receipt, 404);

        return $this->projection->receipt($receipt, false, true);
    }

    private function mutation(array $data, int $status, string $etag, ?string $location): array
    {
        return ['body' => ['status' => true, 'message' => '', 'data' => $data], 'status' => $status,
            'etag' => $etag, 'location' => $location];
    }

    private function poEtag(string $id, int $version): string
    {
        return '"v'.$version.'-f06-rpo-'.$id.'-receiving-v1"';
    }

    private function receiptEtag(string $id, int $version): string
    {
        return '"v'.$version.'-receipt-'.$id.'-v1"';
    }

    private function canonical(mixed $value): string
    {
        return json_encode($this->canonicalValue($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function canonicalValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalValue($item), $value);
        }
        ksort($value, SORT_STRING);

        return array_map(fn (mixed $item): mixed => $this->canonicalValue($item), $value);
    }

    private function replayIfPresent(string $scope, string $operation, string $key, string $hash, string $actorId,
        callable $reauthorize, bool $hasLocation, array $evidenceTypes = [], bool $completedOnly = false): ?array
    {
        return DB::transaction(function () use ($scope, $operation, $key, $hash, $actorId, $reauthorize,
            $hasLocation, $evidenceTypes, $completedOnly): ?array {
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
                ->where('request_key', $key)->lockForUpdate()->first();
            if (! $idem) {
                return null;
            }
            [$user, $session] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            foreach ($evidenceTypes as $evidenceType) {
                [$typedUser, $typedSession] = $reauthorize($evidenceType);
                abort_unless((string) $typedUser->id === (string) $user->id
                    && hash_equals($typedSession->handle_hash, $session->handle_hash), 401);
            }
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state !== 'completed' && $completedOnly) {
                return null;
            }
            if ($idem->state !== 'completed') {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }
            $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

            return $this->mutation($saved['data'], (int) $idem->response_status, $saved['etag'],
                $hasLocation ? ($saved['location'] ?? null) : null);
        }, 1);
    }

    /** Read typed proof bytes before business locks, then pin immutable stage/evidence facts for recheck. */
    private function preflightEvidence(string $evidenceId, string $type, callable $reauthorize): array
    {
        [$user, $session] = $reauthorize($type);
        $snapshot = DB::transaction(function () use ($evidenceId, $type, $user, $session): array {
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->first();
            $evidence = DB::table('document_evidence')->where('id', $evidenceId)->first();
            abort_unless($stage && $evidence && $stage->document_type === $type && $evidence->document_type === $type
                && $stage->state === 'staged' && (string) $stage->actor_admin_id === (string) $user->id
                && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
                && Carbon::parse($stage->expires_at)->gt(now()), 404);

            return ['evidence' => ['storage_key' => $evidence->storage_key, 'sha256' => $evidence->sha256,
                'mime_type' => $evidence->mime_type, 'byte_size' => (string) $evidence->byte_size,
                'document_type' => $evidence->document_type],
                'stage' => ['actor_admin_id' => (string) $stage->actor_admin_id,
                    'session_binding' => (string) $stage->session_binding, 'document_type' => $stage->document_type,
                    'expires_at' => (string) $stage->expires_at]];
        }, 1);
        [$bytes, $digest] = $this->storage->openRead($snapshot['evidence']['storage_key'], 10 * 1024 * 1024);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        abort_unless(strlen($bytes) === (int) $snapshot['evidence']['byte_size']
            && hash_equals($snapshot['evidence']['sha256'], $digest)
            && $mime === $snapshot['evidence']['mime_type'], 503);

        return $snapshot;
    }

    private function isReplayRelevantEvidenceFailure(\Throwable $failure): bool
    {
        if ($failure instanceof HttpExceptionInterface) {
            return in_array($failure->getStatusCode(), [404, 503], true);
        }
        if ($failure instanceof HttpResponseException) {
            return in_array($failure->getResponse()->getStatusCode(), [404, 503], true);
        }

        return false;
    }

    private function sameEvidence(object $evidence, array $fingerprint): bool
    {
        return $evidence->storage_key === $fingerprint['storage_key']
            && hash_equals((string) $evidence->sha256, (string) $fingerprint['sha256'])
            && $evidence->mime_type === $fingerprint['mime_type']
            && (string) $evidence->byte_size === (string) $fingerprint['byte_size']
            && $evidence->document_type === $fingerprint['document_type'];
    }

    private function sameStage(object $stage, array $fingerprint): bool
    {
        return (string) $stage->actor_admin_id === $fingerprint['actor_admin_id']
            && hash_equals((string) $stage->session_binding, $fingerprint['session_binding'])
            && $stage->document_type === $fingerprint['document_type']
            && (string) $stage->expires_at === $fingerprint['expires_at'];
    }

    private function audit(object $user, string $event, string $subjectType, string $subjectId, string $requestId, array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => (string) $user->id,
            'event_type' => $event, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'correlation_id' => $requestId !== '' ? $requestId : (string) Str::uuid(),
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
