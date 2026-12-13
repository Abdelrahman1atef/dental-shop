<?php

namespace App\Picking;

use App\Idempotency\IdempotencyGuard;
use App\Orders\AdminOrderProjection;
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
        // The guard is the repo's one idempotency path: it stores the key with the request hash, replays a completed
        // answer instead of acting twice, and answers REQUEST_IN_PROGRESS while another request with the same key is
        // still running. Hand-rolling that check is how a concurrent retry gets reported as a state conflict.
        $result = app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-003', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->write($input, $etag, $actorId, $requestId));

        return ['body' => $result['body'], 'status' => $result['status'], 'etag' => $result['etag'],
            'location' => '/api/v1/admin/picks/'.$result['result_id']];
    }

    /**
     * @param  array{order_id: string, items: list<array{reservation_id: string, quantity: int}>}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function write(array $input, string $etag, string $actorId, string $requestId): array
    {
        $order = DB::table('orders')->where('id', $input['order_id'])->lockForUpdate()->first();
        abort_unless($order, 404);
        // The order's own tag, from the one place that defines it, so a caller who read the order through the admin
        // surface can send the tag it was given.
        if (! hash_equals(AdminOrderProjection::etag($order), $etag)) {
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

        return ['body' => ['status' => true, 'message' => '', 'data' => PickProjection::detail($pick, $savedLines, [])],
            'status' => 201, 'etag' => PickProjection::pickEtag($pickId, (int) $pick->version), 'result_id' => $pickId];
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
