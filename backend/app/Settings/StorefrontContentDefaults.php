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
            // The three lines the approved design puts in the band, copied from the storefront's own
            // HomePage rather than retyped, so the default and the page that falls back to it cannot drift.
            'hero' => ['title' => 'كل ما تحتاجه العيادة، بالكود وبالعبوة، في طلب واحد',
                'subtitle' => 'اطلب بالكود أو من الكتالوج. الأسعار للعبوة.',
                'cta_label' => 'تصفّح المتجر'],
            'trust' => [
                ['title' => 'منتجات أصلية', 'subtitle' => 'من موردين معتمدين'],
                ['title' => 'دفع عند الاستلام', 'subtitle' => 'أو تحويل بنكي'],
                ['title' => 'توصيل سريع', 'subtitle' => 'داخل القاهرة والدقهلية'],
            ],
            'topbar' => ['phone' => '', 'hours' => 'من السبت إلى الخميس، ١٠ ص إلى ٦ م',
                'notice' => 'الدفع عند الاستلام متاح'],
            // No address until the shop gives one: an empty value is left out of the page
            // rather than shown as a blank line, and a placeholder would be a fact we invented.
            'footer' => ['note' => 'متجر مستلزمات طب الأسنان.', 'address' => ''],
        ];
    }

    /** @return array{hero:array,trust:list<array>,topbar:array,footer:array} */
    private static function english(): array
    {
        return [
            'hero' => ['title' => 'Everything the clinic uses, by the code and by the box, in one order',
                'subtitle' => 'Order by the code off the box or browse the catalogue. Prices are per pack.',
                'cta_label' => 'Browse the catalogue'],
            'trust' => [
                ['title' => 'Original products', 'subtitle' => 'From approved suppliers'],
                ['title' => 'Cash on delivery', 'subtitle' => 'Or a bank transfer'],
                ['title' => 'Fast delivery', 'subtitle' => 'Inside Cairo and Dakahlia'],
            ],
            'topbar' => ['phone' => '', 'hours' => 'Saturday to Thursday, 10am to 6pm',
                'notice' => 'Cash on delivery is available'],
            'footer' => ['note' => 'Dental supplies store.', 'address' => ''],
        ];
    }
}
