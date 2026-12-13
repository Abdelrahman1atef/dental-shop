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
