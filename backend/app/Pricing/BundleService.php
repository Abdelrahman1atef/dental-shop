<?php

namespace App\Pricing;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * F10 bundle drafts.
 *
 * The service composes SKUs. It cannot price, discount, target, publish or
 * activate: DEP-032 owns the commercial policy and DG-04 owns the activation
 * terms, so a request that reaches for any of them is refused by name.
 */
final class BundleService
{
    public const CREATE = 'F10-API-010';

    public const UPDATE = 'F10-API-011';

    /**
     * Fields the gates own. A body carrying one is answered with
     * POLICY_NOT_APPROVED, which is what separates it from a validation refusal.
     */
    public const GATED_FIELDS = ['price', 'unit_price', 'bundle_price', 'target_price', 'discount',
        'discount_percent', 'campaign', 'rule', 'stacking', 'partial_return', 'availability'];

    public static function gatedFields(array $body): array
    {
        $found = array_values(array_intersect(array_keys($body), self::GATED_FIELDS));
        if (isset($body['status']) && $body['status'] !== 'draft') {
            $found[] = 'status';
        }

        return $found;
    }

    public function create(array $input, string $key, string $actorId, callable $reauthorize): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical([self::CREATE, '/api/v1/admin/bundles', $input]));
        $replay = $this->replay($scope, self::CREATE, $key, $hash);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($input, $key, $scope, $hash, $actorId, $reauthorize): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => self::CREATE, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::CREATE)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                return $this->stored($idem);
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $this->lockComposition($input['items']);
            abort_if(DB::table('bundles')->where('code', $input['code'])->exists(), 422);
            try {
                $id = (string) DB::table('bundles')->insertGetId([
                    'created_at' => now(), 'updated_at' => now(), 'code' => $input['code'],
                    'name_ar' => $input['name_ar'], 'name_en' => $input['name_en'], 'status' => 'draft',
                    'version' => 1, 'created_by' => (string) $user->id,
                ]);
            } catch (QueryException) {
                // Backstop for the race the pre-check cannot close: two creates can pass
                // the check together, and then the unique key decides.
                $this->error(422, 'VALIDATION_ERROR');
            }
            $this->writeLines($id, $input['items']);

            return $this->finish($idem, $id, 201);
        });
    }

    public function update(string $id, array $input, string $etag, string $key, string $actorId, callable $reauthorize): array
    {
        $scope = 'admin:'.$actorId;
        $hash = hash('sha256', $this->canonical([self::UPDATE, '/api/v1/admin/bundles/'.$id, $input, $etag]));
        $replay = $this->replay($scope, self::UPDATE, $key, $hash);
        if ($replay !== null) {
            return $replay;
        }

        return DB::transaction(function () use ($id, $input, $etag, $key, $scope, $hash, $actorId, $reauthorize): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => self::UPDATE, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::UPDATE)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            [$user] = $reauthorize();
            abort_unless((string) $user->id === $actorId, 401);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                return $this->stored($idem);
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $bundle = DB::table('bundles')->where('id', $id)->lockForUpdate()->first();
            abort_unless($bundle, 404);
            if (! hash_equals(BundleProjection::etag($id, (int) $bundle->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $this->lockComposition($input['items']);
            $clash = DB::table('bundles')->where('code', $input['code'])->where('id', '<>', $id)->exists();
            abort_if($clash, 422);
            try {
                DB::table('bundles')->where('id', $id)->update(['updated_at' => now(), 'code' => $input['code'],
                    'name_ar' => $input['name_ar'], 'name_en' => $input['name_en'],
                    'version' => (int) $bundle->version + 1]);
            } catch (QueryException) {
                $this->error(422, 'VALIDATION_ERROR');
            }
            // A PATCH replaces the whole composition, so a partial body cannot
            // leave a half-composed bundle behind.
            DB::table('bundle_lines')->where('bundle_id', $id)->delete();
            $this->writeLines($id, $input['items']);

            return $this->finish($idem, $id, 200);
        });
    }

    /** @param list<array{sku_id:string,quantity:int}> $items */
    private function writeLines(string $bundleId, array $items): void
    {
        foreach ($items as $item) {
            try {
                DB::table('bundle_lines')->insert(['created_at' => now(), 'updated_at' => now(),
                    'bundle_id' => $bundleId, 'sku_id' => $item['sku_id'], 'quantity' => $item['quantity']]);
            } catch (QueryException) {
                $this->error(422, 'VALIDATION_ERROR');
            }
        }
    }

    /** @param list<array{sku_id:string,quantity:int}> $items */
    private function lockComposition(array $items): void
    {
        $skuIds = array_values(array_unique(array_column($items, 'sku_id')));
        sort($skuIds, SORT_STRING);
        abort_unless(DB::table('skus')->whereIn('id', $skuIds)->count() === count($skuIds), 422);
        DB::table('skus')->whereIn('id', $skuIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function finish(object $idem, string $id, int $status): array
    {
        $row = DB::table('bundles')->where('id', $id)->first();
        $lines = DB::table('bundle_lines')->where('bundle_id', $id)->orderBy('sku_id')->orderBy('id')->get();
        $body = ['status' => true, 'message' => '', 'data' => BundleProjection::row($row, $lines->all())];
        $etag = BundleProjection::etag($id, (int) $row->version);
        $location = '/api/v1/admin/bundles/'.$id;
        DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
            'safe_result' => json_encode(['body' => $body, 'etag' => $etag, 'location' => $location],
                JSON_THROW_ON_ERROR), 'response_status' => $status, 'result_type' => 'bundle', 'result_id' => $id,
            'updated_at' => now()]);

        return ['body' => $body, 'status' => $status, 'etag' => $etag, 'location' => $location];
    }

    private function stored(object $idem): array
    {
        $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

        return ['body' => $saved['body'], 'status' => (int) $idem->response_status,
            'etag' => $saved['etag'], 'location' => $saved['location']];
    }

    private function replay(string $scope, string $operation, string $key, string $hash): ?array
    {
        $record = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
            ->where('request_key', $key)->first();
        if ($record === null) {
            return null;
        }
        if (! hash_equals((string) $record->request_hash, $hash)) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }
        if ($record->state !== 'completed') {
            return null;
        }

        return $this->stored($record);
    }

    private function canonical(array $value): string
    {
        $sort = static function (array $input) use (&$sort): array {
            ksort($input);
            foreach ($input as $key => $item) {
                if (is_array($item)) {
                    $input[$key] = $sort($item);
                }
            }

            return $input;
        };

        return json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
