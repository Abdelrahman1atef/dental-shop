<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;

/**
 * The delivery coverage tree: which countries and regions we deliver to, and
 * which of them are switched on.
 *
 * A closed country or region is absent from the customer projection rather than
 * shown disabled, because the owner's rule is that a place we have not opened
 * does not appear for the customer at all.
 */
final class DeliveryCoverageProjection
{
    /** @return list<array<string,mixed>> */
    public static function tree(): array
    {
        $countries = DB::table('delivery_countries')->orderBy('sort_order')->orderBy('id')->get();
        $regions = DB::table('delivery_regions')->orderBy('sort_order')->orderBy('id')->get();

        return $countries->map(static function (object $country) use ($regions): array {
            return [
                'id' => (string) $country->id,
                'code' => $country->code,
                'name_ar' => $country->name_ar,
                'name_en' => $country->name_en,
                'is_open' => (bool) $country->is_open,
                'sort_order' => (int) $country->sort_order,
                'version' => (int) $country->version,
                'regions' => $regions->where('country_id', $country->id)->values()->map(
                    static fn (object $region): array => [
                        'id' => (string) $region->id,
                        'code' => $region->code,
                        'name_ar' => $region->name_ar,
                        'name_en' => $region->name_en,
                        'is_open' => (bool) $region->is_open,
                        'sort_order' => (int) $region->sort_order,
                        'version' => (int) $region->version,
                    ])->all(),
            ];
        })->all();
    }

    /**
     * The customer projection: the approved `DeliveryArea[]` of S02 line 81.
     *
     * The row's DTO is flat and is what the buyer's address carries: `AddressInput`
     * has a `region_code` and no country, and `CheckoutService::openRegion()` matches
     * that code against a region, so an area is a region and its `code` is the one
     * the address sends. The country is the grouping the admin surface uses, not a
     * field of this DTO.
     *
     * Only open countries and their open regions are returned, so `available` is
     * true on every row: the owner's rule is that a place he has not opened does not
     * appear for the customer at all. The flag is carried because the approved DTO
     * carries it, and it is the one place to answer if that rule ever changes.
     *
     * @return list<array{code:string,label_ar:string,label_en:string,available:bool}>
     */
    public static function customerAreas(): array
    {
        $areas = [];
        foreach (self::tree() as $country) {
            if (! $country['is_open']) {
                continue;
            }
            foreach ($country['regions'] as $region) {
                if (! $region['is_open']) {
                    continue;
                }
                $areas[] = ['code' => $region['code'], 'label_ar' => $region['name_ar'],
                    'label_en' => $region['name_en'], 'available' => true];
            }
        }

        return $areas;
    }

    /** Deterministic across processes: the same tree always yields the same tag. */
    public static function etag(): string
    {
        return '"cov-'.substr(hash('sha256', json_encode(self::tree(), JSON_THROW_ON_ERROR)), 0, 16).'"';
    }
}
