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

    /** The customer projection: open countries, and inside them their open regions only. */
    public static function customerAreas(): array
    {
        return array_values(array_map(static function (array $country): array {
            return [
                'code' => $country['code'],
                'name_ar' => $country['name_ar'],
                'name_en' => $country['name_en'],
                'regions' => array_values(array_map(
                    static fn (array $region): array => ['name_ar' => $region['name_ar'], 'name_en' => $region['name_en']],
                    array_filter($country['regions'], static fn (array $region): bool => $region['is_open']))),
            ];
        }, array_filter(self::tree(), static fn (array $country): bool => $country['is_open'])));
    }

    /** Deterministic across processes: the same tree always yields the same tag. */
    public static function etag(): string
    {
        return '"cov-'.substr(hash('sha256', json_encode(self::tree(), JSON_THROW_ON_ERROR)), 0, 16).'"';
    }
}
