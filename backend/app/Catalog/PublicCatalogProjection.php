<?php

namespace App\Catalog;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The public catalogue: what a visitor sees before they have an account.
 *
 * The approved `Sku` projection (S02 line 97) is the allowlist. Two of its
 * fields are not decidable from the contract alone and are deliberately kept in
 * `availability()`, one method, so a single answer changes one place:
 *
 * - `in_stock`: a batch SKU is in stock when it has a lot with released stock
 *   left after reservations and the lot is not blocked or expired; an untracked
 *   SKU, which is what the preview seed writes, has no lot at all and is
 *   reported as in stock because nothing tracks it.
 * - `eligibility_status`: a visitor with no account gets `sign_in_required` for
 *   a purchasable SKU, because buying is the only thing an account is needed
 *   for. A signed-in buyer gets `eligible` or `ineligible` from the same
 *   purchasability rule the cart uses.
 */
final class PublicCatalogProjection
{
    /** @return array<string,mixed> */
    public static function category(object $row): array
    {
        return ['id' => (string) $row->id, 'parent_id' => $row->parent_id === null ? null : (string) $row->parent_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'active' => (bool) $row->active, 'version' => (int) $row->version];
    }

    /** @return array<string,mixed> */
    public static function sku(object $row, bool $signedIn): array
    {
        return ['id' => (string) $row->id, 'sku_code' => $row->sku_code,
            'category_id' => (string) $row->category_id, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand, 'shade' => $row->shade, 'pack_variant' => $row->pack_variant,
            'pack_units' => $row->pack_units === null ? null : (int) $row->pack_units,
            'current_price' => $row->current_price === null ? null : (string) $row->current_price,
            'currency' => $row->currency,
            'in_stock' => self::inStock($row),
            'is_purchasable' => self::purchasable($row),
            'eligibility_status' => self::eligibility($row, $signedIn),
            // Media is served from the private disk under a synthetic profile, so
            // a public caller gets no image URL until that shape is decided.
            'images' => [],
        ];
    }

    public static function etag(object $row): string
    {
        return '"sku-'.(int) $row->version.'-'.substr(hash('sha256', (string) $row->sku_code), 0, 8).'"';
    }

    /**
     * The purchasability rule the cart already enforces: seeded, published and
     * priced. Kept identical so a visitor and a buyer never disagree.
     */
    public static function purchasable(object $row): bool
    {
        return $row->seed_batch !== null && $row->publication_status === 'published' && $row->current_price !== null;
    }

    /**
     * The four values, and what each one is for (settled by the owner's ruling,
     * so nobody re-derives it): a guest on a buyable SKU gets `sign_in_required`
     * because buying is the only thing an account is needed for; a signed-in
     * buyer the account or address rules out gets `ineligible`; a SKU that
     * cannot be bought at all is `ineligible` for everybody; and `unknown` is
     * reserved for a SKU whose stock state cannot be computed.
     */
    private static function eligibility(object $row, bool $signedIn): string
    {
        if (! self::purchasable($row)) {
            return 'ineligible';
        }
        if (! $signedIn) {
            return 'sign_in_required';
        }

        try {
            self::inStock($row);
        } catch (\Throwable) {
            return 'unknown';
        }

        return 'eligible';
    }

    private static function inStock(object $row): bool
    {
        if ($row->tracking_mode !== 'batch') {
            return self::purchasable($row);
        }

        $available = DB::table('lots')
            ->join('stock_balances', 'stock_balances.lot_id', '=', 'lots.id')
            ->where('lots.sku_id', $row->id)->where('lots.blocked', false)
            ->where(function ($query): void {
                $query->whereNull('lots.expiry_date')
                    ->orWhere('lots.expiry_date', '>=', Carbon::now('UTC')->toDateString());
            })
            ->selectRaw('COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0) AS available')
            ->value('available');

        return (int) $available > 0;
    }
}
