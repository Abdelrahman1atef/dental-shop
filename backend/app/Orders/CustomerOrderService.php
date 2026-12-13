<?php

namespace App\Orders;

use App\Idempotency\IdempotencyGuard;
use App\Inventory\StockReservationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F04-API-004, the buyer's own cancel, which DR-F04-CANCEL-001 rule 5 decides.
 *
 * The buyer may cancel while the payment is not verified and the order has not moved past `confirmed`,
 * and for cash on delivery only until the self-cancel window closes: cash is unverified until collection,
 * so the window is what stops a cancel after the parcel is packed. Once the money is in the shop's hands
 * the decision is the owner's alone, and his cancel records a refund owed rather than moving money.
 *
 * Cancellation is terminal. A buyer who wants the goods again places a new order, because reopening would
 * need the stock, the price assent and the payment verification re-established, and each is a fresh act.
 */
final class CustomerOrderService
{
    public function __construct(private readonly IdempotencyGuard $idempotency) {}

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    public function cancel(string $customerId, string $orderId, string $key, int $expectedVersion,
        ?string $reason, string $requestId): array
    {
        return $this->idempotency->run('customer:'.$customerId, 'F04-API-004', $key,
            ['order_id' => $orderId, 'version' => $expectedVersion, 'reason' => $reason], 'order',
            function () use ($customerId, $orderId, $expectedVersion, $reason, $requestId): array {
                $row = DB::transaction(function () use ($customerId, $orderId, $expectedVersion, $reason, $requestId): object {
                    $order = DB::table('orders')->where('id', $orderId)->where('customer_id', $customerId)
                        ->lockForUpdate()->first();
                    // Somebody else's order answers the same 404 as one that does not exist, so a cancel
                    // cannot be used to learn which ids are real.
                    abort_if($order === null, 404);
                    if ((int) $order->version !== $expectedVersion) {
                        self::refuse(412, 'VERSION_CONFLICT');
                    }
                    if (! in_array($order->order_state, ['created', 'confirmed'], true)) {
                        self::refuse(409, 'INVALID_STATE_TRANSITION');
                    }
                    // No money is settled and nothing is in dispute, so the buyer may withdraw. Two states
                    // refuse, for two different reasons. `paid` means the shop holds the money, so giving it
                    // back is the owner's decision, and the code says so. `review_required` means somebody is
                    // looking at a proof that did not add up: letting the order be withdrawn at that moment
                    // destroys the evidence of what the buyer submitted, so the state refuses and the review
                    // finishes first. `failed` and `unknown` are cancellable like `unpaid`, because neither is
                    // a settled payment.
                    if ($order->payment_state === 'paid') {
                        self::refuse(409, 'OWNER_APPROVAL_REQUIRED');
                    }
                    if ($order->payment_state === 'review_required') {
                        self::refuse(409, 'INVALID_STATE_TRANSITION');
                    }
                    // The cash window fails closed. Placement always writes `self_cancel_until`, so a null one
                    // is not "no window" but a record that is not what placement writes, and reading it as
                    // open-ended is how a missing value turns into a cancel after the parcel is packed.
                    if ($order->payment_method === 'cod'
                        && ($order->self_cancel_until === null
                            || now()->greaterThan(Carbon::parse((string) $order->self_cancel_until)))) {
                        self::refuse(409, 'CANCEL_WINDOW_CLOSED');
                    }
                    $released = app(StockReservationService::class)->release((string) $order->id);
                    DB::table('orders')->where('id', $order->id)->update([
                        'order_state' => 'cancelled',
                        'refund_state' => 'none',
                        'refund_owed_amount' => null,
                        'version' => (int) $order->version + 1,
                        'updated_at' => now(),
                    ]);
                    DB::table('audit_events')->insert([
                        'created_at' => now(), 'actor_type' => 'customer', 'actor_admin_id' => null,
                        'actor_customer_id' => $customerId, 'event_type' => 'orders.cancelled_by_customer',
                        'subject_type' => 'order', 'subject_id' => (string) $order->id,
                        'correlation_id' => $requestId === '' ? (string) Str::uuid() : $requestId,
                        'safe_metadata' => json_encode([
                            'order_number' => (string) $order->order_number,
                            'from' => (string) $order->order_state,
                            'payment_method' => (string) $order->payment_method,
                            'payment_state' => (string) $order->payment_state,
                            'refund_state' => 'none',
                            // The holds this order took go back in the same transaction as the cancel, so a
                            // cancelled order never leaves stock held for it.
                            'stock_released' => $released > 0,
                            'reason' => $reason,
                        ], JSON_THROW_ON_ERROR),
                        'occurred_at' => now(),
                    ]);

                    return DB::table('orders')->where('id', $order->id)->first();
                }, 3);

                return ['body' => ['status' => true, 'message' => '', 'data' => CustomerOrderProjection::order($row)],
                    'status' => 200, 'etag' => CustomerOrderProjection::etag($row), 'result_id' => (string) $row->id];
            });
    }

    private static function refuse(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null],
            $status)->header('Cache-Control', 'no-store'));
    }
}
