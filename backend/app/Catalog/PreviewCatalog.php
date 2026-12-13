<?php

namespace App\Catalog;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The synthetic preview catalogue.
 *
 * A fresh preview database holds the identity tables and the settings the
 * migrations seed, and nothing else, so a signed-in owner sees an empty shop.
 * This fills it with a small dental consumables catalogue he can look at and
 * edit, and it exists to show every case a screen has to handle: a product with
 * sizes, one with colours, one with both, and one with neither.
 *
 * Every SKU is published, priced in EGP and carries `seed_batch`, which is what
 * makes it purchasable rather than bypassing that rule. The items are demo data,
 * not his product line: he replaces them from the admin surface. Running it
 * twice adds nothing.
 */
final class PreviewCatalog
{
    public const SEED_BATCH = 'preview-catalogue-1';

    private const CATEGORY = ['ar' => 'مستلزمات طب الأسنان', 'en' => 'Dental consumables'];

    /**
     * Products with options. Each axis multiplies into one SKU per combination,
     * which is the shape the storefront product page has to let a buyer choose.
     *
     * @var list<array{code: string, ar: string, en: string, brand: string|null, pack: string,
     *      axes: list<array{code: string, ar: string, en: string, values: list<array{ar: string, en: string, price: string}>}>}>
     */
    private const PRODUCTS = [
        ['code' => 'GLV-NIT', 'ar' => 'جوانتي نيتريل', 'en' => 'Nitrile gloves', 'brand' => 'SafeTouch',
            'pack' => 'علبة 100 / box of 100',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => 'صغير', 'en' => 'S', 'price' => '175.00'],
                ['ar' => 'وسط', 'en' => 'M', 'price' => '185.00'],
                ['ar' => 'كبير', 'en' => 'L', 'price' => '195.00'],
            ]]]],
        ['code' => 'CMP-A', 'ar' => 'كومبوزيت حشو ضوء', 'en' => 'Light-cure composite', 'brand' => 'Nanopix',
            'pack' => 'سرنجة 4 جم / 4 g syringe',
            'axes' => [['code' => 'colour', 'ar' => 'اللون', 'en' => 'Colour', 'values' => [
                ['ar' => 'A2', 'en' => 'A2', 'price' => '420.00'],
                ['ar' => 'A3', 'en' => 'A3', 'price' => '420.00'],
                ['ar' => 'A3.5', 'en' => 'A3.5', 'price' => '435.00'],
            ]]]],
        ['code' => 'MSK-SUR', 'ar' => 'كمامة طبية', 'en' => 'Surgical mask', 'brand' => null,
            'pack' => 'علبة 50 / box of 50',
            'axes' => [
                ['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                    ['ar' => 'كبير', 'en' => 'Adult', 'price' => '95.00'],
                    ['ar' => 'صغير', 'en' => 'Child', 'price' => '90.00'],
                ]],
                ['code' => 'colour', 'ar' => 'اللون', 'en' => 'Colour', 'values' => [
                    ['ar' => 'أزرق', 'en' => 'Blue', 'price' => '0.00'],
                    ['ar' => 'وردي', 'en' => 'Pink', 'price' => '0.00'],
                ]],
            ]],
        ['code' => 'ALG-NOR', 'ar' => 'ألجينات طبع', 'en' => 'Alginate impression material', 'brand' => 'NOR',
            'pack' => 'كيس 500 جم / 500 g bag', 'price' => '260.00', 'axes' => []],
    ];

    /**
     * @return array{categories: int, products: int, skus: int, existing: int}
     */
    public function seed(): array
    {
        $now = now();
        $created = ['categories' => 0, 'products' => 0, 'skus' => 0, 'existing' => 0];

        DB::transaction(function () use ($now, &$created): void {
            $categoryId = DB::table('categories')->whereNull('parent_id')
                ->where('name_en', self::CATEGORY['en'])->value('id');
            if ($categoryId === null) {
                $categoryId = DB::table('categories')->insertGetId(['parent_id' => null,
                    'name_ar' => self::CATEGORY['ar'], 'name_en' => self::CATEGORY['en'],
                    'regulatory_class' => null, 'active' => true, 'version' => 1,
                    'created_at' => $now, 'updated_at' => $now]);
                $created['categories']++;
            }

            foreach (self::PRODUCTS as $spec) {
                $productId = DB::table('products')->where('category_id', $categoryId)
                    ->where('name_en', $spec['en'])->value('id');
                if ($productId === null) {
                    $productId = DB::table('products')->insertGetId(['category_id' => $categoryId,
                        'name_ar' => $spec['ar'], 'name_en' => $spec['en'], 'description_ar' => null,
                        'description_en' => null, 'brand' => $spec['brand'], 'version' => 1,
                        'created_at' => $now, 'updated_at' => $now]);
                    $created['products']++;
                }

                foreach ($this->combinations($spec) as $combination) {
                    $skuCode = $spec['code'].'-'.implode('-', array_map(
                        static fn (array $value): string => strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $value['en'])), $combination));
                    if (DB::table('skus')->where('sku_code', $skuCode)->exists()) {
                        $created['existing']++;

                        continue;
                    }
                    $skuId = DB::table('skus')->insertGetId(['sku_code' => $skuCode,
                        'public_id' => (string) Str::ulid(), 'category_id' => $categoryId,
                        'product_group_id' => $productId,
                        'name_ar' => $spec['ar'].($combination === [] ? '' : ' - '.implode(' / ', array_column($combination, 'ar'))),
                        'name_en' => $spec['en'].($combination === [] ? '' : ' - '.implode(' / ', array_column($combination, 'en'))),
                        'description_ar' => null, 'description_en' => null, 'brand' => $spec['brand'], 'shade' => null,
                        'pack_variant' => $spec['pack'], 'pack_units' => null,
                        // Untracked on purpose: these are demo items, and a batch-tracked
                        // one would demand expiry data nobody has.
                        'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
                        'low_stock_threshold' => null, 'near_expiry_days' => null,
                        'publication_status' => 'published', 'current_price' => $this->price($spec, $combination),
                        'currency' => 'EGP', 'version' => 1, 'seed_batch' => self::SEED_BATCH,
                        'created_at' => $now, 'updated_at' => $now]);
                    foreach ($combination as $index => $value) {
                        DB::table('sku_option_values')->insert(['sku_id' => $skuId,
                            'option_code' => $spec['axes'][$index]['code'],
                            'option_name_ar' => $spec['axes'][$index]['ar'],
                            'option_name_en' => $spec['axes'][$index]['en'],
                            'value_ar' => $value['ar'], 'value_en' => $value['en'], 'sort_order' => $index,
                            'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
                    }
                    $created['skus']++;
                }
            }
        }, 3);

        return $created;
    }

    /**
     * One entry per combination, each entry carrying one value per axis in axis
     * order. A product with no axes yields a single empty combination, which is
     * how a product with no options is expressed.
     *
     * @param  array{axes: list<array{values: list<array{ar: string, en: string, price: string}>}>}  $spec
     * @return list<list<array{ar: string, en: string, price: string}>>
     */
    private function combinations(array $spec): array
    {
        $out = [[]];
        foreach ($spec['axes'] as $axis) {
            $next = [];
            foreach ($out as $prefix) {
                foreach ($axis['values'] as $value) {
                    $next[] = [...$prefix, $value];
                }
            }
            $out = $next;
        }

        return $out;
    }

    /**
     * The combination's price: the last axis that carries one wins, and an axis
     * with 0.00 has no price of its own, which is how a colour reads here (it
     * changes what you get, not what it costs). A product with no options takes
     * its own price.
     *
     * @param  array{price?: string, axes: list<array{values: list<array{ar: string, en: string, price: string}>}>}  $spec
     * @param  list<array{ar: string, en: string, price: string}>  $combination
     */
    private function price(array $spec, array $combination): string
    {
        if ($combination === []) {
            if (! isset($spec['price'])) {
                throw new \LogicException('The seeded product '.$spec['code'].' carries no price of its own.');
            }

            return $spec['price'];
        }
        $cents = null;
        foreach ($combination as $value) {
            $own = (int) round(((float) $value['price']) * 100);
            if ($own > 0) {
                $cents = $own;
            }
        }
        // A combination with no price of its own used to fall back to 0.00, which made a
        // published, purchasable row that reads EGP 0.00 in the shop. A spec mistake now stops
        // the seed instead of putting a free box of gloves on the shelf.
        if ($cents === null) {
            throw new \LogicException('The seeded combination of '.$spec['code'].' carries no price on any axis.');
        }

        return number_format($cents / 100, 2, '.', '');
    }
}
