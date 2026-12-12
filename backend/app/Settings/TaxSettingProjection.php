<?php

namespace App\Settings;

use Illuminate\Support\Carbon;

/**
 * Canonical F14 tax setting representations, shared by the read endpoint and the
 * write response so one row is never described two ways.
 */
final class TaxSettingProjection
{
    public static function row(object $row): array
    {
        $value = json_decode((string) $row->value, true, flags: JSON_THROW_ON_ERROR);

        return ['label' => $value['label'], 'rate_percent' => $value['rate_percent'], 'note' => $value['note'],
            'recorded_manually' => true, 'version' => (int) $row->version,
            'updated_at' => $row->updated_at === null ? null : Carbon::parse($row->updated_at, 'UTC')
                ->format('Y-m-d\TH:i:s.u\Z')];
    }

    public static function etag(int $version): string
    {
        return '"v'.$version.'-tax-setting-v1"';
    }
}
