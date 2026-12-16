<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The adjustment status vocabulary is written down in three places that cannot import each other: the client's zod
 * enum, the list read's filter, and the schema's status CHECK. `approved` lived in all three while the service wrote
 * only four values, which is the drift #332 records, so this test compares the three lists and fails when one of them
 * grows a value the others do not have.
 *
 * It reads files rather than a database, so it runs anywhere the PHP suite runs.
 */
final class AdjustmentStatusVocabularyTest extends TestCase
{
    public function test_the_client_enum_the_read_filter_and_the_schema_allow_the_same_adjustment_statuses(): void
    {
        $root = dirname(__DIR__, 3);
        $client = $this->read($root.'/admin-web/src/features/counts/countsApi.ts');
        $controller = $this->read($root.'/backend/app/Inventory/CountReadController.php');
        $migration = $this->read($root.'/backend/database/migrations/2026_12_16_000001_drop_approved_from_stock_adjustment_status.php');

        // The `adjustment` object's status line, which is the one whose values are the adjustment statuses: the same
        // file declares `bucket` and the count's own `status` beside it.
        self::assertSame(1, preg_match('/\n\s*status: z\.enum\(\[([^\]]*pending[^\]]*)\]\),/', $client, $enum),
            'The client no longer declares an adjustment status enum this test can read.');
        self::assertSame(1, preg_match("/'status' => \[([^\]]*pending[^\]]*)\], 'sort_by'/", $controller, $filter),
            'The adjustments list no longer declares a status filter this test can read.');
        self::assertSame(1, preg_match('/private const STATUSES = \[([^\]]+)\];/', $migration, $check),
            'The migration no longer declares the STATUSES constant the status CHECK is built from.');

        $fromClient = $this->values($enum[1]);
        $fromFilter = $this->values($filter[1]);
        $fromSchema = $this->values($check[1]);

        self::assertSame($fromClient, $fromFilter,
            'The adjustments list accepts a different set of statuses than the client declares, so one of them '
            .'answers a body the other cannot read.');
        self::assertSame($fromClient, $fromSchema,
            'The schema allows a different set of statuses than the client declares. A status the service cannot '
            .'write belongs in neither: see #332 for the one that was removed from all three.');
        self::assertNotContains('approved', $fromClient,
            '`approved` is written by no code path in CountCommandService; if a writer is added, this test and the '
            .'migration are what have to change with it.');
    }

    /** @return list<string> */
    private function values(string $list): array
    {
        $values = array_map(
            static fn (string $value): string => trim(trim($value), "\"'"),
            explode(',', $list),
        );
        sort($values);

        return $values;
    }

    private function read(string $path): string
    {
        $contents = @file_get_contents($path);
        self::assertNotFalse($contents, 'Expected to read '.$path.'.');

        return $contents;
    }
}
