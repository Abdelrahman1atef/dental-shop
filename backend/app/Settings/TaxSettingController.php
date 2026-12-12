<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F14-API-037/038, the single admin tax setting.
 *
 * The value is recorded by hand and read back. Nothing computes with it: a
 * body asking for a computed amount, an applied rate or a per-product value is
 * refused by name, because none of those exist.
 */
final class TaxSettingController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F14-TAX-SETTING-READ'];

    private const WRITE = ['PERM-F14-TAX-SETTING-WRITE'];

    private const GATED = ['tax_amount', 'tax_rate_applied', 'computed_for', 'sku_id', 'product_id'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function show(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);

        return DB::transaction(function () use ($request): Response {
            $this->authorization->authorize($request, 'F14-API-037', self::READ);
            $row = DB::table('admin_settings')->where('key', 'tax')->first();
            abort_unless($row, 404);

            return $this->success(self::projection($row))
                ->header('ETag', self::etag((int) $row->version))
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function update(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 8192);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F14-API-038', self::WRITE);
        // A tax label and rate is business policy: the owner writes it, and the
        // permission alone does not make a staff account an owner.
        abort_unless($this->identity()->owner($user), 403);
        $value = $this->value($body);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-tax-setting-v1"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        return DB::transaction(function () use ($value, $etagValues, $key, $user): Response {
            $scope = 'admin:'.$user->id;
            $hash = hash('sha256', json_encode(['F14-API-038', $value, $etagValues[0]], JSON_THROW_ON_ERROR));
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => 'F14-API-038', 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F14-API-038')
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);
                $response = response()->json($saved['body'], (int) $idem->response_status)
                    ->header('ETag', $saved['etag'])->header('Cache-Control', 'no-store');

                return $response;
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $row = DB::table('admin_settings')->where('key', 'tax')->lockForUpdate()->first();
            abort_unless($row, 404);
            if (! hash_equals(self::etag((int) $row->version), $etagValues[0])) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $version = (int) $row->version + 1;
            DB::table('admin_settings')->where('key', 'tax')->update(['updated_at' => now(), 'version' => $version,
                'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => (string) $user->id]);
            $updated = DB::table('admin_settings')->where('key', 'tax')->first();
            $body = ['status' => true, 'message' => '', 'data' => self::projection($updated)];
            $etag = self::etag($version);
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $body, 'etag' => $etag], JSON_THROW_ON_ERROR),
                'response_status' => 200, 'result_type' => 'tax_setting', 'updated_at' => now()]);

            return response()->json($body, 200)->header('ETag', $etag)->header('Cache-Control', 'no-store');
        }, 3);
    }

    public static function projection(object $row): array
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

    /** @return array{label:string,rate_percent:string|null,note:string|null,recorded_manually:true} */
    private function value(array $body): array
    {
        if (array_intersect(array_keys($body), self::GATED) !== []) {
            $this->error(409, 'POLICY_NOT_APPROVED');
        }
        $allowed = ['label', 'rate_percent', 'note'];
        abort_unless(array_diff(array_keys($body), $allowed) === [], 422);
        abort_unless(array_key_exists('label', $body), 422);
        $label = $body['label'];
        abort_unless(is_string($label) && trim($label) !== '' && $label === trim($label)
            && mb_strlen($label) <= 80, 422);
        $rate = $body['rate_percent'] ?? null;
        if ($rate !== null) {
            abort_unless(is_string($rate) && preg_match('/\A(?:0|[1-9]\d{0,2})(?:\.\d{1,2})?\z/', $rate)
                && (float) $rate <= 100, 422);
        }
        $note = $body['note'] ?? null;
        if ($note !== null) {
            abort_unless(is_string($note) && mb_strlen($note) <= 500, 422);
        }

        return ['label' => $label, 'rate_percent' => $rate, 'note' => $note, 'recorded_manually' => true];
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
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
