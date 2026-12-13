<?php

namespace App\Picking;

use Illuminate\Support\Carbon;

/**
 * The pick a screen reads: what the order asked for, which reservations it allocates, and how far it has got.
 *
 * Every public identifier is a decimal string, as everywhere else in the admin surface, and the projection carries no
 * cost or valuation: a picker needs the quantity and the lot, not the price.
 */
final class PickProjection
{
    /** @param object $pick a row of `picks` */
    public static function summary(object $pick): array
    {
        return ['id' => (string) $pick->id, 'order_id' => (string) $pick->order_id,
            'status' => (string) $pick->status, 'revision' => (int) $pick->revision,
            'created_at' => self::utc($pick->created_at), 'packed_at' => self::utc($pick->packed_at),
            'validated_at' => self::utc($pick->validated_at)];
    }

    /**
     * @param  object  $pick  a row of `picks`
     * @param  list<object>  $lines  rows of `pick_pack_lines`, in id order
     * @param  list<object>  $exceptions  rows of `pick_exceptions`, in id order
     */
    public static function detail(object $pick, array $lines, array $exceptions): array
    {
        return self::summary($pick) + [
            'lines' => array_map(static fn (object $line): array => [
                'pick_pack_line_id' => (string) $line->id, 'reservation_id' => (string) $line->reservation_id,
                'lot_id' => $line->lot_id === null ? null : (string) $line->lot_id,
                'quantity' => (int) $line->quantity, 'status' => (string) $line->status,
                'reversed_at' => self::utc($line->reversed_at),
                'reversal_reason' => $line->reversal_reason === null ? null : (string) $line->reversal_reason,
            ], $lines),
            'exceptions' => array_map(static fn (object $exception): array => [
                'id' => (string) $exception->id,
                'pick_pack_line_id' => $exception->pick_pack_line_id === null ? null : (string) $exception->pick_pack_line_id,
                'reservation_id' => (string) $exception->reservation_id,
                'reason' => (string) $exception->reason, 'recorded_at' => self::utc($exception->created_at),
            ], $exceptions),
        ];
    }

    public static function pickEtag(string $id, int $version): string
    {
        return '"v'.$version.'-pick-'.$id.'-v1"';
    }

    private static function utc(mixed $value): ?string
    {
        return $value === null ? null : Carbon::parse((string) $value, 'UTC')->format('Y-m-d\TH:i:s\Z');
    }
}
