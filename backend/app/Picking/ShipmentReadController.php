<?php

namespace App\Picking;

use App\Identity\AdminIdentity;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F05-API-010 and F05-API-011: what left the shop, and the paper that says so.
 *
 * Both are reads and neither writes anything: no handover button, no retry, no status edit lives behind these routes.
 * The list filters on the axes a shipment row actually has today, the order it belongs to, the carrier, and the handover
 * date. There is deliberately no status filter: a shipment has no status until delivery attempts and the return receipt
 * exist to move it, and a filter offering one value would read like a capability the read side does not have.
 *
 * The detail renders the document, its stage and the shipment as one fact, and answers 409 rather than drawing a
 * shipment whose document its own handover never consumed.
 */
final class ShipmentReadController
{
    use AdminReadBoundary;

    private const PICK_READ = ['PERM-F05-PICK-READ'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['order_id', 'order_number', 'carrier_code', 'from', 'to', 'sort_by',
            'sort_direction', 'page', 'per_page'], ['sort_by' => ['id', 'handover_at']]);
        if (isset($input['order_id'])) {
            $input['order_id'] = $this->decimalId((string) $input['order_id']);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F05-API-010', self::PICK_READ);
            $query = DB::table('shipments')->join('orders', 'orders.id', '=', 'shipments.order_id')
                ->select('shipments.*', 'orders.order_number');
            if (isset($input['order_id'])) {
                $query->where('shipments.order_id', $input['order_id']);
            }
            if (isset($input['order_number'])) {
                $query->where('orders.order_number', (string) $input['order_number']);
            }
            if (isset($input['carrier_code'])) {
                $query->where('shipments.carrier_code', (string) $input['carrier_code']);
            }
            // The handover moment is the only date a shipment has, so the range is on it and it is inclusive at both
            // ends: a reader asking for one day gets that day.
            if (isset($input['from'])) {
                $query->where('shipments.handover_at', '>=', $input['from'].' 00:00:00');
            }
            if (isset($input['to'])) {
                $query->where('shipments.handover_at', '<=', $input['to'].' 23:59:59.999999');
            }
            // `sort_by` is optional, and reading it without a default is a 500 on every plain list request: the
            // filters() helper only sets a key the caller sent.
            $column = ($input['sort_by'] ?? 'id') === 'handover_at' ? 'shipments.handover_at' : 'shipments.id';
            $query->orderBy($column, $input['sort_direction'])->orderBy('shipments.id', $input['sort_direction']);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => ShipmentReadProjection::summary($row), $page->items()),
                $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F05-API-011', self::PICK_READ);
            // The dispatcher is a person, so the row is joined to the account that handed the parcel over rather than
            // sending its id for the caller to resolve. `shipments.dispatched_by` is NOT NULL with a RESTRICT foreign
            // key, so an inner join cannot drop a shipment and there is no missing-name case to invent a branch for.
            $shipment = DB::table('shipments')->join('orders', 'orders.id', '=', 'shipments.order_id')
                ->join('admin_users', 'admin_users.id', '=', 'shipments.dispatched_by')
                ->select('shipments.*', 'orders.order_number', 'admin_users.display_name as dispatched_by_name')
                ->where('shipments.id', $id)->first();
            abort_unless($shipment, 404);
            $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $shipment->evidence_id)->first();
            $document = DB::table('document_evidence')->where('id', $shipment->evidence_id)->first();
            $detail = ShipmentReadProjection::detail($shipment, $stage, $document);
            if ($detail === null) {
                $this->refuse(409, 'INVALID_STATE_TRANSITION');
            }

            return $this->success($detail);
        }, 3);
    }

    /** @return never */
    private function refuse(int $status, string $code): void
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code,
            'data' => null], $status)->header('Cache-Control', 'no-store'));
    }

    private function identity(): AdminIdentity
    {
        return app(AdminIdentity::class);
    }
}
