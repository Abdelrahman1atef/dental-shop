<?php

namespace App\Settings;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PublicCatalogProjection;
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
            'popular' => self::popular(),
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
            'footer' => ['note' => self::orNull($row?->footer_note),
                'address' => self::orNull($row?->footer_address)],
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
            'content' => ['ar' => self::stored('ar'), 'en' => self::stored('en')],
            'popular' => self::popular()];
    }

    /**
     * The "most ordered" row's source, with each picked SKU's current state beside it.
     *
     * A SKU that is no longer published, or has no stock, or has been deleted, keeps its place in the list and
     * is reported with that state: the row he curated is his, and an entry that vanished from the screen would
     * be a silent edit of his list. `state` is what the panel shows and what the public read will filter on.
     *
     * @return array{mode:string,skus:list<array{sku_public_id:?string,sku_code:string,name_ar:string,name_en:string,state:string}>}
     */
    public static function popular(): array
    {
        $mode = (string) (DB::table('storefront_popular')->where('id', 1)->value('mode') ?? 'auto');
        $rows = DB::table('storefront_popular_skus')->orderBy('sort_order')
            ->get(['sku_id', 'sku_code'])->all();
        // Ids stay strings: sku_id is BIGINT UNSIGNED and an (int) cast would saturate a
        // value above the signed range into a row that does not exist.
        $ids = array_values(array_filter(array_map(static fn (object $row): ?string => $row->sku_id === null
            ? null : (string) $row->sku_id, $rows)));
        $skus = $ids === [] ? collect() : DB::table('skus')->whereIn('id', $ids)
            ->get(['id', 'public_id', 'sku_code', 'name_ar', 'name_en', 'publication_status', 'current_price',
                'tracking_mode'])
            ->keyBy(static fn (object $row): string => (string) $row->id);

        $items = [];
        foreach ($rows as $row) {
            $sku = $row->sku_id === null ? null : $skus->get((string) $row->sku_id);
            $state = 'missing';
            if ($sku !== null) {
                // "In stock" is derived from the lots and their balances, never from a column on
                // the SKU, so this asks the catalogue's own rule instead of re-deriving it.
                $state = PublicCatalogProjection::purchasable($sku) === false
                    ? 'unpublished' : (PublicCatalogProjection::inStockFor($sku) ? 'available' : 'sold_out');
            }
            // The code is the snapshot taken when he picked it, so a deleted SKU still reads as the entry he
            // made rather than as an empty row.
            $items[] = ['sku_public_id' => $sku === null ? null : (string) $sku->public_id,
                'sku_code' => $sku === null ? (string) $row->sku_code : (string) $sku->sku_code,
                'name_ar' => $sku === null ? '' : (string) $sku->name_ar,
                'name_en' => $sku === null ? '' : (string) $sku->name_en,
                'state' => $state];
        }

        return ['mode' => $mode, 'skus' => $items];
    }

    private static function orNull(?string $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function option(object $row, bool $admin): array
    {
        $out = ['code' => $row->code, 'name_ar' => $row->name_ar, 'name_en' => $row->name_en,
            'destination' => $row->destination, 'instructions' => $row->instructions];
        // A link appears only when there is one: an empty string would render an anchor with no destination, and the
        // buyer would tap it. The QR is the same rule taken further: it is served as the image itself, read out of the
        // evidence row on this request, so a QR he replaced or an option he disabled simply is not in the answer.
        if (is_string($row->link ?? null) && trim($row->link) !== '') {
            $out['link'] = $row->link;
        }
        $qr = self::qr($row);
        if ($qr !== null) {
            $out['qr'] = $qr;
        }
        if ($admin) {
            $out += ['requires_destination' => (bool) $row->requires_destination, 'is_enabled' => (bool) $row->is_enabled,
                'sort_order' => (int) $row->sort_order, 'version' => (int) $row->version,
                'qr_evidence_id' => $row->qr_evidence_id === null ? null : (string) $row->qr_evidence_id];
        }

        return $out;
    }

    /**
     * The option's QR as an image the storefront can render, or null when there is none to serve.
     *
     * It is read here rather than linked to, so the answer can never point at an image for an option that has since been
     * disabled or repointed: the row is checked on every read, and a stale URL cannot outlive the change.
     *
     * @return array{mime_type: string, base64: string}|null
     */
    private static function qr(object $row): ?array
    {
        if (($row->qr_evidence_id ?? null) === null) {
            return null;
        }
        $evidence = DB::table('document_evidence')->where('id', $row->qr_evidence_id)
            ->where('document_type', 'payment_qr')->first();
        if ($evidence === null) {
            return null;
        }
        try {
            // The same reader the catalogue uses for a private image: it enforces the disk, the size and the fact that
            // the key belongs to this storage, so a QR cannot be served out of some other file.
            [$bytes, $mime] = app(CatalogPrivateStorage::class)->openImage((string) $evidence->storage_key);
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        return ['mime_type' => $mime, 'base64' => base64_encode($bytes)];
    }

    private static function refund(): array
    {
        $row = DB::table('storefront_texts')->where('key', 'refund_policy')->first();

        return ['body' => $row === null ? '' : (string) $row->body, 'version' => $row === null ? 0 : (int) $row->version];
    }
}
