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
     * @param  callable():array{body:array,status:int,etag:string}  $write
     * @return array{body:array,status:int,etag:string}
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

                return ['body' => $saved['body'], 'status' => (int) $idem->response_status, 'etag' => $saved['etag']];
            }
            if ($idem->state !== 'processing' || (int) $inserted !== 1) {
                abort(response()->json(['status' => false, 'message' => __('api.REQUEST_IN_PROGRESS'),
                    'code' => 'REQUEST_IN_PROGRESS', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }
            $result = $write();
            DB::table('idempotency_records')->where('id', $idem->id)->update(['state' => 'completed',
                'safe_result' => json_encode(['body' => $result['body'], 'etag' => $result['etag']], JSON_THROW_ON_ERROR),
                'response_status' => $result['status'], 'result_type' => 'cart', 'updated_at' => now()]);

            return $result;
        }, 3);
    }

    public function show(string $customerId): ?object
    {
        return DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->first();
    }

    public function open(string $customerId): object
    {
        return DB::transaction(function () use ($customerId): object {
            DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
            $cart = $this->show($customerId);
            if ($cart !== null) {
                return $cart;
            }
            DB::table('carts')->insert(['customer_id' => $customerId, 'state' => 'active', 'version' => 1,
                'created_at' => now(), 'updated_at' => now()]);

            return DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->first();
        }, 3);
    }

    public function setQuantity(string $customerId, string $skuId, int $quantity, ?string $etag, bool $assent): object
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

    public function removeLine(string $customerId, string $skuId, ?string $etag): object
    {
        return DB::transaction(function () use ($customerId, $skuId, $etag): object {
            $cart = $this->lockedCart($customerId, $etag);
            abort_unless(DB::table('cart_lines')->where('cart_id', $cart->id)->where('sku_id', $skuId)->delete() === 1, 404);
            $this->bump($cart);

            return DB::table('carts')->where('id', $cart->id)->first();
        }, 3);
    }

    private function lockedCart(string $customerId, ?string $etag): object
    {
        DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
        $cart = DB::table('carts')->where('customer_id', $customerId)->where('state', 'active')->lockForUpdate()->first();
        abort_unless($cart, 404);
        if ($etag !== null && ! hash_equals(CartProjection::etag($cart), $etag)) {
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
