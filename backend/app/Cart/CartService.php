<?php

namespace App\Cart;

use Illuminate\Support\Facades\DB;

/**
 * F03-API-001 to 004, one active cart per customer.
 *
 * The cart is created or read under a customer lock, so two requests cannot
 * create two active carts. Every write bumps the cart version, and a caller
 * holding an old tag is refused: the same lock-then-compare discipline the other
 * settings writes follow.
 */
final class CartService
{
    /**
     * One write, one idempotency record. The replay payload lives in
     * `safe_result`, so a retried request returns what it returned the first
     * time instead of adding the line twice.
     *
     * @param  array<string,mixed>  $payload
     * @param  callable():array{body:array,status:int,etag:string,result_id:string}  $write
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function idempotent(string $customerId, string $operation, string $key, array $payload, callable $write): array
    {
        $scope = 'customer:'.$customerId;
        $hash = hash('sha256', json_encode([$operation, $payload], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($scope, $operation, $key, $hash, $write): array {
            $inserted = DB::table('idempotency_records')->insertOrIgnore(['actor_scope' => $scope,
                'operation' => $operation, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now()]);
            $idem = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($idem, 500);
            if (! hash_equals((string) $idem->request_hash, $hash)) {
                abort(response()->json(['status' => false, 'message' => __('api.IDEMPOTENCY_CONFLICT'),
                    'code' => 'IDEMPOTENCY_CONFLICT', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }
            if ($idem->state === 'completed') {
                $saved = json_decode((string) $idem->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status,
                    'etag' => $saved['etag'], 'result_id' => (string) $idem->result_id];
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                abort(response()->json(['status' => false, 'message' => __('api.REQUEST_IN_PROGRESS'),
                    'code' => 'REQUEST_IN_PROGRESS', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }
            $result = $write();
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $result['body'], 'etag' => $result['etag']], JSON_THROW_ON_ERROR),
                'response_status' => $result['status'], 'result_type' => 'cart',
                'result_id' => $result['result_id'], 'updated_at' => now()]);

            return $result;
        }, 3);
    }

    public function show(string $customerId): ?object
    {
        return DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->first();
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
    public function open(string $customerId): array
    {
        return DB::transaction(function () use ($customerId): array {
            DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
            $cart = $this->show($customerId);
            if ($cart !== null) {
                return ['cart' => $cart, 'created' => false];
            }
            DB::table('carts')->insert(['customer_id' => $customerId, 'state' => 'active', 'version' => 1,
                'created_at' => now(), 'updated_at' => now()]);

            return ['cart' => DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->first(),
                'created' => true];
        }, 3);
    }

    public function setQuantity(string $customerId, string $skuId, int $quantity, string $etag, bool $assent): object
    {
        return DB::transaction(function () use ($customerId, $skuId, $quantity, $etag, $assent): object {
            $cart = $this->lockedCart($customerId, $etag);
            $sku = DB::table('skus')->where('id', $skuId)->lockForUpdate()->first();
            abort_unless($sku, 404);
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

    public function removeLine(string $customerId, string $skuId, string $etag): object
    {
        return DB::transaction(function () use ($customerId, $skuId, $etag): object {
            $cart = $this->lockedCart($customerId, $etag);
            abort_unless(DB::table('cart_lines')->where('cart_id', $cart->id)->where('sku_id', $skuId)->delete() === 1, 404);
            $this->bump($cart);

            return DB::table('carts')->where('id', $cart->id)->first();
        }, 3);
    }

    private function lockedCart(string $customerId, string $etag): object
    {
        DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
        $cart = DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->lockForUpdate()->first();
        abort_unless($cart, 404);
        if (hash_equals(CartProjection::etag($cart), $etag) === false) {
            abort(response()->json(['status' => false, 'message' => __('api.VERSION_CONFLICT'),
                'code' => 'VERSION_CONFLICT', 'data' => null], 412)->header('Cache-Control', 'no-store'));
        }

        return $cart;
    }

    private function bump(object $cart): void
    {
        DB::table('carts')->where('id', $cart->id)->update(['version' => (int) $cart->version + 1, 'updated_at' => now()]);
    }
}
