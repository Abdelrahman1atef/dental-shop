<?php

namespace Tests\Unit;

use App\Inventory\CountProjection;
use Tests\TestCase;

/**
 * Unit coverage for the canonical Stage 3 representations. No database: the
 * projections are pure functions of a row and its lines.
 */
final class F06CountProjectionTest extends TestCase
{
    private function countRow(): object
    {
        return (object) ['id' => 7, 'reference' => 'SC-7', 'counted_by' => 3,
            'started_at' => '2026-12-12 00:00:00', 'completed_at' => null,
            'status' => 'open', 'version' => 2];
    }

    public function test_summary_carries_string_ids_utc_times_and_an_empty_item_list(): void
    {
        $summary = CountProjection::summary($this->countRow());

        self::assertSame(['id', 'reference', 'counted_by', 'started_at', 'completed_at', 'status', 'version', 'items'],
            array_keys($summary));
        self::assertSame('7', $summary['id']);
        self::assertSame('3', $summary['counted_by']);
        self::assertSame('2026-12-12T00:00:00.000000Z', $summary['started_at']);
        self::assertNull($summary['completed_at']);
        self::assertSame([], $summary['items']);
    }

    public function test_detail_keeps_the_summary_and_appends_the_exact_lines(): void
    {
        $line = (object) ['id' => 11, 'lot_id' => 5, 'bucket' => 'released', 'system_qty' => 10,
            'counted_qty' => 8, 'recount_qty' => null, 'balance_version' => 1];

        $detail = CountProjection::detail($this->countRow(), [$line]);

        self::assertSame('SC-7', $detail['reference']);
        self::assertCount(1, $detail['items']);
        self::assertSame(['id', 'lot_id', 'bucket', 'system_qty', 'counted_qty', 'recount_qty', 'balance_version'],
            array_keys($detail['items'][0]));
        self::assertSame('11', $detail['items'][0]['id']);
        self::assertSame(8, $detail['items'][0]['counted_qty']);
        self::assertNull($detail['items'][0]['recount_qty']);
    }

    public function test_a_recount_quantity_replaces_the_initial_observation_in_the_detail(): void
    {
        $line = (object) ['id' => 11, 'lot_id' => 5, 'bucket' => 'released', 'system_qty' => 10,
            'counted_qty' => 8, 'recount_qty' => 9, 'balance_version' => 1];

        $detail = CountProjection::detail($this->countRow(), [$line]);

        self::assertSame(8, $detail['items'][0]['counted_qty']);
        self::assertSame(9, $detail['items'][0]['recount_qty']);
    }

    public function test_adjustment_serialises_the_delta_as_a_string_and_keeps_null_links(): void
    {
        $adjustment = CountProjection::adjustment((object) ['id' => 4, 'count_line_id' => 11,
            'quantity_delta' => -2, 'requested_by' => 3, 'checker_id' => null, 'approval_id' => null,
            'status' => 'pending', 'movement_id' => null, 'reason' => 'short', 'version' => 1]);

        self::assertSame('-2', $adjustment['quantity_delta']);
        self::assertSame('4', $adjustment['id']);
        self::assertNull($adjustment['checker_id']);
        self::assertNull($adjustment['movement_id']);
    }

    public function test_etags_name_the_aggregate_and_its_version(): void
    {
        self::assertSame('"v3-stock-count-7-v1"', CountProjection::countEtag('7', 3));
        self::assertSame('"v2-stock-adjustment-9-v1"', CountProjection::adjustmentEtag('9', 2));
    }
}
