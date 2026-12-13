<?php

namespace Tests\Unit;

use App\Orders\OrderReference;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The order reference the owner asked for: short, sayable, and never handed out twice.
 *
 * These are the parts that need no database: the shape of a reference, and the rule that a taken candidate
 * is replaced rather than used.
 */
final class OrderReferenceTest extends TestCase
{
    public function test_a_reference_is_the_prefix_and_six_characters_nobody_can_misread(): void
    {
        self::assertSame(30, strlen(OrderReference::ALPHABET));
        self::assertSame(30, count(array_unique(str_split(OrderReference::ALPHABET))));
        foreach (['O', '0', 'I', '1', 'L', 'U'] as $confusable) {
            self::assertStringNotContainsString($confusable, OrderReference::ALPHABET,
                $confusable.' is the kind of character a reference read aloud gets wrong.');
        }
        // The pattern is derived from the alphabet, so this is one fact: every symbol the generator can
        // produce is a symbol the pattern accepts, and nothing else is.
        // The class without its brackets; pattern() is what wraps it.
        self::assertSame('2-9A-HJ-KM-NP-TV-Z', OrderReference::characterClass());
        self::assertSame('/\AORD-[2-9A-HJ-KM-NP-TV-Z]{6}\z/', OrderReference::pattern());
        self::assertSame([], array_values(array_filter(str_split(OrderReference::ALPHABET),
            static fn (string $symbol): bool => strpbrk($symbol, '\\^]-') !== false)),
            'A symbol that means something inside a character class would change the pattern rather than join it.');
        foreach (str_split(OrderReference::ALPHABET) as $symbol) {
            self::assertMatchesRegularExpression(OrderReference::pattern(),
                OrderReference::PREFIX.str_repeat($symbol, OrderReference::LENGTH),
                $symbol.' is in the alphabet but the pattern rejects it.');
        }
        for ($attempt = 0; $attempt < 200; $attempt++) {
            $reference = OrderReference::random();
            self::assertMatchesRegularExpression(OrderReference::pattern(), $reference);
        }
        foreach (['O', '0', 'I', '1', 'L', 'U'] as $confusable) {
            self::assertDoesNotMatchRegularExpression(OrderReference::pattern(),
                OrderReference::PREFIX.$confusable.$confusable.$confusable.$confusable.$confusable.$confusable);
        }
    }

    public function test_a_taken_reference_is_replaced_instead_of_used(): void
    {
        $asked = [];
        $reference = OrderReference::unique(static function (string $candidate) use (&$asked): bool {
            $asked[] = $candidate;

            // The first two candidates are already taken; the third is free.
            return count($asked) < 3;
        });

        self::assertCount(3, $asked, 'The generator must ask again rather than accept a taken reference.');
        self::assertSame($asked[2], $reference);
    }

    public function test_it_gives_up_rather_than_looping_forever(): void
    {
        $this->expectException(RuntimeException::class);

        OrderReference::unique(static fn (string $candidate): bool => true);
    }
}
