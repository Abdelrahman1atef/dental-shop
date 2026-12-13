<?php

namespace App\Settings;

/**
 * The copy a storefront shows when he has not written his own.
 *
 * This is the only hardcoded storefront copy in the system, and it lives here rather than in the client so
 * that changing it is a code change and not a design change. The public read falls back to it field by
 * field, because an empty hero is a state the shop cannot be in, and the admin read shows it beside the
 * empty field so nothing is substituted where he is looking.
 */
final class StorefrontContentDefaults
{
    /** @return array{hero:array,trust:list<array>,topbar:array,footer:array} */
    public static function for(string $locale): array
    {
        return $locale === 'en' ? self::english() : self::arabic();
    }

    /** @return array{hero:array,trust:list<array>,topbar:array,footer:array} */
    private static function arabic(): array
    {
        return [
            'hero' => ['title' => 'كل مستلزمات العيادة في مكان واحد',
                'subtitle' => 'منتجات أسنان مختارة، بأسعار واضحة، وتوصيل داخل مصر.',
                'cta_label' => 'تسوق الآن'],
            'trust' => [
                ['title' => 'منتجات أصلية', 'subtitle' => 'من موردين معتمدين'],
                ['title' => 'دفع عند الاستلام', 'subtitle' => 'أو تحويل بنكي'],
                ['title' => 'توصيل سريع', 'subtitle' => 'داخل القاهرة والدقهلية'],
            ],
            'topbar' => ['phone' => '', 'hours' => 'من السبت إلى الخميس، ١٠ ص إلى ٦ م',
                'notice' => 'الدفع عند الاستلام متاح'],
            'footer' => ['note' => 'متجر مستلزمات طب الأسنان.'],
        ];
    }

    /** @return array{hero:array,trust:list<array>,topbar:array,footer:array} */
    private static function english(): array
    {
        return [
            'hero' => ['title' => 'Every clinic supply in one place',
                'subtitle' => 'Selected dental products, clear prices, delivery inside Egypt.',
                'cta_label' => 'Shop now'],
            'trust' => [
                ['title' => 'Original products', 'subtitle' => 'From approved suppliers'],
                ['title' => 'Cash on delivery', 'subtitle' => 'Or a bank transfer'],
                ['title' => 'Fast delivery', 'subtitle' => 'Inside Cairo and Dakahlia'],
            ],
            'topbar' => ['phone' => '', 'hours' => 'Saturday to Thursday, 10am to 6pm',
                'notice' => 'Cash on delivery is available'],
            'footer' => ['note' => 'Dental supplies store.'],
        ];
    }
}
