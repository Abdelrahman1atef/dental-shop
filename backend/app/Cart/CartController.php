<?php

namespace App\Cart;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F03-API-001 to 004: read the cart, open it, set an absolute quantity on a
 * line, remove a line.
 *
 * Quantity is absolute, never incremental, so a retried request cannot add
 * twice. A write that carries an If-Match tag is refused when the cart moved
 * under it, and a line whose price changed needs the buyer's assent before it
 * counts as purchasable again (BR-011, FR-ORD-007).
 */
final class CartController
{
    /** The token minted for this request, so the response can hand it back. */
    private ?string $mintedGuestToken = null;

    public function __construct(private readonly CartService $carts) {}

    public function show(Request $request): Response
    {
        $this->boundary($request);
        $owner = CartOwner::fromRequest($request);
        $cart = $owner === null ? null : $this->carts->show($owner);

        return $this->respond(CartProjection::cart($cart), $cart);
    }

    public function store(Request $request): Response
    {
        $this->boundary($request);
        $owner = $this->owner($request);
        $key = $this->key($request);

        return $this->send($this->carts->idempotent($owner, 'F03-API-002', $key, [],
            function () use ($owner): array {
                // 201 for a cart this request created, 200 for the one that was
                // already there: the row says both, so both are asserted. open()
                // answers which, and answers it inside the lock that creates the
                // row, so two simultaneous posts cannot both claim 201.
                $opened = $this->carts->open($owner);

                return ['body' => ['status' => true, 'message' => '', 'data' => CartProjection::cart($opened['cart'])],
                    'status' => $opened['created'] ? 201 : 200, 'etag' => CartProjection::etag($opened['cart']),
                    'result_id' => (string) $opened['cart']->id];
            }));
    }

    public function putItem(Request $request, string $skuId): Response
    {
        $this->boundary($request);
        $this->jsonBody($request);
        $body = json_decode((string) $request->getContent(), true);
        abort_unless(is_array($body), 400);
        abort_unless(array_diff(array_keys($body), ['quantity', 'assent']) === [], 422);
        $quantity = $body['quantity'] ?? null;
        abort_unless(is_int($quantity) && $quantity >= 1 && $quantity <= 999, 422);
        $assent = $body['assent'] ?? false;
        abort_unless(is_bool($assent), 422);
        $this->skuId($skuId);
        $owner = $this->owner($request);
        $etag = $this->etag($request);
        $key = $this->key($request);

        return $this->send($this->carts->idempotent($owner, 'F03-API-003', $key,
            ['sku_id' => $skuId, 'quantity' => $quantity, 'assent' => $assent, 'etag' => $etag],
            function () use ($owner, $skuId, $quantity, $etag, $assent): array {
                $cart = $this->carts->setQuantity($owner, $skuId, $quantity, $etag, $assent);

                return ['body' => ['status' => true, 'message' => '', 'data' => CartProjection::cart($cart)],
                    'status' => 200, 'etag' => CartProjection::etag($cart), 'result_id' => (string) $cart->id];
            }));
    }

    public function deleteItem(Request $request, string $skuId): Response
    {
        $this->boundary($request);
        $this->skuId($skuId);
        $owner = $this->owner($request);
        $etag = $this->etag($request);
        $key = $this->key($request);

        return $this->send($this->carts->idempotent($owner, 'F03-API-004', $key,
            ['sku_id' => $skuId, 'etag' => $etag],
            function () use ($owner, $skuId, $etag): array {
                $cart = $this->carts->removeLine($owner, $skuId, $etag);

                return ['body' => ['status' => true, 'message' => '', 'data' => CartProjection::cart($cart)],
                    'status' => 200, 'etag' => CartProjection::etag($cart), 'result_id' => (string) $cart->id];
            }));
    }

    private function send(array $result): Response
    {
        return $this->withGuestCookie(response()->json($result['body'], $result['status'])
            ->header('ETag', $result['etag'])->header('Cache-Control', 'no-store'));
    }

    /**
     * The owner of this request, minting a guest cart token when a visitor writes
     * without one. Only a write mints: reading an empty cart must not leave a
     * cookie behind for a visitor who never asked for a cart.
     */
    private function owner(Request $request): CartOwner
    {
        $owner = CartOwner::fromRequest($request);
        if ($owner !== null) {
            return $owner;
        }
        $token = GuestCartCookie::mint();
        $this->mintedGuestToken = $token;

        return CartOwner::guest(GuestCartCookie::hash($token));
    }

    private function withGuestCookie(Response $response): Response
    {
        if ($this->mintedGuestToken !== null) {
            $response->headers->setCookie(GuestCartCookie::cookie($this->mintedGuestToken));
        }

        return $response;
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    private function respond(?array $cart, ?object $row, int $status = 200): Response
    {
        $response = response()->json(['status' => true, 'message' => '', 'data' => $cart], $status)
            ->header('Cache-Control', 'no-store');
        if ($row !== null) {
            $response->header('ETag', CartProjection::etag($row));
        }

        return $this->withGuestCookie($response);
    }

    /**
     * The tag is not optional. Both write rows carry V, and every other guarded
     * write in this codebase answers 428 when it is missing rather than writing
     * unguarded, so a write with no tag is refused here too.
     */
    private function etag(Request $request): string
    {
        $values = $request->headers->all('If-Match');
        abort_if($values === [], 428);
        abort_unless(count($values) === 1 && is_string($values[0]) && preg_match('/\A"v[1-9][0-9]*-cart"\z/', $values[0]), 400);

        return $values[0];
    }

    /** A write body is JSON; a form-encoded one is refused rather than guessed at. */
    private function jsonBody(Request $request): void
    {
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function skuId(string $value): void
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $value), 422);
    }

    private function boundary(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
        abort_if($request->headers->has('X-Customer-Identity-Proof'), 400);
    }
}
