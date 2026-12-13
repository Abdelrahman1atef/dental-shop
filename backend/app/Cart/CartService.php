<?php

namespace App\Cart;

use App\Catalog\PublicCatalogProjection;
use App\Idempotency\IdempotencyGuard;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * F03-API-001 to 004, one active cart per owner.
 *
 * The owner is a customer or a guest holding the cart cookie, and every method
 * here takes the owner rather than a customer id so the two cannot drift apart.
 * A customer cart is created under the customer lock. A guest cart has no
 * customer row to lock, so its single-active-cart rule is the unique key on
 * (guest_token_hash, active_marker) and a lost insert race re-reads the row the
 * winner wrote. Every write bumps the cart version, and a caller holding an old
 * tag is refused.
 */
final class CartService
{
    public function __construct(private readonly IdempotencyGuard $idempotency) {}

    /**
     * One write, one idempotency record. The replay payload lives in
     * `safe_result`, so a retried request returns what it returned the first
     * time instead of adding the line twice.
     *
     * @param  array<string,mixed>  $payload
     * @param  callable():array{body:array,status:int,etag:string,result_id:string}  $write
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function idempotent(CartOwner $owner, string $operation, string $key, array $payload, callable $write): array
    {
        return $this->idempotency->run($owner->key(), $operation, $key, $payload, 'cart', $write);
    }

    public function show(CartOwner $owner): ?object
    {
        return $this->activeCart($owner);
    }

    /**
     * Open or read the active cart under the customer lock, and say which it was.
     *
     * The answer is decided inside the lock that creates the row. Reading first
     * and creating after would let two simultaneous posts both answer 201 for a
     * single cart, and the buyer would be told a cart was created when it was
     * not.
     *
     * @return array{cart:object,created:bool}
     */
    public function open(CartOwner $owner): array
    {
        return DB::transaction(function () use ($owner): array {
            if ($owner->isGuest() === false) {
                DB::table('customers')->where('id', $owner->customerId)->lockForUpdate()->first();
            }
            $cart = $this->activeCart($owner);
            if ($cart !== null) {
                return ['cart' => $cart, 'created' => false];
            }
            try {
                DB::table('carts')->insert(['customer_id' => $owner->customerId,
                    'guest_token_hash' => $owner->guestTokenHash, 'state' => 'active', 'version' => 1,
                    'created_at' => now(), 'updated_at' => now()]);
            } catch (QueryException $exception) {
                // Another request opened this owner's cart between the read and the
                // insert. The unique key refused the second row, which is the point;
                // read the row the winner wrote and answer with it.
                $existing = $this->activeCart($owner);
                if ($existing === null) {
                    throw $exception;
                }

                return ['cart' => $existing, 'created' => false];
            }

            return ['cart' => (object) $this->activeCart($owner), 'created' => true];
        }, 3);
    }

    public function setQuantity(CartOwner $owner, string $skuId, int $quantity, string $etag, bool $assent): object
    {
        return DB::transaction(function () use ($owner, $skuId, $quantity, $etag, $assent): object {
            $cart = $this->lockedCart($owner, $etag);
            $sku = DB::table('skus')->where('id', $skuId)->lockForUpdate()->first();
            abort_unless($sku, 404);
            // A product the shop cannot sell is not added at all. Accepting it would put a line in the cart that reads
            // as "in the basket" while checkout can never take it, and the buyer finds out at the last step. The two
            // facts that decide it are publication and price, which is the catalogue's own purchasable rule; stock
            // stays indicative here, because F03-API-003 says availability at add time is indicative and a hard stock
            // check would be a promise the reservation rules have not made yet.
            if (PublicCatalogProjection::purchasable($sku) === false) {
                $this->refuse($sku->publication_status !== 'published' ? 'SKU_NOT_PUBLISHED' : 'SKU_UNPRICED');
            }
            $line = DB::table('cart_lines')->where('cart_id', $cart->id)->where('sku_id', $skuId)->first();
            // The price the buyer saw is captured on the first sight of the line
            // and replaced only when they assent to a new one.
            $seen = $line?->last_seen_unit_price;
            if ($seen === null || ($assent && (string) $sku->current_price !== (string) $seen)) {
                $seen = $sku->current_price;
            }
            if ($line === null) {
                DB::table('cart_lines')->insert(['cart_id' => $cart->id, 'sku_id' => $skuId, 'quantity' => $quantity,
                    'last_seen_unit_price' => $seen, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('cart_lines')->where('id', $line->id)->update(['quantity' => $quantity,
                    'last_seen_unit_price' => $seen, 'updated_at' => now()]);
            }
            $this->bump($cart);

            return DB::table('carts')->where('id', $cart->id)->first();
        }, 3);
    }

    public function removeLine(CartOwner $owner, string $skuId, string $etag): object
    {
        return DB::transaction(function () use ($owner, $skuId, $etag): object {
            $cart = $this->lockedCart($owner, $etag);
            abort_unless(DB::table('cart_lines')->where('cart_id', $cart->id)->where('sku_id', $skuId)->delete() === 1, 404);
            $this->bump($cart);

            return DB::table('carts')->where('id', $cart->id)->first();
        }, 3);
    }

    /**
     * A write refused because the product cannot be sold, answered with the same code the cart projection would
     * have reported on the line, so a client renders one message for one condition.
     */
    private function refuse(string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], 409)
            ->header('Cache-Control', 'no-store'));
    }

    private function lockedCart(CartOwner $owner, string $etag): object
    {
        if ($owner->isGuest() === false) {
            DB::table('customers')->where('id', $owner->customerId)->lockForUpdate()->first();
        }
        $cart = $this->activeCart($owner, true);
        abort_unless($cart, 404);
        if (hash_equals(CartProjection::etag($cart), $etag) === false) {
            abort(response()->json(['status' => false, 'message' => __('api.VERSION_CONFLICT'),
                'code' => 'VERSION_CONFLICT', 'data' => null], 412)->header('Cache-Control', 'no-store'));
        }

        return $cart;
    }

    /**
     * Move a guest's lines into the customer's cart and retire the guest cart.
     *
     * Called once the session exists, so the buyer keeps what they put in the
     * cart before signing in. Quantities add and stop at the line ceiling; a line
     * the customer's cart already holds keeps the price that customer saw, and a
     * new line takes the price the guest saw, because that is what they were
     * looking at when they added it. Running it twice finds no active guest cart
     * and changes nothing.
     */
    public function mergeGuest(CartOwner $guest, string $customerId): void
    {
        if ($guest->isGuest() === false || $guest->customerId === $customerId) {
            return;
        }
        DB::transaction(function () use ($guest, $customerId): void {
            $guestCart = DB::table('carts')->where('guest_token_hash', $guest->guestTokenHash)
                ->where('state', 'active')->lockForUpdate()->first();
            if ($guestCart === null) {
                return;
            }
            DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
            $owner = CartOwner::customer($customerId);
            $target = $this->activeCart($owner);
            if ($target === null) {
                DB::table('carts')->insert(['customer_id' => $customerId, 'state' => 'active', 'version' => 1,
                    'created_at' => now(), 'updated_at' => now()]);
                $target = $this->activeCart($owner);
            }
            foreach (DB::table('cart_lines')->where('cart_id', $guestCart->id)->get() as $line) {
                $held = DB::table('cart_lines')->where('cart_id', $target->id)->where('sku_id', $line->sku_id)->first();
                if ($held === null) {
                    DB::table('cart_lines')->insert(['cart_id' => $target->id, 'sku_id' => $line->sku_id,
                        'quantity' => (int) $line->quantity, 'last_seen_unit_price' => $line->last_seen_unit_price,
                        'created_at' => now(), 'updated_at' => now()]);
                } else {
                    DB::table('cart_lines')->where('id', $held->id)->update([
                        'quantity' => min(999, (int) $held->quantity + (int) $line->quantity),
                        'updated_at' => now()]);
                }
            }
            DB::table('cart_lines')->where('cart_id', $guestCart->id)->delete();
            DB::table('carts')->where('id', $guestCart->id)
                ->update(['state' => 'abandoned', 'updated_at' => now()]);
            $this->bump((object) $target);
        }, 3);
    }

    private function activeCart(CartOwner $owner, bool $lock = false): ?object
    {
        $query = DB::table('carts')->where('state', 'active');
        if ($owner->isGuest()) {
            $query->where('guest_token_hash', $owner->guestTokenHash);
        } else {
            $query->where('customer_id', $owner->customerId);
        }

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function bump(object $cart): void
    {
        DB::table('carts')->where('id', $cart->id)->update(['version' => (int) $cart->version + 1, 'updated_at' => now()]);
    }
}
