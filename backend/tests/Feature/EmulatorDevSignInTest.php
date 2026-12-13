<?php

namespace Tests\Feature;

use App\Identity\Customer\EmulatorDevSignIn;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * The local sign-in's token source, without an emulator.
 *
 * The emulator-gated tests cannot run in CI, and every other double reports a verified
 * principal, so nothing would fail if the verification step were removed again. These
 * three assertions are what holds it: the step happens, it is not silent when it fails,
 * and a missing configuration is not dressed up as an outage.
 */
final class EmulatorDevSignInTest extends TestCase
{
    public function test_the_account_is_verified_before_its_token_is_returned(): void
    {
        config(['customer_identity.auth_emulator_host' => '127.0.0.1:9099']);
        Http::fake([
            '*/accounts:signUp*' => Http::response(['idToken' => 'first-token']),
            '*/accounts:update*' => Http::response(['idToken' => 'first-token', 'emailVerified' => true]),
            '*/accounts:signInWithPassword*' => Http::sequence()
                ->push(['idToken' => 'unverified-token'])->push(['idToken' => 'verified-token']),
        ]);

        self::assertSame('verified-token', (new EmulatorDevSignIn)->token('dev@local.test', 'secret'));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'accounts:update')
            && $request['emailVerified'] === true
            && $request['idToken'] === 'unverified-token');
    }

    public function test_a_verification_that_fails_is_not_swallowed(): void
    {
        config(['customer_identity.auth_emulator_host' => '127.0.0.1:9099']);
        Http::fake([
            '*/accounts:signUp*' => Http::response(['idToken' => 'first-token']),
            '*/accounts:update*' => Http::response(['error' => 'refused'], 500),
            '*/accounts:signInWithPassword*' => Http::response(['idToken' => 'unverified-token']),
        ]);

        try {
            (new EmulatorDevSignIn)->token('dev@local.test', 'secret');
            self::fail('A refused verification must not return a token.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->getStatusCode());
        }
    }

    public function test_a_missing_emulator_host_is_a_configuration_error_not_an_outage(): void
    {
        config(['customer_identity.auth_emulator_host' => '']);
        Http::fake();

        try {
            (new EmulatorDevSignIn)->token('dev@local.test', 'secret');
            self::fail('A missing emulator host must refuse.');
        } catch (HttpException $exception) {
            self::assertSame(500, $exception->getStatusCode());
        }
        Http::assertNothingSent();
    }
}
