<?php

namespace Tests\Unit;

use App\Purchasing\PurchaseOrderController;
use Tests\TestCase;

final class PurchaseOrderProofScopeTest extends TestCase
{
    public function test_po_source_proof_preflight_uses_the_typed_parent_read_contract(): void
    {
        $controller = app(PurchaseOrderController::class);
        $method = new \ReflectionMethod(PurchaseOrderController::class, 'proofAuthorization');

        self::assertSame([['PERM-05'], 'F07-API-002'], $method->invoke($controller, 'distributor_terms'));
        self::assertSame([['PERM-05'], 'F07-API-007'], $method->invoke($controller, 'quote_terms'));
        self::assertSame([['PERM-05'], 'F07-API-007'], $method->invoke($controller, 'quote_quality'));
        self::assertSame([['PERM-06'], 'F07-API-011'], $method->invoke($controller, 'po_line_source'));
    }
}
