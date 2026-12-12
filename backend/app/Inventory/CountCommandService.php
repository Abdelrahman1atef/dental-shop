<?php

namespace App\Inventory;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F06 Stage 3 maker commands: create a count, append a recount, submit for
 * review, and request the derived adjustment.
 *
 * Nothing here moves physical stock. Observations are append-only, the count
 * root version moves once per command, and the signed delta is always derived
 * on the server from the observation plus the movements that followed it.
 */
final class CountCommandService
{
    private const BUCKETS = ['released', 'quarantine', 'blocked'];

    public function create(array $input, string $key, string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-012', '/api/v1/admin/stock-counts', $input]));
        $replay = $this->replayIfPresent($scope, 'F06-API-012', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }
        $this->assertObservations($input['items']);

        return DB::transaction(function () use ($input, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-012', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);

            $lots = $this->lockLots(array_map(static fn (array $item) => (string) $item['lot_id'], $input['items']));
            $now = now();
            $reference = 'CNT-'.$now->format('Ymd').'-'.Str::upper(Str::random(8));
            $countId = (string) DB::table('stock_counts')->insertGetId(['created_at' => $now, 'updated_at' => $now,
                'reference' => $reference, 'counted_by' => $user->id, 'started_at' => $now, 'status' => 'open', 'version' => 1]);
            foreach ($input['items'] as $item) {
                $lot = $lots[(string) $item['lot_id']];
                $balance = $this->lockedBalance((string) $lot->id);
                DB::table('stock_count_lines')->insert(['created_at' => $now, 'stock_count_id' => $countId,
                    'lot_id' => $lot->id, 'bucket' => $item['bucket'],
                    'system_qty' => (int) $balance->{$item['bucket'].'_qty'},
                    'counted_qty' => (int) $item['counted_qty'],
                    'balance_version' => (int) $balance->version,
                    'snapshot_movement_id' => $this->movementHead((string) $lot->id)]);
            }
            $count = DB::table('stock_counts')->where('id', $countId)->first();
            $dto = $this->detail($countId);
            $this->completeIntent($scope, 'F06-API-012', $key, ['data' => $dto, 'status' => 201,
                'etag' => CountProjection::countEtag($countId, (int) $count->version),
                'location' => '/api/v1/admin/stock-counts/'.$countId]);
            $this->audit($user, 'f06.count.created', 'stock_count', $countId, $requestId,
                ['lines' => count($input['items'])]);

            return ['data' => $dto, 'status' => 201, 'etag' => CountProjection::countEtag($countId, (int) $count->version),
                'location' => '/api/v1/admin/stock-counts/'.$countId];
        }, 3);
    }

    public function recount(string $countId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-013', '/api/v1/admin/stock-counts/'.$countId.'/recount', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-013', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        abort_if(trim((string) ($input['reason'] ?? '')) === '', 422);

        return DB::transaction(function () use ($countId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-013', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404);
            if (hash_equals(CountProjection::countEtag($countId, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }

            if (in_array($count->status, ['open', 'review'], true) === false) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }

            // A stock checker may re-observe; the actor is pinned to the event and the
            // approval path refuses that actor later.

            $lineIds = array_map(static fn (array $item) => (string) $item['line_id'], $input['items']);
            abort_unless(count($lineIds) === count(array_unique($lineIds)), 422);
            $lines = DB::table('stock_count_lines')->where('stock_count_id', $count->id)->whereIn('id', $lineIds)
                ->orderBy('lot_id')->orderBy('id')->lockForUpdate()->get()->keyBy(static fn ($line) => (string) $line->id);
            abort_unless($lines->count() === count($lineIds), 404);

            foreach ($input['items'] as $item) {
                $line = $lines->get((string) $item['line_id']);
                $balance = $this->lockedBalance((string) $line->lot_id);
                if ((int) $item['balance_version'] !== (int) $balance->version) {
                    $this->error(412, 'VERSION_CONFLICT');
                }
                $revision = (int) DB::table('stock_count_recount_events')->where('count_line_id', $line->id)->max('revision_no') + 1;
                DB::table('stock_count_recount_events')->insert(['created_at' => now(), 'count_line_id' => $line->id,
                    'revision_no' => $revision, 'recount_qty' => (int) $item['recount_qty'],
                    'observed_balance_version' => (int) $balance->version,
                    'observed_movement_id' => $this->movementHead((string) $line->lot_id),
                    'reason' => trim((string) $input['reason']), 'counted_by' => $user->id,
                    'evidence_id' => $input['evidence_id'] ?? null, 'operation_key' => $key.':'.$line->id.':'.$revision]);
                DB::table('stock_count_lines')->where('id', $line->id)->update(['recount_qty' => (int) $item['recount_qty']]);
            }
            DB::table('stock_counts')->where('id', $count->id)->update(['updated_at' => now(), 'version' => (int) $count->version + 1]);
            $count = DB::table('stock_counts')->where('id', $count->id)->first();
            $dto = $this->detail($countId);
            $etagOut = CountProjection::countEtag($countId, (int) $count->version);
            $this->completeIntent($scope, 'F06-API-013', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.count.recounted', 'stock_count', $countId, $requestId,
                ['lines' => count($input['items'])]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function submit(string $countId, string $etag, string $key, string $actorId, callable $reauthorize,
        string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-014', '/api/v1/admin/stock-counts/'.$countId.'/submit', $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-014', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($countId, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-014', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404);
            if (hash_equals(CountProjection::countEtag($countId, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }

            if ($count->status !== 'open') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }

            abort_unless((string) $count->counted_by === $actorId, 403);

            $lines = DB::table('stock_count_lines')->where('stock_count_id', $count->id)
                ->orderBy('lot_id')->orderBy('id')->lockForUpdate()->get();
            foreach ($lines as $line) {
                // A real discrepancy is the point of a count, so submit does not require
                // the quantity to match the ledger. It requires the observation to be
                // fresh: the balance version and movement head it was taken against must
                // still be the current ones, otherwise the counter re-observes.
                $revision = DB::table('stock_count_recount_events')->where('count_line_id', $line->id)
                    ->orderByDesc('revision_no')->first();
                $observedVersion = $revision === null
                    ? (int) $line->balance_version : (int) $revision->observed_balance_version;
                $observedHead = $revision === null ? $line->snapshot_movement_id : $revision->observed_movement_id;
                $balance = $this->lockedBalance((string) $line->lot_id);
                $head = $this->movementHead((string) $line->lot_id);
                if ((int) $balance->version !== $observedVersion
                    || ($observedHead === null ? null : (string) $observedHead) !== $head) {
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
            }
            DB::table('stock_counts')->where('id', $count->id)->update(['status' => 'review', 'updated_at' => now(),
                'version' => (int) $count->version + 1]);
            $count = DB::table('stock_counts')->where('id', $count->id)->first();
            $dto = $this->detail($countId);
            $etagOut = CountProjection::countEtag($countId, (int) $count->version);
            $this->completeIntent($scope, 'F06-API-014', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.count.submitted', 'stock_count', $countId, $requestId, ['lines' => $lines->count()]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function requestAdjustment(string $countId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-018', '/api/v1/admin/stock-adjustments', $countId, $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-018', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($countId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-018', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404);
            if (hash_equals(CountProjection::countEtag($countId, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if ($count->status !== 'review') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }

            $line = DB::table('stock_count_lines')->where('stock_count_id', $count->id)
                ->where('id', $input['count_line_id'])->lockForUpdate()->first();
            abort_unless($line, 404);
            $balance = $this->lockedBalance((string) $line->lot_id);
            abort_if(DB::table('stock_adjustments')->where('count_line_id', $line->id)
                ->whereIn('status', ['pending', 'disputed'])->exists(), 409);

            $source = $this->observationSource($line);
            $head = $this->movementHead((string) $line->lot_id);
            $bucketQty = (int) $balance->{$line->bucket.'_qty'};
            // One correction per line and source observation: a second one would claim the
            // same observation twice.
            // One posted correction per line, which is the invariant the posted marker
            // enforces: a second one could never post, so it is refused here instead.
            $alreadyCorrected = DB::table('stock_adjustments')->where('count_line_id', $line->id)
                ->where('status', 'posted')->exists();
            if ($alreadyCorrected) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $delta = $this->derivedDelta($source['reconciled'], $balance, $line->bucket);
            if ($delta === 0) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            // Everything the decision depends on is frozen here, so approve rechecks a
            // stored snapshot instead of deriving a fresh answer from a moved ledger.
            $subjectHash = hash('sha256', $this->canonical(['stock_adjustment',
                (string) $count->id, (string) $line->id, (string) $line->lot_id, $line->bucket,
                (string) ($source['event']->id ?? ''), (string) $source['revision'],
                (string) $source['observed'], (string) $source['balance_version'], (string) ($source['head'] ?? ''),
                (string) $source['reconciled'], (string) $bucketQty, (string) $balance->version,
                (string) ($head ?? ''), (string) $delta, (string) $user->id, $input['reason']]));
            $now = now();
            $adjustmentId = (string) DB::table('stock_adjustments')->insertGetId(['created_at' => $now, 'updated_at' => $now,
                'count_line_id' => $line->id,
                'source_recount_event_id' => $source['event']->id ?? null,
                'source_revision_no' => $source['revision'],
                'source_observed_qty' => $source['observed'],
                'source_balance_version' => $source['balance_version'],
                'source_movement_head_id' => $source['head'],
                'reconciled_observed_qty' => $source['reconciled'],
                'request_bucket_qty' => $bucketQty,
                'request_balance_version' => (int) $balance->version,
                'request_movement_head_id' => $head,
                'subject_hash' => $subjectHash,
                'quantity_delta' => $delta, 'requested_by' => $user->id,
                'status' => 'pending', 'reason' => $input['reason'], 'version' => 1]);
            $adjustment = DB::table('stock_adjustments')->where('id', $adjustmentId)->first();
            $dto = CountProjection::adjustment($adjustment);
            $etagOut = CountProjection::adjustmentEtag($adjustmentId, 1);
            $this->completeIntent($scope, 'F06-API-018', $key, ['data' => $dto, 'status' => 201, 'etag' => $etagOut,
                'location' => '/api/v1/admin/stock-adjustments/'.$adjustmentId]);
            $this->audit($user, 'f06.adjustment.requested', 'stock_adjustment', $adjustmentId, $requestId,
                ['delta' => $delta, 'bucket' => $line->bucket]);

            return ['data' => $dto, 'status' => 201, 'etag' => $etagOut,
                'location' => '/api/v1/admin/stock-adjustments/'.$adjustmentId];
        }, 3);
    }

    public function approveAdjustment(string $adjustmentId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-019', '/api/v1/admin/stock-adjustments/'.$adjustmentId.'/approve', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-019', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($adjustmentId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-019', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $adjustment = DB::table('stock_adjustments')->where('id', $adjustmentId)->lockForUpdate()->first();
            abort_unless($adjustment, 404);
            if (hash_equals(CountProjection::adjustmentEtag($adjustmentId, (int) $adjustment->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if ($adjustment->status !== 'pending') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            // The checker is never the maker, the counter, or the author of the observation.
            abort_if((string) $adjustment->requested_by === $actorId, 403);
            $line = DB::table('stock_count_lines')->where('id', $adjustment->count_line_id)->lockForUpdate()->first();
            abort_unless($line, 404);
            $count = DB::table('stock_counts')->where('id', $line->stock_count_id)->lockForUpdate()->first();
            abort_unless($count, 404);
            abort_if((string) $count->counted_by === $actorId, 403);
            $sourceEvent = DB::table('stock_count_recount_events')->where('count_line_id', $line->id)
                ->orderByDesc('revision_no')->first();
            abort_if($sourceEvent !== null && (string) $sourceEvent->counted_by === $actorId, 403);
            $balance = $this->lockedBalance((string) $line->lot_id);
            $delta = (int) $adjustment->quantity_delta;
            $head = $this->movementHead((string) $line->lot_id);
            $source = $this->observationSource($line);
            // Every term of the stored snapshot must still hold: the balance version, the
            // movement head, the bucket quantity and the reconciled observation.
            $alreadyPosted = DB::table('stock_adjustments')->where('count_line_id', $line->id)
                ->where('status', 'posted')->where('id', '<>', $adjustment->id)->exists();
            $intact = ! $alreadyPosted
                && (int) $balance->version === (int) $adjustment->request_balance_version
                && ($adjustment->request_movement_head_id === null ? null : (string) $adjustment->request_movement_head_id) === $head
                && (int) $balance->{$line->bucket.'_qty'} === (int) $adjustment->request_bucket_qty
                && $source['reconciled'] === (int) $adjustment->reconciled_observed_qty
                && $this->derivedDelta($source['reconciled'], $balance, $line->bucket) === $delta;

            if (! $intact) {
                DB::table('stock_adjustments')->where('id', $adjustment->id)->update(['status' => 'disputed',
                    'checker_id' => $user->id, 'updated_at' => now(), 'version' => (int) $adjustment->version + 1]);
                $disputed = DB::table('stock_adjustments')->where('id', $adjustment->id)->first();
                $dto = CountProjection::adjustment($disputed);
                $etagOut = CountProjection::adjustmentEtag($adjustmentId, (int) $disputed->version);
                $this->completeIntent($scope, 'F06-API-019', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
                $this->audit($user, 'f06.adjustment.disputed', 'stock_adjustment', $adjustmentId, $requestId, ['delta' => $delta]);

                return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
            }

            $bucket = $line->bucket.'_qty';
            $resulting = (int) $balance->{$bucket} + $delta;
            if ($delta > 0 && $line->bucket === 'released') {
                // Selling more stock because a count found it is gated by DEP-012.
                $this->error(409, 'POLICY_NOT_APPROVED');
            }
            if ($resulting < 0 || ($line->bucket === 'released' && $resulting < (int) $balance->reserved_qty)) {
                $this->error(409, 'INSUFFICIENT_STOCK');
            }

            $now = now();
            $approvalId = (string) DB::table('approvals')->insertGetId(['created_at' => $now,
                'subject_type' => 'stock_adjustment', 'subject_id' => $adjustment->id,
                'subject_version' => (int) $adjustment->version,
                'subject_hash' => $adjustment->subject_hash,
                'decision' => 'approved', 'approver_id' => $user->id, 'requested_by' => $adjustment->requested_by,
                'reason' => $input['reason'], 'decided_at' => $now, 'operation_key' => 'F06-API-019:'.$key,
                'evidence_id' => $input['evidence_id'] ?? null]);
            $movementId = (string) DB::table('stock_movements')->insertGetId(['created_at' => $now,
                'lot_id' => $line->lot_id, 'sku_id' => DB::table('lots')->where('id', $line->lot_id)->value('sku_id'),
                'movement_type' => 'count_adjustment', 'released_delta' => $line->bucket === 'released' ? $delta : 0,
                'quarantine_delta' => $line->bucket === 'quarantine' ? $delta : 0,
                'blocked_delta' => $line->bucket === 'blocked' ? $delta : 0,
                'source_type' => 'stock_adjustment', 'source_id' => $adjustment->id,
                'operation_key' => 'F06-API-019:'.$key, 'actor_admin_id' => $user->id, 'occurred_at' => $now,
                'reason' => $input['reason']]);
            DB::table('stock_balances')->where('id', $balance->id)->update([$bucket => $resulting,
                'updated_at' => $now, 'version' => (int) $balance->version + 1]);
            DB::table('stock_adjustments')->where('id', $adjustment->id)->update(['status' => 'posted',
                'checker_id' => $user->id, 'approval_id' => $approvalId, 'movement_id' => $movementId,
                'updated_at' => $now, 'version' => (int) $adjustment->version + 1]);
            $posted = DB::table('stock_adjustments')->where('id', $adjustment->id)->first();
            $dto = CountProjection::adjustment($posted);
            $etagOut = CountProjection::adjustmentEtag($adjustmentId, (int) $posted->version);
            $this->completeIntent($scope, 'F06-API-019', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.adjustment.posted', 'stock_adjustment', $adjustmentId, $requestId,
                ['delta' => $delta, 'bucket' => $line->bucket, 'movement_id' => $movementId]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function rejectAdjustment(string $adjustmentId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-020', '/api/v1/admin/stock-adjustments/'.$adjustmentId.'/reject', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-020', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($adjustmentId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-020', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $adjustment = DB::table('stock_adjustments')->where('id', $adjustmentId)->lockForUpdate()->first();
            abort_unless($adjustment, 404);
            if (hash_equals(CountProjection::adjustmentEtag($adjustmentId, (int) $adjustment->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if (in_array($adjustment->status, ['pending', 'disputed'], true) === false) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            abort_if((string) $adjustment->requested_by === $actorId, 403);
            $now = now();
            DB::table('approvals')->insert(['created_at' => $now, 'subject_type' => 'stock_adjustment',
                'subject_id' => $adjustment->id, 'subject_version' => (int) $adjustment->version,
                'subject_hash' => hash('sha256', $this->canonical(['stock_adjustment_rejected', (string) $adjustment->id,
                    (string) $adjustment->quantity_delta, (string) $adjustment->requested_by, $input['reason']])),
                'decision' => 'rejected', 'approver_id' => $user->id, 'requested_by' => $adjustment->requested_by,
                'reason' => $input['reason'], 'decided_at' => $now, 'operation_key' => 'F06-API-020:'.$key]);
            DB::table('stock_adjustments')->where('id', $adjustment->id)->update(['status' => 'rejected',
                'checker_id' => $user->id, 'updated_at' => $now, 'version' => (int) $adjustment->version + 1]);
            $rejected = DB::table('stock_adjustments')->where('id', $adjustment->id)->first();
            $dto = CountProjection::adjustment($rejected);
            $etagOut = CountProjection::adjustmentEtag($adjustmentId, (int) $rejected->version);
            $this->completeIntent($scope, 'F06-API-020', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.adjustment.rejected', 'stock_adjustment', $adjustmentId, $requestId, []);
            abort_unless(DB::table('stock_movements')->where('source_type', 'stock_adjustment')
                ->where('source_id', $adjustment->id)->count() === 0, 500);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function raiseDispute(string $countId, string $lineId, array $input, string $etag, string $key,
        string $actorId, callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-021', '/api/v1/admin/stock-counts/'.$countId.'/lines/'.$lineId.'/dispute', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-021', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($countId, $lineId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-021', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404);
            if (hash_equals(CountProjection::countEtag($countId, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if ($count->status !== 'review') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $line = DB::table('stock_count_lines')->where('stock_count_id', $count->id)
                ->where('id', $lineId)->lockForUpdate()->first();
            abort_unless($line, 404);
            $balance = $this->lockedBalance((string) $line->lot_id);
            $observed = $line->recount_qty === null ? (int) $line->counted_qty : (int) $line->recount_qty;
            if ($observed === (int) $balance->{$line->bucket.'_qty'}) {
                // Nothing is discrepant, so there is nothing to dispute.
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            if (DB::table('stock_count_active_disputes')->where('stock_count_line_id', $line->id)->exists()) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $now = now();
            $disputeId = (string) DB::table('stock_count_dispute_events')->insertGetId(['created_at' => $now,
                'stock_count_line_id' => $line->id, 'lot_id' => $line->lot_id, 'bucket' => $line->bucket,
                'action' => 'raise', 'reason' => $input['reason'], 'actor_admin_id' => $user->id,
                'operation_key' => 'F06-API-021:'.$key]);
            DB::table('stock_count_active_disputes')->insert(['dispute_event_id' => $disputeId, 'action' => 'raise',
                'stock_count_line_id' => $line->id, 'lot_id' => $line->lot_id, 'bucket' => $line->bucket,
                'created_at' => $now]);
            DB::table('stock_counts')->where('id', $count->id)->update(['updated_at' => $now,
                'version' => (int) $count->version + 1]);
            $fresh = DB::table('stock_counts')->where('id', $count->id)->first();
            $dto = $this->detail($countId);
            $etagOut = CountProjection::countEtag($countId, (int) $fresh->version);
            $this->completeIntent($scope, 'F06-API-021', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.count.dispute_raised', 'stock_count', $countId, $requestId,
                ['line_id' => $line->id, 'bucket' => $line->bucket, 'dispute_event_id' => $disputeId]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function resolveDispute(string $lineId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-022', '/api/v1/admin/stock-count-lines/'.$lineId.'/dispute/resolve', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-022', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($lineId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-022', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            // Resolve locks the count root before the line, the same order every other
            // count command takes, so two commands cannot deadlock across the pair.
            $peek = DB::table('stock_count_lines')->where('id', $lineId)->first();
            abort_unless($peek, 404);
            $count = DB::table('stock_counts')->where('id', $peek->stock_count_id)->lockForUpdate()->first();
            abort_unless($count, 404);
            $line = DB::table('stock_count_lines')->where('id', $lineId)->lockForUpdate()->first();
            abort_unless($line, 404);
            if (hash_equals(CountProjection::countEtag((string) $count->id, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if ($count->status !== 'review') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $active = DB::table('stock_count_active_disputes')->where('stock_count_line_id', $line->id)->lockForUpdate()->first();
            if ($active === null) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $raise = DB::table('stock_count_dispute_events')->where('id', $active->dispute_event_id)->lockForUpdate()->first();
            abort_unless($raise, 404);
            // The resolver is never the disputing maker and never either count maker.
            abort_if((string) $raise->actor_admin_id === $actorId, 403);
            abort_if((string) $count->counted_by === $actorId, 403);
            $requester = DB::table('stock_adjustments')->where('count_line_id', $line->id)->orderByDesc('id')->value('requested_by');
            abort_if($requester !== null && (string) $requester === $actorId, 403);

            $resolution = $input['resolution'];
            $resolutionLine = null;
            if ($resolution === 'recount') {
                $reobserved = DB::table('stock_count_recount_events')->where('count_line_id', $line->id)
                    ->where('created_at', '>', $raise->created_at)->exists();
                if (! $reobserved) {
                    // A recount resolution needs a fresh observation taken after the dispute.
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
                $resolutionLine = $line->id;
            }

            $now = now();
            DB::table('stock_count_dispute_events')->insert(['created_at' => $now,
                'stock_count_line_id' => $line->id, 'lot_id' => $line->lot_id, 'bucket' => $line->bucket,
                'action' => 'resolve', 'resolution' => $resolution,
                'target_dispute_event_id' => $raise->id, 'target_action' => 'raise',
                'resolution_count_line_id' => $resolutionLine,
                'reason' => $input['reason'], 'actor_admin_id' => $user->id,
                'operation_key' => 'F06-API-022:'.$key]);
            DB::table('stock_count_active_disputes')->where('dispute_event_id', $active->dispute_event_id)->delete();
            DB::table('stock_counts')->where('id', $count->id)->update(['updated_at' => $now,
                'version' => (int) $count->version + 1]);
            $fresh = DB::table('stock_counts')->where('id', $count->id)->first();
            $dto = $this->detail((string) $count->id);
            $etagOut = CountProjection::countEtag((string) $count->id, (int) $fresh->version);
            $this->completeIntent($scope, 'F06-API-022', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.count.dispute_resolved', 'stock_count', (string) $count->id, $requestId,
                ['line_id' => $line->id, 'resolution' => $resolution]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    public function close(string $countId, array $input, string $etag, string $key, string $actorId,
        callable $reauthorize, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F06-API-015', '/api/v1/admin/stock-counts/'.$countId.'/close', $input, $etag]));
        $replay = $this->replayIfPresent($scope, 'F06-API-015', $key, $hash, $reauthorize);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($countId, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize, $requestId): array {
            $this->beginIntent($scope, 'F06-API-015', $key, $hash);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            $count = DB::table('stock_counts')->where('id', $countId)->lockForUpdate()->first();
            abort_unless($count, 404);
            if (hash_equals(CountProjection::countEtag($countId, (int) $count->version), $etag) === false) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            if ($count->status !== 'review') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            abort_if((string) $count->counted_by === $actorId, 403);

            $lines = DB::table('stock_count_lines')->where('stock_count_id', $count->id)
                ->orderBy('lot_id')->orderBy('id')->lockForUpdate()->get();
            $outcomes = [];
            foreach ($lines as $line) {
                if (DB::table('stock_count_active_disputes')->where('stock_count_line_id', $line->id)->exists()) {
                    // A disputed line must be resolved before the count can close.
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
                $adjustments = DB::table('stock_adjustments')->where('count_line_id', $line->id)
                    ->orderByDesc('id')->lockForUpdate()->get();
                $open = $adjustments->first(static fn ($row) => in_array($row->status, ['pending', 'disputed'], true));
                if ($open !== null) {
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
                $posted = $adjustments->first(static fn ($row) => $row->status === 'posted');
                $rejected = $adjustments->first(static fn ($row) => $row->status === 'rejected');
                $balance = $this->lockedBalance((string) $line->lot_id);
                $observed = $line->recount_qty === null ? (int) $line->counted_qty : (int) $line->recount_qty;
                if ($posted !== null) {
                    $outcomes[] = ['line' => $line, 'outcome' => 'posted', 'adjustment' => $posted->id];
                } elseif ($rejected !== null) {
                    // A rejected correction is recorded as rejected; the remaining variance
                    // stays in the ledger and blocks nothing. No count-level stock hold exists.
                    $outcomes[] = ['line' => $line, 'outcome' => 'rejected', 'adjustment' => $rejected->id];
                } elseif ($observed === (int) $balance->{$line->bucket.'_qty'}) {
                    $outcomes[] = ['line' => $line, 'outcome' => 'no_op', 'adjustment' => null];
                } else {
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
            }

            $now = now();
            foreach ($outcomes as $outcome) {
                DB::table('stock_count_line_outcomes')->insert(['created_at' => $now,
                    'stock_count_line_id' => $outcome['line']->id, 'outcome' => $outcome['outcome'],
                    'adjustment_id' => $outcome['adjustment'],
                    'checker_id' => $user->id, 'reason' => $input['reason'],
                    'operation_key' => 'F06-API-015:'.$key.':'.$outcome['line']->id]);
            }
            DB::table('stock_counts')->where('id', $count->id)->update(['status' => 'closed', 'completed_at' => $now,
                'updated_at' => $now, 'version' => (int) $count->version + 1]);
            $closed = DB::table('stock_counts')->where('id', $count->id)->first();
            $dto = $this->detail($countId);
            $etagOut = CountProjection::countEtag($countId, (int) $closed->version);
            $this->completeIntent($scope, 'F06-API-015', $key, ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null]);
            $this->audit($user, 'f06.count.closed', 'stock_count', $countId, $requestId,
                ['outcomes' => array_map(static fn ($row) => $row['outcome'], $outcomes)]);

            return ['data' => $dto, 'status' => 200, 'etag' => $etagOut, 'location' => null];
        }, 3);
    }

    /**
     * The immutable source observation for a line and every movement after its
     * watermark. The source is the latest recount event, or the line's initial
     * observation at revision 0 when no recount was recorded.
     *
     * @return array{event: ?object, revision: int, observed: int, balance_version: int, head: ?string, reconciled: int}
     */
    private function observationSource(object $line): array
    {
        $event = DB::table('stock_count_recount_events')->where('count_line_id', $line->id)
            ->orderByDesc('revision_no')->first();
        $observed = $event === null ? (int) $line->counted_qty : (int) $event->recount_qty;
        $head = $event === null ? $line->snapshot_movement_id : $event->observed_movement_id;
        $later = DB::table('stock_movements')->where('lot_id', $line->lot_id);
        if ($head !== null) {
            $later->where('id', '>', $head);
        }
        // A posted correction on this line is the book catching up to the observation,
        // not a physical movement. Counting it again would double the delta.
        $own = DB::table('stock_adjustments')->where('count_line_id', $line->id)->pluck('id')->all();
        if ($own !== []) {
            $later->where(static function ($query) use ($own): void {
                $query->where('source_type', '<>', 'stock_adjustment')->orWhereNotIn('source_id', $own);
            });
        }

        return [
            'event' => $event,
            'revision' => $event === null ? 0 : (int) $event->revision_no,
            'observed' => $observed,
            'balance_version' => $event === null ? (int) $line->balance_version : (int) $event->observed_balance_version,
            'head' => $head === null ? null : (string) $head,
            'reconciled' => $observed + (int) $later->sum($line->bucket.'_delta'),
        ];
    }

    /**
     * The signed correction the server derives: the observation plus every later
     * movement for that bucket, minus what the balance says today. Counting 8
     * against a book of 10 and selling one unit while the count waits still owes
     * -2, not -1.
     */
    private function derivedDelta(int $reconciled, object $balance, string $bucket): int
    {
        return $reconciled - (int) $balance->{$bucket.'_qty'};
    }

    private function movementHead(string $lotId): ?string
    {
        $head = DB::table('stock_movements')->where('lot_id', $lotId)->max('id');

        return $head === null ? null : (string) $head;
    }

    private function lockedBalance(string $lotId): object
    {
        $balance = DB::table('stock_balances')->where('lot_id', $lotId)->lockForUpdate()->first();
        abort_unless($balance, 409);

        return $balance;
    }

    /** @return array<string,object> */
    private function lockLots(array $lotIds): array
    {
        $unique = array_values(array_unique($lotIds));
        $rows = DB::table('lots')->whereIn('id', $unique)->orderBy('id')->lockForUpdate()->get()
            ->keyBy(static fn ($row) => (string) $row->id);
        abort_unless($rows->count() === count($unique), 404);

        return $rows->all();
    }

    private function assertObservations(array $items): void
    {
        abort_if($items === [], 422);
        $seen = [];
        foreach ($items as $item) {
            abort_unless(is_array($item) && isset($item['lot_id'], $item['bucket'], $item['counted_qty']), 422);
            abort_unless(in_array($item['bucket'], self::BUCKETS, true), 422);
            abort_unless(is_int($item['counted_qty']) && $item['counted_qty'] >= 0, 422);
            $pair = $item['lot_id'].'|'.$item['bucket'];
            abort_if(isset($seen[$pair]), 422);
            $seen[$pair] = true;
        }
    }

    private function detail(string $countId): array
    {
        $count = DB::table('stock_counts')->where('id', $countId)->first();
        $lines = DB::table('stock_count_lines')->where('stock_count_id', $countId)->orderBy('id')->get()->all();

        return CountProjection::detail($count, $lines);
    }

    private function beginIntent(string $scope, string $operation, string $key, string $hash): void
    {
        $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => $operation,
            'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
        $record = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', $key)->lockForUpdate()->first();
        abort_unless($record, 500);
        if (hash_equals((string) $record->request_hash, $hash) === false) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }

        if ($record->state !== 'processing' || (int) $inserted !== 1) {
            $this->error(409, 'REQUEST_IN_PROGRESS');
        }
    }

    private function completeIntent(string $scope, string $operation, string $key, array $result): void
    {
        DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', $key)->update(['state' => 'completed',
                'response_status' => $result['status'], 'safe_result' => json_encode($result, JSON_THROW_ON_ERROR),
                'updated_at' => now()]);
    }

    private function replayIfPresent(string $scope, string $operation, string $key, string $hash, callable $reauthorize): ?array
    {
        $record = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', $key)->first();
        if ($record === null) {
            return null;
        }

        if (hash_equals((string) $record->request_hash, $hash) === false) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }

        if ($record->state !== 'completed') {
            $this->error(409, 'REQUEST_IN_PROGRESS');
        }
        $reauthorize();
        $saved = json_decode((string) $record->safe_result, true, flags: JSON_THROW_ON_ERROR);

        return ['data' => $saved['data'], 'status' => (int) $saved['status'], 'etag' => $saved['etag'],
            'location' => $saved['location'] ?? null];
    }

    private function audit(object $user, string $event, string $subjectType, string $subjectId, string $requestId,
        array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => (string) $user->id, 'event_type' => $event, 'subject_type' => $subjectType,
            'subject_id' => $subjectId, 'correlation_id' => $requestId !== '' ? $requestId : (string) Str::uuid(),
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }

    private function canonical(mixed $value): string
    {
        return json_encode($this->canonicalValue($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private function canonicalValue(mixed $value): mixed
    {
        if (is_array($value) === false) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->canonicalValue($item), $value);
        }

        ksort($value);

        return array_map(fn ($item) => $this->canonicalValue($item), $value);
    }
}
