<?php

namespace App\Orders;

use App\Inventory\StockReservationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The sweep that lets a hold lapse, and the three conditions that decide whether it may.
 *
 * A window that has passed is not an expired hold. DR-F06-DEPLETION-001 (added at review, 2026-12-13) says the sweep
 * releases only when the window has passed, nothing is paid and nothing claims to be, and no verification is pending.
 * A transfer claim waiting for the owner's word is not an expired hold: releasing it would put back on sale an item the
 * buyer has already paid for while nobody has looked at the claim yet. Anything pending therefore holds, and the order
 * is left exactly as it was: still awaiting payment, still cancellable, and nothing is said to the buyer, because
 * nothing has changed for them.
 */
final class ExpiredHoldRelease
{
    public function __construct(private readonly StockReservationService $reservations) {}

    /**
     * @return array{released:int,held:int}
     */
    public function run(?Carbon $now = null): array
    {
        $moment = $now ?? Carbon::now();
        $orderIds = DB::table('reservations')->where('status', StockReservationService::HELD)
            ->whereNotNull('expires_at')->where('expires_at', '<=', $moment)
            ->distinct()->orderBy('order_id')->pluck('order_id');
        $released = 0;
        $held = 0;
        foreach ($orderIds as $orderId) {
            // The decision is taken under the same lock the proof upload takes on the order row, because that row is
            // the serialization point both paths share. Reading the payment state outside the transaction would let a
            // proof commit between the read and the release, which is the one order the decision names as harmful: the
            // sweep would give back stock the buyer has already paid for.
            $outcome = DB::transaction(function () use ($orderId, $moment): string {
                $order = DB::table('orders')->where('id', (string) $orderId)->lockForUpdate()->first();
                if ($order === null) {
                    return 'skipped';
                }
                if (! $this->mayRelease((string) $order->id, (string) $order->payment_state)) {
                    return 'held';
                }
                $count = $this->reservations->release((string) $order->id);
                if ($count === 0) {
                    // A buyer cancel or another sweep got there first: nothing was released here, so nothing is counted.
                    return 'skipped';
                }
                DB::table('audit_events')->insert([
                    'created_at' => $moment, 'actor_type' => 'system', 'actor_admin_id' => null,
                    'actor_customer_id' => null, 'event_type' => 'orders.hold_expired',
                    'subject_type' => 'order', 'subject_id' => (string) $order->id,
                    'correlation_id' => (string) Str::uuid(),
                    'safe_metadata' => json_encode([
                        'order_number' => (string) $order->order_number,
                        'code' => 'HOLD_EXPIRED',
                        'payment_state' => (string) $order->payment_state,
                        'released_reservations' => $count,
                        // The order is untouched on purpose: the buyer has not paid, and it is still theirs to cancel.
                        'order_state' => (string) $order->order_state,
                    ], JSON_THROW_ON_ERROR),
                    'occurred_at' => $moment]);

                return 'released';
            }, 3);
            if ($outcome === 'released') {
                $released++;
            } elseif ($outcome === 'held') {
                $held++;
            }
        }

        return ['released' => $released, 'held' => $held];
    }

    /** Nothing paid, nothing claiming to be, nothing awaiting a decision. */
    private function mayRelease(string $orderId, string $paymentState): bool
    {
        if ($paymentState !== 'unpaid') {
            return false;
        }

        return ! DB::table('order_payment_proofs')->where('order_id', $orderId)->exists();
    }
}
