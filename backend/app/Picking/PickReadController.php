<?php

namespace App\Picking;

use App\Identity\AdminIdentity;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F05-API-001 and F05-API-002, the pick a picker works from.
 *
 * Both are reads. The list filters only on the axes the operation row names, and the detail resolves the pick it was
 * asked for and returns its version as an ETag, so the pack and validate moves that follow can be guarded against the
 * revision the picker actually looked at.
 */
final class PickReadController
{
    use AdminReadBoundary;

    private const PICK_READ = ['PERM-F05-PICK-READ'];

    private const STATUSES = ['picking', 'exception', 'packed', 'validated'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['order_id', 'status', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['status' => self::STATUSES, 'sort_by' => ['id']]);
        if (isset($input['order_id'])) {
            $input['order_id'] = $this->decimalId((string) $input['order_id']);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F05-API-001', self::PICK_READ);
            $query = DB::table('picks');
            if (isset($input['order_id'])) {
                $query->where('order_id', $input['order_id']);
            }
            if (isset($input['status'])) {
                $query->where('status', $input['status']);
            }
            $direction = $input['sort_direction'];
            $query->orderBy('id', $direction);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => PickProjection::summary($row), $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F05-API-002', self::PICK_READ);
            $pick = DB::table('picks')->where('id', $id)->first();
            abort_unless($pick, 404);
            $lines = DB::table('pick_pack_lines')->where('pick_id', $pick->id)->orderBy('id')->get()->all();
            $exceptions = DB::table('pick_exceptions')->where('pick_id', $pick->id)->orderBy('id')->get()->all();

            return $this->success(PickProjection::detail($pick, $lines, $exceptions))
                ->header('ETag', PickProjection::pickEtag((string) $pick->id, (int) $pick->version));
        }, 3);
    }

    /**
     * The identity both reads ask for the synthetic reachability check.
     *
     * `AdminReadBoundary` carries the boundary, not the identity, so the rule is: every controller that calls
     * `$this->identity()` defines it - `ShipmentReadController` does, and `ReceiptPricingCostController` never calls it
     * and so needs none. This one called it and did not define it, so both reads answered 500 to every caller - and no
     * test covered either read, so nothing said so until a real stack asked for the list.
     */
    private function identity(): AdminIdentity
    {
        return app(AdminIdentity::class);
    }
}
