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
 * edit: every item is published, priced in EGP, and carries `seed_batch`, which
 * is what makes a SKU purchasable rather than bypassing that rule.
 *
 * The items are demo data, not his product line: they are ordinary consumables,
 * and he replaces them from the admin surface. Running it twice adds nothing.
 */
final class PreviewCatalog
{
    public const SEED_BATCH = 'preview-catalogue-1';

    private const CATEGORY = ['ar' => 'مستلزمات طب الأسنان', 'en' => 'Dental consumables'];

    /**
     * @var list<array{code: string, ar: string, en: string, pack: string, price: string}>
     */
    private const ITEMS = [
        ['code' => 'GLV-NIT-M', 'ar' => 'جوانتي نيتريل مقاس M', 'en' => 'Nitrile gloves, medium',
            'pack' => 'علبة 100 / box of 100', 'price' => '185.00'],
        ['code' => 'GLV-NIT-L', 'ar' => 'جوانتي نيتريل مقاس L', 'en' => 'Nitrile gloves, large',
            'pack' => 'علبة 100 / box of 100', 'price' => '185.00'],
        ['code' => 'MSK-SUR-3', 'ar' => 'كمامة طبية ثلاث طبقات', 'en' => 'Three-ply surgical mask',
            'pack' => 'علبة 50 / box of 50', 'price' => '95.00'],
        ['code' => 'CMP-A2-4G', 'ar' => 'كومبوزيت حشو ضوء A2', 'en' => 'Light-cure composite A2',
            'pack' => 'سرنجة 4 جم / 4 g syringe', 'price' => '420.00'],
        ['code' => 'ETC-35', 'ar' => 'محلول تخدير أرتيكايين', 'en' => 'Articaine anaesthetic',
            'pack' => 'علبة 50 كارتريدج / box of 50 cartridges', 'price' => '780.00'],
        ['code' => 'ALG-NOR-500', 'ar' => 'ألجينات طبع', 'en' => 'Alginate impression material',
            'pack' => 'كيس 500 جم / 500 g bag', 'price' => '260.00'],
        ['code' => 'BUR-DIA-010', 'ar' => 'سنب ألماس 010', 'en' => 'Diamond bur 010',
            'pack' => 'علبة 10 / pack of 10', 'price' => '310.00'],
        ['code' => 'COT-ROLL', 'ar' => 'لفائف قطن', 'en' => 'Cotton rolls',
            'pack' => 'كيس 1000 / bag of 1000', 'price' => '140.00'],
        ['code' => 'BIB-2PLY', 'ar' => 'مرايل ورقية للعميل', 'en' => 'Patient bibs',
            'pack' => 'علبة 500 / box of 500', 'price' => '220.00'],
        ['code' => 'TRL-IMP-M', 'ar' => 'قوالب طبع مقاس M', 'en' => 'Impression trays, medium',
            'pack' => 'علبة 10 / pack of 10', 'price' => '175.00'],
    ];

    /**
     * @return array{categories: int, skus: int, existing: int}
     */
    public function seed(): array
    {
        $now = now();
        $created = ['categories' => 0, 'skus' => 0, 'existing' => 0];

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

            foreach (self::ITEMS as $item) {
                if (DB::table('skus')->where('sku_code', $item['code'])->exists()) {
                    $created['existing']++;

                    continue;
                }
                DB::table('skus')->insert(['sku_code' => $item['code'], 'public_id' => (string) Str::ulid(),
                    'category_id' => $categoryId, 'name_ar' => $item['ar'], 'name_en' => $item['en'],
                    'description_ar' => null, 'description_en' => null, 'brand' => null, 'shade' => null,
                    'pack_variant' => $item['pack'], 'pack_units' => null,
                    // Untracked on purpose: these are demo items, and a batch-tracked
                    // one would demand expiry data nobody has.
                    'tracking_mode' => 'untracked', 'expiry_required' => false, 'min_remaining_days' => null,
                    'low_stock_threshold' => null, 'near_expiry_days' => null,
                    'publication_status' => 'published', 'current_price' => $item['price'], 'currency' => 'EGP',
                    'version' => 1, 'seed_batch' => self::SEED_BATCH,
                    'created_at' => $now, 'updated_at' => $now]);
                $created['skus']++;
            }
        }, 3);

        return $created;
    }
}
