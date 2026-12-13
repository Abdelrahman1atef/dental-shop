<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F14-API-040, replacing the delivery coverage tree under one version.
 *
 * It lives here rather than in the controller because one accepted write
 * touches every country and region row plus one audit row per switch that
 * changed. A country or a region the body leaves out is closed, never deleted,
 * so nothing in this path destroys history.
 */
final class DeliveryCoverageService
{
    /**
     * @param  list<array<string,mixed>>  $countries
     * @return int the number of switches that changed
     */
    public function replace(array $countries, string $etag, string $actorId, ?string $correlationId): int
    {
        return DB::transaction(function () use ($countries, $etag, $actorId, $correlationId): int {
            // Lock the whole tree before reading the version that is being
            // compared. Comparing first lets two writers holding the same valid
            // tag both pass the check and then serialise on the row locks, which
            // is exactly the stale-tag write this refuses.
            DB::table('delivery_countries')->orderBy('id')->lockForUpdate()->get();
            DB::table('delivery_regions')->orderBy('id')->lockForUpdate()->get();
            if (! hash_equals(DeliveryCoverageProjection::etag(), $etag)) {
                abort(response()->json(['status' => false, 'message' => __('api.VERSION_CONFLICT'),
                    'code' => 'VERSION_CONFLICT', 'data' => null], 412)->header('Cache-Control', 'no-store'));
            }
            $changed = [];
            $existing = DB::table('delivery_countries')->lockForUpdate()->get()->keyBy('code');
            $seen = [];
            foreach ($countries as $country) {
                $seen[] = $country['code'];
                $row = $existing->get($country['code']);
                if ($row === null) {
                    $id = (string) DB::table('delivery_countries')->insertGetId(['code' => $country['code'],
                        'name_ar' => $country['name_ar'], 'name_en' => $country['name_en'],
                        'is_open' => $country['is_open'], 'sort_order' => $country['sort_order'], 'version' => 1,
                        'updated_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
                    $changed[] = ['country', $id, 'created', null, $country['is_open']];
                } else {
                    $id = (string) $row->id;
                    if ((bool) $row->is_open !== $country['is_open']) {
                        $changed[] = ['country', $id, 'switched', (bool) $row->is_open, $country['is_open']];
                    }
                    if ($row->name_ar !== $country['name_ar'] || $row->name_en !== $country['name_en']) {
                        $changed[] = ['country', $id, 'renamed', $row->name_en, $country['name_en']];
                    }
                    if ((int) $row->sort_order !== $country['sort_order']) {
                        $changed[] = ['country', $id, 'reordered', (int) $row->sort_order, $country['sort_order']];
                    }
                    DB::table('delivery_countries')->where('id', $id)->update(['name_ar' => $country['name_ar'],
                        'name_en' => $country['name_en'], 'is_open' => $country['is_open'],
                        'sort_order' => $country['sort_order'], 'version' => (int) $row->version + 1,
                        'updated_by' => $actorId, 'updated_at' => now()]);
                }
                $changed = $this->regions($country['regions'], $id, $actorId, $changed);
            }
            foreach ($existing as $code => $row) {
                if (in_array($code, $seen, true) || ! $row->is_open) {
                    continue;
                }
                $changed[] = ['country', (string) $row->id, 'switched', true, false];
                DB::table('delivery_countries')->where('id', $row->id)->update(['is_open' => false,
                    'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            }
            foreach ($changed as [$type, $subject, $kind, $from, $to]) {
                DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
                    'actor_admin_id' => $actorId, 'event_type' => 'delivery_coverage.'.$kind,
                    'subject_type' => 'delivery_'.$type, 'subject_id' => $subject,
                    'correlation_id' => $correlationId ?? (string) Str::uuid(),
                    'safe_metadata' => json_encode(['from' => $from, 'to' => $to], JSON_THROW_ON_ERROR),
                    'occurred_at' => now()]);
            }

            return count($changed);
        }, 3);
    }

    /**
     * @param  list<array<string,mixed>>  $regions
     * @param  list<array{0:string,1:string,2:bool|null,3:bool}>  $changed
     * @return list<array{0:string,1:string,2:bool|null,3:bool}>
     */
    /**
     * Region codes are unique per country, not across countries.
     *
     * The customer's `AddressInput` carries a region code and no country, and
     * `CheckoutService::openRegion()` returns the first open region that matches,
     * so two open countries holding the same code would silently deliver to the
     * first one's region. Egypt is the only open country today and this cannot
     * happen yet; it becomes real the moment a second country opens, and the fix
     * is a uniqueness rule on the codes of open regions here, not in the checkout.
     */
    private function regions(array $regions, string $countryId, string $actorId, array $changed): array
    {
        $existing = DB::table('delivery_regions')->where('country_id', $countryId)->get()->keyBy('code');
        $seen = [];
        foreach ($regions as $region) {
            $seen[] = $region['code'];
            $row = $existing->get($region['code']);
            if ($row === null) {
                $id = (string) DB::table('delivery_regions')->insertGetId(['country_id' => $countryId,
                    'code' => $region['code'], 'name_ar' => $region['name_ar'], 'name_en' => $region['name_en'],
                    'is_open' => $region['is_open'], 'sort_order' => $region['sort_order'], 'version' => 1,
                    'updated_by' => $actorId, 'created_at' => now(), 'updated_at' => now()]);
                $changed[] = ['region', $id, 'created', null, $region['is_open']];

                continue;
            }
            if ((bool) $row->is_open !== $region['is_open']) {
                $changed[] = ['region', (string) $row->id, 'switched', (bool) $row->is_open, $region['is_open']];
            }
            if ($row->name_ar !== $region['name_ar'] || $row->name_en !== $region['name_en']) {
                $changed[] = ['region', (string) $row->id, 'renamed', $row->name_en, $region['name_en']];
            }
            if ((int) $row->sort_order !== $region['sort_order']) {
                $changed[] = ['region', (string) $row->id, 'reordered', (int) $row->sort_order, $region['sort_order']];
            }
            DB::table('delivery_regions')->where('id', $row->id)->update(['name_ar' => $region['name_ar'],
                'name_en' => $region['name_en'], 'is_open' => $region['is_open'],
                'sort_order' => $region['sort_order'], 'version' => (int) $row->version + 1,
                'updated_by' => $actorId, 'updated_at' => now()]);
        }
        foreach ($existing as $code => $row) {
            if (in_array($code, $seen, true) || ! $row->is_open) {
                continue;
            }
            $changed[] = ['region', (string) $row->id, 'switched', true, false];
            DB::table('delivery_regions')->where('id', $row->id)->update(['is_open' => false,
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
        }

        return $changed;
    }
}
