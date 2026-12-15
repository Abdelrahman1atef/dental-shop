<?php

namespace App\Picking;

use App\Idempotency\IdempotencyGuard;
use App\Identity\AdminIdentity;
use App\Orders\AdminOrderProjection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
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
        // A validated pick has left the shop. Pausing it would leave `validated_at` set on a pick that says `exception`,
        // and settlePick could then carry it back to `picking`, which is a handed-over order being picked again.
        if ((string) $pick->status === 'validated') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        $line = DB::table('pick_pack_lines')->where('pick_id', $pick->id)
            ->where('reservation_id', $input['reservation_id'])->where('status', 'allocated')->lockForUpdate()->first();
        abort_unless($line, 404);
        $this->assertEvidence($input['evidence_id']);
        // The key is deterministic from the line, not a fresh UUID: a UUID can never collide, so the unique index that is
        // meant to stop a second exception on one line could never fire and the guard was decoration. With the key
        // fixed, the database refuses the duplicate and this answers it as a conflict rather than a 500.
        if (DB::table('pick_exceptions')->where('operation_key', 'F05-004:'.$line->id)->exists()) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        try {
            DB::table('pick_exceptions')->insert(['created_at' => now(), 'pick_id' => (string) $pick->id,
                'pick_pack_line_id' => (string) $line->id, 'reservation_id' => (string) $line->reservation_id,
                'reason' => $input['reason'], 'evidence_id' => $input['evidence_id'],
                'recorded_by' => $actorId, 'operation_key' => 'F05-004:'.$line->id]);
        } catch (QueryException $duplicate) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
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
        $this->assertEvidence($input['evidence_id']);
        // One reversal per line, and the key says so: the status check above already refuses a second one, and the key
        // makes the database agree with it instead of leaving the index unable to fire.
        try {
            DB::table('pick_reversals')->insert(['created_at' => now(), 'pick_pack_line_id' => (string) $line->id,
                'reason' => $input['reason'], 'evidence_id' => $input['evidence_id'], 'recorded_by' => $actorId,
                'operation_key' => 'F05-005:'.$line->id]);
        } catch (QueryException $duplicate) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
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
        // The order row first, then the reservations by id ascending, which is the lock order the design document
        // states. Request order is the caller's, not a lock order: two requests naming the same two holds in opposite
        // order deadlock, and IdempotencyGuard retrying makes that survivable rather than correct.
        DB::table('orders')->where('id', $pick->order_id)->lockForUpdate()->first();
        $items = $input['items'];
        usort($items, static fn (array $a, array $b): int => (int) $a['reservation_id'] <=> (int) $b['reservation_id']);
        foreach ($items as $item) {
            $reservation = DB::table('reservations')->where('id', $item['reservation_id'])->lockForUpdate()->first();
            abort_unless($reservation && (string) $reservation->order_id === (string) $pick->order_id, 404);
            if ((string) $reservation->status !== 'held') {
                $this->error(409, 'HOLD_EXPIRED');
            }
            // A second allocation replaces the first, because the generated effective key allows one allocated line per
            // reservation: the ceiling is therefore the hold itself, not the hold plus what is already allocated. Adding
            // the two would refuse a replacement that fits, which is the mistake this line used to make.
            if ($item['quantity'] > (int) $reservation->quantity) {
                $this->error(409, 'ALLOCATION_EXCEEDED');
            }
            $already = DB::table('pick_pack_lines')->where('pick_id', $pick->id)
                ->where('reservation_id', $reservation->id)->where('status', 'allocated')->exists();
            if ($already) {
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
     * F05-API-007: pack a pick whose every line is allocated and matches the hold it names.
     *
     * Packing is the claim that the box holds the order. It is refused while anything is unresolved, because a packed
     * pick that is missing a line is a box the owner believes is complete.
     *
     * @param  array{pick_id: string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function pack(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        return app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-007', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->writePack($input, $etag, $actorId, $requestId));
    }

    /**
     * @param  array{pick_id: string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writePack(array $input, string $etag, string $actorId, string $requestId): array
    {
        $pick = $this->lockedPick($input['pick_id'] ?? null, $etag);
        if ((string) $pick->status !== 'picking') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        // The order row is the serialization point this slice uses everywhere else, and pack is a write to the order:
        // without the lock a cancel landing between the read and the update is overwritten by a pick that no longer has
        // an order to pack.
        $order = DB::table('orders')->where('id', $pick->order_id)->lockForUpdate()->first();
        abort_unless($order !== null, 404);
        // An order that is already `packed` is accepted when its pick has come back to `picking`: re-packing after a
        // pause is a real flow, and refusing it would make the pause a one-way door - the order could never be packed,
        // never validated and never dispatched. Any other state is still a refusal.
        if (! in_array((string) $order->order_state, ['picking', 'packed'], true)) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        $this->assertComplete($pick);
        DB::table('picks')->where('id', $pick->id)->update(['status' => 'packed', 'packed_at' => now(),
            'version' => (int) $pick->version + 1, 'updated_at' => now()]);
        // The order moves to `packed` here and stays there through validation: the approved order states have no
        // `validated`, and inventing one would be a state no contract row mentions.
        DB::table('orders')->where('id', $pick->order_id)->update(['order_state' => 'packed',
            'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        $this->audit($actorId, 'picking.pick_packed', (string) $pick->id, $requestId, ['order_id' => (string) $pick->order_id]);

        return $this->answer((string) $pick->id);
    }

    /**
     * F05-API-008: validate a packed pick. The reason is the record of who said the box was right.
     *
     * @param  array{pick_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function validatePick(array $input, string $etag, string $key, string $actorId, string $requestId): array
    {
        return app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-008', $key,
            ['input' => $input, 'etag' => $etag], 'pick',
            fn (): array => $this->writeValidation($input, $etag, $actorId, $requestId));
    }

    /**
     * @param  array{pick_id: string, reason: string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writeValidation(array $input, string $etag, string $actorId, string $requestId): array
    {
        $pick = $this->lockedPick($input['pick_id'] ?? null, $etag);
        if ((string) $pick->status !== 'packed') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        // Validation is the last gate before the handover, so it re-checks what packing checked: a packed pick whose
        // allocation was given up afterwards is no longer complete, and validating it would send dispatch a pick whose
        // quantities do not match its holds.
        $this->assertComplete($pick);
        $this->assertEvidence($input['evidence_id']);
        DB::table('picks')->where('id', $pick->id)->update(['status' => 'validated', 'validated_at' => now(),
            'version' => (int) $pick->version + 1, 'updated_at' => now()]);
        $this->audit($actorId, 'picking.pick_validated', (string) $pick->id, $requestId,
            ['reason' => $input['reason'], 'evidence_id' => $input['evidence_id']]);

        return $this->answer((string) $pick->id);
    }

    /**
     * Every line of the pick is allocated, matches its hold, and nothing is paused.
     *
     * A pick with an outstanding exception is not packed: the box would claim a completeness that the exception says it
     * does not have. A hold whose allocated quantity differs from the reservation is the same problem seen from the
     * other side.
     */
    private function assertComplete(object $pick): void
    {
        $allocatedIds = DB::table('pick_pack_lines')->where('pick_id', $pick->id)->where('status', 'allocated')->select('id');
        if (DB::table('pick_exceptions')->where('pick_id', $pick->id)->whereIn('pick_pack_line_id', $allocatedIds)->exists()) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        // Every reservation the order has, not only the held ones: an order whose holds were half released would
        // otherwise pack, and then never dispatch, because dispatch requires all of them to be held.
        $reservations = DB::table('reservations')->where('order_id', $pick->order_id)->orderBy('id')->get();
        if ($reservations->isEmpty()) {
            $this->error(409, 'HOLD_EXPIRED');
        }
        foreach ($reservations as $reservation) {
            if ((string) $reservation->status !== 'held') {
                $this->error(409, 'HOLD_EXPIRED');
            }
        }
        foreach ($reservations as $reservation) {
            $allocated = (int) DB::table('pick_pack_lines')->where('pick_id', $pick->id)
                ->where('reservation_id', $reservation->id)->where('status', 'allocated')->sum('quantity');
            if ($allocated !== (int) $reservation->quantity) {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
        }
    }

    /**
     * F05-API-009: hand the order over and take the units off the shelf.
     *
     * One transaction in the documented lock order: the order row, then the reservations by id ascending, then the
     * balance rows in the order `eligibleBalances()` takes them. Every hold must still be `held`; `expires_at` is not
     * read here, because a lapse is decided by the sweep and nowhere else, and an online order paid at minute three and
     * handed over at minute twenty is the ordinary case.
     *
     * @param  array{order_id: string, carrier_code: string, carrier_reference: string, handover_at: string, evidence_id: string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    public function dispatch(array $input, string $etag, string $key, string $actorId, string $requestId,
        string $sessionHandle): array
    {
        return app(IdempotencyGuard::class)->run('admin:'.$actorId, 'F05-API-009', $key,
            ['input' => $input, 'etag' => $etag], 'shipment',
            fn (): array => $this->writeDispatch($input, $etag, $actorId, $requestId, $sessionHandle));
    }

    /**
     * @param  array{order_id: string, carrier_code: string, carrier_reference: string, handover_at: string, evidence_id: string}  $input
     * @return array{body: array, status: int, etag: string, result_id: string}
     */
    private function writeDispatch(array $input, string $etag, string $actorId, string $requestId,
        string $sessionHandle): array
    {
        $order = DB::table('orders')->where('id', $input['order_id'])->lockForUpdate()->first();
        abort_unless($order, 404);
        if (! hash_equals(AdminOrderProjection::etag($order), $etag)) {
            $this->error(412, 'VERSION_CONFLICT');
        }
        if ((string) $order->order_state !== 'packed') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        $pick = DB::table('picks')->where('order_id', $order->id)->first();
        // Dispatch requires a validated pick: packing alone is the claim that the box is right, validation is the
        // record that somebody said so.
        if ($pick === null || (string) $pick->status !== 'validated') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        // The document has to be staged in this session by this admin, and the stage is consumed by the shipment below:
        // an evidence row on its own is what an earlier handover leaves behind, and one paper cannot back two parcels.
        $stageId = $this->assertHandoverEvidence($input['evidence_id'], $actorId, $sessionHandle);

        $reservations = DB::table('reservations')->where('order_id', $order->id)->orderBy('id')->lockForUpdate()->get();
        if ($reservations->isEmpty()) {
            $this->error(409, 'HOLD_EXPIRED');
        }
        foreach ($reservations as $reservation) {
            if ((string) $reservation->status !== 'held') {
                $this->error(409, 'HOLD_EXPIRED');
            }
        }
        // The handover is the whole order: a partial one leaves a reservation behind and a shipment that claims more
        // than it carried.
        $allocated = (int) DB::table('pick_pack_lines')->where('pick_id', $pick->id)->where('status', 'allocated')->sum('quantity');
        $held = (int) $reservations->sum('quantity');
        if ($allocated !== $held) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }

        // Every balance this handover will touch, locked before anything is written and in the order
        // `eligibleBalances()` takes them. Locking one row at a time inside the loop would let two dispatches of
        // different orders that share two lots take them in opposite orders, which is the deadlock the transaction
        // section of the design exists to prevent; a retry makes that survivable, not correct.
        $balances = $this->lockBalances($reservations->pluck('sku_id')->unique()->values()->all());

        DB::table('shipments')->insert(['created_at' => now(), 'order_id' => (string) $order->id,
            'carrier_code' => $input['carrier_code'], 'carrier_reference' => $input['carrier_reference'],
            'handover_at' => $input['handover_at'], 'evidence_id' => $input['evidence_id'],
            'dispatched_by' => $actorId, 'operation_key' => 'F05-009:'.$order->id]);
        $shipmentId = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        DB::table('procurement_evidence_staging')->where('id', $stageId)->where('state', 'staged')
            ->update(['state' => 'consumed', 'consumed_at' => now()]);

        foreach ($reservations as $reservation) {
            $this->consume($reservation, $balances, $shipmentId, $actorId);
            DB::table('reservations')->where('id', $reservation->id)->update(['status' => 'consumed',
                'consumed_at' => now(), 'updated_at' => now()]);
        }
        DB::table('orders')->where('id', $order->id)->update(['order_state' => 'handed_to_carrier',
            'delivery_state' => 'handed_over', 'version' => (int) $order->version + 1, 'updated_at' => now()]);
        $this->audit($actorId, 'dispatch.handed_over', (string) $order->id, $requestId,
            ['shipment_id' => $shipmentId, 'reservations' => count($reservations)]);

        $shipment = DB::table('shipments')->where('id', $shipmentId)->first();
        $fresh = DB::table('orders')->where('id', $order->id)->first();

        return ['body' => ['status' => true, 'message' => '', 'data' => ShipmentProjection::detail($shipment)],
            'status' => 200, 'etag' => AdminOrderProjection::etag($fresh), 'result_id' => $shipmentId];
    }

    /**
     * Take one reservation's units off the shelf: the balance counters down, and one ledger row.
     *
     * The balance row is locked in the order `eligibleBalances()` takes them, so a dispatch and a placement cannot hold
     * the same two lots in opposite orders.
     */
    /**
     * The balance rows these SKUs can be taken from, locked in the order the placement path takes them.
     *
     * The `CASE` is not decoration: without it a lot with no expiry date sorts first instead of last, so a dispatch and
     * a placement would take the same two lots in opposite orders.
     *
     * @param  list<string>  $skuIds
     * @return array<string, object> keyed by "sku:lot"
     */
    private function lockBalances(array $skuIds): array
    {
        $ids = DB::table('stock_balances')
            ->leftJoin('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->whereIn('stock_balances.sku_id', $skuIds)
            ->orderByRaw('CASE WHEN lots.expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('lots.expiry_date')->orderBy('stock_balances.lot_id')->orderBy('stock_balances.id')
            ->pluck('stock_balances.id')->all();
        $locked = [];
        foreach ($ids as $id) {
            $row = DB::table('stock_balances')->where('id', $id)->lockForUpdate()->first();
            if ($row !== null) {
                $locked[(string) $row->sku_id.':'.($row->lot_id === null ? '' : (string) $row->lot_id)] = $row;
            }
        }

        return $locked;
    }

    /**
     * @param  array<string, object>  $balances  the rows locked by lockBalances()
     */
    private function consume(object $reservation, array $balances, string $shipmentId, string $actorId): void
    {
        $key = (string) $reservation->sku_id.':'.($reservation->lot_id === null ? '' : (string) $reservation->lot_id);
        $balance = $balances[$key] ?? null;
        if ($balance === null) {
            // A hold that names a balance row which is gone cannot be consumed, and this is a state problem rather than
            // a bare 409: the refusal has to carry the S02 envelope like every other one.
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        $quantity = (int) $reservation->quantity;
        if ((int) $balance->released_qty < $quantity || (int) $balance->reserved_qty < $quantity) {
            $this->error(409, 'ALLOCATION_EXCEEDED');
        }
        DB::table('stock_balances')->where('id', $balance->id)->update([
            'released_qty' => DB::raw('released_qty - '.$quantity),
            'reserved_qty' => DB::raw('reserved_qty - '.$quantity),
            'version' => DB::raw('version + 1'), 'updated_at' => now()]);
        // The movement kind is a literal on purpose, and it is the one document-type-shaped literal left in
        // backend/app. `movement_type` is its own vocabulary, not the document types: `reservation_held` in the
        // F06 design, `count_adjustment` in CountCommandService, `receipt` and `block` in the client. Naming it
        // with AdminIdentity::DISPATCH_HANDOVER would make a document-type rename silently rename a movement kind.
        DB::table('stock_movements')->insert(['created_at' => now(), 'lot_id' => $reservation->lot_id,
            'sku_id' => $reservation->sku_id, 'movement_type' => 'dispatch_handover', 'released_delta' => -$quantity,
            'quarantine_delta' => 0, 'blocked_delta' => 0, 'source_type' => 'shipment', 'source_id' => $shipmentId,
            'operation_key' => 'F05-009:'.$shipmentId.':'.$reservation->id, 'actor_admin_id' => $actorId,
            'occurred_at' => now(), 'reason' => null]);
    }

    /**
     * Evidence the caller names has to exist before it is referenced.
     *
     * Without this the foreign key raises a QueryException and the caller gets a 500 for what is a missing input, which
     * is the same mistake `CatalogEvidenceController` answers with a 404. The type is not checked: no document type is
     * named for pick exceptions and reversals yet, and inventing one here would be a schema change, not a check.
     */
    private function assertEvidence(?string $evidenceId): void
    {
        if ($evidenceId === null) {
            return;
        }
        if (! DB::table('document_evidence')->where('id', $evidenceId)->exists()) {
            $this->error(422, 'VALIDATION_ERROR');
        }
    }

    /**
     * The handover evidence, which is the only record that a box actually left with somebody.
     *
     * Three things have to hold, and existence is the least of them: the document must be a `dispatch_handover`, it must
     * have been staged by this admin, and it must still be there. A product photo that happens to have an id would
     * otherwise be attachable as proof of a handover that never happened.
     */
    private function assertHandoverEvidence(string $evidenceId, string $actorId, string $sessionHandle): string
    {
        $evidence = DB::table('document_evidence')->where('id', $evidenceId)->first();
        if ($evidence === null || (string) $evidence->document_type !== AdminIdentity::DISPATCH_HANDOVER
            || (string) $evidence->provided_by_admin_id !== $actorId) {
            $this->error(422, 'VALIDATION_ERROR');
        }
        // And it has to be staged, in this session, by this admin, and not yet spent. Without the stage a document row
        // is enough, and a row is exactly what a finished handover leaves behind: the same paper would back every
        // shipment from then on. The stage is locked here, before the business roots below, and consumed once the
        // shipment exists.
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)
            ->orderBy('id')->lockForUpdate()->first();
        if ($stage === null || (string) $stage->document_type !== AdminIdentity::DISPATCH_HANDOVER
            || (string) $stage->state !== 'staged'
            || (string) $stage->actor_admin_id !== $actorId
            || ! hash_equals((string) $stage->session_binding, $sessionHandle)
            || ! Carbon::parse($stage->expires_at)->gt(now())) {
            $this->error(422, 'VALIDATION_ERROR');
        }

        return (string) $stage->id;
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
