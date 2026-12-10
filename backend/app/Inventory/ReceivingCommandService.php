<?php

namespace App\Inventory;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Owns receiving and QC inventory effects under deterministic MySQL locks. */
final class ReceivingCommandService
{
    public function receive(array $input, string $etag, string $key, string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-006', '/api/v1/admin/receipts', $input, $etag]));

        return DB::transaction(function () use ($input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F06-API-006',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-006')
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            [$user, $session] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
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
            DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()->get(['id']);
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
                && Carbon::parse($stage->expires_at)->gt(now()), 404);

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
                DB::table('lots')->insert(['created_at' => now(), 'updated_at' => now(), 'sku_id' => (string) $line->sku_id,
                    'internal_code' => 'LOT-'.strtoupper(Str::random(20)), 'manufacturer_lot' => $item['manufacturer_lot'],
                    'expiry_date' => $item['expiry_date'], 'manufactured_date' => $item['manufactured_date'],
                    'blocked' => 0, 'block_reason' => null, 'version' => 1]);
                $lotId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                DB::table('receipt_lines')->insert(['created_at' => now(), 'updated_at' => now(), 'goods_receipt_id' => $receiptId,
                    'po_line_id' => (string) $line->id, 'lot_id' => $lotId, 'received_qty' => $item['received_qty'],
                    'unit_cost' => $line->unit_cost, 'accepted_qty' => 0, 'rejected_qty' => 0]);
                $receiptLineId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
                DB::table('stock_balances')->insert(['created_at' => now(), 'updated_at' => now(), 'lot_id' => $lotId,
                    'released_qty' => 0, 'quarantine_qty' => $item['received_qty'], 'blocked_qty' => 0, 'reserved_qty' => 0, 'version' => 1]);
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

        return DB::transaction(function () use ($receiptId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F06-API-007',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-007')
                ->where('request_key', $key)->lockForUpdate()->first();
            [$user, $session] = $reauthorize();
            abort_unless($idem && (string) $user->id === $actorId, 401);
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
            $receipt = DB::table('goods_receipts')->where('id', $receiptId)->lockForUpdate()->first();
            abort_unless($receipt, 404);
            if (! hash_equals($this->receiptEtag($receiptId, (int) $receipt->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $lineIds = array_column($input['items'], 'line_id');
            $receiptLines = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->orderBy('id')->get();
            $lines = $receiptLines->whereIn('id', $lineIds)->values();
            abort_unless($lines->count() === count($lineIds), 404);
            $skuIds = DB::table('lots')->whereIn('id', $receiptLines->pluck('lot_id'))->orderBy('sku_id')->pluck('sku_id')
                ->map(fn ($id) => (string) $id)->unique()->sort(fn ($a, $b) => strlen($a) <=> strlen($b) ?: strcmp($a, $b))->all();
            DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()->get(['id']);
            $lots = DB::table('lots')->whereIn('id', $receiptLines->pluck('lot_id'))->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($lot) => (string) $lot->id);
            $balances = DB::table('stock_balances')->whereIn('lot_id', $receiptLines->pluck('lot_id'))->orderBy('lot_id')->lockForUpdate()->get()->keyBy(fn ($b) => (string) $b->lot_id);
            $lockedReceiptLines = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->orderBy('id')->lockForUpdate()->get()->keyBy(fn ($line) => (string) $line->id);
            $lines = collect($lineIds)->map(fn ($lineId) => $lockedReceiptLines->get($lineId));
            $records = DB::table('qc_records')->whereIn('receipt_line_id', $lineIds)->orderBy('receipt_line_id')->orderBy('id')->lockForUpdate()->get()->groupBy('receipt_line_id');
            $stages = [];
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
                        && Carbon::parse($stage->expires_at)->gt(now()), 404);
                    $stages[$item['line_id']] = $stage;
                }
            }

            foreach ($input['items'] as $item) {
                $line = $lines->firstWhere('id', $item['line_id']);
                $lot = $lots->get((string) $line->lot_id);
                $balance = $balances->get((string) $line->lot_id);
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
                if ($item['result'] === 'reject') {
                    abort_if((int) $balance->quarantine_qty < $qty || (int) $balance->reserved_qty > 0, 409);
                    DB::table('stock_balances')->where('id', $balance->id)->update(['quarantine_qty' => DB::raw('quarantine_qty - '.$qty),
                        'blocked_qty' => DB::raw('blocked_qty + '.$qty), 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
                    DB::table('receipt_lines')->where('id', $line->id)->update(['rejected_qty' => DB::raw('rejected_qty + '.$qty), 'updated_at' => now()]);
                    DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => (string) $lot->id, 'sku_id' => (string) $lot->sku_id,
                        'movement_type' => 'qc_reject', 'released_delta' => 0, 'quarantine_delta' => -$qty, 'blocked_delta' => $qty,
                        'source_type' => 'qc_record', 'source_id' => $qcId, 'operation_key' => 'F06-007:reject:'.$key.':'.$line->id,
                        'actor_admin_id' => (string) $user->id, 'occurred_at' => now(), 'reason' => $item['reason']]);
                } elseif ($item['result'] === 'block') {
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
                        $version = (int) $memberLot->version + 1;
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
                            DB::table('stock_balances')->where('id', $memberBalance->id)->update(['released_qty' => 0,
                                'blocked_qty' => DB::raw('blocked_qty + '.$released), 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
                            DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => (string) $memberLot->id,
                                'sku_id' => (string) $memberLot->sku_id, 'movement_type' => 'consignment_hold',
                                'released_delta' => -$released, 'quarantine_delta' => 0, 'blocked_delta' => $released,
                                'source_type' => 'lot_hold_event', 'source_id' => $holdId,
                                'operation_key' => 'F06-007:hold-move:'.$key.':'.$memberLot->id.':'.$qcId,
                                'actor_admin_id' => (string) $user->id, 'occurred_at' => now(), 'reason' => $item['reason']]);
                        }
                        $firstReason = DB::table('lot_hold_events')->where('lot_id', $memberLot->id)->where('action', 'block')->orderBy('id')->value('reason');
                        DB::table('lots')->where('id', $memberLot->id)->update(['blocked' => 1, 'block_reason' => $firstReason,
                            'version' => DB::raw('version + 1'), 'updated_at' => now()]);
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

        return DB::transaction(function () use ($lotId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F06-API-008',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-008')
                ->where('request_key', $key)->lockForUpdate()->first();
            [$user, $session] = $reauthorize();
            abort_unless($idem && (string) $user->id === $actorId, 401);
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

            $source = DB::table('qc_records as qc')->join('receipt_lines as rl', 'rl.id', '=', 'qc.receipt_line_id')
                ->join('goods_receipts as gr', 'gr.id', '=', 'rl.goods_receipt_id')->where('qc.id', $input['source_qc_record_id'])
                ->first(['qc.*', 'rl.lot_id', 'rl.goods_receipt_id', 'gr.purchase_order_id']);
            abort_unless($source && $source->result === 'block' && (string) $source->lot_id === $lotId, 404);
            DB::table('purchase_orders')->where('id', $source->purchase_order_id)->lockForUpdate()->first();
            DB::table('goods_receipts')->where('id', $source->goods_receipt_id)->lockForUpdate()->first();
            $skuId = DB::table('lots')->where('id', $lotId)->value('sku_id');
            abort_unless($skuId !== null, 404);
            DB::table('skus')->where('id', $skuId)->lockForUpdate()->first();
            $lot = DB::table('lots')->where('id', $lotId)->lockForUpdate()->first();
            abort_unless($lot, 404);
            if (! hash_equals($this->lotEtag($lotId, (int) $lot->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $balance = DB::table('stock_balances')->where('lot_id', $lotId)->lockForUpdate()->first();
            abort_unless($balance, 404);
            $qc = DB::table('qc_records')->where('id', $input['source_qc_record_id'])->lockForUpdate()->first();
            abort_unless($qc && $qc->result === 'block' && (string) $qc->receipt_line_id === (string) $source->receipt_line_id, 404);
            $active = DB::table('lot_active_holds')->where('lot_id', $lotId)->where('source_qc_record_id', $qc->id)->exists();
            if ($active) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            if ((int) $balance->reserved_qty !== 0) {
                $this->error(409, 'POLICY_NOT_APPROVED');
            }
            if ($input['evidence_id'] !== null) {
                $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $input['evidence_id'])->lockForUpdate()->first();
                $evidence = DB::table('document_evidence')->where('id', $input['evidence_id'])->lockForUpdate()->first();
                abort_unless($stage && $evidence && $stage->document_type === 'lot_hold_reason'
                    && $evidence->document_type === 'lot_hold_reason' && $stage->state === 'staged'
                    && (string) $stage->actor_admin_id === (string) $user->id
                    && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
                    && Carbon::parse($stage->expires_at)->gt(now()), 404);
            }
            $version = (int) $lot->version + 1;
            DB::table('lot_hold_events')->insert(['lot_id' => $lotId, 'source_qc_record_id' => (string) $qc->id,
                'goods_receipt_id' => (string) $source->goods_receipt_id, 'scope' => 'lot', 'action' => 'block',
                'target_action' => null, 'target_hold_event_id' => null, 'reason' => $input['reason'],
                'evidence_id' => $input['evidence_id'], 'actor_admin_id' => (string) $user->id, 'lot_version' => $version,
                'operation_key' => 'F06-008:'.$key, 'created_at' => now()]);
            $holdId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            DB::table('lot_active_holds')->insert(['hold_event_id' => $holdId, 'action' => 'block', 'lot_id' => $lotId,
                'source_qc_record_id' => (string) $qc->id, 'goods_receipt_id' => (string) $source->goods_receipt_id,
                'scope' => 'lot', 'created_at' => now()]);
            if ($input['evidence_id'] !== null) {
                DB::table('procurement_evidence_staging')->where('evidence_id', $input['evidence_id'])->where('state', 'staged')
                    ->update(['state' => 'consumed', 'consumed_at' => now()]);
            }
            $firstReason = DB::table('lot_hold_events')->where('lot_id', $lotId)->where('action', 'block')->orderBy('id')->value('reason');
            DB::table('lots')->where('id', $lotId)->update(['blocked' => 1, 'block_reason' => $firstReason,
                'version' => $version, 'updated_at' => now()]);
            $dto = $this->lotDto($lotId);
            $newEtag = $this->lotEtag($lotId, $version);
            $this->audit($user, 'inventory.lot_protected', 'lot', $lotId, $requestId,
                ['operation' => 'F06-API-008', 'hold_event_id' => $holdId, 'source_qc_record_id' => (string) $qc->id]);
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F06-API-008')->where('request_key', $key)
                ->update(['state' => 'completed', 'result_type' => 'lot', 'result_id' => $lotId, 'response_status' => 200,
                    'safe_result' => json_encode(['data' => $dto, 'etag' => $newEtag], JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->mutation($dto, 200, $newEtag, null);
        }, 3);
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
        $items = DB::table('receipt_lines')->where('goods_receipt_id', $receiptId)->orderBy('id')->get();

        return ['id' => $receiptId, 'receipt_number' => $receipt->receipt_number,
            'purchase_order_id' => (string) $receipt->purchase_order_id, 'source_document_id' => (string) $receipt->source_document_id,
            'received_at' => Carbon::parse($receipt->received_at, 'UTC')->format('Y-m-d\\TH:i:s.u\\Z'),
            'status' => $receipt->status, 'version' => (int) $receipt->version,
            'items' => $items->map(fn ($line) => ['id' => (string) $line->id, 'goods_receipt_id' => (string) $line->goods_receipt_id,
                'po_line_id' => (string) $line->po_line_id, 'lot_id' => (string) $line->lot_id,
                'received_qty' => (int) $line->received_qty, 'accepted_qty' => 0, 'rejected_qty' => 0,
                'qc_summary' => ['accepted_qty' => 0, 'rejected_qty' => 0, 'blocked_pending_qty' => 0,
                    'uninspected_qty' => (int) $line->received_qty, 'unresolved_qty' => (int) $line->received_qty]])->all()];
    }

    private function lotDto(string $lotId): array
    {
        $row = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
            ->join('stock_balances as b', 'b.lot_id', '=', 'l.id')->where('l.id', $lotId)
            ->first(['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty', 'b.version as balance_version']);
        abort_unless($row, 404);
        $r = (int) $row->released_qty;
        $q = (int) $row->quarantine_qty;
        $b = (int) $row->blocked_qty;
        $reserved = (int) $row->reserved_qty;

        return ['id' => (string) $row->id, 'sku_id' => (string) $row->public_id, 'internal_code' => $row->internal_code,
            'manufacturer_lot' => $row->manufacturer_lot, 'expiry_date' => $row->expiry_date, 'manufactured_date' => $row->manufactured_date,
            'blocked' => (bool) $row->blocked, 'block_reason' => $row->block_reason, 'version' => (int) $row->version,
            'stock' => ['id' => (string) $row->balance_id, 'lot_id' => (string) $row->id, 'released_qty' => $r,
                'quarantine_qty' => $q, 'blocked_qty' => $b, 'reserved_qty' => $reserved, 'version' => (int) $row->balance_version,
                'physical_qty' => $r + $q + $b, 'available_qty' => $r - $reserved]];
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
        return '"v'.$version.'-f06-receipt-'.$id.'"';
    }

    private function lotEtag(string $id, int $version): string
    {
        return '"v'.$version.'-f06-lot-'.$id.'"';
    }

    private function canonical(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
