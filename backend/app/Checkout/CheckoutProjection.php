<?php

namespace App\Checkout;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The order as the buyer reads it back (the approved `Order` DTO).
 *
 * `refund_state` is the debt the order carries: `owed` once the owner cancels an order whose money
 * he had already verified, and `none` otherwise (DR-F04-CANCEL-001). `allowed_actions` is empty
 * because the only transition the buyer
 * could be offered, cancelling, is gated by DG-02 and therefore not offered
 * rather than shown and refused.
 */
final class CheckoutProjection
{
    public static function order(int $orderId): array
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        $address = DB::table('order_addresses')->where('order_id', $orderId)->orderByDesc('revision')->first();
        $lines = DB::table('order_lines')->where('order_id', $orderId)
            ->where('revision', (int) $order->current_revision)->orderBy('id')->get();

        return [
            'id' => (string) $order->id,
            'order_number' => (string) $order->order_number,
            'order_state' => (string) $order->order_state,
            'payment_method' => (string) $order->payment_method,
            'payment_option' => $order->payment_option_code === null ? null : (string) $order->payment_option_code,
            'confirmed_at' => self::moment($order->confirmed_at),
            'self_cancel_until' => self::moment($order->self_cancel_until),
            'subtotal' => (string) $order->subtotal,
            'discount_total' => (string) $order->discount_total,
            'tax_total' => self::money($order->tax_total),
            'delivery_fee' => self::money($order->delivery_fee),
            'grand_total' => (string) $order->grand_total,
            'currency' => (string) $order->currency,
            'current_revision' => (int) $order->current_revision,
            'version' => (int) $order->version,
            'created_at' => self::moment($order->created_at),
            'payment_state' => (string) $order->payment_state,
            'delivery_state' => (string) $order->delivery_state,
            // The amount owed is the order's grand_total while the state is `owed`, so the DTO
            // shape the contract approved does not change to carry a second number.
            'refund_state' => (string) ($order->refund_state ?? 'none'),
            'allowed_actions' => [],
            'items' => $lines->map(static fn (object $line): array => [
                'line_key' => (string) $line->line_key,
                'revision' => (int) $line->revision,
                'sku_id' => (string) $line->sku_id,
                'sku_code_snapshot' => (string) $line->sku_code_snapshot,
                'name_ar_snapshot' => (string) $line->name_ar_snapshot,
                'name_en_snapshot' => (string) $line->name_en_snapshot,
                'pack_snapshot' => (string) $line->pack_snapshot,
                'quantity' => (int) $line->quantity,
                'unit_price' => (string) $line->unit_price,
                'discount_amount' => (string) $line->discount_amount,
                'tax_amount' => self::money($line->tax_amount),
                'line_total' => (string) $line->line_total,
            ])->all(),
            'address' => [
                'recipient_name' => (string) $address->recipient_name,
                'mobile' => (string) $address->mobile,
                'street_details' => (string) $address->street_details,
                'region_code' => (string) $address->region_code,
                'region_label' => $address->region_label === null ? null : (string) $address->region_label,
                'delivery_notes' => $address->delivery_notes === null ? null : (string) $address->delivery_notes,
                'revision' => (int) $address->revision,
            ],
        ];
    }

    public static function proof(int $proofId): array
    {
        $proof = DB::table('order_payment_proofs')->where('id', $proofId)->first();

        return ['id' => (string) $proof->id, 'order_id' => (string) $proof->order_id,
            'mime_type' => (string) $proof->mime_type, 'byte_size' => (int) $proof->byte_size,
            'sha256' => (string) $proof->sha256, 'original_name' => $proof->original_name === null ? null : (string) $proof->original_name,
            'uploaded_at' => self::moment($proof->created_at)];
    }

    private static function moment(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function money(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
