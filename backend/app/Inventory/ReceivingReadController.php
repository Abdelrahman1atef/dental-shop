<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Pricing\ReceiptPricingCostService;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ReceivingReadController
{
    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly InventoryProjection $projection) {}

    public function lots(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['sku_id', 'blocked', 'expiry_before', 'search', 'sort_by', 'sort_direction', 'page', 'per_page']);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-001');
            $query = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
                ->join('stock_balances as b', 'b.lot_id', '=', 'l.id');
            if (isset($input['sku_id'])) {
                $query->where('s.public_id', $input['sku_id']);
            }
            if (isset($input['blocked'])) {
                $query->where('l.blocked', $input['blocked']);
            }
            if (isset($input['expiry_before'])) {
                $query->whereNotNull('l.expiry_date')->where('l.expiry_date', '<=', $input['expiry_before']);
            }
            if (isset($input['search'])) {
                $query->where(function ($where) use ($input): void {
                    $needle = addcslashes($input['search'], '%_\\');
                    $where->where('l.internal_code', 'like', '%'.$needle.'%')->orWhere('l.manufacturer_lot', 'like', '%'.$needle.'%');
                });
            }
            $sort = $input['sort_by'] ?? 'id';
            abort_unless(in_array($sort, ['id', 'expiry_date'], true), 422);
            $direction = $input['sort_direction'] ?? 'desc';
            abort_unless(in_array($direction, ['asc', 'desc'], true), 422);
            $query->orderBy('l.'.$sort, $direction)->orderBy('l.id', $direction);
            $page = $query->paginate($input['per_page'], ['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty', 'b.version as balance_version'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => $this->lotDto($row), $page->items()), $page);
        }, 3);
    }

    /**
     * F06-API-003: the movement ledger, newest first.
     *
     * The rows are append-only and already written by receiving, QC, counts, adjustments and picking, so this
     * is a read of what happened rather than a projection that recomputes it. `sku_id` and `lot_id` are the
     * decimal ids S02's row names, and the dates bound `occurred_at` inclusively.
     */
    public function movements(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->movementFilters($request);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-003');
            $query = DB::table('stock_movements');
            foreach (['sku_id', 'lot_id'] as $column) {
                if (isset($input[$column])) {
                    $query->where($column, $input[$column]);
                }
            }
            if (isset($input['from'])) {
                $query->where('occurred_at', '>=', $input['from'].' 00:00:00.000000');
            }
            if (isset($input['to'])) {
                $query->where('occurred_at', '<=', $input['to'].' 23:59:59.999999');
            }
            $sort = $input['sort_by'] ?? 'id';
            $query->orderBy($sort, 'desc')->orderBy('id', 'desc');
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(fn (object $row): array => $this->projection->movement($row),
                $page->items()), $page);
        }, 3);
    }

    public function lot(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-002');
            $row = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
                ->join('stock_balances as b', 'b.lot_id', '=', 'l.id')->where('l.id', $id)
                ->first(['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty', 'b.version as balance_version']);
            abort_unless($row, 404);
            $dto = $this->projection->lot($row);
            $dto['active_holds'] = $this->projection->activeHolds($id);

            return $this->success($dto)->header('ETag', $this->projection->lotEtag($row));
        }, 3);
    }

    /**
     * F06-API-025: what each SKU holds across its lots.
     *
     * The total is the server's, summed by the projection from the same per-lot numbers the lot read states, so
     * the screen shows a number instead of adding up a page of lots it may not have finished reading. Only SKUs
     * that have a lot appear: a SKU nobody has received has nothing on the shelf, and the low-stock question is a
     * different one. There is no `sort_by`: ordering by a total is that question, and it is not answered here.
     */
    public function stock(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['search', 'page', 'per_page']);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-025');
            // One row per SKU: the page is a derived table of the distinct SKUs that have a lot, so the count
            // `paginate` runs is the number of SKUs rather than the number of their lots.
            $skus = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
                ->distinct()->select(['s.id', 's.public_id', 's.sku_code']);
            if (isset($input['search'])) {
                $needle = addcslashes($input['search'], '%_\\');
                $skus->where('s.sku_code', 'like', '%'.$needle.'%');
            }
            $page = DB::query()->fromSub($skus, 'stock')->orderBy('stock.sku_code')->orderBy('stock.id')
                ->paginate($input['per_page'], ['*'], 'page', $input['page']);
            $totals = $this->projection->skuStock(array_map(
                static fn (object $row): string => (string) $row->id, $page->items()));
            $rows = array_map(static fn (object $row): array => ['sku_id' => (string) $row->public_id,
                'sku_code' => $row->sku_code] + $totals[(string) $row->id], $page->items());

            return $this->successList($rows, $page);
        }, 3);
    }

    public function receipts(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['purchase_order_id', 'status', 'sort_by', 'sort_direction', 'page', 'per_page']);
        if (isset($input['purchase_order_id'])) {
            $input['purchase_order_id'] = $this->decimalId($input['purchase_order_id']);
        }
        if (isset($input['status'])) {
            abort_unless(in_array($input['status'], ['draft', 'received', 'qc_pending', 'completed', 'disputed'], true), 422);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-004');
            $query = DB::table('goods_receipts');
            foreach (['purchase_order_id', 'status'] as $field) {
                if (isset($input[$field])) {
                    $query->where($field, $input[$field]);
                }
            }
            $sort = $input['sort_by'] ?? 'id';
            abort_unless(in_array($sort, ['id', 'received_at'], true), 422);
            $direction = $input['sort_direction'] ?? 'desc';
            abort_unless(in_array($direction, ['asc', 'desc'], true), 422);
            $page = $query->orderBy($sort, $direction)->orderBy('id', $direction)->paginate($input['per_page'], ['*'], 'page', $input['page']);
            $rows = array_map(fn ($row) => $this->projection->receipt($row, false), $page->items());

            return $this->successList($rows, $page);
        }, 3);
    }

    public function receipt(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            [$user] = $this->authorization->authorize($request, 'F06-API-005');
            $receipt = DB::table('goods_receipts')->where('id', $id)->first();
            abort_unless($receipt, 404);

            $data = $this->projection->receipt($receipt, true);
            if ($this->identity()->currentPurchasingGrant($user, ReceiptPricingCostService::OPERATION,
                [ReceiptPricingCostService::PERMISSION], ['F06-API-005'], true)) {
                foreach ($data['items'] as &$item) {
                    $item['pricing_cost'] = ReceiptPricingCostService::summary($item['id'], ReceiptPricingCostService::current($item['id']));
                }
                unset($item);
            }

            return $this->success($data)->header('ETag', $this->projection->receiptEtag($receipt));
        }, 3);
    }

    public function purchaseOrder(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        abort_unless($request->query->all() === [], 422);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-023');
            $po = DB::table('purchase_orders')->where('id', $id)
                ->whereIn('status', ['committed', 'partially_received'])->first();
            abort_unless($po, 404);
            $lines = DB::table('purchase_order_lines as line')->join('skus as sku', 'sku.id', '=', 'line.sku_id')
                ->where('line.purchase_order_id', $id)->orderBy('line.id')->get(['line.id', 'line.sku_id', 'sku.public_id', 'line.ordered_qty']);
            abort_unless($lines->isNotEmpty(), 404);
            $items = $lines->map(function ($line): array {
                $received = (int) DB::table('receipt_lines as rl')->join('goods_receipts as gr', 'gr.id', '=', 'rl.goods_receipt_id')
                    ->where('rl.po_line_id', $line->id)->whereIn('gr.status', ['received', 'qc_pending', 'completed', 'disputed'])->sum('rl.received_qty');
                abort_if($received > (int) $line->ordered_qty, 500);

                return ['id' => (string) $line->id, 'sku_id' => (string) $line->public_id,
                    'ordered_qty' => (int) $line->ordered_qty, 'received_qty' => $received,
                    'remaining_qty' => (int) $line->ordered_qty - $received];
            })->all();
            $receivedAll = collect($items)->every(fn ($line) => $line['remaining_qty'] === 0);
            abort_if($receivedAll, 404);
            $dto = ['id' => (string) $po->id, 'status' => $po->status, 'version' => (int) $po->version, 'lines' => $items];

            return $this->success($dto)->header('ETag', $this->poEtag((string) $po->id, (int) $po->version));
        }, 3);
    }

    private function lotDto(object $row): array
    {
        return $this->projection->lot($row);
    }

    private function filters(Request $request, array $allowed): array
    {
        $input = $request->query->all();
        abort_if(array_diff(array_keys($input), $allowed) !== [], 400);
        if (isset($input['sku_id'])) {
            abort_unless(is_string($input['sku_id']) && preg_match('/\\A[0-9A-HJKMNP-TV-Z]{26}\\z/i', $input['sku_id']), 422);
            $input['sku_id'] = strtoupper($input['sku_id']);
        }
        if (isset($input['blocked'])) {
            abort_unless(in_array($input['blocked'], ['true', 'false', '1', '0', true, false, 1, 0], true), 422);
            $input['blocked'] = filter_var($input['blocked'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($input['expiry_before'])) {
            abort_unless(is_string($input['expiry_before']) && preg_match('/\\A\\d{4}-\\d{2}-\\d{2}\\z/', $input['expiry_before'])
                && checkdate((int) substr($input['expiry_before'], 5, 2), (int) substr($input['expiry_before'], 8, 2),
                    (int) substr($input['expiry_before'], 0, 4)), 422);
        }
        if (isset($input['search'])) {
            abort_unless(is_string($input['search']) && mb_strlen($input['search']) <= 100, 422);
        }
        if (isset($input['sort_by'])) {
            abort_unless(in_array($input['sort_by'], ['id', 'expiry_date', 'received_at'], true), 422);
        }
        if (isset($input['sort_direction'])) {
            abort_unless(in_array($input['sort_direction'], ['asc', 'desc'], true), 422);
        }
        $input['page'] = $this->positiveInt($input['page'] ?? '1', 2147483647);
        $input['per_page'] = $this->positiveInt($input['per_page'] ?? '20', 100);

        return $input;
    }

    /** The movement list's own filters: decimal ids and two dates, as S02's row states them. */
    private function movementFilters(Request $request): array
    {
        $input = $request->query->all();
        abort_if(array_diff(array_keys($input), ['sku_id', 'lot_id', 'from', 'to', 'sort_by', 'page', 'per_page']) !== [], 400);
        foreach (['sku_id', 'lot_id'] as $column) {
            if (isset($input[$column])) {
                abort_unless(is_string($input[$column]) && preg_match('/\A[1-9][0-9]{0,19}\z/', $input[$column])
                    && (strlen($input[$column]) < 20 || strcmp($input[$column], '18446744073709551615') <= 0), 422);
            }
        }
        foreach (['from', 'to'] as $column) {
            if (isset($input[$column])) {
                abort_unless(is_string($input[$column]) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $input[$column])
                    && checkdate((int) substr($input[$column], 5, 2), (int) substr($input[$column], 8, 2),
                        (int) substr($input[$column], 0, 4)), 422);
            }
        }
        if (isset($input['sort_by'])) {
            abort_unless(in_array($input['sort_by'], ['id', 'occurred_at'], true), 422);
        }
        $input['page'] = $this->positiveInt($input['page'] ?? '1', 2147483647);
        $input['per_page'] = $this->positiveInt($input['per_page'] ?? '20', 100);

        return $input;
    }

    private function positiveInt(mixed $value, int $max): int
    {
        abort_unless((is_string($value) || is_int($value)) && preg_match('/\\A[1-9]\\d*\\z/', (string) $value)
            && strlen((string) $value) <= 10 && (int) $value <= $max, 422);

        return (int) $value;
    }

    private function decimalId(string $id): string
    {
        abort_unless(preg_match('/\\A[1-9]\\d{0,19}\\z/', $id)
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0), 404);

        return $id;
    }

    private function readBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->getContent() !== '' || $request->headers->has('Idempotency-Key') || $request->headers->has('If-Match'), 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function success(array $data): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data]);
    }

    private function successList(array $data, object $page): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'last_page' => max(1, $page->lastPage()), 'total' => $page->total(),
                'has_more' => $page->currentPage() < $page->lastPage()]]);
    }

    private function poEtag(string $id, int $version): string
    {
        return '"v'.$version.'-f06-rpo-'.$id.'-receiving-v1"';
    }

    private function utc(string $value): string
    {
        return Carbon::parse($value, 'UTC')->format('Y-m-d\\TH:i:s.u\\Z');
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
