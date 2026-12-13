<?php

namespace App\Identity\Customer;

interface CustomerFirebaseAuth
{
    public function verifyIdToken(string $token): FirebasePrincipal;

    public function verifySessionCookie(string $cookie): FirebasePrincipal;

    public function createSessionCookie(string $idToken, int $ttlSeconds): string;

    /**
     * A real ID token for the local one-click sign-in, from the Auth emulator.
     *
     * The sign-in has to end in a session the middleware can verify, which means the
     * cookie has to be minted from a token a verifier issued. A synthetic string in
     * that column looks like a session and is not one: the middleware tries to verify
     * it, the verifier throws, and every authenticated request answers 503.
     *
     * This is the only operation here that exists for local use, so it refuses unless
     * an emulator host is configured.
     */
    public function devSignInToken(string $email, string $password): string;
}
