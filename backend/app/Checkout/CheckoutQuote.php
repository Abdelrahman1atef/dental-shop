<?php

namespace App\Checkout;

use Illuminate\Support\Str;

/**
 * The signed quote a buyer consents to when they place an order (F03-API-007 to
 * 008).
 *
 * The token is what makes "pressing checkout consents to the signed quote"
 * literal: it carries the cart version, the payment method, the address digest
 * and the subtotal that were shown, so a placement can refuse a quote that no
 * longer matches the cart instead of quietly charging a different number.
 *
 * The lifetime is fifteen minutes, the same hold the approved contract gives an
 * electronic payment attempt; nothing in this sequence names a longer one.
 */
final class CheckoutQuote
{
    public const int LIFETIME_SECONDS = 900;

    /** @param array{cart_version:int,payment_method:string,address_digest:string,subtotal:string} $facts */
    public static function issue(array $facts): array
    {
        $expiresAt = now()->addSeconds(self::LIFETIME_SECONDS);
        $payload = ['v' => 1, 'cart_version' => $facts['cart_version'], 'payment_method' => $facts['payment_method'],
            'address_digest' => $facts['address_digest'], 'subtotal' => $facts['subtotal'], 'currency' => 'EGP',
            'exp' => $expiresAt->getTimestamp(), 'nonce' => (string) Str::ulid()];
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        return ['quote_token' => self::encode($json).'.'.self::sign($json), 'quote_expires_at' => $expiresAt->toIso8601String()];
    }

    /**
     * The facts the token carries, or null when it is not ours, has been edited,
     * or has expired. A null answer is a refused quote, never a fallback.
     *
     * @return array<string,mixed>|null
     */
    public static function read(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $json = self::decode($parts[0]);
        if ($json === null || ! hash_equals(self::sign($json), $parts[1])) {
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

    private static function sign(string $json): string
    {
        return self::encode(hash_hmac('sha256', 'checkout-quote.'.$json, self::key(), true));
    }

    private static function key(): string
    {
        return (string) config('app.key');
    }

    private static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function decode(string $encoded): ?string
    {
        $raw = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $raw === false ? null : $raw;
    }
}
