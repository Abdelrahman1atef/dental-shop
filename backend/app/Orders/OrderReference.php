<?php

namespace App\Orders;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The human-facing order reference: `ORD-` and six characters from an alphabet without confusables.
 *
 * The owner asked for a number that is short and easy to say out loud. The alphabet drops the characters
 * people misread or mistype when reading a reference to somebody on the phone: no O or 0, no I, 1 or L, and
 * no U, so a random string cannot spell something unfortunate. Six characters over thirty symbols is 729
 * million references, and a collision is refused and replaced rather than trusted to chance.
 */
final class OrderReference
{
    /** 2-9 and the capitals of A-Z without I, L, O and U: thirty symbols, none of them confusable. */
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public const LENGTH = 6;

    public const PREFIX = 'ORD-';

    /** How many times a taken reference is replaced before the caller is told the pool is unusable. */
    private const ATTEMPTS = 8;

    public static function random(): string
    {
        $reference = '';
        for ($index = 0; $index < self::LENGTH; $index++) {
            $reference .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return self::PREFIX.$reference;
    }

    /**
     * A reference `$taken` says nothing holds yet.
     *
     * The question is asked rather than assumed, because the same generator serves the migration that
     * backfills old orders and the checkout that creates new ones, and neither may hand out a value the
     * other has already used.
     */
    public static function unique(callable $taken): string
    {
        for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
            $reference = self::random();
            if (! $taken($reference)) {
                return $reference;
            }
        }

        throw new RuntimeException('No free order reference after '.self::ATTEMPTS.' attempts.');
    }

    /** The same question, asked of the orders table. */
    public static function next(): string
    {
        return self::unique(static fn (string $reference): bool => DB::table('orders')
            ->where('order_number', $reference)->exists());
    }
}
