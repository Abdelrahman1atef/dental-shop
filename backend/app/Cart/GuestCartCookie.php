<?php

namespace App\Cart;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The guest cart cookie: the token is the buyer's only proof of which cart is
 * theirs, so only its hash is stored and the raw token never leaves the browser.
 *
 * The name carries the __Host- prefix, like the session cookies, which is what
 * stops a sibling origin from writing a cart token of its own.
 */
final class GuestCartCookie
{
    public const NAME = '__Host-dental-cart';

    private const LIFETIME_DAYS = 30;

    public static function mint(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function token(Request $request): ?string
    {
        $value = $request->cookie(self::NAME);

        return is_string($value) && preg_match('/\A[0-9a-f]{64}\z/', $value) === 1 ? $value : null;
    }

    public static function cookie(string $token): Cookie
    {
        return Cookie::create(self::NAME, $token, now()->addDays(self::LIFETIME_DAYS), '/', null,
            (bool) config('customer_identity.secure_cookies'), true, false, Cookie::SAMESITE_LAX);
    }

    public static function forget(): Cookie
    {
        return Cookie::create(self::NAME, '', now()->subDay(), '/', null,
            (bool) config('customer_identity.secure_cookies'), true, false, Cookie::SAMESITE_LAX);
    }
}
