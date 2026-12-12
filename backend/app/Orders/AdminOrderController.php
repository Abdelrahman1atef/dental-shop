<?php

namespace App\Orders;

use App\Identity\AdminIdentity;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F04-API-010 and F04-API-011, the owner's view of orders.
 *
 * Both are reads: the list filters only on the axes the index row names, and the
 * detail resolves the order it was asked for and returns its version as an ETag
 * so a later command can be guarded against it.
 */
final class AdminOrderController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F04-ORDER-READ'];

    private const ORDER_STATES = ['created', 'awaiting_payment', 'confirmed', 'picking', 'packed',
        'handed_to_carrier', 'delivered', 'cancelled', 'return_to_sender', 'return_in_progress', 'closed', 'exception'];

    private const PAYMENT_STATES = ['unpaid', 'pending', 'unknown', 'paid', 'failed', 'review_required'];

    private const DELIVERY_STATES = ['not_dispatched', 'handed_over', 'in_delivery', 'delivered',
        'rts_pending', 'rts_received', 'exception'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['customer_id', 'order_state', 'payment_state', 'delivery_state',
            'search', 'from', 'to', 'sort_by', 'sort_direction', 'page', 'per_page'], [
                'order_state' => self::ORDER_STATES, 'payment_state' => self::PAYMENT_STATES,
                'delivery_state' => self::DELIVERY_STATES, 'sort_by' => ['id', 'created_at'],
            ]);
        if (isset($input['customer_id'])) {
            abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', (string) $input['customer_id']) === 1, 422);
        }
        if (isset($input['search'])) {
            abort_unless(is_string($input['search']) && mb_strlen($input['search']) <= 100, 422);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F04-API-010', self::READ);
            $query = DB::table('orders');
            foreach (['customer_id', 'order_state', 'payment_state', 'delivery_state'] as $column) {
                if (isset($input[$column])) {
                    $query->where($column, $input[$column]);
                }
            }
            if (isset($input['from'])) {
                $query->where('created_at', '>=', $input['from'].' 00:00:00.000000');
            }
            if (isset($input['to'])) {
                $query->where('created_at', '<=', $input['to'].' 23:59:59.999999');
            }
            if (isset($input['search'])) {
                $term = '%'.$input['search'].'%';
                $query->where(static function ($inner) use ($term): void {
                    $inner->where('order_number', 'like', $term);
                });
            }
            $direction = $input['sort_direction'];
            $query->orderBy($input['sort_by'] ?? 'id', $direction)->orderBy('id', $direction);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(static fn (object $row): array => AdminOrderProjection::order($row),
                $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F04-API-011', self::READ);
            $row = DB::table('orders')->where('id', $id)->first();
            abort_if($row === null, 404);

            return $this->success(AdminOrderProjection::order($row))
                ->header('ETag', AdminOrderProjection::etag($row))
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
