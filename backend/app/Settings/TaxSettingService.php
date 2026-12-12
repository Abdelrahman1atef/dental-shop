<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;

/**
 * F14-API-038, the tax setting recorded by hand.
 *
 * The command sits here rather than in the controller because one accepted write
 * touches three rows: the idempotency record, the setting itself and the replay
 * payload. Nothing computes with the value. The only thing derived is the
 * version, which is what the next writer's If-Match is checked against.
 */
final class TaxSettingService
{
    public const OPERATION = 'F14-API-038';

    /**
     * @param  array{label:string,rate_percent:string|null,note:string|null,recorded_manually:true}  $value
     * @return array{body:array,status:int,etag:string}
     */
    public function record(array $value, string $key, string $etag, string $actorId): array
    {
        return DB::transaction(function () use ($value, $key, $etag, $actorId): array {
            $scope = 'admin:'.$actorId;
            $hash = hash('sha256', json_encode([self::OPERATION, $value, $etag], JSON_THROW_ON_ERROR));
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => self::OPERATION, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', self::OPERATION)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status, 'etag' => $saved['etag']];
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            $row = DB::table('admin_settings')->where('key', 'tax')->lockForUpdate()->first();
            abort_unless($row, 404);
            if (! hash_equals(TaxSettingProjection::etag((int) $row->version), $etag)) {
                $this->error(412, 'VERSION_CONFLICT');
            }
            $version = (int) $row->version + 1;
            DB::table('admin_settings')->where('key', 'tax')->update(['updated_at' => now(), 'version' => $version,
                'value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => $actorId]);
            $updated = DB::table('admin_settings')->where('key', 'tax')->first();
            $body = ['status' => true, 'message' => '', 'data' => TaxSettingProjection::row($updated)];
            $next = TaxSettingProjection::etag($version);
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $body, 'etag' => $next], JSON_THROW_ON_ERROR),
                'response_status' => 200, 'result_type' => 'tax_setting', 'updated_at' => now()]);

            return ['body' => $body, 'status' => 200, 'etag' => $next];
        }, 3);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
