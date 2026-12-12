<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly DeliveryCoverageService $coverage,
    ) {}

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

        $changed = $this->coverage->replace($countries, $etags[0], (string) $user->id,
            $request->attributes->get('requestId'));

        return $this->success(['countries' => DeliveryCoverageProjection::tree(), 'changed' => $changed])
            ->header('ETag', DeliveryCoverageProjection::etag())
            ->header('Cache-Control', 'no-store');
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
            abort_unless(array_diff(array_keys($region), ['code', 'name_ar', 'name_en', 'is_open', 'sort_order']) === [], 422);
            $code = $region['code'] ?? null;
            abort_unless(is_string($code) && preg_match('/\A[A-Za-z0-9_-]{1,20}\z/', $code) && ! in_array($code, $names, true), 422);
            $names[] = $code;
            $out[] = ['code' => $code, 'name_ar' => $this->name($region['name_ar'] ?? null),
                'name_en' => $this->name($region['name_en'] ?? null),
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
