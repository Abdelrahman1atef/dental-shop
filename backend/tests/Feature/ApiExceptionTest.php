<?php

namespace Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\OriginMismatchException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use Throwable;

final class ApiExceptionTest extends TestCase
{
    public function test_shared_golden_failure_envelope_matches_the_actual_exception_renderer(): void
    {
        Route::get('/api/v1/architecture-golden-failure', function (): never {
            abort(403);
        });

        $golden = json_decode(file_get_contents(dirname(__DIR__, 3).'/docs/architecture/golden/api-error-envelope-v1.json'), true, flags: JSON_THROW_ON_ERROR);
        $response = $this->getJson('/api/v1/architecture-golden-failure', ['Accept-Language' => 'en']);

        $response->assertForbidden()->assertJsonPath('status', $golden['status'])
            ->assertJsonPath('code', $golden['code'])->assertJsonPath('data', $golden['data']);
        self::assertSame(array_keys($golden), array_keys($response->json()));
        self::assertNotSame('', $response->json('message'));
        self::assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
    }

    public static function failures(): array
    {
        return [
            [new AuthenticationException, 401, 'UNAUTHENTICATED'],
            [new AuthorizationException, 403, 'FORBIDDEN'],
            [new TokenMismatchException, 403, 'CSRF_FAILED'],
            [new OriginMismatchException, 403, 'CSRF_FAILED'],
            [new HttpException(429, '', null, ['Retry-After' => '30']), 429, 'RATE_LIMIT_EXCEEDED'],
            [new HttpException(503), 503, 'SERVICE_UNAVAILABLE'],
            [new RuntimeException('private diagnostic'), 500, 'INTERNAL_ERROR'],
        ];
    }

    #[DataProvider('failures')]
    public function test_api_failures_have_safe_localized_envelopes(Throwable $exception, int $status, string $code): void
    {
        Route::get('/api/v1/test-failure', fn () => throw $exception);
        config(['app.debug' => true]);

        $response = $this->getJson('/api/v1/test-failure', [
            'Accept-Language' => 'en',
            'X-Request-ID' => 'untrusted',
        ]);

        $response->assertStatus($status)->assertExactJson([
            'status' => false,
            'message' => __("api.$code", [], 'en'),
            'code' => $code,
            'data' => null,
        ]);
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));

        if ($status === 429) {
            $response->assertHeader('Retry-After', '30');
        }
    }

    public function test_validation_preserves_the_field_map(): void
    {
        Route::post('/api/v1/test-validation', fn (Request $request) => $request->validate([
            'quantity' => ['required'],
        ]));

        $this->postJson('/api/v1/test-validation', [], ['Accept-Language' => 'fr'])
            ->assertUnprocessable()
            ->assertExactJson([
                'status' => false,
                'message' => 'البيانات المدخلة غير صالحة.',
                'code' => 'VALIDATION_ERROR',
                'data' => null,
                'errors' => ['quantity' => ['حقل quantity مطلوب.']],
            ]);
    }

    public function test_framework_csrf_bootstrap_returns_cookies_and_correlation(): void
    {
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->get('/sanctum/csrf-cookie')->assertNoContent()
            ->assertCookie('XSRF-TOKEN', encrypted: false)
            ->assertCookie(config('session.cookie'))
            ->assertHeader('X-Request-ID');
    }

    public function test_correlation_is_unique_on_framework_responses(): void
    {
        Route::get('/api/v1/test-response', fn () => new Response('synthetic fixture'));

        $first = $this->get('/api/v1/test-response')->assertOk()->headers->get('X-Request-ID');
        $second = $this->get('/api/v1/test-response')->assertOk()->headers->get('X-Request-ID');

        $this->assertTrue(Str::isUuid($first));
        $this->assertTrue(Str::isUuid($second));
        $this->assertNotSame($first, $second);
    }

    public function test_method_error_preserves_allow_header(): void
    {
        Route::get('/api/v1/test-method', fn () => response()->noContent());

        $this->postJson('/api/v1/test-method')
            ->assertMethodNotAllowed()
            ->assertHeader('Allow', 'GET, HEAD')
            ->assertJsonPath('code', 'METHOD_NOT_ALLOWED');
    }
}
