<?php

namespace App\Inventory;

use Illuminate\Support\Carbon;

/**
 * Canonical F06 Stage 3 representations. Shared by the read endpoints and the
 * command responses so a count or adjustment is never described two ways.
 */
final class CountProjection
{
    public static function summary(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'reference' => $row->reference,
            'counted_by' => (string) $row->counted_by,
            'started_at' => self::utc($row->started_at),
            'completed_at' => self::utc($row->completed_at),
            'status' => $row->status,
            'version' => (int) $row->version,
            'items' => [],
        ];
    }

    public static function detail(object $row, array $lines): array
    {
        return array_merge(self::summary($row), ['items' => array_map(static fn ($line) => [
            'id' => (string) $line->id,
            'lot_id' => (string) $line->lot_id,
            'bucket' => $line->bucket,
            'system_qty' => (int) $line->system_qty,
            'counted_qty' => (int) $line->counted_qty,
            'recount_qty' => $line->recount_qty === null ? null : (int) $line->recount_qty,
            'balance_version' => (int) $line->balance_version,
        ], $lines)]);
    }

    public static function adjustment(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'count_line_id' => (string) $row->count_line_id,
            'quantity_delta' => (string) $row->quantity_delta,
            'requested_by' => (string) $row->requested_by,
            'checker_id' => $row->checker_id === null ? null : (string) $row->checker_id,
            'approval_id' => $row->approval_id === null ? null : (string) $row->approval_id,
            'status' => $row->status,
            'movement_id' => $row->movement_id === null ? null : (string) $row->movement_id,
            'reason' => $row->reason,
            'version' => (int) $row->version,
        ];
    }

    public static function countEtag(string $id, int $version): string
    {
        return '"v'.$version.'-stock-count-'.$id.'-v1"';
    }

    public static function adjustmentEtag(string $id, int $version): string
    {
        return '"v'.$version.'-stock-adjustment-'.$id.'-v1"';
    }

    public static function utc(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}
