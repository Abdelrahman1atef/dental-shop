<?php

namespace App\Picking;

use DateTimeInterface;

/**
 * The one shipment row the dispatch answers with.
 *
 * The carrier fields and the handover moment are what the record exists for: they are the shop's only evidence that the
 * box left with somebody, so the answer carries them rather than an id the caller has to resolve.
 */
final class ShipmentProjection
{
    /** @return array<string, mixed> */
    public static function detail(object $shipment): array
    {
        return [
            'id' => (string) $shipment->id,
            'order_id' => (string) $shipment->order_id,
            'carrier_code' => (string) $shipment->carrier_code,
            'carrier_reference' => (string) $shipment->carrier_reference,
            'handover_at' => self::utc($shipment->handover_at),
            'evidence_id' => (string) $shipment->evidence_id,
            'dispatched_by' => (string) $shipment->dispatched_by,
            'dispatched_at' => self::utc($shipment->created_at),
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
