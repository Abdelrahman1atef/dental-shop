<?php

namespace App\Payments;

use DateTimeInterface;

/**
 * One cash-on-delivery collection, as the panel reads it.
 *
 * The amount and the moment are the point: a collection is somebody saying what came back from a handover, so the answer
 * carries the gross figure, when it was collected, when it is due to be remitted, and the evidence it rests on. It
 * deliberately carries no fee, net or settlement figure - none of those exist until a settlement is recorded, and an
 * answer that invented them would be a number the shop cannot stand behind.
 */
final class CodCollectionProjection
{
    /** @return array<string, mixed> */
    public static function detail(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'shipment_id' => (string) $row->shipment_id,
            'gross_collected' => (string) $row->gross_collected,
            'currency' => 'EGP',
            'collected_at' => self::utc($row->collected_at),
            'remittance_due_at' => self::utc($row->remittance_due_at),
            'status' => (string) $row->status,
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
