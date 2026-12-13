<?php

namespace App\Orders;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F04-API-001 and F04-API-002: the buyer's own orders.
 *
 * Both reads are scoped to the customer the session names, and the detail scopes
 * the row as well as the query: an order id that belongs to somebody else answers
 * the same 404 as one that does not exist, so a read cannot be used to learn
 * which ids are real.
 */
final class CustomerOrderController
{
    public function __construct(private readonly CustomerOrderService $orders) {}

    private const ORDER_STATES = ['created', 'awaiting_payment', 'confirmed', 'picking', 'packed',
        'handed_to_carrier', 'delivered', 'cancelled', 'return_to_sender', 'return_in_progress', 'closed', 'exception'];

    public function index(Request $request): Response
    {
        $customerId = $this->customerId($request);
        $this->boundary($request);
        $input = $request->query->all();
        abort_if(array_diff(array_keys($input),
            ['order_state', 'from', 'to', 'sort_by', 'sort_direction', 'page', 'per_page']) !== [], 400);
        if (isset($input['order_state'])) {
            abort_unless(is_string($input['order_state']) && in_array($input['order_state'], self::ORDER_STATES, true), 422);
        }
        foreach (['from', 'to'] as $key) {
            if (isset($input[$key])) {
                abort_unless(is_string($input[$key]) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $input[$key]) === 1
                    && checkdate((int) substr($input[$key], 5, 2), (int) substr($input[$key], 8, 2), (int) substr($input[$key], 0, 4)), 422);
            }
        }
        $sort = $input['sort_by'] ?? 'id';
        abort_unless(in_array($sort, ['id', 'created_at'], true), 422);
        $direction = $input['sort_direction'] ?? 'desc';
        abort_unless(in_array($direction, ['asc', 'desc'], true), 422);
        $page = $this->positiveInt($input['page'] ?? '1', 2147483647);
        $perPage = $this->positiveInt($input['per_page'] ?? '20', 100);

        $query = DB::table('orders')->where('customer_id', $customerId);
        if (isset($input['order_state'])) {
            $query->where('order_state', $input['order_state']);
        }
        if (isset($input['from'])) {
            $query->where('created_at', '>=', $input['from'].' 00:00:00.000000');
        }
        if (isset($input['to'])) {
            $query->where('created_at', '<=', $input['to'].' 23:59:59.999999');
        }
        $rows = $query->orderBy($sort, $direction)->orderBy('id', $direction)->paginate($perPage, ['*'], 'page', $page);

        return response()->json(['status' => true, 'message' => '',
            'data' => array_map(static fn (object $row): array => CustomerOrderProjection::order($row), $rows->items()),
            'pagination' => ['current_page' => $rows->currentPage(), 'per_page' => $rows->perPage(),
                'last_page' => max(1, $rows->lastPage()), 'total' => $rows->total(),
                'has_more' => $rows->currentPage() < $rows->lastPage()]])
            ->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $orderId): Response
    {
        $customerId = $this->customerId($request);
        $this->boundary($request);
        abort_unless($request->query->all() === [], 400);
        $row = DB::table('orders')->where('id', $this->decimalId($orderId))
            ->where('customer_id', $customerId)->first();
        abort_if($row === null, 404);

        return response()->json(['status' => true, 'message' => '', 'data' => CustomerOrderProjection::order($row)])
            ->header('ETag', CustomerOrderProjection::etag($row))->header('Cache-Control', 'no-store');
    }

    /**
     * F04-API-004, the buyer's own cancel.
     *
     * The approved request is `{reason?:s500|null}`: the reason is optional and is recorded on the audit row,
     * because what the buyer says when withdrawing is the only account of it there will ever be. `If-Match`
     * carries the order's version so a cancel races a change instead of overwriting one, and
     * `Idempotency-Key` is required so a retry cannot cancel twice.
     */
    public function cancel(Request $request, string $orderId): Response
    {
        $customerId = $this->customerId($request);
        abort_if($request->query->all() !== [], 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key) === 1, 400);
        $etags = $request->headers->all('If-Match');
        if ($etags === []) {
            abort(response()->json(['status' => false, 'message' => __('api.PRECONDITION_REQUIRED'),
                'code' => 'PRECONDITION_REQUIRED', 'data' => null], 428)->header('Cache-Control', 'no-store'));
        }
        abort_unless(count($etags) === 1 && is_string($etags[0])
            && preg_match('/\A"order-[1-9][0-9]{0,19}-v([1-9][0-9]*)"\z/', $etags[0], $match) === 1, 400);
        $reason = $this->cancelReason($request);

        $result = $this->orders->cancel($customerId, $this->decimalId($orderId), strtolower($key),
            (int) $match[1], $reason, (string) $request->attributes->get('requestId'));

        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    /**
     * The optional reason, and nothing else: an absent body is an empty one, an unknown key is a different
     * request, and a reason over the approved 500 characters is refused rather than trimmed.
     */
    private function cancelReason(Request $request): ?string
    {
        $body = (string) $request->getContent();
        if ($body === '') {
            return null;
        }
        $decoded = json_decode($body, true);
        abort_unless(is_array($decoded) && array_diff(array_keys($decoded), ['reason']) === [], 422);
        if (! array_key_exists('reason', $decoded) || $decoded['reason'] === null) {
            return null;
        }
        abort_unless(is_string($decoded['reason']) && trim($decoded['reason']) !== ''
            && mb_strlen($decoded['reason']) <= 500, 422);

        return trim($decoded['reason']);
    }

    private function customerId(Request $request): string
    {
        $customer = $request->attributes->get('customer');
        abort_unless($customer !== null, 401);

        return (string) $customer->id;
    }

    /** A read carries no body and no intent headers; anything else is a different request. */
    private function boundary(Request $request): void
    {
        abort_if($request->getContent() !== '', 400);
        abort_if($request->headers->has('Idempotency-Key') || $request->headers->has('If-Match'), 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
    }

    private function positiveInt(mixed $value, int $max): int
    {
        abort_unless((is_string($value) || is_int($value)) && preg_match('/\A[1-9]\d*\z/', (string) $value) === 1
            && strlen((string) $value) <= 10 && (int) $value <= $max, 422);

        return (int) $value;
    }

    private function decimalId(string $id): string
    {
        abort_unless(preg_match('/\A[1-9]\d{0,19}\z/', $id) === 1
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0), 404);

        return $id;
    }
}
