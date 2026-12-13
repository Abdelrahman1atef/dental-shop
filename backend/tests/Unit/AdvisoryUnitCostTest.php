<?php

namespace Tests\Unit;

use App\Pricing\AdvisoryUnitCost;
use PHPUnit\Framework\TestCase;

final class AdvisoryUnitCostTest extends TestCase
{
    public function test_an_empty_basis_is_unknown_not_zero(): void
    {
        self::assertNull(AdvisoryUnitCost::fromApprovedRows([]));
    }

    public function test_remaining_sellable_and_received_weights_give_different_bases(): void
    {
        $remaining = AdvisoryUnitCost::fromApprovedRows([
            ['cost' => '10.000000', 'quantity' => 2],
            ['cost' => '18.000000', 'quantity' => 6],
        ]);
        $received = AdvisoryUnitCost::fromApprovedRows([
            ['cost' => '10.000000', 'quantity' => 12],
            ['cost' => '18.000000', 'quantity' => 20],
        ]);

        self::assertSame('16.000000', $remaining?->display());
        self::assertSame('15.000000', $received?->display());
        self::assertTrue($remaining->isAbovePrice('15.00'));
        self::assertFalse($received->isAbovePrice('15.00'));
        self::assertFalse($remaining->isAbovePrice('16.00'));
    }

    public function test_the_warning_compares_the_exact_fraction_not_the_display_rounding(): void
    {
        $cost = AdvisoryUnitCost::fromApprovedRows([
            ['cost' => '10.000000', 'quantity' => 2],
            ['cost' => '10.000001', 'quantity' => 1],
        ]);

        self::assertSame('10.000000', $cost?->display());
        self::assertTrue($cost->isAbovePrice('10.00'));
        self::assertFalse($cost->isAbovePrice('10.01'));
    }

    public function test_large_quantities_and_costs_do_not_overflow_an_integer(): void
    {
        $cost = AdvisoryUnitCost::fromApprovedRows([
            ['cost' => '999999999999.999999', 'quantity' => 4294967295],
        ]);

        self::assertSame('999999999999.999999', $cost?->display());
        self::assertTrue($cost->isAbovePrice('999999999999.99'));
    }
}
