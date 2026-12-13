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

    /**
     * The shape a reference has, for the readers that need to tell a reference from the value it replaced.
     *
     * Derived from ALPHABET rather than written out beside it: two copies of the same fact drift, and the
     * direction that drifts here is a symbol added to the alphabet while the pattern keeps rejecting it, so
     * the backfill stops recognising rows it already migrated and rewrites a live reference.
     */
    public static function pattern(): string
    {
        return '/\A'.self::PREFIX.'['.self::characterClass().']{'.self::LENGTH.'}\z/';
    }

    /** ALPHABET as a regex character class, with consecutive symbols collapsed into ranges. */
    public static function characterClass(): string
    {
        $symbols = str_split(self::ALPHABET);
        sort($symbols);
        $ranges = [];
        $start = $previous = $symbols[0];
        foreach (array_slice($symbols, 1) as $symbol) {
            if (ord($symbol) === ord($previous) + 1) {
                $previous = $symbol;

                continue;
            }
            $ranges[] = $start === $previous ? $start : $start.'-'.$previous;
            $start = $previous = $symbol;
        }
        $ranges[] = $start === $previous ? $start : $start.'-'.$previous;

        return implode('', $ranges);
    }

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
     * This is a check, not a guarantee: between the question and the insert another writer could take the
     * same value, which is why `U(order_number)` is what actually prevents a duplicate and the caller has
     * to be inside a transaction that would fail on it. The question is still worth asking, because the
     * same generator serves the migration that backfills old orders and the checkout that creates new ones
     * and neither may hand out a value the other has already used.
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
