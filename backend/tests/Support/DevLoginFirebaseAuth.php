<?php

namespace Tests\Support;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebaseIdentityRejected;
use App\Identity\Customer\FirebasePrincipal;

/**
 * The verifier boundary, faked for the local sign-in's own tests.
 *
 * It behaves like the emulator would: one token it issued, one session cookie minted
 * from that token, and a principal that reports the same project and uid the cookie
 * was minted for. Anything else is rejected, so a session that only looks like one
 * cannot pass.
 */
final class DevLoginFirebaseAuth implements CustomerFirebaseAuth
{
    public const ID_TOKEN = 'emulator-issued-id-token';

    public const SESSION_COOKIE = 'emulator-issued-session-cookie';

    public const PROJECT_ID = 'demo-dental-dev-login';

    public const UID = 'dev-login-uid';

    public function verifyIdToken(string $token): FirebasePrincipal
    {
        if ($token !== self::ID_TOKEN) {
            throw new FirebaseIdentityRejected();
        }

        return $this->principal();
    }

    public function verifySessionCookie(string $cookie): FirebasePrincipal
    {
        if ($cookie !== self::SESSION_COOKIE) {
            throw new FirebaseIdentityRejected();
        }

        return $this->principal();
    }

    public function createSessionCookie(string $idToken, int $ttlSeconds): string
    {
        if ($idToken !== self::ID_TOKEN) {
            throw new FirebaseIdentityRejected();
        }

        return self::SESSION_COOKIE;
    }

    public function devSignInToken(string $email, string $password): string
    {
        return self::ID_TOKEN;
    }

    private function principal(): FirebasePrincipal
    {
        return new FirebasePrincipal(self::PROJECT_ID, self::UID, 'dev-customer@local.test',
            'dev-customer@local.test', true, false, 'password', time(), time());
    }
}
