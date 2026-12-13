<?php

namespace App\Identity\Customer;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one-click local sign-in's session, in one place.
 *
 * It lives here rather than in the controller because it coordinates more than one
 * write — adopt or create the customer, then record the session — and a controller
 * method that does that is a command boundary the architecture rules refuse. The rule
 * is right: the sequence is the thing worth reading on its own.
 *
 * The session is a real one. The cookie is minted from a token a verifier issued, so
 * the middleware can verify what it is given; a placeholder in that column looks like a
 * session and answers 503 on every request after it.
 */
final class DevLoginSession
{
    public function __construct(
        private readonly CustomerFirebaseAuth $firebase,
        private readonly DevSignIn $devSignIn,
    ) {}

    /** @return object{handle:string,csrf:string,id:string} */
    public function create(): object
    {
        $idToken = $this->devSignIn->token('dev-customer@local.test', 'dev-customer-local-password');
        $principal = $this->firebase->verifyIdToken($idToken);
        $sessionCookie = $this->firebase->createSessionCookie(
            $idToken, (int) config('customer_identity.session_lifetime_seconds'));

        return DB::transaction(function () use ($principal, $sessionCookie): object {
            $now = now();
            $customerId = $this->customerFor($principal, $now);
            $handle = bin2hex(random_bytes(32));
            $csrf = bin2hex(random_bytes(32));
            DB::table('customer_web_sessions')->insert(['handle_hash' => hash('sha256', $handle),
                'customer_id' => $customerId, 'firebase_session_cookie_ciphertext' => Crypt::encryptString($sessionCookie),
                'csrf_hash' => hash('sha256', $csrf), 'auth_version' => 1, 'created_at' => $now,
                'expires_at' => $now->copy()->addSeconds((int) config('customer_identity.session_lifetime_seconds'))]);

            return (object) ['handle' => $handle, 'csrf' => $csrf, 'id' => (string) $customerId];
        }, 3);
    }

    /**
     * The customer row this principal belongs to, adopting one an earlier sign-in left.
     *
     * The emulator mints a new uid whenever it is restarted with an empty database, and
     * email is unique, so a row from an earlier click has to be moved to the new
     * identity rather than inserted over: an insert answers 500 on the second click of a
     * button that worked the first time.
     */
    private function customerFor(FirebasePrincipal $principal, \DateTimeInterface $now): int
    {
        $existing = DB::table('customers')->where('firebase_project_id', $principal->projectId)
            ->where('firebase_uid', $principal->uid)->first()
            ?? DB::table('customers')->where('email', $principal->email)->first();
        if ($existing !== null) {
            if ($existing->firebase_project_id !== $principal->projectId || $existing->firebase_uid !== $principal->uid) {
                DB::table('customers')->where('id', $existing->id)->update([
                    'firebase_project_id' => $principal->projectId, 'firebase_uid' => $principal->uid,
                    'updated_at' => $now]);
            }

            return (int) $existing->id;
        }

        return (int) DB::table('customers')->insertGetId(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => $principal->projectId, 'firebase_uid' => $principal->uid,
            'email' => $principal->email, 'mobile' => '201000000000', 'status' => 'active',
            'version' => 1, 'auth_version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    }
}
