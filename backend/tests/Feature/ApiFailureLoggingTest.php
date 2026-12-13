<?php

namespace Tests\Feature;

use App\Http\ApiExceptionRenderer;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * What an api failure writes, and what it must not.
 *
 * The response body is one fixed sentence for every failure, so the log is the only place a
 * fault is named. The first two tests go through the real handler rather than calling the
 * renderer, because what was wrong before was a second writer in `bootstrap/app.php`: a unit
 * test of the renderer alone says "one record" about a renderer that is not the only one
 * writing.
 */
final class ApiFailureLoggingTest extends TestCase
{
    public function test_a_throwing_route_logs_exactly_one_record_and_keeps_the_body_generic(): void
    {
        Route::get('/api/v1/__test_boom', static fn () => throw new RuntimeException('boom'));
        Log::spy();

        $response = $this->getJson('/api/v1/__test_boom');

        $response->assertStatus(500)->assertJsonPath('code', 'INTERNAL_ERROR');
        self::assertStringNotContainsString('boom', (string) $response->getContent());
        Log::shouldHaveReceived('error')->once()->withArgs(
            static fn (string $message, array $context): bool => $message === 'api.unhandled_exception'
                && $context['exception'] === RuntimeException::class
                && $context['message'] === 'boom'
                && $context['path'] === 'api/v1/__test_boom',
        );
    }

    public function test_a_refusal_logs_nothing(): void
    {
        Log::spy();

        $this->getJson('/api/v1/__test_no_such_route')->assertStatus(404);

        Log::shouldNotHaveReceived('error');
    }

    public function test_a_broken_query_logs_its_sql_and_never_its_bindings(): void
    {
        // The bindings are the shop's customers: a phone number in a plaintext log is the thing
        // to avoid, and the fault is still readable from the SQL and the count of bindings.
        $failure = new QueryException('mysql', 'select * from orders where phone = ?',
            ['01070834448'], new PDOException('SQLSTATE[42S22]'));
        $request = Request::create('/api/v1/orders', 'GET');
        $request->attributes->set('requestId', 'req-7');
        Log::spy();

        ApiExceptionRenderer::render($failure, $request);

        Log::shouldHaveReceived('error')->once()->withArgs(
            static fn (string $message, array $context): bool => $message === 'api.unhandled_exception'
                && $context['exception'] === QueryException::class
                && $context['sql'] === 'select * from orders where phone = ?'
                && $context['bindings'] === 1
                && ! array_key_exists('message', $context)
                && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), '01070834448'),
        );
    }
}
