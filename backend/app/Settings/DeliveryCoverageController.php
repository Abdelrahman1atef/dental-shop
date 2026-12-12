<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * F14-API-039/040, the delivery coverage switches.
 *
 * A country and each of its regions carry their own switch. A place that is off
 * is absent from the customer's selector and unreachable by API, not shown
 * disabled. The write is a full replace under If-Match: a country or region the
 * body leaves out is closed rather than deleted, so nothing destroys history.
 */
final class DeliveryCoverageController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F03-DELIVERY-READ'];

    private const WRITE = ['PERM-F03-DELIVERY-WRITE'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function show(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);

        return DB::transaction(function () use ($request): Response {
            $this->authorization->authorize($request, 'F14-API-039', self::READ);

            return $this->success(['countries' => DeliveryCoverageProjection::tree()])
                ->header('ETag', DeliveryCoverageProjection::etag())
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function update(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        [$user] = $this->authorization->authorize($request, 'F14-API-040', self::WRITE);
        $etags = $request->headers->all('If-Match');
        if ($etags === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etags) !== 1 || ! is_string($etags[0]) || ! preg_match('/\A"cov-[0-9a-f]{16}"\z/', $etags[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $countries = $this->countries($body);

        $changed = DB::transaction(function () use ($countries, $etags, $request, $user): array {
            if (! hash_equals(DeliveryCoverageProjection::etag(), $etags[0])) {
                $this->error(412, 'VERSION_CONFLICT');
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
                        'updated_by' => (string) $user->id, 'created_at' => now(), 'updated_at' => now()]);
                    $changed[] = ['country', $id, null, $country['is_open']];
                } else {
                    $id = (string) $row->id;
                    if ((bool) $row->is_open !== $country['is_open']) {
                        $changed[] = ['country', $id, (bool) $row->is_open, $country['is_open']];
                    }
                    DB::table('delivery_countries')->where('id', $id)->update(['name_ar' => $country['name_ar'],
                        'name_en' => $country['name_en'], 'is_open' => $country['is_open'],
                        'sort_order' => $country['sort_order'], 'version' => (int) $row->version + 1,
                        'updated_by' => (string) $user->id, 'updated_at' => now()]);
                }
                $changed = $this->regions($country['regions'], $id, $user, $changed);
            }
            // A country the body leaves out is closed, never deleted.
            foreach ($existing as $code => $row) {
                if (in_array($code, $seen, true)) {
                    continue;
                }
                if ((bool) $row->is_open) {
                    $changed[] = ['country', (string) $row->id, true, false];
                    DB::table('delivery_countries')->where('id', $row->id)->update(['is_open' => false,
                        'version' => (int) $row->version + 1, 'updated_by' => (string) $user->id, 'updated_at' => now()]);
                }
            }
            foreach ($changed as [$type, $subject, $from, $to]) {
                DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
                    'actor_admin_id' => (string) $user->id, 'event_type' => 'delivery_coverage.switched',
                    'subject_type' => 'delivery_'.$type, 'subject_id' => $subject,
                    'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
                    'safe_metadata' => json_encode(['from' => $from, 'to' => $to], JSON_THROW_ON_ERROR),
                    'occurred_at' => now()]);
            }

            return $changed;
        }, 3);

        return $this->success(['countries' => DeliveryCoverageProjection::tree(), 'changed' => count($changed)])
            ->header('ETag', DeliveryCoverageProjection::etag())
            ->header('Cache-Control', 'no-store');
    }

    /** @return list<array<string,mixed>> */
    private function regions(array $regions, string $countryId, object $user, array $changed): array
    {
        $existing = DB::table('delivery_regions')->where('country_id', $countryId)->lockForUpdate()->get()
            ->keyBy('name_en');
        $seen = [];
        foreach ($regions as $region) {
            $seen[] = $region['name_en'];
            $row = $existing->get($region['name_en']);
            if ($row === null) {
                $id = (string) DB::table('delivery_regions')->insertGetId(['country_id' => $countryId,
                    'name_ar' => $region['name_ar'], 'name_en' => $region['name_en'], 'is_open' => $region['is_open'],
                    'sort_order' => $region['sort_order'], 'version' => 1, 'updated_by' => (string) $user->id,
                    'created_at' => now(), 'updated_at' => now()]);
                $changed[] = ['region', $id, null, $region['is_open']];

                continue;
            }
            if ((bool) $row->is_open !== $region['is_open']) {
                $changed[] = ['region', (string) $row->id, (bool) $row->is_open, $region['is_open']];
            }
            DB::table('delivery_regions')->where('id', $row->id)->update(['name_ar' => $region['name_ar'],
                'is_open' => $region['is_open'], 'sort_order' => $region['sort_order'],
                'version' => (int) $row->version + 1, 'updated_by' => (string) $user->id, 'updated_at' => now()]);
        }
        foreach ($existing as $name => $row) {
            if (in_array($name, $seen, true) || ! $row->is_open) {
                continue;
            }
            $changed[] = ['region', (string) $row->id, true, false];
            DB::table('delivery_regions')->where('id', $row->id)->update(['is_open' => false,
                'version' => (int) $row->version + 1, 'updated_by' => (string) $user->id, 'updated_at' => now()]);
        }

        return $changed;
    }

    /** @return list<array<string,mixed>> */
    private function countries(array $body): array
    {
        abort_unless(array_diff(array_keys($body), ['countries']) === [], 422);
        abort_unless(isset($body['countries']) && is_array($body['countries']) && count($body['countries']) <= 300, 422);
        $codes = [];
        $out = [];
        foreach ($body['countries'] as $country) {
            abort_unless(is_array($country), 422);
            abort_unless(array_diff(array_keys($country), ['code', 'name_ar', 'name_en', 'is_open', 'sort_order', 'regions']) === [], 422);
            $code = $country['code'] ?? null;
            abort_unless(is_string($code) && preg_match('/\A[A-Z]{2}\z/', $code) && ! in_array($code, $codes, true), 422);
            $codes[] = $code;
            $out[] = [
                'code' => $code,
                'name_ar' => $this->name($country['name_ar'] ?? null),
                'name_en' => $this->name($country['name_en'] ?? null),
                'is_open' => $this->flag($country['is_open'] ?? null),
                'sort_order' => $this->order($country['sort_order'] ?? 0),
                'regions' => $this->regionRows($country['regions'] ?? []),
            ];
        }

        return $out;
    }

    /** @return list<array<string,mixed>> */
    private function regionRows(mixed $regions): array
    {
        abort_unless(is_array($regions) && count($regions) <= 1000, 422);
        $names = [];
        $out = [];
        foreach ($regions as $region) {
            abort_unless(is_array($region), 422);
            abort_unless(array_diff(array_keys($region), ['name_ar', 'name_en', 'is_open', 'sort_order']) === [], 422);
            $nameEn = $this->name($region['name_en'] ?? null);
            abort_unless(! in_array($nameEn, $names, true), 422);
            $names[] = $nameEn;
            $out[] = ['name_ar' => $this->name($region['name_ar'] ?? null), 'name_en' => $nameEn,
                'is_open' => $this->flag($region['is_open'] ?? null),
                'sort_order' => $this->order($region['sort_order'] ?? 0)];
        }

        return $out;
    }

    private function name(mixed $value): string
    {
        abort_unless(is_string($value) && trim($value) !== '' && $value === trim($value) && mb_strlen($value) <= 120, 422);

        return $value;
    }

    private function flag(mixed $value): bool
    {
        abort_unless(is_bool($value), 422);

        return $value;
    }

    private function order(mixed $value): int
    {
        abort_unless(is_int($value) && $value >= 0 && $value <= 65535, 422);

        return $value;
    }

    private function jsonBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
