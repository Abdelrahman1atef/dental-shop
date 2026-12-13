<?php

namespace App\Picking;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F05-API-003, creating a pick from an order's holds.
 *
 * The body names the order and, per reservation, the quantity the picker is going after. The order's version is the
 * precondition: a pick created against a stale read could allocate holds the buyer has since cancelled, so the ETag is
 * required and checked under the order's own lock in the service.
 */
final class PickCommandController
{
    private const PICK_WRITE = ['PERM-F05-PICK-WRITE'];

    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly PickCommandService $commands) {}

    public function store(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->input(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F05-API-003', self::PICK_WRITE);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"order-[1-9][0-9]*-v[1-9][0-9]*"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $result = $this->commands->create($input, $etagValues[0], $key, (string) $user->id,
            (string) ($request->attributes->get('requestId') ?? ''));
        $response = response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
        $response->headers->set('Location', $result['location']);

        return $response;
    }

    /** @return array{order_id: string, items: list<array{reservation_id: string, quantity: int}>} */
    private function input(mixed $body): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['order_id', 'items']) === [], 422);
        $orderId = $this->id($body['order_id'] ?? null);
        $items = $body['items'] ?? null;
        abort_unless(is_array($items) && $items !== [] && array_is_list($items) && count($items) <= 200, 422);
        $seen = [];
        $parsed = [];
        foreach ($items as $item) {
            abort_unless(is_array($item) && array_diff(array_keys($item), ['reservation_id', 'quantity']) === [], 422);
            $reservationId = $this->id($item['reservation_id'] ?? null);
            $quantity = $item['quantity'] ?? null;
            // A quantity is a positive whole number of units, and naming the same reservation twice would be two lines
            // for one hold, which the effective-allocation key refuses at the database and this refuses before it gets
            // that far.
            abort_unless(is_int($quantity) && $quantity >= 1 && $quantity <= 999999, 422);
            abort_if(isset($seen[$reservationId]), 422);
            $seen[$reservationId] = true;
            $parsed[] = ['reservation_id' => $reservationId, 'quantity' => $quantity];
        }

        return ['order_id' => $orderId, 'items' => $parsed];
    }

    private function id(mixed $value): string
    {
        abort_unless(is_string($value) && preg_match('/\A[1-9]\d{0,19}\z/', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0), 422);

        return $value;
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    private function jsonBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    /** @return never */
    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
