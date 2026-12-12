<?php

namespace App\Settings;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * F14-API-042, writing one block of storefront text under a version.
 *
 * Two shapes reach the same table: one payment option, or the refund policy.
 * Each write bumps that row's version, records the actor and leaves one audit
 * row, because these are the words the customer reads.
 */
final class StorefrontTextService
{
    public function updatePaymentOption(string $code, array $input, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($code, $input, $etag, $actorId, $correlationId): void {
            $row = DB::table('payment_options')->where('code', $code)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);
            DB::table('payment_options')->where('id', $row->id)->update([
                'destination' => $input['destination'], 'instructions' => $input['instructions'],
                'is_enabled' => $input['is_enabled'], 'sort_order' => $input['sort_order'],
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            $this->audit('payment_option', (string) $row->id, $actorId, $correlationId,
                ['destination' => $row->destination !== null, 'enabled' => (bool) $row->is_enabled],
                ['destination' => $input['destination'] !== null, 'enabled' => $input['is_enabled']]);
        }, 3);
    }

    public function updateRefundPolicy(string $body, string $etag, string $actorId, ?string $correlationId): void
    {
        DB::transaction(function () use ($body, $etag, $actorId, $correlationId): void {
            $row = DB::table('storefront_texts')->where('key', 'refund_policy')->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->guard($etag);
            DB::table('storefront_texts')->where('key', 'refund_policy')->update(['body' => $body,
                'version' => (int) $row->version + 1, 'updated_by' => $actorId, 'updated_at' => now()]);
            $this->audit('refund_policy', 'refund_policy', $actorId, $correlationId,
                ['length' => mb_strlen((string) $row->body)], ['length' => mb_strlen($body)]);
        }, 3);
    }

    private function guard(string $etag): void
    {
        // Lock first, compare second: the same rule the delivery coverage write
        // follows, for the same reason.
        if (! hash_equals(StorefrontTextProjection::etag(), $etag)) {
            abort(response()->json(['status' => false, 'message' => __('api.VERSION_CONFLICT'),
                'code' => 'VERSION_CONFLICT', 'data' => null], 412)->header('Cache-Control', 'no-store'));
        }
    }

    private function audit(string $subjectType, string $subjectId, string $actorId, ?string $correlationId,
        array $from, array $to): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => $actorId, 'event_type' => 'storefront_text.updated',
            'subject_type' => $subjectType, 'subject_id' => $subjectId === 'refund_policy' ? null : $subjectId,
            'correlation_id' => $correlationId ?? (string) Str::uuid(),
            'safe_metadata' => json_encode(['from' => $from, 'to' => $to], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }
}
