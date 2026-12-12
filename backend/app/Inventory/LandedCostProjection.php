<?php

namespace App\Inventory;

/**
 * Canonical F07 landed cost representations, shared by the read endpoint and the
 * capture response so one row is never described two ways.
 *
 * DEP-013 keeps the derived side out of this projection: there is no allocated
 * share, no landed unit cost and no margin, because none of those exist yet.
 */
final class LandedCostProjection
{
    /** The migration CHECK is the authority; keep these two lists in step. */
    public const COST_TYPES = ['freight', 'customs', 'handling', 'insurance', 'other'];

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
}
