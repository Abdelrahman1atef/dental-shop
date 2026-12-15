<?php

namespace Tests\Feature;

use App\Identity\AdminIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin's one-click sign-in is a bypass, so it exists only where a test asks for it.
 *
 * The end-to-end journey signs in with it, which means the flag is set in that job and nowhere else. This pins both
 * halves: with the flag off the route answers 404 to a caller with a perfectly good owner behind it, and with the flag
 * on it issues a session. A gate that is only asserted open is not a gate, and an endpoint that quietly works because
 * the environment happens to be `testing` is the hole this test is written to keep shut.
 */
final class AdminDevLoginGateTest extends TestCase
{
    private const PASSWORD = 'Synthetic dev login owner phrase 2026';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('d', 32)), 'cache.default' => 'array',
            'admin_identity.origin' => 'http://127.0.0.1:5174']);
    }

    public function test_the_route_answers_404_when_the_flag_is_off(): void
    {
        config(['admin_identity.dev_login' => false]);
        $this->owner();

        $this->post('/api/v1/admin/auth/dev-login', [], $this->headers())->assertNotFound();
        self::assertSame(0, DB::table('admin_sessions')->count(),
            'A refused sign-in must not leave a session behind.');
    }

    public function test_the_route_answers_404_in_an_environment_that_is_not_local_or_testing(): void
    {
        // The flag alone is not enough: a deployment that copies the env file wholesale still has to be running the app
        // in an environment this sign-in is allowed in.
        config(['admin_identity.dev_login' => true]);
        $this->owner();
        app()->detectEnvironment(fn () => 'production');

        $this->post('/api/v1/admin/auth/dev-login', [], $this->headers())->assertNotFound();
        self::assertSame(0, DB::table('admin_sessions')->count());
    }

    public function test_the_route_issues_a_session_when_the_flag_is_on(): void
    {
        config(['admin_identity.dev_login' => true]);
        $ownerId = $this->owner();

        $answer = $this->post('/api/v1/admin/auth/dev-login', [], $this->headers())->assertOk();

        self::assertSame(1, DB::table('admin_sessions')->where('admin_user_id', $ownerId)->count());
        self::assertSame(1, DB::table('audit_events')->where('event_type', 'identity.dev_login')->count(),
            'A sign-in that leaves no record cannot be told apart from one that never happened.');
        self::assertNotSame('', (string) $answer->getCookie(AdminIdentity::COOKIE)?->getValue());
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['HTTP_ORIGIN' => 'http://127.0.0.1:5174', 'HTTP_ACCEPT' => 'application/json'];
    }

    private function owner(): string
    {
        app(AdminIdentity::class)->bootstrap('dev-'.Str::lower(Str::random(8)), 'Synthetic Dev Login Owner',
            self::PASSWORD);

        return (string) DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
    }
}
