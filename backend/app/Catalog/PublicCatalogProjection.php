<?php

namespace App\Catalog;

use App\Inventory\LotShelfLife;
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
    public static function sku(object $row, bool $signedIn, ?array $optionValues = null,
        ?array $images = null): array
    {
        return ['id' => (string) $row->id, 'sku_code' => $row->sku_code,
            'category_id' => (string) $row->category_id,
            'product_group_id' => $row->product_group_id === null ? null : (string) $row->product_group_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand, 'shade' => $row->shade, 'pack_variant' => $row->pack_variant,
            'pack_units' => $row->pack_units === null ? null : (int) $row->pack_units,
            'current_price' => $row->current_price === null ? null : (string) $row->current_price,
            'compare_at_price' => self::compareAt($row->current_price, $row->compare_at_price),
            'currency' => $row->currency,
            'in_stock' => self::inStock($row),
            'is_purchasable' => self::purchasable($row),
            'eligibility_status' => self::eligibility($row, $signedIn),
            'option_values' => $optionValues ?? self::optionValues((string) $row->id),
            'images' => $images ?? self::imagesFor([(string) $row->id])[(string) $row->id] ?? [],
        ];
    }

    private static function compareAt(?string $price, ?string $compareAt): ?string
    {
        return $price !== null && $compareAt !== null && bccomp($compareAt, $price, 2) > 0 ? $compareAt : null;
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
    public static function product(object $row, array $variants, bool $signedIn, bool $detail,
        ?array $images = null): array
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
            'compare_at_price' => count($variants) === 1 ? $variants[0]['compare_at_price'] : null,
            'variant_count' => count($variants),
            'pack_variants' => self::packVariants($variants),
            'images' => $images ?? self::productImagesFor([(string) $row->id])[(string) $row->id] ?? []];
        if ($detail) {
            $out['variants'] = $variants;
        }

        return $out;
    }

    /**
     * The pack lines of a product's published variants, in variant order, each the bilingual string
     * the seed stores ("علبة 100 / box of 100").
     *
     * A list rather than one string, because a product group is exactly the case where the packs
     * differ: a dental buyer compares box-of-100 against box-of-50 before price, and printing one
     * variant's pack for the whole group would be a claim about the others that nothing supports.
     *
     * @param  list<array<string,mixed>>  $variants
     * @return list<string>
     */
    private static function packVariants(array $variants): array
    {
        $out = [];
        foreach ($variants as $variant) {
            $pack = $variant['pack_variant'] ?? null;
            if (is_string($pack) && $pack !== '' && ! in_array($pack, $out, true)) {
                $out[] = $pack;
            }
        }

        return $out;
    }

    /**
     * The images of a set of SKUs, lowest sort_order first, so the first entry of a list is the one a
     * grid shows. There is no primary flag and no reorder: the order the owner set is the order, and
     * a second field saying "this one is first" would be a second thing to keep in step.
     *
     * The URL is built here rather than stored. The client loads two forms, an absolute http(s) URL or a
     * path rooted at the site, and drops a picture whose source is anything else rather than failing the
     * page, so a storage key or a scheme-relative path would leave that product with no picture and no
     * error to show for it. The form is asserted here and in the test so the drop stays a last resort.
     *
     * @param  list<string>  $skuIds
     * @return array<string,list<array<string,mixed>>>
     */
    public static function imagesFor(array $skuIds): array
    {
        $out = array_fill_keys($skuIds, []);
        if ($skuIds === []) {
            return $out;
        }
        $rows = DB::table('sku_media')->whereIn('sku_id', $skuIds)->whereNull('unlinked_at')
            ->orderBy('sort_order')->orderBy('id')->get();

        return self::group($rows, $out);
    }

    /**
     * The images of every published variant of a set of products, in one query for the page.
     *
     * @param  list<string>  $productIds
     * @return array<string,list<array<string,mixed>>>
     */
    public static function productImagesFor(array $productIds): array
    {
        $out = array_fill_keys($productIds, []);
        if ($productIds === []) {
            return $out;
        }
        $rows = DB::table('sku_media')
            ->join('skus', 'skus.id', '=', 'sku_media.sku_id')
            ->whereIn('skus.product_group_id', $productIds)
            ->where('skus.publication_status', 'published')
            ->whereNull('sku_media.unlinked_at')
            ->orderBy('sku_media.sort_order')->orderBy('skus.id')->orderBy('sku_media.id')
            ->get(['sku_media.*', 'skus.product_group_id as product_id']);

        return self::group($rows, $out, 'product_id');
    }

    /**
     * @param  iterable<object>  $rows
     * @param  array<string,list<array<string,mixed>>>  $out
     * @return array<string,list<array<string,mixed>>>
     */
    private static function group(iterable $rows, array $out, string $key = 'sku_id'): array
    {
        foreach ($rows as $row) {
            $owner = (string) $row->{$key};
            if (! array_key_exists($owner, $out)) {
                continue;
            }
            $out[$owner][] = ['id' => (string) $row->id, 'alt_ar' => $row->alt_ar, 'alt_en' => $row->alt_en,
                'sort_order' => (int) $row->sort_order,
                'url' => '/api/v1/catalog/skus/'.(string) $row->sku_id.'/images/'.$row->id];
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
        $sql = "(skus.tracking_mode <> 'batch' AND skus.current_price IS NOT NULL
                AND (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                    FROM stock_balances WHERE stock_balances.sku_id = skus.id
                      AND stock_balances.lot_id IS NULL) > 0)
            OR (skus.tracking_mode = 'batch' AND (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                FROM lots INNER JOIN stock_balances ON stock_balances.lot_id = lots.id
                WHERE lots.sku_id = skus.id AND lots.blocked = 0
                  AND ".LotShelfLife::sql().') > 0)';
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
            AND skus.publication_status = 'published' AND skus.current_price IS NOT NULL
            AND ((skus.tracking_mode <> 'batch' AND (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                    FROM stock_balances WHERE stock_balances.sku_id = skus.id
                      AND stock_balances.lot_id IS NULL) > 0)
                OR (skus.tracking_mode = 'batch' AND (SELECT COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0)
                    FROM lots INNER JOIN stock_balances ON stock_balances.lot_id = lots.id
                    WHERE lots.sku_id = skus.id AND lots.blocked = 0
                      AND ".LotShelfLife::sql().') > 0)))';
        $today = Carbon::now('UTC')->toDateString();
        if ($wanted) {
            $query->whereRaw($sql, [$today]);

            return;
        }
        $query->whereRaw('NOT ('.$sql.')', [$today]);
    }

    /**
     * The product's lowest purchasable price, as SQL, for ordering the grid by
     * price. It is the same rule the card shows: published and priced.
     */
    public static function priceFromSql(): string
    {
        return "(SELECT MIN(skus.current_price) FROM skus WHERE skus.product_group_id = products.id
            AND skus.publication_status = 'published' AND skus.current_price IS NOT NULL)";
    }

    /**
     * The same stock answer `sku()` publishes, for a caller that holds the SKU row and
     * needs only this: a screen that shows whether a picked item can be sold must not
     * re-derive "in stock" from columns, because there is no such column and a second
     * derivation would drift from this one.
     */
    public static function inStockFor(object $row): bool
    {
        return self::inStock($row);
    }

    private static function inStock(object $row): bool
    {
        if ($row->tracking_mode !== 'batch') {
            // An untracked SKU's stock is its one aggregate balance row, with no lot: the same row receiving fills and
            // the reservation path reads. A price alone is not stock, and saying otherwise offers what the shop cannot
            // hand over, which the placement then refuses.
            if (! self::purchasable($row)) {
                return false;
            }
            $available = DB::table('stock_balances')->where('sku_id', $row->id)->whereNull('lot_id')
                ->selectRaw('COALESCE(SUM(stock_balances.released_qty - stock_balances.reserved_qty), 0) AS available')
                ->value('available');

            return (int) $available > 0;
        }

        $available = DB::table('lots')
            ->join('stock_balances', 'stock_balances.lot_id', '=', 'lots.id')
            ->join('skus', 'skus.id', '=', 'lots.sku_id')
            ->where('lots.sku_id', $row->id)->where('lots.blocked', false)
            ->whereRaw(LotShelfLife::sql(), [Carbon::now('UTC')->toDateString()])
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
