<?php

namespace App\Identity\Customer;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The local sign-in's token, straight from the Firebase Auth emulator.
 *
 * Sign-up first and sign-in second, because the emulator holds the account after the
 * first call and refuses to create it twice. The API key is the emulator's
 * placeholder: it checks none.
 */
final class EmulatorDevSignIn implements DevSignIn
{
    public function token(string $email, string $password): string
    {
        $host = (string) config('customer_identity.auth_emulator_host');
        // A missing host is a configuration mistake, not an outage, and it must not read
        // like one: 500 here, 503 below.
        abort_if($host === '', 500, 'The local sign-in needs FIREBASE_AUTH_EMULATOR_HOST.');

        $base = 'http://'.$host.'/identitytoolkit.googleapis.com/v1/accounts:';
        $body = ['email' => $email, 'password' => $password, 'returnSecureToken' => true];
        $this->post($base.'signUp?key=emulator', $body);
        $signedIn = $this->post($base.'signInWithPassword?key=emulator', $body);
        abort_unless($signedIn->successful() && is_string($signedIn->json('idToken')), 503,
            'The Auth emulator refused the local sign-in account.');

        // The emulator creates accounts unverified, and the customer policy refuses an
        // unverified principal with 403 EMAIL_VERIFICATION_REQUIRED. Marking it verified
        // and signing in again is what makes the token carry the claim the policy reads.
        $updated = $this->post($base.'update?key=emulator',
            ['idToken' => (string) $signedIn->json('idToken'), 'emailVerified' => true]);
        // Discarding this answer would return an unverified token and let the failure
        // surface as the same 403 on the next request with nothing in the log, which is
        // the shape this whole change exists to remove.
        abort_unless($updated->successful(), 503, 'The Auth emulator did not verify the local sign-in account.');
        $verified = $this->post($base.'signInWithPassword?key=emulator', $body);
        abort_unless($verified->successful() && is_string($verified->json('idToken')), 503,
            'The Auth emulator refused the local sign-in account.');

        return (string) $verified->json('idToken');
    }

    /** @param array<string,mixed> $body */
    private function post(string $url, array $body): Response
    {
        try {
            return Http::acceptJson()->connectTimeout(2)->timeout(5)->post($url, $body);
        } catch (ConnectionException $exception) {
            Log::warning('The Auth emulator did not answer the local sign-in.', ['url' => $url]);
            abort(503, 'The Auth emulator did not answer.');
        }
    }
}
