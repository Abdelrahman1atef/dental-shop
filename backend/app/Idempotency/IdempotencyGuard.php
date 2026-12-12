<?php

namespace App\Idempotency;

use Illuminate\Support\Facades\DB;

/**
 * One write, one idempotency record.
 *
 * The replay payload lives in `safe_result`, so a retried request returns what
 * it returned the first time instead of acting twice. The record names the kind
 * of result and the row it produced, so a replay can be traced back to the thing
 * it made.
 *
 * The key is scoped to the actor and the operation: the same key from another
 * customer or administrator, or on another operation, is a different request and
 * cannot replay somebody else's answer. The caller passes the whole scope
 * (`customer:7`, `admin:3`) and it is stored as given.
 */
final class IdempotencyGuard
{
    /**
     * @param  array<string,mixed>  $payload
     * @param  callable():array{body:array,status:int,etag:string,result_id:string}  $write
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function run(string $actorScope, string $operation, string $key, array $payload,
        string $resultType, callable $write): array
    {
        $hash = hash('sha256', json_encode([$operation, $payload], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actorScope, $operation, $key, $hash, $resultType, $write): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $actorScope,
                'operation' => $operation, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $actorScope)->where('operation', $operation)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                abort(response()->json(['status' => false, 'message' => __('api.IDEMPOTENCY_CONFLICT'),
                    'code' => 'IDEMPOTENCY_CONFLICT', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status,
                    'etag' => $saved['etag'], 'result_id' => (string) $idem->result_id];
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                abort(response()->json(['status' => false, 'message' => __('api.REQUEST_IN_PROGRESS'),
                    'code' => 'REQUEST_IN_PROGRESS', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }
            $result = $write();
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $result['body'], 'etag' => $result['etag']], JSON_THROW_ON_ERROR),
                'response_status' => $result['status'], 'result_type' => $resultType,
                'result_id' => $result['result_id'], 'updated_at' => now()]);

            return $result;
        }, 3);
    }
}
