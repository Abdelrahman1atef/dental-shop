<?php

namespace Tests\Unit;

use App\Http\ApiExceptionRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

/**
 * A 500 answers one fixed sentence on purpose, so the log is the only place the fault is
 * named. This holds that line in place: without it a missing import and a broken query
 * read identically from outside, which is exactly what cost several rounds on the popular
 * row's write.
 */
final class ApiExceptionRendererTest extends TestCase
{
    public function test_an_unhandled_exception_is_named_in_the_log_and_kept_out_of_the_body(): void
    {
        Log::spy();
        $request = Request::create('/api/v1/admin/settings/storefront-text', 'PATCH');
        $request->attributes->set('requestId', 'req-1');

        $response = ApiExceptionRenderer::render(new RuntimeException('Class "X" not found'), $request);

        self::assertSame(500, $response?->getStatusCode());
        $body = json_decode((string) $response?->getContent(), true, flags: JSON_THROW_ON_ERROR);
        // The body says nothing the client can act on, and must not start now.
        self::assertSame('INTERNAL_ERROR', $body['code']);
        self::assertStringNotContainsString('Class "X" not found', (string) $response?->getContent());

        Log::shouldHaveReceived('error')->once()->withArgs(
            static function (string $message, array $context): bool {
                return $message === 'api.unhandled_exception'
                    && $context['exception'] === RuntimeException::class
                    && $context['message'] === 'Class "X" not found'
                    && $context['request_id'] === 'req-1'
                    && $context['path'] === 'api/v1/admin/settings/storefront-text';
            },
        );
    }

    public function test_a_refusal_is_not_logged_as_a_fault(): void
    {
        Log::spy();
        $request = Request::create('/api/v1/cart', 'GET');

        // 404 is the handler's own answer, not a crash: logging it would bury the real ones.
        $response = ApiExceptionRenderer::render(
            new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException(), $request);

        self::assertSame(404, $response?->getStatusCode());
        Log::shouldNotHaveReceived('error');
    }
}
