<?php

namespace Tests\Feature;

use Tests\MySqlSuiteTestCase;

/**
 * The admin surface in a production environment.
 *
 * The whole suite runs with `APP_ENV=testing`, where the admin routes used to be registered unconditionally - so no
 * test could have caught that they did not exist anywhere else. This case boots the application as production in a
 * separate process, twice: once with admin identity configured, and once without it, which is the deployment that would
 * otherwise look like a broken address.
 */
final class F14AdminSurfaceProductionTest extends MySqlSuiteTestCase
{
    public function test_a_configured_deployment_serves_the_admin_surface_in_production(): void
    {
        $probe = $this->probe(true);

        self::assertSame('production', $probe['environment']);
        self::assertTrue($probe['admin_identity_enabled']);
        self::assertGreaterThan(100, $probe['admin_route_count'],
            'The admin surface must exist outside the test runner, or the panel is unreachable in production.');
        self::assertTrue($probe['admin_picks_present']);
        self::assertFalse($probe['dev_login_present'], 'The dev login mints a session without a password; it stays testing-only.');
        // Registered is not guarded. The route table being present proves the panel exists; these prove it refuses.
        // The route table proves the panel exists; these prove the request reaches the guarded admin stack rather than
        // falling through to a 404 from the router. The probe dumps what the router matched, so "registered but not
        // matched" and "matched and refused" cannot be confused.
        self::assertSame('api/v1/admin/me', $probe['admin_status']['matched']['uri'] ?? null);
        self::assertContains('App\\Identity\\AuditIdentityFailures', $probe['admin_status']['matched']['middleware'] ?? []);
        self::assertNotSame(200, $probe['admin_status']['status'], 'An anonymous admin read must never be answered.');
        self::assertSame('api/v1/admin/auth/login', $probe['admin_login_status']['matched']['uri'] ?? null);
        // The status itself is 404 RESOURCE_NOT_FOUND, which is the identity layer's deliberate answer for a request with
        // no session or no seeded owner: a stranger cannot tell the panel from a wrong address.
        self::assertSame(404, $probe['admin_status']['status']);
        // Login is the one operation that must be reachable before an owner exists, so the guard must not stop it: it
        // reaches the controller instead of answering the 404 the authenticated paths give. What the controller then
        // says depends on the database - this probe has none, so its first query fails and the answer is a 500. The 422
        // a malformed body gets, and the 401 a wrong password gets, are covered by the identity feature tests, which run
        // against a seeded owner.
        self::assertNotSame(404, $probe['admin_login_status']['status'],
            'Login must not be blocked by a guard that needs an owner. Probe: '.json_encode($probe));
        self::assertSame(200, $probe['health_status']['status'], 'The application itself stays up.');
    }

    public function test_an_unconfigured_deployment_closes_the_admin_surface_and_keeps_the_shop_up(): void
    {
        $probe = $this->probe(false);

        self::assertFalse($probe['admin_identity_enabled']);
        self::assertSame(0, $probe['admin_route_count'], 'Nothing admin is registered without admin identity.');
        // A 503 with a code, not a 404: an operator has to see a configuration problem, not a wrong address.
        self::assertSame(503, $probe['admin_status']['status']);
        self::assertSame('ADMIN_SURFACE_CLOSED', $probe['admin_status']['code']);
        self::assertStringContainsString('no-store', (string) $probe['admin_status']['cache_control']);
        self::assertSame(200, $probe['health_status']['status'], 'An unconfigured panel must never take the storefront down.');
    }

    /** @return array<string, mixed> */
    private function probe(bool $configured): array
    {
        if (! function_exists('proc_open')) {
            $this->fail('A separate process is required: APP_ENV cannot change inside a booted application.');
        }
        $environment = ['APP_ENV' => 'production', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('p', 32)),
            'ADMIN_IDENTITY_ENABLED' => $configured ? '1' : '0', 'APP_DEBUG' => 'false',
            'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array', 'LOG_CHANNEL' => 'errorlog', 'PATH' => (string) getenv('PATH')];
        $process = proc_open([PHP_BINARY, __DIR__.'/../Support/admin_surface_probe.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
        $this->assertIsResource($process);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $this->assertSame(0, $exit, 'The production probe failed: '.$stderr.' '.$stdout);

        return json_decode((string) $stdout, true, flags: JSON_THROW_ON_ERROR);
    }
}
