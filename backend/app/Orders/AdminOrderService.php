<?php

namespace App\Orders;

use App\Checkout\CheckoutProjection;
use App\Idempotency\IdempotencyGuard;
use App\Inventory\StockReservationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * F04-API-020 and F04-API-022, the two order commands this sequence authorizes.
 *
 * Confirming is the only exit from the state a transfer order waits in, and it is
 * what makes the order real (DR-PAY-MANUAL-001). Recording the cash is the only
 * writer of `payment_state` on a COD order (DR-PAY-COD-001), and it moves no
 * `order_state` at all: S01 line 699 has no collected state, and inventing one
 * would be a contract delta.
 *
 * Both are owner-only, audited and idempotent, and both refuse a second attempt
 * with a named code rather than replaying into a different outcome.
 */
final class AdminOrderService
{
    private const array CASH_COLLECTABLE = ['confirmed', 'picking', 'packed', 'handed_to_carrier', 'delivered'];

    public function __construct(private readonly IdempotencyGuard $idempotency) {}

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    public function confirm(string $orderId, string $adminId, string $key, string $requestId): array
    {
        return $this->idempotency->run('admin:'.$adminId, 'F04-API-020', $key, ['order_id' => $orderId], 'order',
            function () use ($orderId, $adminId, $requestId): array {
                $row = DB::transaction(function () use ($orderId, $adminId, $requestId): object {
                    $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
                    abort_if($order === null, 404);
                    if ($order->order_state !== 'created') {
                        self::refuse(409, 'INVALID_STATE_TRANSITION');
                    }
                    $now = now();
                    // Confirming a transfer order is the act of verifying the money, so the payment
                    // state says so. Without this a transfer order reads pending forever and
                    // "verified" has one key for cash and another for a transfer
                    // (DR-F04-CANCEL-001). Cash on delivery keeps unpaid: the money arrives at the door.
                    $paid = $order->payment_method === 'online' ? 'paid' : (string) $order->payment_state;
                    DB::table('orders')->where('id', $order->id)->update(['order_state' => 'confirmed',
                        'confirmed_at' => $now, 'payment_state' => $paid,
                        'version' => (int) $order->version + 1, 'updated_at' => $now]);
                    self::audit('orders.confirmed', (string) $order->id, $adminId, $requestId,
                        ['order_number' => (string) $order->order_number, 'from' => (string) $order->order_state,
                            'payment_state_from' => (string) $order->payment_state, 'payment_state_to' => $paid]);

                    return DB::table('orders')->where('id', $order->id)->first();
                }, 3);

                return self::result($row);
            });
    }

    /**
     * F04-API-012, the cancel edge DR-F04-CANCEL-001 decides.
     *
     * Free while payment is unverified, owner-only once it is verified, and in that case the order
     * records the refund it owes instead of moving money. Terminal: a cancelled order is never
     * reopened. No order holds stock today, so nothing is released and the audit says so rather than
     * implying a release that did not happen.
     *
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function cancel(string $orderId, string $adminId, string $key, string $requestId,
        int $expectedVersion, string $reason, ?string $evidenceId = null): array
    {
        return $this->idempotency->run('admin:'.$adminId, 'F04-API-012', $key,
            ['order_id' => $orderId, 'version' => $expectedVersion, 'reason' => $reason, 'evidence_id' => $evidenceId],
            'order', function () use ($orderId, $adminId, $requestId, $expectedVersion, $reason, $evidenceId): array {
                $row = DB::transaction(function () use ($orderId, $adminId, $requestId, $expectedVersion, $reason, $evidenceId): object {
                    $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
                    abort_if($order === null, 404);
                    if ((int) $order->version !== $expectedVersion) {
                        self::refuse(412, 'VERSION_CONFLICT');
                    }
                    if (! in_array($order->order_state, ['created', 'confirmed'], true)) {
                        self::refuse(409, 'INVALID_STATE_TRANSITION');
                    }
                    $now = now();
                    // Verified means the money is in the shop's hands. For a transfer order the
                    // owner's confirmation recorded that; for cash it is markCollected.
                    $verified = $order->payment_state === 'paid';
                    $refundState = $verified ? 'owed' : 'none';
                    $refundAmount = $verified ? (string) $order->grand_total : null;
                    $released = app(StockReservationService::class)->release((string) $order->id);
                    DB::table('orders')->where('id', $order->id)->update([
                        'order_state' => 'cancelled',
                        'refund_state' => $refundState,
                        'refund_owed_amount' => $refundAmount,
                        'version' => (int) $order->version + 1,
                        'updated_at' => $now,
                    ]);
                    self::audit('orders.cancelled', (string) $order->id, $adminId, $requestId, [
                        'order_number' => (string) $order->order_number,
                        'from' => (string) $order->order_state,
                        'payment_method' => (string) $order->payment_method,
                        'payment_state' => (string) $order->payment_state,
                        'refund_state' => $refundState,
                        'refund_owed_amount' => $refundAmount,
                        // The holds go back in the same transaction as the cancel, so a cancelled order
                        // never leaves stock held for it.
                        'stock_released' => $released > 0,
                        'reason' => $reason,
                        'evidence_id' => $evidenceId,
                    ]);

                    return DB::table('orders')->where('id', $order->id)->first();
                }, 3);

                return self::adminResult($row);
            });
    }

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    public function markCollected(string $orderId, string $adminId, string $key, string $requestId): array
    {
        return $this->idempotency->run('admin:'.$adminId, 'F04-API-022', $key, ['order_id' => $orderId], 'order',
            function () use ($orderId, $adminId, $requestId): array {
                $row = DB::transaction(function () use ($orderId, $adminId, $requestId): object {
                    $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
                    abort_if($order === null, 404);
                    if ($order->payment_method !== 'cod') {
                        self::refuse(409, 'NOT_CASH_ON_DELIVERY');
                    }
                    if ($order->payment_state === 'paid') {
                        self::refuse(409, 'PAYMENT_ALREADY_RECORDED');
                    }
                    if (! in_array($order->order_state, self::CASH_COLLECTABLE, true)) {
                        self::refuse(409, 'INVALID_STATE_TRANSITION');
                    }
                    $now = now();
                    DB::table('orders')->where('id', $order->id)->update(['payment_state' => 'paid',
                        'version' => (int) $order->version + 1, 'updated_at' => $now]);
                    self::audit('orders.cash_collected', (string) $order->id, $adminId, $requestId,
                        ['order_number' => (string) $order->order_number, 'from' => (string) $order->payment_state]);

                    return DB::table('orders')->where('id', $order->id)->first();
                }, 3);

                return self::result($row);
            });
    }

    /** @return array{mime:string,contents:string}|null */
    public function proof(string $orderId): ?array
    {
        $proof = DB::table('order_payment_proofs')->where('order_id', $orderId)->first();
        if ($proof === null) {
            return null;
        }
        $contents = Storage::disk('catalog_private')->get((string) $proof->storage_key);
        abort_unless(is_string($contents), 503);

        return ['mime' => (string) $proof->mime_type, 'contents' => $contents];
    }

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    private static function result(object $row): array
    {
        return ['body' => ['status' => true, 'message' => '', 'data' => CheckoutProjection::order((int) $row->id)],
            'status' => 200, 'etag' => AdminOrderProjection::etag($row), 'result_id' => (string) $row->id];
    }

    /**
     * The AdminOrder shape the cancel contract declares (S02 line 335), which differs from the
     * customer Order the other order commands answer: AdminOrder carries customer_id.
     *
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    private static function adminResult(object $row): array
    {
        return ['body' => ['status' => true, 'message' => '', 'data' => AdminOrderProjection::order($row)],
            'status' => 200, 'etag' => AdminOrderProjection::etag($row), 'result_id' => (string) $row->id];
    }

    /** @param array<string,mixed> $metadata */
    private static function audit(string $event, string $orderId, string $adminId, string $requestId,
        array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $adminId,
            'event_type' => $event, 'subject_type' => 'order', 'subject_id' => $orderId,
            'correlation_id' => $requestId === '' ? (string) Str::uuid() : $requestId,
            'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    /** @return never */
    private static function refuse(int $status, string $code): void
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code),
            'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }
}
