<?php

namespace App\Orders;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The order as the owner reads it (F04-API-010/011, the approved `AdminOrder`
 * DTO).
 *
 * `allowed_actions` offers the cancel the owner may take now: the order is in a state a cancel
 * leaves (`created` or `confirmed`), which is the same predicate the command enforces, so the
 * projection cannot promise an action the command would refuse (DR-F04-CANCEL-001).
 * `refund_state` is the recorded refund debt, not a computed guess; the amount it owes is the order's
 * grand_total, which is why the DTO carries the state and not a second number.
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
            // The amount owed is the order's grand_total while the state is `owed`, so the DTO
            // shape the contract approved does not change to carry a second number.
            'refund_state' => (string) ($row->refund_state ?? 'none'),
            'allowed_actions' => in_array((string) $row->order_state, ['created', 'confirmed'], true)
                ? ['cancel'] : [],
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

    /**
     * The detail read: the same order the list shows, plus the holds it is standing on.
     *
     * `F05-API-003` names a reservation per line, and nothing else the console can read carries a reservation id,
     * so a picking screen without this field could describe a pick and never start one. It is detail-only: the list
     * projection is untouched, so a page of orders costs the queries it cost before.
     *
     * What a reservation id exposes to a caller who holds the order read and nothing else: which lot the order's
     * hold sits on, how many units of it, and whether the hold is still held. It exposes no cost, no supplier, no
     * price and no other order - the lot id is the only identifier that is not already in the order's own lines, and
     * a lot carries no money. The field cannot widen the projection: it is added here, after the authorization the
     * controller already applies, and an order with no holds carries an empty array rather than a missing key, so a
     * reader never has to tell "no holds" from "not loaded".
     */
    public static function detail(object $row): array
    {
        $holds = DB::table('reservations')->where('order_id', $row->id)->orderBy('id')->get();
        // The pick, because dispatch needs to know more than the order's own state: an order is `packed` from the pack
        // move, and F05-API-009 refuses until its pick is `validated`. Without this the screen could only infer the
        // pick's state from the order's and offer a handover the server would refuse. Additive, and detail-only: the
        // list projection is untouched, and an order with no pick carries null rather than a missing key.
        $pick = DB::table('picks')->where('order_id', $row->id)->first();

        return self::order($row) + ['reservations' => $holds->map(static fn (object $hold): array => [
            'id' => (string) $hold->id,
            'order_line_id' => (string) $hold->order_line_id,
            'sku_id' => (string) $hold->sku_id,
            'lot_id' => $hold->lot_id === null ? null : (string) $hold->lot_id,
            'quantity' => (int) $hold->quantity,
            'status' => (string) $hold->status,
            'expires_at' => self::moment($hold->expires_at),
        ])->all(),
            'pick' => $pick === null ? null : ['id' => (string) $pick->id, 'status' => (string) $pick->status]];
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
