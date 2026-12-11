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

            abort_unless((string) $count->counted_by === $actorId, 403);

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
                $observed = $line->recount_qty === null ? null : (int) $line->recount_qty;
                $expected = $this->reconciledQuantity($line);
                if ($observed === null) {
                    if ($expected !== (int) $line->counted_qty) {
                        $this->error(409, 'INVALID_STATE_TRANSITION');
                    }
                    continue;
                }
                // A recount observed against a balance that has since moved must be
                // re-observed deliberately rather than reconciled silently.
                if ($observed !== $expected) {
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

    /**
     * Expected physical quantity for a line: the snapshot plus every later
     * movement delta for the same lot and bucket.
     */
    private function reconciledQuantity(object $line): int
    {
        $query = DB::table('stock_movements')->where('lot_id', $line->lot_id);
        if ($line->snapshot_movement_id !== null) {
            $query->where('id', '>', $line->snapshot_movement_id);
        }
        $delta = (int) $query->sum($line->bucket.'_delta');

        return (int) $line->system_qty + $delta;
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

        abort_unless($record->state === 'processing' && (int) $inserted === 1, 409, 'REQUEST_IN_PROGRESS');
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
