<?php

namespace App\Purchasing;

use Illuminate\Support\Carbon;

/**
 * F07-API-011, F07-API-012, F14-API-016 and F14-API-017: a purchase order and an approval as a reader sees them.
 *
 * These two bodies were built inside `PurchaseOrderController` and are moved here so that `tests/Support/export_admin_read_inventory.php`
 * can call them: the inventory pins a read body only when the projection that produces it is a function of a row, and a
 * private controller method is not. Nothing about the shape changed in the move, which is what makes the pinned bodies
 * the evidence of what the panel was decoding rather than a second description of it.
 *
 * The unit cost is formatted by `cost()` because the wire shape of a PO line is six decimal places. It lives here rather
 * than in `PurchaseOrderRevisionService`, which now delegates, because the formatter describes the shape a reader
 * receives.
 */
final class PurchaseOrderProjection
{
    /**
     * The detail body, or the list body when `$list` is true: the list read is the same object without the commitment
     * evidence id, because that id is what a reader needs to commit and the list is not where they commit from.
     *
     * @param  array<int, object>  $lines  the PO's lines, joined to their SKUs so `sku_id` is the public id
     * @return array<string, mixed>
     */
    public static function detail(object $po, array $lines, bool $list = false): array
    {
        $dto = [
            'id' => (string) $po->id,
            'po_number' => $po->po_number,
            'distributor_id' => (string) $po->distributor_id,
            'status' => $po->status,
            'owner_approval_id' => $po->owner_approval_id === null ? null : (string) $po->owner_approval_id,
            'committed_at' => $po->committed_at === null ? null : Carbon::parse($po->committed_at, 'UTC')->toISOString(),
            'currency' => 'EGP',
            'version' => (int) $po->version,
            'items' => array_map(static fn ($l): array => [
                'id' => (string) $l->id,
                'sku_id' => $l->public_id,
                'ordered_qty' => (int) $l->ordered_qty,
                'unit_cost' => self::cost((string) $l->unit_cost),
                'received_qty' => 0,
                'distributor_quote_id' => $l->distributor_quote_id === null ? null : (string) $l->distributor_quote_id,
                'source_document_id' => $l->source_document_id === null ? null : (string) $l->source_document_id,
            ], $lines),
        ];

        if (! $list) {
            $dto['commitment_evidence_id'] = $po->commitment_evidence_id === null ? null : (string) $po->commitment_evidence_id;
        }

        return $dto;
    }

    /**
     * The approval body. The list read answers without `evidence_id` and the detail read answers with it, which is the
     * difference between the two operations rather than two descriptions of one row.
     *
     * @return array<string, mixed>
     */
    public static function approval(object $row, bool $withEvidence): array
    {
        $dto = [
            'id' => (string) $row->id,
            'subject_type' => $row->subject_type,
            'subject_id' => (string) $row->subject_id,
            'subject_version' => (int) $row->subject_version,
            'decision' => $row->decision,
            'approver_id' => (string) $row->approver_id,
            'reason' => $row->reason,
            'decided_at' => Carbon::parse($row->decided_at, 'UTC')->toISOString(),
        ];

        if ($withEvidence) {
            $dto['evidence_id'] = $row->evidence_id === null ? null : (string) $row->evidence_id;
        }

        return $dto;
    }

    /** The EGP amount on the wire: six decimal places, and a value the column could not hold is a server fault. */
    public static function cost(string $value): string
    {
        abort_unless(preg_match('/\A([0-9]+)(?:\.([0-9]{1,6}))?\z/', $value, $matches), 503);

        return $matches[1].'.'.str_pad($matches[2] ?? '', 6, '0');
    }
}
