<?php

namespace Tests\Feature;

use App\Identity\Customer\FirebaseIdentityRejected;
use App\Identity\Customer\KreaitCustomerFirebaseAuth;
use Illuminate\Support\Str;
use Kreait\Firebase\Factory;
use Tests\TestCase;

final class CustomerFirebaseAuthEmulatorTest extends TestCase
{
    public function test_emulator_email_identity_and_session_cookie_are_verified_by_kreait(): void
    {
        if (getenv('DENTAL_FIREBASE_AUTH_EMULATOR') !== '1'
            || getenv('FIREBASE_AUTH_EMULATOR_HOST') !== '127.0.0.1:9099') {
            $this->markTestSkipped('Run only against the isolated local Firebase Auth Emulator.');
        }

        $project = 'demo-dental-shop';
        $auth = (new Factory)->withProjectId($project)->createAuth();
        $email = 'identity-'.Str::uuid().'@example.test';
        $password = 'synthetic-passphrase-124';
        $user = $auth->createUserWithEmailAndPassword($email, $password);

        try {
            $auth->updateUser($user->uid, ['emailVerified' => true]);
            $this->assertSame($user->uid, $auth->getUser($user->uid)->uid);
            $idToken = $auth->signInWithEmailAndPassword($email, $password)->idToken();
            $firebase = new KreaitCustomerFirebaseAuth($project, null);

            $principal = $firebase->verifyIdToken($idToken);
            $this->assertSame($user->uid, $principal->uid);
            $this->assertSame(mb_strtolower($email), $principal->email);
            $this->assertTrue($principal->emailVerified);
            $this->assertSame('password', $principal->provider);

            $sessionCookie = $firebase->createSessionCookie($idToken, 3600);
            $sessionPrincipal = $firebase->verifySessionCookie($sessionCookie);
            $this->assertSame($principal->uid, $sessionPrincipal->uid);

            $auth->updateUser($user->uid, ['disabled' => true]);
            try {
                $firebase->verifyIdToken($idToken);
                $this->fail('Disabled emulator identities must be rejected.');
            } catch (FirebaseIdentityRejected) {
                $this->assertTrue(true);
            }
        } finally {
            $auth->deleteUser($user->uid);
        }
    }
}
