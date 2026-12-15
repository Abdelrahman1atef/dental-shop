<?php

namespace App\Settings;

use App\Catalog\CatalogPrivateStorage;
use App\Catalog\PublicCatalogProjection;
use App\Identity\AdminIdentity;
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
            'popular' => self::popularRow(),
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
    /** The row holds twelve at most, the same bound the panel enforces. */
    private const POPULAR_LIMIT = 12;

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

    /**
     * The most-ordered row as the storefront renders it: the same source the panel sets, resolved
     * to what the shop can actually sell.
     *
     * `auto` ranks by what sold, and with no sales yet it falls back to newest rather than dressing
     * an arbitrary order as popularity. `manual` is the order he picked. Either way a SKU that is
     * unpublished, unpriced or out of stock is left out of the row: the panel keeps it in his list
     * with its state, but a customer cannot buy it and the row must not offer it.
     *
     * @return array{mode:string,skus:list<array<string,mixed>>}
     */
    public static function popularRow(): array
    {
        $setting = self::popular();
        $picked = array_values(array_filter($setting['skus'],
            static fn (array $entry): bool => $entry['state'] === 'available'));
        $ordered = $setting['mode'] === 'manual'
            ? array_map(static fn (array $entry): string => (string) $entry['sku_public_id'], $picked)
            : self::rankedBySales();

        return ['mode' => $setting['mode'], 'skus' => self::cards($ordered)];
    }

    /**
     * The SKUs that sold most, then the newest ones to fill the row.
     *
     * A cancelled or returned order is not demand, so neither counts. The ranking is by quantity,
     * not by how many orders named the item: a clinic that buys ten boxes once is a stronger signal
     * than ten clinics that bought one.
     *
     * An order's lines are versioned, so only the current revision is what the buyer asked for; every
     * revision of every line would count an edited order twice and rank the item he removed.
     *
     * @return list<string>
     */
    private static function rankedBySales(): array
    {
        $sold = DB::table('order_lines as line')
            ->join('orders as order_row', 'order_row.id', '=', 'line.order_id')
            ->whereColumn('line.revision', 'order_row.current_revision')
            ->whereNotIn('order_row.order_state', ['cancelled', 'return_to_sender', 'return_in_progress'])
            ->groupBy('line.sku_id')
            ->orderByRaw('SUM(line.quantity) DESC')
            ->orderBy('line.sku_id')
            ->limit(self::POPULAR_LIMIT)
            ->pluck('line.sku_id')->all();

        $ordered = $sold === [] ? [] : DB::table('skus')->whereIn('id', $sold)
            ->orderByDesc('id')->pluck('public_id', 'id')->all();
        $ranked = [];
        foreach ($sold as $id) {
            if (isset($ordered[$id])) {
                $ranked[] = (string) $ordered[$id];
            }
        }

        // Nothing sold yet, or fewer sellers than the row holds: the newest live items fill it, and
        // the row's own label is what says whether that is popularity or simply what is new.
        foreach (self::newestAvailable($ranked) as $publicId) {
            $ranked[] = $publicId;
            if (count($ranked) >= self::POPULAR_LIMIT) {
                break;
            }
        }

        return array_slice($ranked, 0, self::POPULAR_LIMIT);
    }

    /**
     * @param  list<string>  $exclude
     * @return list<string>
     */
    private static function newestAvailable(array $exclude): array
    {
        $query = DB::table('skus')->where('publication_status', 'published')
            ->whereNotNull('current_price')->orderByDesc('id')->limit(self::POPULAR_LIMIT * 2);
        if ($exclude !== []) {
            $query->whereNotIn('public_id', $exclude);
        }

        return $query->pluck('public_id')->map(static fn ($id): string => (string) $id)->all();
    }

    /**
     * The card payload, in the order given, with only what the shop can sell.
     *
     * @param  list<string>  $publicIds
     * @return list<array<string,mixed>>
     */
    private static function cards(array $publicIds): array
    {
        if ($publicIds === []) {
            return [];
        }
        $rows = DB::table('skus')->whereIn('public_id', $publicIds)
            ->get(['id', 'public_id', 'sku_code', 'name_ar', 'name_en', 'brand', 'pack_variant',
                'product_group_id', 'publication_status', 'current_price', 'currency', 'tracking_mode'])
            ->keyBy(static fn (object $row): string => (string) $row->public_id);

        $cards = [];
        foreach ($publicIds as $publicId) {
            $row = $rows->get($publicId);
            if ($row === null || PublicCatalogProjection::purchasable($row) === false
                || PublicCatalogProjection::inStockFor($row) === false) {
                continue;
            }
            $cards[] = ['sku_public_id' => (string) $row->public_id, 'sku_code' => (string) $row->sku_code,
                'product_group_id' => $row->product_group_id === null ? null : (string) $row->product_group_id,
                'name_ar' => (string) $row->name_ar, 'name_en' => (string) $row->name_en,
                'brand' => $row->brand === null ? null : (string) $row->brand,
                'pack_variant' => (string) $row->pack_variant,
                'current_price' => (string) $row->current_price, 'currency' => (string) $row->currency,
                // The slot for a "was" price is deliberately absent: the catalogue has no compare-at
                // field, and inventing one from a range would be a discount the shop never offered.
                'image_url' => self::firstImage((string) $row->id)];
        }

        return $cards;
    }

    /**
     * The first picture the catalogue would show for this SKU.
     *
     * It comes from the catalogue's own image projection rather than a second query here: that one
     * builds the URL form the client accepts, and a copy of the rule would eventually disagree with
     * it and leave a card with no picture and no error.
     */
    private static function firstImage(string $skuId): ?string
    {
        $images = PublicCatalogProjection::imagesFor([$skuId])[$skuId] ?? [];

        return $images === [] ? null : (string) ($images[0]['url'] ?? '');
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
        if ($admin) {
            // The admin screen is the other side of that rule: it edits the link and clears it with an explicit null, so
            // its answer always carries the key. Omitting it there made every admin read fail its own contract - the
            // panel requires a nullable link - and the screen said "Could not load the storefront content." for a
            // response that was correct for the buyer and incomplete for the editor.
            $out['link'] = self::orNull($row->link ?? null);
        } elseif (is_string($row->link ?? null) && trim($row->link) !== '') {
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
            ->where('document_type', AdminIdentity::PAYMENT_QR)->first();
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
