<?php

namespace App\Catalog;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The synthetic preview catalogue.
 *
 * A fresh preview database holds the identity tables and the settings the migrations seed, and nothing else, so
 * a signed-in owner sees an empty shop. This fills it with a dental supplies catalogue he can look at and edit,
 * across the categories the trade actually buys in, and it exists to show every case a screen has to handle: a
 * product with sizes, one with colours, one with both, one with neither, one with a single image and one with a
 * gallery.
 *
 * Every SKU is published, priced in EGP and carries `seed_batch`, which is what makes it purchasable rather than
 * bypassing that rule. The items are demo data, not his product line: he replaces them from the admin surface,
 * and the prices are demo values rather than quotes. Running it twice adds nothing, images included.
 *
 * The pictures are drawn by the seed rather than shipped: see PreviewProductImage for why a placeholder is the
 * honest answer to a product nobody has photographed.
 */
final class PreviewCatalog
{
    public const SEED_BATCH = 'preview-catalogue-1';

    /**
     * What an untracked seeded SKU starts with on the shelf: demo stock, for the demo catalogue.
     *
     * This is not a stock path and it is not supported. Real stock arrives through receiving, which writes the same
     * aggregate row (`stock_balances.lot_id` NULL) and adds to it. This constant exists only so a fresh preview has a
     * shop the owner can actually buy from instead of an empty one, and it is filled once, only where no balance row
     * exists, so a level the owner changed is never reset by a later seed run.
     *
     * It is meant to be removed, and removing it is a decision for the owner, not a cleanup for whoever gets here
     * next: the reason it is still here is that the preview would otherwise show every untracked product as out of
     * stock. Removing it means seeding a goods receipt instead, so the demo catalogue's stock arrives the way a real
     * one does. Decided by the agent on 2026-12-13 under the owner's standing instruction to settle business and
     * product questions itself, and recorded in the pull request that added receiving's aggregate row.
     */
    private const SEED_STOCK = 500;

    /** The categories the seed opens, keyed by the short name each product spec uses. */
    private const CATEGORIES = [
        'consumables' => ['ar' => 'مستلزمات طب الأسنان', 'en' => 'Dental consumables'],
        'restorative' => ['ar' => 'مواد الحشو والترميم', 'en' => 'Restorative materials'],
        'endo' => ['ar' => 'علاج جذور الأسنان', 'en' => 'Endodontics'],
        'impression' => ['ar' => 'مواد الطبع والتجبيس', 'en' => 'Impression materials'],
        'infection' => ['ar' => 'مكافحة العدوى', 'en' => 'Infection control'],
        'anesthesia' => ['ar' => 'التخدير', 'en' => 'Anesthesia'],
        'ortho' => ['ar' => 'تقويم الأسنان', 'en' => 'Orthodontics'],
        'instruments' => ['ar' => 'الأدوات والسنابل', 'en' => 'Instruments and burs'],
    ];

    /**
     * The catalogue, one entry per product. Each axis multiplies into one SKU per combination, which is the
     * shape the storefront product page has to let a buyer choose; a product with no axes is a single SKU at
     * its own `price`. `images` is how many placeholder pictures the first SKU of the product gets, so the
     * product page has a gallery case as well as a single-picture case.
     *
     * @var list<array{code: string, cat: string, ar: string, en: string, brand: string|null, pack: string,
     *      price?: string, images?: int,
     *      axes: list<array{code: string, ar: string, en: string, values: list<array{ar: string, en: string, price: string}>}>}>
     */
    private const PRODUCTS = [
        ['code' => 'GLV-NIT', 'cat' => 'consumables', 'ar' => 'جوانتي نيتريل', 'en' => 'Nitrile gloves',
            'brand' => 'SafeTouch', 'pack' => 'علبة 100 / box of 100', 'images' => 2,
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => 'صغير', 'en' => 'S', 'price' => '175.00'],
                ['ar' => 'وسط', 'en' => 'M', 'price' => '185.00'],
                ['ar' => 'كبير', 'en' => 'L', 'price' => '195.00'],
            ]]]],
        ['code' => 'CMP-A', 'cat' => 'consumables', 'ar' => 'كومبوزيت حشو ضوء', 'en' => 'Light-cure composite',
            'brand' => 'Nanopix', 'pack' => 'سرنجة 4 جم / 4 g syringe',
            'axes' => [['code' => 'colour', 'ar' => 'اللون', 'en' => 'Colour', 'values' => [
                ['ar' => 'A2', 'en' => 'A2', 'price' => '420.00'],
                ['ar' => 'A3', 'en' => 'A3', 'price' => '420.00'],
                ['ar' => 'A3.5', 'en' => 'A3.5', 'price' => '435.00'],
            ]]]],
        ['code' => 'MSK-SUR', 'cat' => 'consumables', 'ar' => 'كمامة طبية', 'en' => 'Surgical mask',
            'brand' => null, 'pack' => 'علبة 50 / box of 50',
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
        ['code' => 'ALG-NOR', 'cat' => 'consumables', 'ar' => 'ألجينات طبع', 'en' => 'Alginate impression material',
            'brand' => 'NOR', 'pack' => 'كيس 500 جم / 500 g bag', 'price' => '260.00', 'axes' => []],
        ['code' => 'COT-ROL', 'cat' => 'consumables', 'ar' => 'مناديل قطن', 'en' => 'Cotton rolls',
            'brand' => null, 'pack' => 'علبة 2000 / box of 2000', 'price' => '130.00', 'axes' => []],
        ['code' => 'BIB-2PLY', 'cat' => 'consumables', 'ar' => 'بيب مريض', 'en' => 'Patient bibs',
            'brand' => null, 'pack' => 'علبة 500 / box of 500', 'price' => '240.00', 'axes' => []],
        ['code' => 'SUC-TIP', 'cat' => 'consumables', 'ar' => 'أطراف شفط', 'en' => 'Suction tips',
            'brand' => null, 'pack' => 'كيس 100 / bag of 100', 'price' => '115.00', 'axes' => []],
        ['code' => 'BND-5', 'cat' => 'restorative', 'ar' => 'مادة ربط', 'en' => 'Bonding agent',
            'brand' => 'AdheSE', 'pack' => 'سرنجة 5 مل / 5 ml syringe', 'price' => '340.00', 'axes' => []],
        ['code' => 'ETC-37', 'cat' => 'restorative', 'ar' => 'حمض إيتش', 'en' => 'Etching gel 37%',
            'brand' => null, 'pack' => 'سرنجة 5 مل / 5 ml syringe', 'price' => '190.00', 'axes' => []],
        ['code' => 'GI-REST', 'cat' => 'restorative', 'ar' => 'حشو زجاجي أيونومر', 'en' => 'Glass ionomer restorative',
            'brand' => null, 'pack' => 'علبة مسحوق وسائل / powder and liquid kit',
            'axes' => [['code' => 'colour', 'ar' => 'اللون', 'en' => 'Colour', 'values' => [
                ['ar' => 'A2', 'en' => 'A2', 'price' => '285.00'],
                ['ar' => 'A3', 'en' => 'A3', 'price' => '285.00'],
            ]]]],
        ['code' => 'FLW-CMP', 'cat' => 'restorative', 'ar' => 'كومبوزيت سائل', 'en' => 'Flowable composite',
            'brand' => 'Nanopix', 'pack' => 'سرنجة 2 جم / 2 g syringe',
            'axes' => [['code' => 'colour', 'ar' => 'اللون', 'en' => 'Colour', 'values' => [
                ['ar' => 'A1', 'en' => 'A1', 'price' => '395.00'],
                ['ar' => 'A2', 'en' => 'A2', 'price' => '395.00'],
                ['ar' => 'A3', 'en' => 'A3', 'price' => '410.00'],
            ]]]],
        ['code' => 'PPR-PTS', 'cat' => 'endo', 'ar' => 'أقماع ورقية', 'en' => 'Paper points',
            'brand' => null, 'pack' => 'علبة 200 / box of 200',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => '15', 'en' => '15', 'price' => '120.00'],
                ['ar' => '20', 'en' => '20', 'price' => '120.00'],
                ['ar' => '25', 'en' => '25', 'price' => '120.00'],
                ['ar' => '30', 'en' => '30', 'price' => '125.00'],
            ]]]],
        ['code' => 'ROT-FIL', 'cat' => 'endo', 'ar' => 'ملفات عصب', 'en' => 'Rotary files',
            'brand' => null, 'pack' => 'علبة 6 / pack of 6',
            'axes' => [['code' => 'size', 'ar' => 'الطول', 'en' => 'Length', 'values' => [
                ['ar' => '21 مم', 'en' => '21mm', 'price' => '640.00'],
                ['ar' => '25 مم', 'en' => '25mm', 'price' => '640.00'],
                ['ar' => '31 مم', 'en' => '31mm', 'price' => '665.00'],
            ]]]],
        ['code' => 'SEAL-RS', 'cat' => 'endo', 'ar' => 'سيلر عصب', 'en' => 'Resin sealer',
            'brand' => null, 'pack' => 'أنبوبة 2 جم / 2 g tube', 'price' => '720.00', 'axes' => []],
        ['code' => 'NAOCL-5', 'cat' => 'endo', 'ar' => 'هيبوكلوريت صوديوم 5%', 'en' => 'Sodium hypochlorite 5%',
            'brand' => null, 'pack' => 'زجاجة 1 لتر / 1 L bottle', 'price' => '95.00', 'axes' => []],
        ['code' => 'GP-PTS', 'cat' => 'endo', 'ar' => 'أقماع جوتا بيركا', 'en' => 'Gutta-percha points',
            'brand' => null, 'pack' => 'علبة 120 / box of 120',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => '15', 'en' => '15', 'price' => '145.00'],
                ['ar' => '20', 'en' => '20', 'price' => '145.00'],
                ['ar' => '25', 'en' => '25', 'price' => '150.00'],
                ['ar' => '40', 'en' => '40', 'price' => '160.00'],
            ]]]],
        ['code' => 'SIL-ADD', 'cat' => 'impression', 'ar' => 'سيليكون طبع', 'en' => 'Addition silicone',
            'brand' => null, 'pack' => 'علبة 2 خرطوشة / two cartridges',
            'axes' => [['code' => 'type', 'ar' => 'النوع', 'en' => 'Type', 'values' => [
                ['ar' => 'لايت', 'en' => 'Light', 'price' => '780.00'],
                ['ar' => 'ميديم', 'en' => 'Medium', 'price' => '760.00'],
                ['ar' => 'هيفي', 'en' => 'Heavy', 'price' => '745.00'],
            ]]]],
        ['code' => 'STN-3', 'cat' => 'impression', 'ar' => 'حجر جبس', 'en' => 'Dental stone type III',
            'brand' => null, 'pack' => 'كيس 3 كجم / 3 kg bag', 'price' => '310.00', 'axes' => []],
        ['code' => 'RET-CRD', 'cat' => 'impression', 'ar' => 'خيط تراجع لثة', 'en' => 'Retraction cord',
            'brand' => null, 'pack' => 'علبة / bottle',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => '000', 'en' => '000', 'price' => '210.00'],
                ['ar' => '00', 'en' => '00', 'price' => '210.00'],
                ['ar' => '0', 'en' => '0', 'price' => '215.00'],
            ]]]],
        ['code' => 'GLV-STR', 'cat' => 'infection', 'ar' => 'جوانتي معقم', 'en' => 'Sterile gloves',
            'brand' => 'SafeTouch', 'pack' => 'علبة 50 زوج / 50 pairs',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => '6.5', 'en' => '6.5', 'price' => '240.00'],
                ['ar' => '7', 'en' => '7', 'price' => '240.00'],
                ['ar' => '7.5', 'en' => '7.5', 'price' => '250.00'],
                ['ar' => '8', 'en' => '8', 'price' => '250.00'],
            ]]]],
        ['code' => 'DISP-SRF', 'cat' => 'infection', 'ar' => 'مطهر أسطح', 'en' => 'Surface disinfectant',
            'brand' => null, 'pack' => 'زجاجة 1 لتر / 1 L bottle', 'price' => '285.00', 'axes' => []],
        ['code' => 'SHRP-BOX', 'cat' => 'infection', 'ar' => 'حاوية أدوات حادة', 'en' => 'Sharps container 5L',
            'brand' => null, 'pack' => 'كرتونة 10 / carton of 10', 'price' => '390.00', 'axes' => []],
        ['code' => 'LIDO-2', 'cat' => 'anesthesia', 'ar' => 'أمبولات ليدوكايين 2%', 'en' => 'Lidocaine 2% cartridges',
            'brand' => null, 'pack' => 'علبة 50 أمبول / box of 50', 'price' => '340.00', 'axes' => []],
        ['code' => 'NDL-27', 'cat' => 'anesthesia', 'ar' => 'إبر تخدير 27G', 'en' => 'Dental needles 27G',
            'brand' => null, 'pack' => 'علبة 100 / box of 100',
            'axes' => [['code' => 'size', 'ar' => 'الطول', 'en' => 'Length', 'values' => [
                ['ar' => 'طويل', 'en' => 'Long', 'price' => '145.00'],
                ['ar' => 'قصير', 'en' => 'Short', 'price' => '145.00'],
            ]]]],
        ['code' => 'BRK-MBT', 'cat' => 'ortho', 'ar' => 'أقفال تقويم MBT', 'en' => 'Metal brackets MBT',
            'brand' => null, 'pack' => 'طقم 20 / set of 20',
            'axes' => [['code' => 'size', 'ar' => 'الفتحة', 'en' => 'Slot', 'values' => [
                ['ar' => '018', 'en' => '018', 'price' => '540.00'],
                ['ar' => '022', 'en' => '022', 'price' => '540.00'],
            ]]]],
        ['code' => 'WIR-NIT', 'cat' => 'ortho', 'ar' => 'سلك تقويم نيتي', 'en' => 'Niti archwire',
            'brand' => null, 'pack' => 'علبة 10 / pack of 10',
            'axes' => [['code' => 'size', 'ar' => 'المقاس', 'en' => 'Size', 'values' => [
                ['ar' => '016', 'en' => '016', 'price' => '190.00'],
                ['ar' => '018', 'en' => '018', 'price' => '190.00'],
                ['ar' => '020', 'en' => '020', 'price' => '195.00'],
            ]]]],
        ['code' => 'BR-DIA', 'cat' => 'instruments', 'ar' => 'سنابل ماس', 'en' => 'Diamond burs',
            'brand' => null, 'pack' => 'علبة 5 / pack of 5',
            'axes' => [['code' => 'type', 'ar' => 'النوع', 'en' => 'Grit', 'values' => [
                ['ar' => 'ناعم', 'en' => 'Fine', 'price' => '260.00'],
                ['ar' => 'خشن', 'en' => 'Coarse', 'price' => '260.00'],
            ]]]],
        ['code' => 'MIR-4', 'cat' => 'instruments', 'ar' => 'مرايا فم', 'en' => 'Mouth mirrors No.4',
            'brand' => null, 'pack' => 'علبة 12 / box of 12', 'price' => '145.00', 'axes' => []],
    ];

    /**
     * @return array{categories: int, products: int, skus: int, images: int, existing: int}
     */
    public function seed(): array
    {
        // The same guard every other preview tool uses, called here as well so the seed cannot write demo stock into a
        // shop nobody marked synthetic, whatever calls it next. It refuses anything but the isolated test database on
        // loopback or the dedicated owner-preview database, and it runs before a single row is written.
        app(AdminIdentity::class)->ensureReachable();
        $now = now();
        $created = ['categories' => 0, 'products' => 0, 'skus' => 0, 'images' => 0, 'stock_rows' => 0, 'existing' => 0];
        $categories = [];

        DB::transaction(function () use ($now, &$created, &$categories): void {
            foreach (self::CATEGORIES as $key => $names) {
                $categoryId = DB::table('categories')->whereNull('parent_id')
                    ->where('name_en', $names['en'])->value('id');
                if ($categoryId === null) {
                    $categoryId = DB::table('categories')->insertGetId(['parent_id' => null,
                        'name_ar' => $names['ar'], 'name_en' => $names['en'],
                        'regulatory_class' => null, 'active' => true, 'version' => 1,
                        'created_at' => $now, 'updated_at' => $now]);
                    $created['categories']++;
                }
                $categories[$key] = $categoryId;
            }

            foreach (self::PRODUCTS as $spec) {
                $categoryId = $categories[$spec['cat']];
                $productId = DB::table('products')->where('category_id', $categoryId)
                    ->where('name_en', $spec['en'])->value('id');
                if ($productId === null) {
                    $productId = DB::table('products')->insertGetId(['category_id' => $categoryId,
                        'name_ar' => $spec['ar'], 'name_en' => $spec['en'], 'description_ar' => null,
                        'description_en' => null, 'brand' => $spec['brand'], 'version' => 1,
                        'created_at' => $now, 'updated_at' => $now]);
                    $created['products']++;
                }

                foreach ($this->combinations($spec) as $index => $combination) {
                    $skuCode = $spec['code'].'-'.implode('-', array_map(
                        static fn (array $value): string => strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $value['en'])), $combination));
                    $skuId = DB::table('skus')->where('sku_code', $skuCode)->value('id');
                    if ($skuId === null) {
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
                        foreach ($combination as $axis => $value) {
                            DB::table('sku_option_values')->insert(['sku_id' => $skuId,
                                'option_code' => $spec['axes'][$axis]['code'],
                                'option_name_ar' => $spec['axes'][$axis]['ar'],
                                'option_name_en' => $spec['axes'][$axis]['en'],
                                'value_ar' => $value['ar'], 'value_en' => $value['en'], 'sort_order' => $axis,
                                'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
                        }
                        $created['skus']++;
                    } else {
                        $created['existing']++;
                    }
                    // Only the first variant carries the pictures: the product page collects the images of
                    // every published variant, so one variant with a gallery is enough to show the case, and
                    // sixty copies of the same card would only make the seed slower.
                    if ($index === 0) {
                        $this->attachImages((string) $skuId, $skuCode, $spec, $created, $now);
                    }
                    $this->ensureAggregateStock((string) $skuId, $created, $now);
                }
            }
        }, 3);

        return $created;
    }

    /**
     * The stock row an untracked SKU needs before anything can be reserved against it.
     *
     * A tracked SKU's stock arrives through receiving, as lots; this only fills the untracked case, and only when the
     * SKU has no balance row at all, so a level the owner changed by hand is never reset by a later seed run. It is
     * demo data, not a second stock path: once a real delivery arrives, receiving adds to the same row.
     *
     * @param  array{categories: int, products: int, skus: int, images: int, stock_rows: int, existing: int}  $created
     */
    private function ensureAggregateStock(string $skuId, array &$created, mixed $now): void
    {
        $tracking = DB::table('skus')->where('id', $skuId)->value('tracking_mode');
        if ($tracking !== 'untracked') {
            return;
        }
        if (DB::table('stock_balances')->where('sku_id', $skuId)->exists()) {
            return;
        }
        DB::table('stock_balances')->insert(['created_at' => $now, 'updated_at' => $now, 'sku_id' => $skuId,
            'lot_id' => null, 'released_qty' => self::SEED_STOCK, 'quarantine_qty' => 0, 'blocked_qty' => 0,
            'reserved_qty' => 0, 'version' => 1]);
        $created['stock_rows']++;
    }

    /**
     * The pictures a seeded SKU gets, unless it already has one of its own.
     *
     * A SKU that has ever carried an image is left alone, linked or unlinked: if the owner replaced the
     * placeholder, or deliberately removed it, the seed is not entitled to put it back on the next run.
     *
     * @param  array{code: string, images?: int}  $spec
     * @param  array{categories: int, products: int, skus: int, images: int, existing: int}  $created
     */
    private function attachImages(string $skuId, string $skuCode, array $spec, array &$created, mixed $now): void
    {
        if (DB::table('sku_media')->where('sku_id', $skuId)->exists()) {
            return;
        }
        $storage = app(CatalogPrivateStorage::class);
        $image = new PreviewProductImage;
        for ($order = 0; $order < ($spec['images'] ?? 1); $order++) {
            $label = $order === 0 ? $skuCode : $skuCode.' '.($order + 1);
            $bytes = $image->png($label);
            $lease = $storage->store('media', new PreparedCatalogFile(
                contents: $bytes, sha256: hash('sha256', $bytes), mimeType: 'image/png',
                extension: 'png', byteSize: (string) strlen($bytes), originalName: null,
            ));
            try {
                DB::table('sku_media')->insert(['created_at' => $now, 'updated_at' => $now,
                    'sku_id' => $skuId, 'storage_key' => $lease->key,
                    'alt_ar' => 'صورة توضيحية مؤقتة للمنتج', 'alt_en' => 'Placeholder image for this product',
                    'sort_order' => $order, 'unlinked_at' => null]);
                $created['images']++;
            } finally {
                $storage->release($lease);
            }
        }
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
     * A combination with no price at all used to fall back to 0.00, which put a
     * published, purchasable row on the shelf reading EGP 0.00. A spec mistake now
     * stops the seed instead of selling something for nothing.
     *
     * @param  array{code: string, price?: string, axes: list<array{values: list<array{ar: string, en: string, price: string}>}>}  $spec
     * @param  list<array{ar: string, en: string, price: string}>  $combination
     */
    private function price(array $spec, array $combination): string
    {
        if ($combination === []) {
            if (! isset($spec['price'])) {
                throw new RuntimeException('The seeded product '.$spec['code'].' carries no price of its own.');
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
        if ($cents === null) {
            throw new RuntimeException('The seeded combination of '.$spec['code'].' carries no price on any axis.');
        }

        return number_format($cents / 100, 2, '.', '');
    }
}
