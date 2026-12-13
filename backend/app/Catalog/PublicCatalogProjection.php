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

    /**
     * @param  list<array<string,mixed>>|null  $optionValues  the SKU's rows, when the
     *                                                        caller already fetched them for a whole page
     * @return array<string,mixed>
     */
    public static function sku(object $row, bool $signedIn, ?array $optionValues = null): array
    {
        return ['id' => (string) $row->id, 'sku_code' => $row->sku_code,
            'category_id' => (string) $row->category_id,
            'product_group_id' => $row->product_group_id === null ? null : (string) $row->product_group_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand, 'shade' => $row->shade, 'pack_variant' => $row->pack_variant,
            'pack_units' => $row->pack_units === null ? null : (int) $row->pack_units,
            'current_price' => $row->current_price === null ? null : (string) $row->current_price,
            'currency' => $row->currency,
            'in_stock' => self::inStock($row),
            'is_purchasable' => self::purchasable($row),
            'eligibility_status' => self::eligibility($row, $signedIn),
            'option_values' => $optionValues ?? self::optionValues((string) $row->id),
            // Media is served from the private disk under a synthetic profile, so
            // a public caller gets no image URL until that shape is decided.
            'images' => [],
        ];
    }

    /**
     * The SKU's option rows, in one query for a whole page when the caller can.
     *
     * @param  list<string>  $skuIds
     * @return array<string,list<array<string,mixed>>>
     */
    public static function optionValuesFor(array $skuIds): array
    {
        if ($skuIds === []) {
            return [];
        }
        $out = [];
        $rows = DB::table('sku_option_values')->whereIn('sku_id', $skuIds)
            ->orderBy('sort_order')->orderBy('option_code')->orderBy('id')->get();
        foreach ($rows as $row) {
            // The admin refuses a SKU past 20 axes; the public projection must not
            // quietly serve a longer list a direct write left behind.
            abort_if(isset($out[(string) $row->sku_id]) && count($out[(string) $row->sku_id]) >= 20, 503);
            $out[(string) $row->sku_id][] = ['option_code' => $row->option_code,
                'option_name_ar' => $row->option_name_ar, 'option_name_en' => $row->option_name_en,
                'value_ar' => $row->value_ar, 'value_en' => $row->value_en, 'sort_order' => (int) $row->sort_order];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    public static function optionValues(string $skuId): array
    {
        return self::optionValuesFor([$skuId])[$skuId] ?? [];
    }

    /**
     * A product, with the fields it derives from its variants.
     *
     * A product holds no price and no stock of its own, so every derived answer
     * is its published variants read together, never a second rule:
     * `is_purchasable` when at least one variant is purchasable, `in_stock` when
     * at least one purchasable variant is in stock, `eligibility_status` the most
     * permissive of those variants, `variant_count` the number of published
     * variants, and the price range over the purchasable ones.
     *
     * @param  list<array<string,mixed>>  $variants  the projected SKUs of this product
     * @return array<string,mixed>
     */
    public static function product(object $row, array $variants, bool $signedIn, bool $detail): array
    {
        $purchasable = array_values(array_filter($variants, static fn (array $variant): bool => $variant['is_purchasable']));
        $prices = array_values(array_filter(array_map(static fn (array $variant): ?string => $variant['current_price'], $purchasable),
            static fn (?string $price): bool => $price !== null));
        $order = ['eligible' => 0, 'sign_in_required' => 1, 'unknown' => 2, 'ineligible' => 3];
        $eligibility = 'ineligible';
        foreach ($variants as $variant) {
            if ($order[$variant['eligibility_status']] < $order[$eligibility]) {
                $eligibility = $variant['eligibility_status'];
            }
        }
        $out = ['id' => (string) $row->id, 'category_id' => (string) $row->category_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand,
            'in_stock' => in_array(true, array_map(static fn (array $variant): bool => $variant['is_purchasable'] && $variant['in_stock'], $variants), true),
            'is_purchasable' => $purchasable !== [],
            'eligibility_status' => $variants === [] ? 'ineligible' : $eligibility,
            'price_from' => $prices === [] ? null : min($prices),
            'price_to' => $prices === [] ? null : max($prices),
            'variant_count' => count($variants),
            'images' => []];
        if ($detail) {
            $out['variants'] = $variants;
        }

        return $out;
    }

    public static function etag(object $row): string
    {
        return '"sku-'.(int) $row->version.'-'.substr(hash('sha256', (string) $row->sku_code), 0, 8).'"';
    }

    /**
     * The purchasability rule the cart already enforces: published and priced, kept identical so a
     * visitor and a buyer never disagree.
     *
     * `seed_batch` used to be part of it, because a priced SKU would otherwise have become buyable
     * with no publication decision behind it. That decision now exists and is gated
     * (DR-F02-PUBLISH-001, F02-API-016), so the marker no longer carries the rule: leaving it in would
     * mean a product the owner created, priced, imaged and published never appears in the shop.
     */
    public static function purchasable(object $row): bool
    {
        return $row->publication_status === 'published' && $row->current_price !== null;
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
        if (! self::stockReadable($row)) {
            return 'unknown';
        }
        if (! $signedIn) {
            return 'sign_in_required';
        }

        return 'eligible';
    }

    /**
     * The same rule as SQL, for the `in_stock` filter.
     *
     * It has to be SQL because the filter decides which rows are in the page at
     * all: filtering the rows after the page is cut makes the total and the page
     * count describe different sets. The per-row method below answers the same
     * question for the projection, and the tests assert the two agree.
     */
    public static function applyInStock(object $query, bool $wanted): void
    {
        // The sum, not "a lot exists with stock": the per-row answer below is a
        // sum, and the filter must never disagree with the row it returns.
        $sql = "(skus.tracking_mode <> 'batch' AND skus.current_price IS NOT NULL)
            OR (skus.tracking_mode = 'batch' AND (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                FROM lots INNER JOIN stock_balances ON stock_balances.lot_id = lots.id
                WHERE lots.sku_id = skus.id AND lots.blocked = 0
                  AND (lots.expiry_date IS NULL OR lots.expiry_date >= ?)) > 0)";
        $today = Carbon::now('UTC')->toDateString();
        if ($wanted) {
            $query->whereRaw($sql, [$today]);

            return;
        }
        $query->whereRaw('NOT ('.$sql.')', [$today]);
    }

    /**
     * The product-level in-stock filter, in SQL and before the page is cut, so
     * `total` is the count of matching products rather than of all of them. A
     * product is in stock when it has a published, purchasable variant that is
     * in stock, which is the same predicate the row answer uses.
     */
    public static function applyProductsInStock(object $query, bool $wanted): void
    {
        $sql = "EXISTS (SELECT 1 FROM skus WHERE skus.product_group_id = products.id
            AND skus.publication_status = 'published' AND skus.seed_batch IS NOT NULL AND skus.current_price IS NOT NULL
            AND (skus.tracking_mode <> 'batch' OR (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                FROM lots INNER JOIN stock_balances ON stock_balances.lot_id = lots.id
                WHERE lots.sku_id = skus.id AND lots.blocked = 0
                  AND (lots.expiry_date IS NULL OR lots.expiry_date >= ?)) > 0))";
        $today = Carbon::now('UTC')->toDateString();
        if ($wanted) {
            $query->whereRaw($sql, [$today]);

            return;
        }
        $query->whereRaw('NOT ('.$sql.')', [$today]);
    }

    /**
     * The product's lowest purchasable price, as SQL, for ordering the grid by
     * price. It is the same rule the card shows: published, seeded, priced.
     */
    public static function priceFromSql(): string
    {
        return "(SELECT MIN(skus.current_price) FROM skus WHERE skus.product_group_id = products.id
            AND skus.publication_status = 'published' AND skus.current_price IS NOT NULL)";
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

    /**
     * A batch SKU whose lots have no balance row has a stock state nobody can
     * read: that is the one case that is genuinely `unknown` rather than a
     * yes or a no.
     */
    private static function stockReadable(object $row): bool
    {
        if ($row->tracking_mode !== 'batch') {
            return true;
        }

        return ! DB::table('lots')->where('lots.sku_id', $row->id)
            ->whereNotExists(static function ($query): void {
                $query->select(DB::raw(1))->from('stock_balances')
                    ->whereColumn('stock_balances.lot_id', 'lots.id');
            })->exists();
    }
}
