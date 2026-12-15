<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * F07 landed cost capture (DEP-013).
 *
 * A row records what a document said: which receipt line, which cost type, the
 * signed amount, the basis the document states, and the evidence it came from.
 * Anything derived (an allocated share, a landed unit cost, a margin, a posted
 * journal) belongs to a design the owner has not approved, so a request that
 * asks for one is refused with POLICY_NOT_APPROVED rather than quietly ignored.
 */
final class LandedCostService
{
    public const OPERATION = 'F07-API-019';

    /** Field names only a derived, priced or posted design may carry. */
    private const DERIVED = ['allocated_amount', 'allocated_unit_cost', 'unit_cost_delta', 'landed_unit_cost',
        'allocation_rule', 'formula', 'tax_amount', 'tax_rate', 'margin', 'price', 'posted_at', 'posted_by'];

    public static function derivedFields(array $body): array
    {
        return array_values(array_intersect(array_keys($body), self::DERIVED));
    }

    public function create(array $input, string $key, string $actorId, callable $reauthorize): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical([self::OPERATION, '/api/v1/admin/landed-costs', $input]));
        $replay = $this->replay($scope, $key, $hash);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($input, $key, $scope, $hash, $actorId, $reauthorize): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => self::OPERATION, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::OPERATION)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            [$user, $session] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status,
                    'etag' => $saved['etag'], 'location' => $saved['location']];
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $line = DB::table('receipt_lines')->where('id', $input['receipt_line_id'])->lockForUpdate()->first();
            abort_unless($line, 404);

            // Evidence binding: the same actor, in the same session, inside the staged window.
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $input['evidence_id'])->lockForUpdate()->first();
            $evidence = DB::table('document_evidence')->where('id', $input['evidence_id'])->lockForUpdate()->first();
            abort_unless($stage && $evidence && $stage->document_type === AdminIdentity::LANDED_COST_DOCUMENT
                && $evidence->document_type === AdminIdentity::LANDED_COST_DOCUMENT && $stage->state === 'staged'
                && (string) $stage->actor_admin_id === (string) $user->id
                && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
                && Carbon::parse($stage->expires_at)->gt(now()), 404);

            if ($input['original_allocation_id'] !== null) {
                $original = DB::table('landed_cost_allocations')->where('id', $input['original_allocation_id'])
                    ->lockForUpdate()->first();
                abort_unless($original && (string) $original->receipt_line_id === (string) $line->id, 404);
                if ($original->original_allocation_id !== null) {
                    $this->error(409, 'CORRECTION_CHAIN_REFUSED');
                }
                if (DB::table('landed_cost_allocations')->where('original_allocation_id', $original->id)->exists()) {
                    $this->error(409, 'CORRECTION_EXISTS');
                }
            }

            DB::table('procurement_evidence_staging')->where('id', $stage->id)->where('state', 'staged')
                ->update(['state' => 'consumed', 'consumed_at' => now()]);
            try {
                $id = (string) DB::table('landed_cost_allocations')->insertGetId([
                    'created_at' => now(),
                    'receipt_line_id' => $input['receipt_line_id'],
                    'original_allocation_id' => $input['original_allocation_id'],
                    'cost_type' => $input['cost_type'],
                    'amount' => $input['amount'],
                    'currency' => 'EGP',
                    'allocation_basis' => $input['allocation_basis'],
                    'evidence_id' => $input['evidence_id'],
                    'created_by' => (string) $user->id,
                    'operation_key' => self::OPERATION.':'.$key,
                ]);
            } catch (QueryException) {
                // The unique keys, not the pre-checks above, are the authority on a duplicate.
                $this->error(409, 'CORRECTION_EXISTS');
            }

            $row = DB::table('landed_cost_allocations')->where('id', $id)->first();
            $body = ['status' => true, 'message' => '', 'data' => LandedCostProjection::row($row)];
            $etag = '"v1-landed-cost-'.$id.'-v1"';
            $location = '/api/v1/admin/landed-costs/'.$id;
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $body, 'etag' => $etag, 'location' => $location],
                    JSON_THROW_ON_ERROR), 'response_status' => 201, 'result_type' => 'landed_cost_allocation',
                'result_id' => $id, 'updated_at' => now()]);

            return ['body' => $body, 'status' => 201, 'etag' => $etag, 'location' => $location];
        });
    }

    private function replay(string $scope, string $key, string $hash): ?array
    {
        $record = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::OPERATION)
            ->where('request_key', $key)->first();
        if ($record === null) {
            return null;
        }
        if (! hash_equals((string) $record->request_hash, $hash)) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }
        if ($record->state !== 'completed') {
            return null;
        }
        $saved = json_decode((string) $record->safe_result, true, flags: JSON_THROW_ON_ERROR);

        return ['body' => $saved['body'], 'status' => (int) $record->response_status,
            'etag' => $saved['etag'], 'location' => $saved['location']];
    }

    private function canonical(array $value): string
    {
        $sort = static function (array $input) use (&$sort): array {
            ksort($input);
            foreach ($input as $key => $item) {
                if (is_array($item)) {
                    $input[$key] = $sort($item);
                }
            }

            return $input;
        };

        return json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
