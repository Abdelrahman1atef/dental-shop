<?php

namespace App\Cart;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who a cart belongs to: a signed-in customer, or a visitor holding the guest
 * cart cookie.
 *
 * The cart used to be keyed on the customer alone, which is why a visitor could
 * not fill one. Everything downstream now asks the owner rather than a customer
 * id, so there is one place where the difference lives.
 */
final class CartOwner
{
    private function __construct(
        public readonly ?string $customerId,
        public readonly ?string $guestTokenHash,
    ) {}

    public static function customer(string $customerId): self
    {
        return new self($customerId, null);
    }

    public static function guest(string $tokenHash): self
    {
        return new self(null, $tokenHash);
    }

    /**
     * The signed-in customer wins whenever there is one: a session is stronger
     * evidence of who this is than a cookie, and a visitor who signs in is
     * merged into their own cart rather than the other way round.
     */
    public static function fromRequest(Request $request): ?self
    {
        $session = $request->attributes->get('customerSession');
        if ($session !== null) {
            $customerId = (string) DB::table('customer_web_sessions')
                ->where('handle_hash', $session->handle_hash)->value('customer_id');

            return self::customer($customerId);
        }
        $token = GuestCartCookie::token($request);

        return $token === null ? null : self::guest(GuestCartCookie::hash($token));
    }

    public function isGuest(): bool
    {
        return $this->guestTokenHash !== null;
    }

    /** The scope an idempotency record belongs to, so a guest and a customer never share one. */
    public function key(): string
    {
        return $this->isGuest() ? 'guest:'.$this->guestTokenHash : 'customer:'.$this->customerId;
    }
}
