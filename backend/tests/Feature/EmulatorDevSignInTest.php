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
    public function test_the_account_is_verified_through_the_endpoint_that_applies_it(): void
    {
        config(['customer_identity.auth_emulator_host' => '127.0.0.1:9099',
            'customer_identity.project_id' => 'demo-dental-e2e']);
        Http::fake([
            '*/accounts:signUp*' => Http::response(['idToken' => 'first-token', 'localId' => 'local-1']),
            '*/accounts:update*' => Http::response(['localId' => 'local-1', 'emailVerified' => true]),
            '*/accounts:signInWithPassword*' => Http::sequence()
                ->push(['idToken' => 'unverified-token', 'localId' => 'local-1'])
                ->push(['idToken' => 'verified-token', 'localId' => 'local-1']),
        ]);

        self::assertSame('verified-token', (new EmulatorDevSignIn)->token('dev@local.test', 'secret'));
        // The admin path, not the user's own: the user's own answers 200 and leaves the
        // flag false, which is the difference this whole change turns on.
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/projects/demo-dental-e2e/accounts:update')
            && $request['localId'] === 'local-1'
            && $request['emailVerified'] === true
            && $request->hasHeader('Authorization', 'Bearer owner'));
    }

    public function test_a_verification_that_does_not_take_is_not_swallowed(): void
    {
        config(['customer_identity.auth_emulator_host' => '127.0.0.1:9099',
            'customer_identity.project_id' => 'demo-dental-e2e']);
        Http::fake([
            '*/accounts:signUp*' => Http::response(['idToken' => 'first-token', 'localId' => 'local-1']),
            // A 200 that leaves the flag false is the emulator's own behaviour on the
            // wrong endpoint, so a successful status is not enough to accept.
            '*/accounts:update*' => Http::response(['localId' => 'local-1', 'emailVerified' => false]),
            '*/accounts:signInWithPassword*' => Http::response(['idToken' => 'unverified-token', 'localId' => 'local-1']),
        ]);

        try {
            (new EmulatorDevSignIn)->token('dev@local.test', 'secret');
            self::fail('A verification that did not take must not return a token.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->getStatusCode());
        }
    }

    public function test_a_missing_emulator_host_is_a_configuration_error_not_an_outage(): void
    {
        config(['customer_identity.auth_emulator_host' => '', 'customer_identity.project_id' => 'demo-dental-e2e']);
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
