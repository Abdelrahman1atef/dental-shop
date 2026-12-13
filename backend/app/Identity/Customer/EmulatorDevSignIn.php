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
        abort_unless($signedIn->successful() && is_string($signedIn->json('idToken'))
            && is_string($signedIn->json('localId')), 503, 'The Auth emulator refused the local sign-in account.');

        // The emulator creates accounts unverified, and the customer policy refuses an
        // unverified principal with 403 EMAIL_VERIFICATION_REQUIRED. Marking it verified
        // through the user's own endpoint does not take: it answers 200 and leaves the
        // flag false, which is measured rather than guessed. The admin endpoint is the
        // one that applies it, and the token has to be issued after it, because the claim
        // the policy reads is baked into the token.
        $project = (string) config('customer_identity.project_id');
        abort_if($project === '', 500, 'The local sign-in needs FIREBASE_PROJECT_ID.');
        $updated = $this->post('http://'.$host.'/identitytoolkit.googleapis.com/v1/projects/'.$project.'/accounts:update',
            ['localId' => (string) $signedIn->json('localId'), 'emailVerified' => true],
            ['Authorization' => 'Bearer owner']);
        abort_unless($updated->successful() && $updated->json('emailVerified') === true, 503,
            'The Auth emulator did not verify the local sign-in account.');

        $verified = $this->post($base.'signInWithPassword?key=emulator', $body);
        abort_unless($verified->successful() && is_string($verified->json('idToken')), 503,
            'The Auth emulator refused the local sign-in account.');

        return (string) $verified->json('idToken');
    }

    /**
     * @param  array<string,mixed>  $body
     * @param  array<string,string>  $headers
     */
    private function post(string $url, array $body, array $headers = []): Response
    {
        try {
            return Http::acceptJson()->withHeaders($headers)->connectTimeout(2)->timeout(5)->post($url, $body);
        } catch (ConnectionException $exception) {
            Log::warning('The Auth emulator did not answer the local sign-in.', ['url' => $url]);
            abort(503, 'The Auth emulator did not answer.');
        }
    }
}
