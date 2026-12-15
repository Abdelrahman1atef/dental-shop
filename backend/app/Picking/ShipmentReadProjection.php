<?php

namespace App\Picking;

use App\Identity\AdminIdentity;
use DateTimeInterface;

/**
 * F05-API-010 and F05-API-011: the shipment as a reader sees it.
 *
 * A shipment names its handover document by foreign key, and the proof that a person chose that paper in a session is a
 * separate staging row that the dispatch consumed. Three rows, one event, so the detail answers them as one object
 * instead of handing the caller an id and leaving the join to whoever renders it. `detail()` returns null when the three
 * rows do not agree: a shipment whose document its own handover never consumed is a claim nobody can vouch for, and the
 * controller refuses it rather than drawing it.
 */
final class ShipmentReadProjection
{
    public const HANDOVER_TYPE = AdminIdentity::DISPATCH_HANDOVER;

    /** @return array<string, mixed> */
    public static function summary(object $shipment): array
    {
        return [
            'id' => (string) $shipment->id,
            'order_id' => (string) $shipment->order_id,
            'order_number' => (string) $shipment->order_number,
            'carrier_code' => (string) $shipment->carrier_code,
            'carrier_reference' => (string) $shipment->carrier_reference,
            'handover_at' => self::utc($shipment->handover_at),
            'dispatched_at' => self::utc($shipment->created_at),
        ];
    }

    /**
     * The shipment and the handover that produced it, as one fact, or null when the rows do not agree.
     *
     * The refusal cases are the interesting ones: no stage at all is a document a previous handover left behind, a stage
     * still `staged` is one nothing ever took, and a stage of another type is a quote's terms attached to a parcel.
     *
     * @return array<string, mixed>|null
     */
    public static function detail(object $shipment, ?object $stage, ?object $document): ?array
    {
        if (! self::consumed($shipment, $stage, $document)) {
            return null;
        }

        return self::summary($shipment) + [
            // The name, not the id: "Dispatched by 1" is not something an operator can act on. The controller joins
            // the account, so this field carries the person and the screen needs no second read to name them.
            // The list answer, F05-API-009, uses this same field name for the account id. Neither is a substitute
            // for the other, so a reader moving between the two endpoints has to check which one they hold.
            'dispatched_by' => (string) $shipment->dispatched_by_name,
            'evidence' => [
                'id' => (string) $document->id,
                'document_type' => (string) $document->document_type,
                'original_name' => $document->original_name === null ? null : (string) $document->original_name,
                'mime_type' => (string) $document->mime_type,
                'byte_size' => (int) $document->byte_size,
                'staged_at' => self::utc($stage->created_at),
                'consumed_at' => self::utc($stage->consumed_at),
                'state' => (string) $stage->state,
            ],
        ];
    }

    /** Whether this shipment's document is the one its own handover consumed. */
    public static function consumed(object $shipment, ?object $stage, ?object $document): bool
    {
        return $document !== null && $stage !== null
            && (string) $stage->evidence_id === (string) $shipment->evidence_id
            && (string) $stage->document_type === self::HANDOVER_TYPE
            && (string) $stage->state === 'consumed'
            && $stage->consumed_at !== null;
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
