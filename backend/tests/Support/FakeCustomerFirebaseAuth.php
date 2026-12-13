<?php

namespace Tests\Support;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebaseIdentityRejected;
use App\Identity\Customer\FirebaseIdentityUnavailable;
use App\Identity\Customer\FirebasePrincipal;

final class FakeCustomerFirebaseAuth implements CustomerFirebaseAuth
{
    /** @var array<string, FirebasePrincipal> */
    private array $principals = [];

    /** @var array<string, FirebasePrincipal> */
    private array $sessionPrincipals = [];

    private bool $unavailable = false;

    public function issue(FirebasePrincipal $principal): string
    {
        $token = 'synthetic-id-token-'.bin2hex(random_bytes(16));
        $this->principals[$token] = $principal;

        return $token;
    }

    public function setUnavailable(bool $unavailable): void
    {
        $this->unavailable = $unavailable;
    }

    /**
     * The local sign-in's token. This fake is not an emulator, so it issues one the
     * way a verifier would and lets the normal exchange run.
     */
    public function devSignInToken(string $email, string $password): string
    {
        return $this->issue(new FirebasePrincipal('synthetic-dental-project', 'dev-customer-uid',
            $email, $email, true, false, 'password', now()->timestamp, now()->timestamp));
    }

    public function verifyIdToken(string $token): FirebasePrincipal
    {
        $this->assertAvailable();

        return $this->principals[$token] ?? throw new FirebaseIdentityRejected;
    }

    public function verifySessionCookie(string $cookie): FirebasePrincipal
    {
        $this->assertAvailable();

        return $this->sessionPrincipals[$cookie] ?? throw new FirebaseIdentityRejected;
    }

    public function createSessionCookie(string $idToken, int $ttlSeconds): string
    {
        $this->assertAvailable();
        $principal = $this->principals[$idToken] ?? throw new FirebaseIdentityRejected;
        $cookie = 'synthetic-firebase-session-'.bin2hex(random_bytes(16));
        $this->sessionPrincipals[$cookie] = $principal;

        return $cookie;
    }

    private function assertAvailable(): void
    {
        if ($this->unavailable) {
            throw new FirebaseIdentityUnavailable;
        }
    }
}
