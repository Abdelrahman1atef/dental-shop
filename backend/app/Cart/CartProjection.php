<?php

namespace App\Cart;

use Illuminate\Support\Facades\DB;

/**
 * The cart as the buyer sees it (F03-API-001 to 004).
 *
 * A line is purchasable only when the SKU came from the seed, is published and
 * carries a price, which is the rule the design states: reading it any looser
 * would let any priced SKU become buyable with no publication decision.
 *
 * `requires_assent` is BR-011 and FR-ORD-007: the price the buyer saw is kept in
 * `last_seen_unit_price`, and when the current price differs the line says so
 * until the buyer assents to the new one.
 */
final class CartProjection
{
    public static function cart(?object $cart): ?array
    {
        if ($cart === null) {
            return null;
        }
        $lines = DB::table('cart_lines')->where('cart_id', $cart->id)->orderBy('id')->get();
        $skus = DB::table('skus')->whereIn('id', $lines->pluck('sku_id')->all())->get()->keyBy('id');
        $items = $lines->map(static function (object $line) use ($skus): array {
            $sku = $skus->get($line->sku_id);
            $current = $sku === null || $sku->current_price === null ? null : (string) $sku->current_price;
            $seen = $line->last_seen_unit_price === null ? null : (string) $line->last_seen_unit_price;
            $purchasable = $sku !== null && $sku->seed_batch !== null
                && $sku->publication_status === 'published' && $current !== null;
            $changed = $purchasable && $seen !== null && $current !== $seen;

            return ['sku_id' => (string) $line->sku_id, 'quantity' => (int) $line->quantity,
                'unit_price' => $current, 'last_seen_unit_price' => $seen,
                'line_total' => $current === null ? null : self::money($current, (int) $line->quantity),
                'is_purchasable' => $purchasable && ! $changed,
                'requires_assent' => $changed,
                'issues' => self::issues($sku, $purchasable, $changed)];
        })->all();

        return ['id' => (string) $cart->id, 'version' => (int) $cart->version, 'items' => $items,
            'subtotal' => self::subtotal($items)];
    }

    public static function etag(object $cart): string
    {
        return '"v'.(int) $cart->version.'-cart"';
    }

    /** @param list<array<string,mixed>> $items */
    private static function subtotal(array $items): ?string
    {
        $cents = 0;
        foreach ($items as $item) {
            if ($item['line_total'] === null || ! $item['is_purchasable']) {
                return null;
            }
            $cents += self::cents($item['line_total']);
        }

        // Integer cents all the way out: no total is ever routed through a float.
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function money(string $price, int $quantity): string
    {
        $cents = self::cents($price) * $quantity;

        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    private static function issues(?object $sku, bool $purchasable, bool $changed): array
    {
        if ($sku === null) {
            return ['SKU_NOT_FOUND'];
        }
        if ($sku->seed_batch === null) {
            return ['SKU_NOT_SEEDED'];
        }
        if ($sku->publication_status !== 'published') {
            return ['SKU_NOT_PUBLISHED'];
        }
        if ($sku->current_price === null) {
            return ['SKU_UNPRICED'];
        }

        return $changed ? ['PRICE_CHANGED'] : [];
    }
}
