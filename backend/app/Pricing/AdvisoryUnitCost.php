<?php

namespace App\Pricing;

use InvalidArgumentException;

/** Exact receipt-backed cost comparison for admin display, never a pricing authorization rule. */
final class AdvisoryUnitCost
{
    private function __construct(
        private readonly string $weightedMillionths,
        private readonly string $quantity,
    ) {}

    /** @param iterable<array{cost: string, quantity: int}> $approvedRows */
    public static function fromApprovedRows(iterable $approvedRows): ?self
    {
        $sum = '0';
        $quantity = '0';
        foreach ($approvedRows as $row) {
            if ($row['quantity'] <= 0 || preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{6}\z/', $row['cost']) !== 1) {
                throw new InvalidArgumentException('A cost contribution needs a six-decimal EGP amount and a positive quantity.');
            }
            $sum = bcadd($sum, bcmul(str_replace('.', '', $row['cost']), (string) $row['quantity'], 0), 0);
            $quantity = bcadd($quantity, (string) $row['quantity'], 0);
        }

        return $quantity === '0' ? null : new self($sum, $quantity);
    }

    public function display(): string
    {
        // Round for display only. Add half of the divisor before taking the integer quotient in millionths.
        $roundedMillionths = bcdiv(bcadd(bcmul($this->weightedMillionths, '2', 0), $this->quantity, 0),
            bcmul($this->quantity, '2', 0), 0);

        return bcdiv($roundedMillionths, '1000000', 6);
    }

    public function isAbovePrice(string $price): bool
    {
        if (preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{2}\z/', $price) !== 1) {
            throw new InvalidArgumentException('A selling price must be a two-decimal EGP amount.');
        }

        $priceMillionths = str_replace('.', '', $price).'0000';

        return bccomp(bcmul($priceMillionths, $this->quantity, 0), $this->weightedMillionths, 0) < 0;
    }
}
