<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;

/**
 * The customer-facing storefront text: the payment options he filled in, and
 * the refund policy.
 *
 * An option that needs a destination and has none is absent rather than shown
 * broken, and a disabled option is absent too. Nothing here is computed: the
 * customer reads his words back.
 */
final class StorefrontTextProjection
{
    /** How long the public read may be cached, and therefore how long a change takes to appear. */
    public const PUBLIC_CACHE_SECONDS = 60;

    /**
     * The admin document for one locale: what is stored, beside what a blank field will render.
     *
     * The stored values come back with nulls where nothing is stored rather than resolved, so an empty field
     * never looks like a saved value on his screen; `defaults` is what the shop will show until he writes
     * something, and `public_cache_seconds` is how long a change takes to appear, because he will save a
     * title, look at the shop, see the old one, and conclude it did not save.
     */
    public static function admin(string $locale = 'ar'): array
    {
        return [
            'payment_options' => DB::table('payment_options')->orderBy('sort_order')->orderBy('id')->get()
                ->map(static fn (object $row): array => self::option($row, true))->all(),
            'refund_policy' => self::refund(),
            'content' => self::stored($locale),
            'defaults' => StorefrontContentDefaults::for($locale),
            'public_cache_seconds' => self::PUBLIC_CACHE_SECONDS,
        ];
    }

    public static function customer(string $locale = 'ar'): array
    {
        $options = DB::table('payment_options')->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')->get();

        return [
            'payment_options' => $options->filter(static fn (object $row): bool => ! $row->requires_destination
                    || ($row->destination !== null && $row->destination !== ''))
                ->map(static fn (object $row): array => self::option($row, false))->values()->all(),
            'refund_policy' => self::refund()['body'],
            'content' => self::resolved($locale),
        ];
    }

    /**
     * The tag covers the whole document, both locales included, so a write anywhere refuses a stale tag
     * rather than letting two screens overwrite each other's blocks.
     */
    public static function etag(): string
    {
        return '"sf-'.substr(hash('sha256', json_encode(self::document(), JSON_THROW_ON_ERROR)), 0, 16).'"';
    }

    /** @return array{hero:array,trust:list<array>,topbar:array,footer:array} */
    private static function stored(string $locale): array
    {
        $row = DB::table('storefront_content')->where('locale', $locale)->first();
        $items = DB::table('storefront_content_trust_items')->where('locale', $locale)
            ->orderBy('sort_order')->get()
            ->map(static fn (object $item): array => ['title' => (string) $item->title,
                'subtitle' => (string) $item->subtitle])->all();

        return [
            'hero' => ['title' => self::orNull($row?->hero_title), 'subtitle' => self::orNull($row?->hero_subtitle),
                'cta_label' => self::orNull($row?->hero_cta_label)],
            'trust' => $items === [] ? null : $items,
            'topbar' => ['phone' => self::orNull($row?->topbar_phone), 'hours' => self::orNull($row?->topbar_hours),
                'notice' => self::orNull($row?->topbar_notice)],
            'footer' => ['note' => self::orNull($row?->footer_note)],
        ];
    }

    /**
     * The public answer, resolved field by field: a stored value wins, an empty one falls back to the
     * built-in default, because an empty hero is a state the shop cannot be in.
     *
     * @return array{hero:array,trust:list<array>,topbar:array,footer:array}
     */
    private static function resolved(string $locale): array
    {
        $stored = self::stored($locale);
        $defaults = StorefrontContentDefaults::for($locale);

        return [
            'hero' => self::fill($stored['hero'], $defaults['hero']),
            'trust' => $stored['trust'] ?? $defaults['trust'],
            'topbar' => self::fill($stored['topbar'], $defaults['topbar']),
            'footer' => self::fill($stored['footer'], $defaults['footer']),
        ];
    }

    /** @param array<string,?string> $stored @param array<string,string> $defaults */
    private static function fill(array $stored, array $defaults): array
    {
        $out = [];
        foreach ($defaults as $key => $fallback) {
            $out[$key] = $stored[$key] ?? $fallback;
        }

        return $out;
    }

    /** @return array<string,mixed> */
    private static function document(): array
    {
        return ['payment_options' => DB::table('payment_options')->orderBy('sort_order')->orderBy('id')->get()->all(),
            'refund_policy' => self::refund(),
            'content' => ['ar' => self::stored('ar'), 'en' => self::stored('en')]];
    }

    private static function orNull(?string $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function option(object $row, bool $admin): array
    {
        $out = ['code' => $row->code, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'destination' => $row->destination, 'instructions' => $row->instructions];
        if ($admin) {
            $out += ['requires_destination' => (bool) $row->requires_destination, 'is_enabled' => (bool) $row->is_enabled,
                'sort_order' => (int) $row->sort_order, 'version' => (int) $row->version];
        }

        return $out;
    }

    private static function refund(): array
    {
        $row = DB::table('storefront_texts')->where('key', 'refund_policy')->first();

        return ['body' => $row === null ? '' : (string) $row->body, 'version' => $row === null ? 0 : (int) $row->version];
    }
}
