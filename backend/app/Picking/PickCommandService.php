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

    /**
     * F05-API-004: pause the pick on a short, damaged or invalid lot.
     *
     * The pick goes to `exception` and stays there until a reversal or a re-allocation leaves every line allocated again.
     * Nothing is split and nothing is substituted here: a pick that quietly shipped something else is worse than a pick
     * that stopped.
     *
     * @param  array{reservation_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function recordException(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        $result = app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-004', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->writeException($input, $etag, $actorId, $requestId));

        return $result;
    }

    /**
     * @param  array{reservation_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writeException(array $input, string $etag, string $actorId, string $requestId): array
    {
        $pick = $this->lockedPick($input['pick_id'] ?? null, $etag);
        $line = DB::table('pick_pack_lines')->where('pick_id', $pick->id)
            ->where('reservation_id', $input['reservation_id'])->where('status', 'allocated')->lockForUpdate()->first();
        abort_unless($line, 404);
        DB::table('pick_exceptions')->insert(['created_at' => now(), 'pick_id' => (string) $pick->id,
            'pick_pack_line_id' => (string) $line->id, 'reservation_id' => (string) $line->reservation_id,
            'reason' => $input['reason'], 'evidence_id' => $input['evidence_id'],
            'recorded_by' => $actorId, 'operation_key' => 'F05-004:'.$pick->id.':'.$line->id.':'.(string) Str::uuid()]);
        DB::table('picks')->where('id', $pick->id)->update(['status' => 'exception', 'version' => (int) $pick->version + 1,
            'updated_at' => now()]);
        $this->audit($actorId, 'picking.exception_recorded', (string) $pick->id, $requestId,
            ['reservation_id' => (string) $line->reservation_id, 'reason' => $input['reason']]);

        return $this->answer((string) $pick->id);
    }

    /**
     * F05-API-005: reverse one allocation, before handover only.
     *
     * The line is marked reversed rather than deleted, so the history of what was allocated and given up survives. The
     * reservation it named is untouched: a reversal releases nothing, because the hold still belongs to the order.
     *
     * @param  array{pick_pack_line_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function reverse(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        return app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-005', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->writeReversal($input, $etag, $actorId, $requestId));
    }

    /**
     * @param  array{pick_pack_line_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writeReversal(array $input, string $etag, string $actorId, string $requestId): array
    {
        $pick = $this->lockedPick($input['pick_id'] ?? null, $etag);
        $line = DB::table('pick_pack_lines')->where('id', $input['pick_pack_line_id'])->where('pick_id', $pick->id)
            ->lockForUpdate()->first();
        abort_unless($line, 404);
        // Only an effective allocation can be given up, and only before the order leaves the shop: after handover the
        // stock is gone and a reversal would be a return, which is a different record.
        if ((string) $line->status !== 'allocated' || (string) $pick->status === 'validated') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        DB::table('pick_reversals')->insert(['created_at' => now(), 'pick_pack_line_id' => (string) $line->id,
            'reason' => $input['reason'], 'evidence_id' => $input['evidence_id'], 'recorded_by' => $actorId,
            'operation_key' => 'F05-005:'.$line->id.':'.(string) Str::uuid()]);
        DB::table('pick_pack_lines')->where('id', $line->id)->update(['status' => 'reversed', 'reversed_at' => now(),
            'reversal_reason' => $input['reason'], 'updated_at' => now()]);
        $this->settlePick((string) $pick->id, (int) $pick->version);
        $this->audit($actorId, 'picking.line_reversed', (string) $pick->id, $requestId,
            ['pick_pack_line_id' => (string) $line->id, 'reason' => $input['reason']]);

        return $this->answer((string) $pick->id);
    }

    /**
     * F05-API-006: allocate against a reservation the order already holds.
     *
     * The approved body carries no field naming the line a replacement replaces, so this appends an allocation and
     * reverses whatever effective line the same reservation already had: one effective allocation per reservation, which
     * the generated key enforces and this keeps honest before the database has to.
     *
     * The quantity check compares against what is still unallocated, not against the reservation's whole quantity: the
     * first allocation takes part of it, and a second one that ignored the first would allocate more than the order
     * holds.
     *
     * @param  array{items: list<array{reservation_id: string, quantity: int}>}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function allocate(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        return app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-006', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->writeAllocation($input, $etag, $actorId, $requestId));
    }

    /**
     * @param  array{items: list<array{reservation_id: string, quantity: int}>}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writeAllocation(array $input, string $etag, string $actorId, string $requestId): array
    {
        $pick = $this->lockedPick($input['pick_id'] ?? null, $etag);
        if ((string) $pick->status === 'validated') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        foreach ($input['items'] as $item) {
            $reservation = DB::table('reservations')->where('id', $item['reservation_id'])->lockForUpdate()->first();
            abort_unless($reservation && (string) $reservation->order_id === (string) $pick->order_id, 404);
            if ((string) $reservation->status !== 'held') {
                $this->error(409, 'HOLD_EXPIRED');
            }
            // What this reservation already has in this pick, summed: a second allocation appends to the same hold, so
            // the ceiling is the hold's quantity and the comparison has to be against everything already allocated.
            $already = (int) DB::table('pick_pack_lines')->where('pick_id', $pick->id)
                ->where('reservation_id', $reservation->id)->where('status', 'allocated')->sum('quantity');
            if ($already + $item['quantity'] > (int) $reservation->quantity) {
                $this->error(409, 'ALLOCATION_EXCEEDED');
            }
            if ($already > 0) {
                DB::table('pick_pack_lines')->where('pick_id', $pick->id)->where('reservation_id', $reservation->id)
                    ->where('status', 'allocated')->update(['status' => 'reversed', 'reversed_at' => now(),
                        'reversal_reason' => 'reallocated', 'updated_at' => now()]);
            }
            DB::table('pick_pack_lines')->insert(['created_at' => now(), 'updated_at' => now(), 'pick_id' => (string) $pick->id,
                'reservation_id' => (string) $reservation->id,
                'lot_id' => $reservation->lot_id === null ? null : (string) $reservation->lot_id,
                'quantity' => $item['quantity'], 'status' => 'allocated', 'reversed_at' => null, 'reversal_reason' => null]);
        }
        $this->settlePick((string) $pick->id, (int) $pick->version);
        $this->audit($actorId, 'picking.lines_allocated', (string) $pick->id, $requestId,
            ['reservations' => array_map(static fn (array $item): string => $item['reservation_id'], $input['items'])]);

        return $this->answer((string) $pick->id);
    }

    /**
     * A pick, locked, with its version checked against the tag the caller read.
     */
    private function lockedPick(mixed $pickId, string $etag): object
    {
        abort_unless(is_string($pickId) && preg_match('/\A[1-9]\d{0,19}\z/', $pickId) === 1, 422);
        $pick = DB::table('picks')->where('id', $pickId)->lockForUpdate()->first();
        abort_unless($pick, 404);
        if (! hash_equals(PickProjection::pickEtag((string) $pick->id, (int) $pick->version), $etag)) {
            $this->error(412, 'VERSION_CONFLICT');
        }

        return $pick;
    }

    /**
     * After a reversal or a re-allocation: an exception whose cause is gone returns the pick to `picking`.
     *
     * The pause lifts when no allocated line is still under an exception. A line that was reversed is not allocated any
     * more, so its exception cannot hold the pick: the thing it complained about is no longer in the pick.
     */
    private function settlePick(string $pickId, int $version): void
    {
        $pick = DB::table('picks')->where('id', $pickId)->first();
        $status = (string) $pick->status;
        if ($status === 'exception') {
            $blocked = DB::table('pick_exceptions')->where('pick_id', $pickId)
                ->whereIn('pick_pack_line_id', DB::table('pick_pack_lines')->where('pick_id', $pickId)
                    ->where('status', 'allocated')->select('id'))->exists();
            if (! $blocked) {
                $status = 'picking';
            }
        }
        DB::table('picks')->where('id', $pickId)->update(['status' => $status, 'version' => $version + 1,
            'updated_at' => now()]);
    }

    /** @return array{body: array, status: int, etag: string, result_id: string} */
    private function answer(string $pickId): array
    {
        $pick = DB::table('picks')->where('id', $pickId)->first();
        $lines = DB::table('pick_pack_lines')->where('pick_id', $pickId)->orderBy('id')->get()->all();
        $exceptions = DB::table('pick_exceptions')->where('pick_id', $pickId)->orderBy('id')->get()->all();

        return ['body' => ['status' => true, 'message' => '', 'data' => PickProjection::detail($pick, $lines, $exceptions)],
            'status' => 200, 'etag' => PickProjection::pickEtag($pickId, (int) $pick->version), 'result_id' => $pickId];
    }

    private function audit(string $actorId, string $event, string $pickId, string $requestId, array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $actorId,
            'event_type' => $event, 'subject_type' => 'pick', 'subject_id' => $pickId,
            'correlation_id' => $requestId === '' ? (string) Str::uuid() : $requestId,
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
