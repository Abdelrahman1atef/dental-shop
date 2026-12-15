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
        $this->identity()->ensureReachable();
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

    public function recordException(Request $request): Response
    {
        return $this->command($request, 'F05-API-004', 'exception', fn (array $body, string $pickId): array => $this->exceptionInput($body, $pickId));
    }

    public function recordReversal(Request $request): Response
    {
        return $this->command($request, 'F05-API-005', 'reverse', fn (array $body, string $pickId): array => $this->reversalInput($body, $pickId));
    }

    public function recordAllocation(Request $request): Response
    {
        return $this->command($request, 'F05-API-006', 'allocate', fn (array $body, string $pickId): array => $this->allocationInput($body, $pickId));
    }

    public function recordPack(Request $request): Response
    {
        return $this->command($request, 'F05-API-007', 'pack', fn (array $body, string $pickId): array => $this->emptyInput($body, $pickId));
    }

    public function recordValidate(Request $request): Response
    {
        return $this->command($request, 'F05-API-008', 'validatePick', fn (array $body, string $pickId): array => $this->decisionInput($body, $pickId));
    }

    /**
     * F05-API-009 is the order's operation, not the pick's: the handover is recorded against the order, and the pick is
     * only the thing that has to be validated first. Its precondition is therefore the order's own tag.
     */
    public function dispatch(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $orderId = $this->id($request->route('id'));
        $input = $this->dispatchInput(IdentityInput::read($request, 65536), $orderId);
        $key = $this->key($request);
        [$user, $session] = $this->authorization->authorize($request, 'F05-API-009', self::PICK_WRITE);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"order-[1-9][0-9]*-v[1-9][0-9]*"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $result = $this->commands->dispatch($input, $etagValues[0], $key, (string) $user->id,
            (string) ($request->attributes->get('requestId') ?? ''), (string) $session->handle_hash);

        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    /** @return array{pick_id: string} */
    private function emptyInput(mixed $body, string $pickId): array
    {
        abort_unless(is_array($body) && $body === [], 422);

        return ['pick_id' => $pickId];
    }

    /** @return array{pick_id: string, reason: string, evidence_id: ?string} */
    private function decisionInput(mixed $body, string $pickId): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['reason', 'evidence_id']) === [], 422);
        $reason = $body['reason'] ?? null;
        abort_unless(is_string($reason) && trim($reason) !== '' && mb_strlen($reason) <= 500, 422);

        return ['pick_id' => $pickId, 'reason' => trim($reason),
            'evidence_id' => $this->evidenceId($body['evidence_id'] ?? null)];
    }

    /** @return array{order_id: string, carrier_code: string, carrier_reference: string, handover_at: string, evidence_id: string} */
    private function dispatchInput(mixed $body, string $orderId): array
    {
        abort_unless(is_array($body)
            && array_diff(array_keys($body), ['carrier_code', 'carrier_reference', 'handover_at', 'evidence_id']) === [], 422);
        $carrier = $body['carrier_code'] ?? null;
        $reference = $body['carrier_reference'] ?? null;
        $handover = $body['handover_at'] ?? null;
        $evidence = $body['evidence_id'] ?? null;
        abort_unless(is_string($carrier) && $carrier !== '' && mb_strlen($carrier) <= 60, 422);
        abort_unless(is_string($reference) && $reference !== '' && mb_strlen($reference) <= 150, 422);
        // The handover moment is the shop's record of when the box left, so it has to be a real moment and it cannot be
        // in the future: a dispatch cannot know about something that has not happened.
        abort_unless(is_string($handover) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/', $handover) === 1, 422);
        $moment = new \DateTimeImmutable($handover);
        abort_if($moment > new \DateTimeImmutable('+1 minute'), 422);

        return ['order_id' => $orderId, 'carrier_code' => $carrier, 'carrier_reference' => $reference,
            'handover_at' => $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
            'evidence_id' => $this->id($evidence)];
    }

    /**
     * The four checks every pick command shares: a synthetic owner, a same-origin JSON body with no query string, an
     * operation the caller holds, and the pick's own ETag.
     *
     * @param  callable(array, string): array  $parse
     */
    private function command(Request $request, string $operation, string $method, callable $parse): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $pickId = $this->id($request->route('id'));
        $input = $parse(IdentityInput::read($request, 65536), $pickId);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, $operation, self::PICK_WRITE);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-pick-[1-9][0-9]*-v1"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $result = $this->commands->{$method}($input, $etagValues[0], $key, (string) $user->id,
            (string) ($request->attributes->get('requestId') ?? ''));

        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    /** @return array{pick_id: string, reservation_id: string, reason: string, evidence_id: ?string} */
    private function exceptionInput(mixed $body, string $pickId): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['reservation_id', 'reason', 'evidence_id']) === [], 422);
        $reservationId = $this->id($body['reservation_id'] ?? null);
        $reason = $body['reason'] ?? null;
        abort_unless(is_string($reason) && $reason !== '' && mb_strlen($reason) <= 500, 422);

        return ['pick_id' => $pickId, 'reservation_id' => $reservationId, 'reason' => $reason,
            'evidence_id' => $this->evidenceId($body['evidence_id'] ?? null)];
    }

    /** @return array{pick_id: string, pick_pack_line_id: string, reason: string, evidence_id: ?string} */
    private function reversalInput(mixed $body, string $pickId): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['pick_pack_line_id', 'reason', 'evidence_id']) === [], 422);
        $lineId = $this->id($body['pick_pack_line_id'] ?? null);
        $reason = $body['reason'] ?? null;
        abort_unless(is_string($reason) && $reason !== '' && mb_strlen($reason) <= 500, 422);

        return ['pick_id' => $pickId, 'pick_pack_line_id' => $lineId, 'reason' => $reason,
            'evidence_id' => $this->evidenceId($body['evidence_id'] ?? null)];
    }

    /** @return array{pick_id: string, items: list<array{reservation_id: string, quantity: int}>} */
    private function allocationInput(mixed $body, string $pickId): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['items']) === [], 422);
        $items = $body['items'] ?? null;
        abort_unless(is_array($items) && $items !== [] && array_is_list($items) && count($items) <= 200, 422);
        $seen = [];
        $parsed = [];
        foreach ($items as $item) {
            abort_unless(is_array($item) && array_diff(array_keys($item), ['reservation_id', 'quantity']) === [], 422);
            $reservationId = $this->id($item['reservation_id'] ?? null);
            $quantity = $item['quantity'] ?? null;
            abort_unless(is_int($quantity) && $quantity >= 1 && $quantity <= 999999, 422);
            abort_if(isset($seen[$reservationId]), 422);
            $seen[$reservationId] = true;
            $parsed[] = ['reservation_id' => $reservationId, 'quantity' => $quantity];
        }

        return ['pick_id' => $pickId, 'items' => $parsed];
    }

    private function evidenceId(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return $this->id($value);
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

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
