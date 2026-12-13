<?php

namespace App\Pricing;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CatalogPriceService
{
    public const OPERATION = 'F02-API-031';

    /**
     * @return array{body:array,status:int,etag:string}
     */
    public function update(string $skuId, string $price, ?string $compareAt, ?string $reason, string $key, string $etag, string $actorId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', json_encode([self::OPERATION, $skuId, $price, $compareAt, $reason, $etag], JSON_THROW_ON_ERROR));
        $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
            'operation' => self::OPERATION, 'request_key' => $key, 'request_hash' => $hash,
            'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
        // The row exists by construction: either this request inserted it, or the
        // key was already there and the lock read below sees it.
        $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::OPERATION)
            ->where('request_key', $key)->lockForUpdate()->first();
        abort_unless($idem, 500);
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
        if (! hash_equals(CatalogPriceProjection::etag($row), $etag)) {
            $this->error(412, 'VERSION_CONFLICT');
        }
        $from = ['price' => $row->current_price, 'compare_at_price' => $row->compare_at_price, 'version' => (int) $row->version];
        DB::table('skus')->where('id', $row->id)->update(['current_price' => $price, 'compare_at_price' => $compareAt,
            'version' => (int) $row->version + 1, 'updated_at' => now()]);
        $updated = DB::table('skus')->where('id', $row->id)->first();
        $to = ['price' => (string) $updated->current_price, 'compare_at_price' => $updated->compare_at_price, 'version' => (int) $updated->version];
        $this->audit((string) $row->id, $actorId, $from, $to, $reason);
        $body = ['status' => true, 'message' => '', 'data' => CatalogPriceProjection::row($updated, $from['price'], $reason)
            + ['compare_at_price' => $to['compare_at_price'], 'cost_basis' => ReceiptCostBasis::forSku($updated, $price)]];
        $next = CatalogPriceProjection::etag($updated);
        DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
            'safe_result' => json_encode(['body' => $body, 'etag' => $next], JSON_THROW_ON_ERROR),
            'response_status' => 200, 'result_type' => 'catalog_price', 'updated_at' => now()]);

        return ['body' => $body, 'status' => 200, 'etag' => $next];
    }

    private function audit(string $skuId, string $actorId, array $from, array $to, ?string $reason): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => $actorId, 'event_type' => 'catalog_price.updated',
            'subject_type' => 'sku', 'subject_id' => $skuId, 'correlation_id' => (string) Str::uuid(),
            'safe_metadata' => json_encode(['from' => $from, 'to' => $to, 'reason' => $reason], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
