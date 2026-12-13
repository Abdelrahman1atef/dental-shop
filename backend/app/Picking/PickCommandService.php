<?php

namespace App\Picking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creating a pick: the moment an order's holds become a list of things to take off a shelf.
 *
 * The holds are already there and already name their lots, so a pick does not choose stock. It names, per reservation, how
 * much of that hold the picker is going after, and it moves the order into `picking`. Everything happens under the order
 * row's lock, which is the same serialization point placement, the payment-proof upload and the hold sweep use, so a
 * pick cannot be created against an order whose state changed underneath it.
 */
final class PickCommandService
{
    /**
     * @param  array{order_id: string, items: list<array{reservation_id: string, quantity: int}>}  $input
     * @return array{body: array, status: int, etag: string, location: string}
     */
    public function create(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical(['F05-API-003', '/api/v1/admin/picks', $input, $etag]));

        return DB::transaction(function () use ($input, $etag, $key, $scope, $hash, $actorId, $requestId): array {
            DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope, 'operation' => 'F05-API-003',
                'request_key' => $key, 'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F05-API-003')
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $saved['status'], 'etag' => (string) $saved['etag'],
                    'location' => (string) $saved['location']];
            }

            $order = DB::table('orders')->where('id', $input['order_id'])->lockForUpdate()->first();
            abort_unless($order, 404);
            if (! hash_equals('"order-'.$order->id.'-v'.(int) $order->version.'"', $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            // The order is confirmed and nothing else: a pick created from any other state would be picking stock for an
            // order the shop has not committed to, or a second pick for one that already has one.
            if ((string) $order->order_state !== 'confirmed'
                || DB::table('picks')->where('order_id', $order->id)->exists()) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }

            $lines = [];
            foreach ($input['items'] as $item) {
                $reservation = DB::table('reservations')->where('id', $item['reservation_id'])->lockForUpdate()->first();
                // Out of scope reads as absent, the same answer the rest of the admin surface gives for another order's row.
                abort_unless($reservation && (string) $reservation->order_id === (string) $order->id, 404);
                if ((string) $reservation->status !== 'held') {
                    $this->error(409, 'HOLD_EXPIRED');
                }
                if ($item['quantity'] > (int) $reservation->quantity) {
                    $this->error(409, 'ALLOCATION_EXCEEDED');
                }
                $lines[] = ['reservation' => $reservation, 'quantity' => (int) $item['quantity']];
            }

            DB::table('picks')->insert(['created_at' => now(), 'updated_at' => now(), 'order_id' => (string) $order->id,
                'status' => 'picking', 'revision' => 1, 'version' => 1, 'packed_at' => null, 'validated_at' => null]);
            $pickId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            foreach ($lines as $line) {
                DB::table('pick_pack_lines')->insert(['created_at' => now(), 'updated_at' => now(), 'pick_id' => $pickId,
                    'reservation_id' => (string) $line['reservation']->id,
                    'lot_id' => $line['reservation']->lot_id === null ? null : (string) $line['reservation']->lot_id,
                    'quantity' => $line['quantity'], 'status' => 'allocated', 'reversed_at' => null, 'reversal_reason' => null]);
            }
            DB::table('orders')->where('id', $order->id)->update(['order_state' => 'picking',
                'version' => (int) $order->version + 1, 'updated_at' => now()]);
            DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $actorId,
                'event_type' => 'picking.pick_created', 'subject_type' => 'pick', 'subject_id' => $pickId,
                'correlation_id' => $requestId === '' ? (string) Str::uuid() : $requestId,
                'safe_metadata' => json_encode(['order_id' => (string) $order->id, 'line_count' => count($lines)],
                    JSON_THROW_ON_ERROR), 'occurred_at' => now()]);

            $pick = DB::table('picks')->where('id', $pickId)->first();
            $savedLines = DB::table('pick_pack_lines')->where('pick_id', $pickId)->orderBy('id')->get()->all();
            $data = PickProjection::detail($pick, $savedLines, []);
            $newEtag = PickProjection::pickEtag($pickId, (int) $pick->version);
            $location = '/api/v1/admin/picks/'.$pickId;
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F05-API-003')
                ->where('request_key', $key)->update(['state' => 'completed', 'result_type' => 'pick', 'result_id' => $pickId,
                    'response_status' => 201, 'safe_result' => json_encode(['body' => ['status' => true, 'message' => '',
                        'data' => $data], 'status' => 201, 'etag' => $newEtag, 'location' => $location], JSON_THROW_ON_ERROR),
                    'updated_at' => now()]);

            return ['body' => ['status' => true, 'message' => '', 'data' => $data], 'status' => 201,
                'etag' => $newEtag, 'location' => $location];
        }, 3);
    }

    private function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                return '['.implode(',', array_map(fn ($item): string => $this->canonical($item), $value)).']';
            }
            ksort($value);

            return '{'.implode(',', array_map(fn ($key, $item): string => json_encode((string) $key, JSON_THROW_ON_ERROR)
                .':'.$this->canonical($item), array_keys($value), $value)).'}';
        }

        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /** @return never */
    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
