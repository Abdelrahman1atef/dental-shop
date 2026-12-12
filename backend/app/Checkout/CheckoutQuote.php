<?php

namespace App\Checkout;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * The quote token a buyer consents to when they place an order (F03-API-007 to
 * 008), as R05 and S03 require it.
 *
 * Laravel's authenticated encryption, not a hand-rolled MAC: the contract names
 * `Crypt`, and the token has to be both tamper-evident and opaque. It carries the
 * customer and the cart it was issued for, the cart version, the payment method,
 * a hash of the normalized address, a hash of the whole price breakdown and the
 * policy version it was priced under, plus when it was issued and when it
 * expires. No personal data goes in it in the clear, and there is no quote table:
 * the server recomputes from the cart and refuses a token that no longer matches.
 *
 * Five minutes, the initial validity R05 names. That number is engineering's
 * rather than a business rule, and it is deliberately not the fifteen-minute
 * online reservation clock, which starts at placement and governs stock.
 */
final class CheckoutQuote
{
    public const int LIFETIME_SECONDS = 300;

    public const string POLICY_VERSION = 'checkout-pilot-1';

    /**
     * @param  array{customer_id:string,cart_id:string,cart_version:int,payment_method:string,
     *               address_hash:string,price_hash:string}  $facts
     * @return array{quote_token:string,quote_expires_at:string}
     */
    public static function issue(array $facts): array
    {
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);
        $payload = ['v' => 1, 'customer_id' => $facts['customer_id'], 'cart_id' => $facts['cart_id'],
            'cart_version' => $facts['cart_version'], 'payment_method' => $facts['payment_method'],
            'address_hash' => $facts['address_hash'], 'price_hash' => $facts['price_hash'],
            'policy_version' => self::POLICY_VERSION, 'issued_at' => now()->getTimestamp(),
            'exp' => $expiresAt->getTimestamp()];

        return ['quote_token' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'quote_expires_at' => Carbon::createFromTimestamp($expiresAt->getTimestamp(), 'UTC')
                ->format('Y-m-d\TH:i:s.u\Z')];
    }

    /**
     * The facts the token carries, or null when it is not ours, has been edited,
     * or has expired. A null answer is a refused quote, never a fallback.
     *
     * @return array<string,mixed>|null
     */
    public static function read(string $token): ?array
    {
        try {
            $json = Crypt::decryptString($token);
        } catch (\Throwable) {
            return null;
        }
        $payload = json_decode($json, true);
        if (! is_array($payload) || ($payload['v'] ?? null) !== 1 || ! is_int($payload['exp'] ?? null)) {
            return null;
        }
        if ($payload['exp'] <= now()->getTimestamp()) {
            return null;
        }

        return $payload;
    }
}
