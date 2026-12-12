<?php

namespace App\Cart;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
    public function __construct(private readonly CartService $carts) {}

    public function show(Request $request): Response
    {
        $this->boundary($request);
        $cart = $this->carts->show($this->customerId($request));

        return $this->respond(CartProjection::cart($cart), $cart);
    }

    public function store(Request $request): Response
    {
        $this->boundary($request);
        $customerId = $this->customerId($request);
        // 201 for a cart this request created, 200 for the one that was already
        // there: the contract distinguishes the two and a retry must not look new.
        $existing = $this->carts->show($customerId) !== null;
        $cart = $this->carts->open($customerId);

        return $this->respond(CartProjection::cart($cart), $cart, $existing ? 200 : 201);
    }

    public function putItem(Request $request, string $skuId): Response
    {
        $this->boundary($request);
        $raw = (string) $request->getContent();
        $body = $raw === '' ? $request->request->all() : json_decode($raw, true);
        abort_unless(is_array($body), 400);
        abort_unless(array_diff(array_keys($body), ['quantity', 'assent']) === [], 422);
        $quantity = $body['quantity'] ?? null;
        abort_unless(is_int($quantity) && $quantity >= 1 && $quantity <= 999, 422);
        $assent = $body['assent'] ?? false;
        abort_unless(is_bool($assent), 422);
        $this->skuId($skuId);
        $cart = $this->carts->setQuantity($this->customerId($request), $skuId, $quantity, $this->etag($request), $assent);

        return $this->respond(CartProjection::cart($cart), $cart);
    }

    public function deleteItem(Request $request, string $skuId): Response
    {
        $this->boundary($request);
        $this->skuId($skuId);
        $cart = $this->carts->removeLine($this->customerId($request), $skuId, $this->etag($request));

        return $this->respond(CartProjection::cart($cart), $cart);
    }

    private function respond(?array $cart, ?object $row, int $status = 200): Response
    {
        $response = response()->json(['status' => true, 'message' => '', 'data' => $cart], $status)
            ->header('Cache-Control', 'no-store');
        if ($row !== null) {
            $response->header('ETag', CartProjection::etag($row));
        }

        return $response;
    }

    private function customerId(Request $request): string
    {
        $session = $request->attributes->get('customerSession');
        abort_unless($session !== null, 401);

        return (string) DB::table('customer_web_sessions')->where('handle_hash', $session->handle_hash)->value('customer_id');
    }

    private function etag(Request $request): ?string
    {
        $values = $request->headers->all('If-Match');
        if ($values === []) {
            return null;
        }
        abort_unless(count($values) === 1 && is_string($values[0]) && preg_match('/\A"v[1-9][0-9]*-cart"\z/', $values[0]), 400);

        return $values[0];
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
