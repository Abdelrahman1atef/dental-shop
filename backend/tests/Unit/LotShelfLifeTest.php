<?php

namespace Tests\Unit;

use App\Inventory\LotShelfLife;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

final class LotShelfLifeTest extends TestCase
{
    public function test_required_expiry_and_configured_minimum_never_default_to_zero(): void
    {
        $today = CarbonImmutable::parse('2026-12-13', 'UTC');
        self::assertFalse(LotShelfLife::allows(null, true, 0, $today));
        self::assertFalse(LotShelfLife::allows('2027-01-01', true, null, $today));
        self::assertFalse(LotShelfLife::allows(null, false, 4, $today));
        self::assertTrue(LotShelfLife::allows(null, false, null, $today));
    }

    public function test_calendar_day_threshold_excludes_expired_or_insufficient_lots(): void
    {
        $today = CarbonImmutable::parse('2026-12-13T23:59:00Z');
        self::assertTrue(LotShelfLife::allows('2026-12-15', true, 2, $today));
        self::assertFalse(LotShelfLife::allows('2026-12-15', true, 2, $today->addDay()));
        self::assertFalse(LotShelfLife::allows('2026-12-12', false, null, $today));
    }
}
