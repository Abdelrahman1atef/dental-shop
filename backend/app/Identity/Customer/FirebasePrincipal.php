<?php

namespace App\Identity\Customer;

final readonly class FirebasePrincipal
{
    public function __construct(
        public string $projectId,
        public string $uid,
        public string $email,
        public string $tokenEmail,
        public bool $emailVerified,
        public bool $disabled,
        public string $provider,
        public int $authTime,
        public int $issuedAt,
    ) {}
}
