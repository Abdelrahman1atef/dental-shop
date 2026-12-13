<?php

namespace App\Inventory;

use Carbon\CarbonImmutable;

/** Calendar-day eligibility shared by QC release and stock availability. */
final class LotShelfLife
{
    public static function allows(?string $expiry, bool $required, ?int $minimumDays, CarbonImmutable $today): bool
    {
        if ($expiry === null) {
            return ! $required && $minimumDays === null;
        }
        if ($required && $minimumDays === null) {
            return false;
        }

        return $today->startOfDay()->diffInDays(CarbonImmutable::parse($expiry, 'UTC')->startOfDay(), false)
            >= ($minimumDays ?? 0);
    }

    public static function sql(): string
    {
        return '((lots.expiry_date IS NULL AND skus.expiry_required = 0 AND skus.min_remaining_days IS NULL)
            OR (lots.expiry_date IS NOT NULL AND (skus.expiry_required = 0 OR skus.min_remaining_days IS NOT NULL)
                AND DATEDIFF(lots.expiry_date, ?) >= COALESCE(skus.min_remaining_days, 0)))';
    }
}
