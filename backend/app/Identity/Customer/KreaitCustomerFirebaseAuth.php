<?php

namespace App\Identity\Customer;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\TransferException;
use Kreait\Firebase\Auth;
use Kreait\Firebase\Exception\Auth\FailedToVerifySessionCookie;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;
use Kreait\Firebase\Exception\Auth\RevokedIdToken;
use Kreait\Firebase\Exception\Auth\UserDisabled;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use Kreait\Firebase\Factory;
use Illuminate\Support\Facades\Http;
use Lcobucci\JWT\UnencryptedToken;
use Throwable;

final class KreaitCustomerFirebaseAuth implements CustomerFirebaseAuth
{
    private ?Auth $auth = null;

    public function __construct(private readonly string $projectId, private readonly ?string $credentialsPath) {}

    public function verifyIdToken(string $token): FirebasePrincipal
    {
        try {
            $verified = $this->auth()->verifyIdToken($token, true);

            return $this->principal($verified);
        } catch (FailedToVerifyToken $exception) {
            $this->rethrowTokenVerificationFailure($exception);
        } catch (RevokedIdToken $exception) {
            throw new FirebaseIdentityRejected(previous: $exception);
        } catch (FirebaseIdentityRejected|FirebaseIdentityUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->rethrowProviderFailure($exception);
        }
    }

    public function verifySessionCookie(string $cookie): FirebasePrincipal
    {
        try {
            $verified = $this->auth()->verifySessionCookie($cookie, true);

            return $this->principal($verified, sessionCookie: true);
        } catch (FailedToVerifySessionCookie $exception) {
            $this->rethrowTokenVerificationFailure($exception);
        } catch (RevokedIdToken $exception) {
            throw new FirebaseIdentityRejected(previous: $exception);
        } catch (FirebaseIdentityRejected|FirebaseIdentityUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->rethrowProviderFailure($exception);
        }
    }

    /**
     * The local sign-in's token, straight from the Auth emulator.
     *
     * Sign-up first and sign-in second, because the emulator holds the account after
     * the first call and refuses to create it twice. The API key is the emulator's
     * placeholder: it checks none.
     */
    public function devSignInToken(string $email, string $password): string
    {
        $host = (string) config('customer_identity.auth_emulator_host');
        abort_if($host === '', 503, 'The local sign-in needs FIREBASE_AUTH_EMULATOR_HOST.');

        $base = 'http://'.$host.'/identitytoolkit.googleapis.com/v1/accounts:';
        $body = ['email' => $email, 'password' => $password, 'returnSecureToken' => true];
        $response = Http::acceptJson()->post($base.'signUp?key=emulator', $body);
        if (! $response->successful()) {
            $response = Http::acceptJson()->post($base.'signInWithPassword?key=emulator', $body);
        }
        abort_unless($response->successful() && is_string($response->json('idToken')), 503);

        return (string) $response->json('idToken');
    }

    public function createSessionCookie(string $idToken, int $ttlSeconds): string
    {
        try {
            return $this->auth()->createSessionCookie($idToken, $ttlSeconds);
        } catch (FailedToVerifyToken $exception) {
            $this->rethrowTokenVerificationFailure($exception);
        } catch (RevokedIdToken $exception) {
            throw new FirebaseIdentityRejected(previous: $exception);
        } catch (FirebaseIdentityRejected|FirebaseIdentityUnavailable $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            $this->rethrowProviderFailure($exception);
        }
    }

    private function principal(UnencryptedToken $token, bool $sessionCookie = false): FirebasePrincipal
    {
        $claims = $token->claims();
        $project = $claims->get('aud');
        $issuer = $claims->get('iss');
        $uid = $claims->get('sub');
        $auth = $claims->get('firebase');
        $provider = is_array($auth) ? ($auth['sign_in_provider'] ?? null) : null;
        $email = $claims->get('email');
        $tokenVerified = $claims->get('email_verified', false);

        $audienceMatches = is_string($project)
            ? hash_equals($this->projectId, $project)
            : (is_array($project) && count($project) === 1 && ($project[0] ?? null) === $this->projectId);
        if (! $audienceMatches
            || ! is_string($issuer) || ! hash_equals(
                ($sessionCookie ? 'https://session.firebase.google.com/' : 'https://securetoken.google.com/').$this->projectId,
                $issuer,
            )
            || ! is_string($uid) || $uid === '' || strlen($uid) > 128
            || ! is_string($provider) || ! in_array($provider, ['password', 'google.com'], true)
            || ! is_string($email) || strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! is_bool($tokenVerified)) {
            throw new FirebaseIdentityRejected;
        }

        try {
            $user = $this->auth()->getUser($uid);
        } catch (UserNotFound $exception) {
            throw new FirebaseIdentityRejected(previous: $exception);
        } catch (Throwable $exception) {
            $this->rethrowProviderFailure($exception);
        }

        $userEmail = $user->email;
        if ($user->disabled || ! is_string($userEmail)
            || ! filter_var($userEmail, FILTER_VALIDATE_EMAIL)
        ) {
            throw new FirebaseIdentityRejected;
        }

        $providerIds = array_map(static fn ($item): string => $item->providerId, $user->providerData);
        if (! in_array($provider, $providerIds, true)) {
            throw new FirebaseIdentityRejected;
        }

        $authTime = $claims->get('auth_time');
        $issuedAtClaim = $claims->get('iat');
        $issuedAt = $issuedAtClaim instanceof \DateTimeInterface
            ? $issuedAtClaim->getTimestamp()
            : $issuedAtClaim;
        if (! is_int($authTime) || ! is_int($issuedAt) || $authTime <= 0 || $issuedAt <= 0) {
            throw new FirebaseIdentityRejected;
        }

        return new FirebasePrincipal(
            $this->projectId,
            $uid,
            mb_strtolower($userEmail),
            mb_strtolower($email),
            $user->emailVerified && $tokenVerified,
            false,
            $provider,
            $authTime,
            $issuedAt,
        );
    }

    private function auth(): Auth
    {
        if ($this->auth !== null) {
            return $this->auth;
        }

        if ($this->projectId === '' || strlen($this->projectId) > 128) {
            throw new FirebaseIdentityUnavailable;
        }

        $factory = (new Factory)->withProjectId($this->projectId);
        $emulator = (string) config('customer_identity.auth_emulator_host', '');
        if ($emulator !== '') {
            if (! app()->environment('testing', 'local') || ! preg_match('/\A(?:127\.0\.0\.1|localhost):[0-9]{1,5}\z/', $emulator)) {
                throw new FirebaseIdentityUnavailable;
            }
        } elseif (is_string($this->credentialsPath) && $this->credentialsPath !== '' && is_file($this->credentialsPath)) {
            $factory = $factory->withServiceAccount($this->credentialsPath);
        } else {
            throw new FirebaseIdentityUnavailable;
        }

        try {
            return $this->auth = $factory->createAuth();
        } catch (Throwable $exception) {
            throw new FirebaseIdentityUnavailable(previous: $exception);
        }
    }

    private function rethrowProviderFailure(Throwable $exception): never
    {
        if ($exception instanceof ConnectException || $exception instanceof TransferException) {
            throw new FirebaseIdentityUnavailable(previous: $exception);
        }

        throw new FirebaseIdentityUnavailable(previous: $exception);
    }

    private function rethrowTokenVerificationFailure(Throwable $exception): never
    {
        for ($cause = $exception->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof UserNotFound || $cause instanceof UserDisabled || $cause instanceof RevokedIdToken) {
                throw new FirebaseIdentityRejected(previous: $exception);
            }
        }

        $message = $exception->getMessage();
        $providerUnavailable = str_contains($message, 'connection to ')
            || str_contains($message, 'Unexpected status code')
            || str_contains($message, 'No keys are available')
            || str_contains($message, "Error while getting the token's user:");
        if ($providerUnavailable) {
            throw new FirebaseIdentityUnavailable(previous: $exception);
        }
        throw new FirebaseIdentityRejected(previous: $exception);
    }
}
