<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ReceivingReadController
{
    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function lots(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['sku_id', 'blocked', 'expiry_before', 'search', 'sort_by', 'page', 'per_page']);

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
            $query->orderBy('l.'.$sort)->orderBy('l.id');
            $page = $query->paginate($input['per_page'], ['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty', 'b.version as balance_version'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => $this->lotDto($row), $page->items()), $page);
        }, 3);
    }

    public function lot(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-002');
            $row = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
                ->join('stock_balances as b', 'b.lot_id', '=', 'l.id')->where('l.id', $id)
                ->first(['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty', 'b.version as balance_version']);
            abort_unless($row, 404);
            $holds = DB::table('lot_active_holds as active')->join('lot_hold_events as event', 'event.id', '=', 'active.hold_event_id')
                ->where('active.lot_id', $id)->orderBy('active.hold_event_id')->get();
            $dto = $this->lotDto($row);
            $dto['active_holds'] = $holds->map(fn ($hold) => ['hold_event_id' => (string) $hold->hold_event_id,
                'source_qc_record_id' => (string) $hold->source_qc_record_id, 'goods_receipt_id' => (string) $hold->goods_receipt_id,
                'scope' => $hold->scope, 'reason' => $hold->reason, 'created_at' => $this->utc($hold->created_at)])->all();

            return $this->success($dto)->header('ETag', $this->lotEtag($id, (int) $row->version));
        }, 3);
    }

    public function receipts(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['purchase_order_id', 'status', 'sort_by', 'page', 'per_page']);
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
            $page = $query->orderBy($sort)->orderBy('id')->paginate($input['per_page'], ['*'], 'page', $input['page']);
            $rows = array_map(fn ($row) => $this->receiptDto($row, false), $page->items());

            return $this->successList($rows, $page);
        }, 3);
    }

    public function receipt(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-005');
            $receipt = DB::table('goods_receipts')->where('id', $id)->first();
            abort_unless($receipt, 404);

            return $this->success($this->receiptDto($receipt, true))
                ->header('ETag', $this->receiptEtag((string) $receipt->id, (int) $receipt->version));
        }, 3);
    }

    public function purchaseOrder(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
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

    private function receiptDto(object $receipt, bool $detail): array
    {
        $items = DB::table('receipt_lines')->where('goods_receipt_id', $receipt->id)->orderBy('id')->get();
        $dto = ['id' => (string) $receipt->id, 'receipt_number' => $receipt->receipt_number,
            'purchase_order_id' => (string) $receipt->purchase_order_id, 'source_document_id' => (string) $receipt->source_document_id,
            'received_at' => $this->utc($receipt->received_at), 'status' => $receipt->status, 'version' => (int) $receipt->version,
            'items' => $items->map(function ($line) use ($detail): array {
                $result = ['id' => (string) $line->id, 'goods_receipt_id' => (string) $line->goods_receipt_id,
                    'po_line_id' => (string) $line->po_line_id, 'lot_id' => (string) $line->lot_id,
                    'received_qty' => (int) $line->received_qty, 'accepted_qty' => (int) $line->accepted_qty,
                    'rejected_qty' => (int) $line->rejected_qty];
                if ($detail) {
                    $records = DB::table('qc_records')->where('receipt_line_id', $line->id)->orderBy('id')->get();
                    $blocked = (int) $records->where('result', 'block')->sum('quantity');
                    $uninspected = (int) $line->received_qty - (int) $records->sum('quantity');
                    $result['qc_records'] = $records->map(fn ($record) => ['id' => (string) $record->id,
                        'quantity' => (int) $record->quantity, 'result' => $record->result,
                        'inspected_at' => $this->utc($record->inspected_at)])->all();
                    $result['qc_summary'] = ['accepted_qty' => (int) $records->where('result', 'release')->sum('quantity'),
                        'rejected_qty' => (int) $records->where('result', 'reject')->sum('quantity'),
                        'blocked_pending_qty' => $blocked, 'uninspected_qty' => max(0, $uninspected),
                        'unresolved_qty' => $blocked + max(0, $uninspected)];
                }

                return $result;
            })->all()];

        return $dto;
    }

    private function lotDto(object $row): array
    {
        $released = (int) ($row->released_qty ?? 0);
        $quarantine = (int) ($row->quarantine_qty ?? 0);
        $blocked = (int) ($row->blocked_qty ?? 0);
        $reserved = (int) ($row->reserved_qty ?? 0);

        abort_unless($row->balance_id !== null, 500);

        return ['id' => (string) $row->id, 'sku_id' => (string) $row->public_id, 'internal_code' => $row->internal_code,
            'manufacturer_lot' => $row->manufacturer_lot, 'expiry_date' => $row->expiry_date,
            'manufactured_date' => $row->manufactured_date, 'blocked' => (bool) $row->blocked,
            'block_reason' => $row->block_reason, 'version' => (int) $row->version,
            'stock' => ['id' => (string) $row->balance_id, 'lot_id' => (string) $row->id,
                'released_qty' => $released, 'quarantine_qty' => $quarantine, 'blocked_qty' => $blocked,
                'reserved_qty' => $reserved, 'version' => (int) ($row->balance_version ?? 1),
                'physical_qty' => $released + $quarantine + $blocked, 'available_qty' => $released - $reserved]];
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
            abort_unless(is_string($input['expiry_before']) && preg_match('/\\A\\d{4}-\\d{2}-\\d{2}\\z/', $input['expiry_before']), 422);
        }
        if (isset($input['search'])) {
            abort_unless(is_string($input['search']) && mb_strlen($input['search']) <= 100, 422);
        }
        if (isset($input['sort_by'])) {
            abort_unless(in_array($input['sort_by'], ['id', 'expiry_date', 'received_at'], true), 422);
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

    private function lotEtag(string $id, int $version): string
    {
        return '"v'.$version.'-f06-lot-'.$id.'"';
    }

    private function receiptEtag(string $id, int $version): string
    {
        return '"v'.$version.'-f06-receipt-'.$id.'"';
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
