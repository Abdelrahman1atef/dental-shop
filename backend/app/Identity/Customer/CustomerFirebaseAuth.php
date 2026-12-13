<?php

namespace App\Identity\Customer;

interface CustomerFirebaseAuth
{
    public function verifyIdToken(string $token): FirebasePrincipal;

    public function verifySessionCookie(string $cookie): FirebasePrincipal;

    public function createSessionCookie(string $idToken, int $ttlSeconds): string;


}
