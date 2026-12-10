<?php

namespace Tests\Unit;

use App\Purchasing\ProcurementEvidenceController;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ProcurementEvidenceReadScopeTest extends TestCase
{
    public function test_legacy_distributor_and_quote_content_remains_bound_to_upload_session(): void
    {
        $controller = app(ProcurementEvidenceController::class);
        $method = new \ReflectionMethod(ProcurementEvidenceController::class, 'assertLegacyContentSession');
        $request = Request::create('/admin/procurement-evidence/1/content');
        $request->attributes->set('purchasingUser', (object) ['id' => '41']);
        $request->attributes->set('purchasingSession', (object) ['handle_hash' => 'session-a']);
        $stage = (object) ['actor_admin_id' => '41', 'session_binding' => 'session-a'];

        foreach (['distributor_terms', 'quote_terms', 'quote_quality'] as $type) {
            $method->invoke($controller, $request, $type, $stage);
        }

        $stage->session_binding = 'session-b';
        try {
            $method->invoke($controller, $request, 'quote_terms', $stage);
            self::fail('A renewed session must not read legacy quote evidence.');
        } catch (\ReflectionException $error) {
            throw $error;
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }

    public function test_po_bound_content_uses_its_separate_current_authorization_rule(): void
    {
        $controller = app(ProcurementEvidenceController::class);
        $method = new \ReflectionMethod(ProcurementEvidenceController::class, 'assertLegacyContentSession');
        $request = Request::create('/admin/procurement-evidence/1/content');
        $stage = (object) ['actor_admin_id' => 'different-uploader', 'session_binding' => 'old-session'];

        self::assertNull($method->invoke($controller, $request, 'po_line_source', $stage));
        self::assertNull($method->invoke($controller, $request, 'po_owner_decision', $stage));
        self::assertNull($method->invoke($controller, $request, 'po_commitment', $stage));
    }
}
