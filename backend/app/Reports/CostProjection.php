<?php

namespace App\Reports;

use DateTimeInterface;

/**
 * The two cost records, as the panel reads them.
 *
 * A shipment cost can carry a null amount, and that null is the point: "we do not know what this delivery cost" is a
 * different fact from zero, and the reports that consume it have to be able to say "incomplete" rather than count a zero.
 */
final class CostProjection
{
    /** @return array<string, mixed> */
    public static function shipmentCost(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'shipment_id' => (string) $row->shipment_id,
            'cost_type' => (string) $row->cost_type,
            'amount' => $row->amount === null ? null : (string) $row->amount,
            'currency' => 'EGP',
            'evidence_id' => $row->evidence_id === null ? null : (string) $row->evidence_id,
            'recorded_by' => (string) $row->recorded_by,
            'recorded_at' => self::utc($row->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function expense(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'expense_type' => (string) $row->expense_type,
            'classification' => (string) $row->classification,
            'order_id' => $row->order_id === null ? null : (string) $row->order_id,
            'amount' => (string) $row->amount,
            'currency' => 'EGP',
            'incurred_on' => (string) $row->incurred_on,
            'evidence_id' => (string) $row->evidence_id,
            'recorded_by' => (string) $row->recorded_by,
            'recorded_at' => self::utc($row->created_at),
        ];
    }

    private static function utc(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $moment = $value instanceof DateTimeInterface ? $value : new \DateTimeImmutable((string) $value);

        return $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
