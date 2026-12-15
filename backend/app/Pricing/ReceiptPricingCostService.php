<?php

namespace App\Pricing;

use App\Identity\AdminIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class ReceiptPricingCostService
{
    public const OPERATION = 'F02-API-032';

    public const PERMISSION = 'PERM-F02-RECEIPT-PRICING-COST';

    public const EVIDENCE = AdminIdentity::RECEIPT_PRICING_COST;

    public static function current(string $id, bool $lock = false): ?stdClass
    {
        $query = DB::table('receipt_pricing_costs')->where('receipt_line_id', $id)->orderByDesc('version');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public static function summary(string $id, ?stdClass $current): array
    {
        $version = $current ? (int) $current->version : 0;

        return ['receipt_line_id' => $id, 'version' => $version, 'unit_cost' => $current ? (string) $current->unit_cost : null,
            'etag' => '"receipt-cost-'.$id.'-v'.$version.'"'];
    }

    public function update(string $id, string $cost, string $evidenceId, string $reason, string $key,
        string $etag, stdClass $user, stdClass $session): array
    {
        $scope = 'admin:'.$user->id;
        $hash = hash('sha256', json_encode([self::OPERATION, $id, $cost, $evidenceId, $reason, $etag], JSON_THROW_ON_ERROR));
        $identity = ['actor_scope' => $scope, 'operation' => self::OPERATION, 'request_key' => $key];
        $inserted = DB::table('idempotency_records')->insertOrIgnore($identity + ['request_hash' => $hash,
            'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
        $idem = DB::table('idempotency_records')->where($identity)->lockForUpdate()->first();
        abort_unless($idem, 500);
        if (! hash_equals((string) $idem->request_hash, $hash)) {
            $this->error(409, 'IDEMPOTENCY_CONFLICT');
        }
        if ($idem->state === 'completed') {
            return json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);
        }
        if ((int) $inserted !== 1) {
            $this->error(409, 'REQUEST_IN_PROGRESS');
        }

        $line = DB::table('receipt_lines')->where('id', $id)->lockForUpdate()->first();
        abort_unless($line, 404);
        $previous = self::summary($id, self::current($id, true));
        if (! hash_equals($previous['etag'], $etag)) {
            $this->error(412, 'VERSION_CONFLICT');
        }
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->lockForUpdate()->first();
        $document = DB::table('document_evidence')->where('id', $evidenceId)->lockForUpdate()->first();
        abort_unless($stage && $document && $stage->document_type === self::EVIDENCE && $document->document_type === self::EVIDENCE
            && $stage->state === 'staged' && (string) $stage->actor_admin_id === (string) $user->id
            && (string) $document->provided_by_admin_id === (string) $user->id
            && hash_equals((string) $stage->session_binding, (string) $session->handle_hash)
            && Carbon::parse($stage->expires_at)->gt(now()), 404);

        $created = ['receipt_line_id' => $id, 'version' => $previous['version'] + 1, 'unit_cost' => $cost,
            'evidence_id' => $evidenceId, 'recorded_by' => $user->id, 'reason' => $reason, 'created_at' => now()];
        DB::table('receipt_pricing_costs')->insert($created);
        DB::table('procurement_evidence_staging')->where('id', $stage->id)->update(['state' => 'consumed', 'consumed_at' => now()]);
        $data = self::summary($id, (object) $created);
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $user->id,
            'event_type' => 'receipt_pricing_cost.recorded', 'subject_type' => 'receipt_line', 'subject_id' => $id,
            'correlation_id' => (string) Str::uuid(), 'occurred_at' => now(),
            'safe_metadata' => json_encode(['from' => $previous['unit_cost'], 'to' => $data['unit_cost'], 'version' => $data['version'],
                'evidence_id' => $evidenceId, 'reason' => $reason], JSON_THROW_ON_ERROR)]);
        DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
            'safe_result' => json_encode($data, JSON_THROW_ON_ERROR), 'response_status' => 200,
            'result_type' => self::EVIDENCE, 'updated_at' => now()]);

        return $data;
    }

    public function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
