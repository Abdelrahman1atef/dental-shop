<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F14-API-043, a pilot price edit on a seeded SKU.
 *
 * The only approved writer of `skus.current_price` is F10-API-007, whose path
 * needs a cost proof that does not exist yet, so this is the pilot-scoped way to
 * change a seeded price and nothing else. It touches no F10 record, fabricates no
 * price history, and is removed when F10-API-007 becomes buildable (declared in
 * `docs/development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`).
 *
 * The command sits here rather than in the controller because one accepted edit
 * touches three things: the idempotency record, the SKU row and the audit row.
 */
final class SeedPriceService
{
    public const OPERATION = 'F14-API-043';

    /**
     * @return array{body:array,status:int,etag:string}
     */
    public function update(string $skuId, string $price, string $reason, string $key, string $etag, string $actorId): array
    {
        return DB::transaction(function () use ($skuId, $price, $reason, $key, $etag, $actorId): array {
            $scope = 'admin:'.$actorId;
            $hash = hash('sha256', json_encode([self::OPERATION, $skuId, $price, $reason, $etag], JSON_THROW_ON_ERROR));
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => self::OPERATION, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            // The row exists by construction: either this request inserted it, or the
            // key was already there and the lock read below sees it.
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::OPERATION)
                ->where('request_key', $key)->lockForUpdate()->first();
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status, 'etag' => $saved['etag']];
            }
            // A row that is not completed and was not inserted here is another request
            // holding the same key right now: a row only ever moves from processing to
            // completed, so there is no third state to test for.
            if ((int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $row = DB::table('skus')->where('public_id', $skuId)->lockForUpdate()->first();
            abort_unless($row, 404);
            if (! hash_equals(SeedPriceProjection::etag($row), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            // A pilot edit reaches seeded rows only: everything else would be a
            // price with no approval behind it, which is what F10 exists to stop.
            if ($row->seed_batch === null) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $previous = $row->current_price === null ? null : (string) $row->current_price;
            DB::table('skus')->where('id', $row->id)->update(['current_price' => $price,
                'version' => (int) $row->version + 1, 'updated_at' => now()]);
            $updated = DB::table('skus')->where('id', $row->id)->first();
            $this->audit((string) $row->id, $actorId, $previous, $price, $reason);
            $body = ['status' => true, 'message' => '', 'data' => SeedPriceProjection::row($updated, $previous, $reason)];
            $next = SeedPriceProjection::etag($updated);
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $body, 'etag' => $next], JSON_THROW_ON_ERROR),
                'response_status' => 200, 'result_type' => 'seed_price', 'updated_at' => now()]);

            return ['body' => $body, 'status' => 200, 'etag' => $next];
        }, 3);
    }

    private function audit(string $skuId, string $actorId, ?string $previous, string $price, string $reason): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => $actorId, 'event_type' => 'seed_price.updated',
            'subject_type' => 'sku', 'subject_id' => $skuId, 'correlation_id' => (string) Str::uuid(),
            'safe_metadata' => json_encode(['from' => $previous, 'to' => $price, 'reason' => $reason,
                'pilot' => true], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
