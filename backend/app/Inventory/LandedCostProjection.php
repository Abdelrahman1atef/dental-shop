<?php

namespace App\Inventory;

use Illuminate\Support\Carbon;

/**
 * Canonical F07 landed cost representations, shared by the read endpoint and the
 * capture response so one row is never described two ways.
 *
 * DEP-013 keeps the derived side out of this projection: there is no allocated
 * share, no landed unit cost and no margin, because none of those exist yet.
 */
final class LandedCostProjection
{
    public const COST_TYPES = ['freight', 'customs', 'handling', 'insurance', 'other'];

    public const COST_STATUSES = ['unknown', 'documented'];

    public static function row(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'receipt_line_id' => (string) $row->receipt_line_id,
            'cost_type' => $row->cost_type,
            'amount' => self::amount((string) $row->amount),
            'currency' => $row->currency,
            'allocation_basis' => $row->allocation_basis,
            'evidence_id' => (string) $row->evidence_id,
            'original_allocation_id' => $row->original_allocation_id === null ? null : (string) $row->original_allocation_id,
            'cost_status' => $row->cost_status,
            'created_at' => self::utc($row->created_at),
            'created_by' => (string) $row->created_by,
        ];
    }

    /** A signed decimal string with at least two fraction digits, never a float round trip. */
    public static function amount(string $value): string
    {
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        $parts = explode('.', $value, 2);
        $whole = $parts[0] === '' ? '0' : $parts[0];
        $fraction = str_pad(rtrim($parts[1] ?? '', '0'), 2, '0');

        return ($negative ? '-' : '').$whole.'.'.$fraction;
    }

    public static function utc(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}
