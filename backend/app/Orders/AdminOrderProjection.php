<?php

namespace App\Orders;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The order as the owner reads it (F04-API-010/011, the approved `AdminOrder`
 * DTO).
 *
 * `allowed_actions` is empty because the only action a buyer's order could offer
 * here, cancelling, is gated by DG-02 and therefore not offered rather than shown
 * and refused. `refund_state` is `none` because no refund path is authorized in
 * this sequence.
 */
final class AdminOrderProjection
{
    public static function order(object $row): array
    {
        $address = DB::table('order_addresses')->where('order_id', $row->id)->orderByDesc('revision')->first();
        $lines = DB::table('order_lines')->where('order_id', $row->id)
            ->where('revision', (int) $row->current_revision)->orderBy('id')->get();

        return [
            'id' => (string) $row->id,
            'order_number' => (string) $row->order_number,
            'customer_id' => (string) $row->customer_id,
            'order_state' => (string) $row->order_state,
            'payment_method' => (string) $row->payment_method,
            'payment_option' => $row->payment_option_code === null ? null : (string) $row->payment_option_code,
            'confirmed_at' => self::moment($row->confirmed_at),
            'self_cancel_until' => self::moment($row->self_cancel_until),
            'subtotal' => (string) $row->subtotal,
            'discount_total' => (string) $row->discount_total,
            'tax_total' => self::money($row->tax_total),
            'delivery_fee' => self::money($row->delivery_fee),
            'grand_total' => (string) $row->grand_total,
            'currency' => (string) $row->currency,
            'current_revision' => (int) $row->current_revision,
            'version' => (int) $row->version,
            'created_at' => self::moment($row->created_at),
            'payment_state' => (string) $row->payment_state,
            'delivery_state' => (string) $row->delivery_state,
            'refund_state' => 'none',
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
            'address' => $address === null ? null : [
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

    public static function etag(object $row): string
    {
        return '"order-'.$row->id.'-v'.(int) $row->version.'"';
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
