<?php

namespace Tests\Support;

use App\Identity\Customer\CustomerFirebaseAuth;
use App\Identity\Customer\FirebaseIdentityRejected;
use App\Identity\Customer\FirebasePrincipal;

/** Deterministic synthetic identity shared only by isolated MySQL worker processes. */
final class ConcurrentCustomerFirebaseAuth implements CustomerFirebaseAuth
{
    private const KEY = 'isolated-concurrency-test-key-never-for-production';

    public static function issue(FirebasePrincipal $principal): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode([
            'projectId' => $principal->projectId,
            'uid' => $principal->uid,
            'email' => $principal->email,
            'tokenEmail' => $principal->tokenEmail,
            'emailVerified' => $principal->emailVerified,
            'disabled' => $principal->disabled,
            'provider' => $principal->provider,
            'authTime' => $principal->authTime,
            'issuedAt' => $principal->issuedAt,
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, self::KEY);
    }

    public function devSignInToken(string $email, string $password): string
    {
        return self::issue(new FirebasePrincipal('isolated-concurrency-project', 'dev-customer-uid',
            $email, $email, true, false, 'password', time(), time()));
    }

    public function verifyIdToken(string $token): FirebasePrincipal
    {
        [$payload, $signature] = array_pad(explode('.', $token, 2), 2, '');
        if ($payload === '' || ! hash_equals(hash_hmac('sha256', $payload, self::KEY), $signature)) {
            throw new FirebaseIdentityRejected;
        }
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);

        return new FirebasePrincipal(
            $claims['projectId'], $claims['uid'], $claims['email'], $claims['tokenEmail'],
            $claims['emailVerified'], $claims['disabled'], $claims['provider'],
            $claims['authTime'], $claims['issuedAt'],
        );
    }

    public function verifySessionCookie(string $cookie): FirebasePrincipal
    {
        throw new FirebaseIdentityRejected;
    }

    public function createSessionCookie(string $idToken, int $ttlSeconds): string
    {
        throw new FirebaseIdentityRejected;
    }
}
