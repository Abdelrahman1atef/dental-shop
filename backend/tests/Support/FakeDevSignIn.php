<?php

namespace Tests\Support;

use App\Identity\Customer\DevSignIn;

/** The local sign-in's port, answered with the token the boundary fake accepts. */
final class FakeDevSignIn implements DevSignIn
{
    public function token(string $email, string $password): string
    {
        return DevLoginFirebaseAuth::ID_TOKEN;
    }
}
