<?php

namespace Tests\Unit;

use App\Purchasing\PurchaseOrderRevisionService;
use Tests\TestCase;

final class PurchaseOrderRevisionServiceTest extends TestCase
{
    public function test_canonical_revision_service_matches_approved_v2_utf8_vector(): void
    {
        $source = file_get_contents(base_path('../docs/development/F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md'));
        self::assertIsString($source);
        self::assertSame(1, preg_match('/### Corrected version-2 fixture bytes.*?```json\R(.*?)\R```/s', $source, $match));
        $bytes = $match[1];
        self::assertSame(999, strlen($bytes));
        self::assertSame('83bbd846b824ac9a1f2a10b643ea1405b5ce5425d2310a12961f734b5e697796', hash('sha256', $bytes));
        $fixture = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        $method = new \ReflectionMethod(PurchaseOrderRevisionService::class, 'canonicalRevision');

        self::assertSame($bytes, $method->invoke(app(PurchaseOrderRevisionService::class), $fixture));
    }
}
