<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F06 Stage 3 read operations: counts (010, 011) and adjustments (016, 017).
 *
 * The projection is nonfinancial. It carries no cost, valuation, eligibility or
 * evidence metadata, and every public identifier is a decimal string.
 */
final class CountReadController
{
    use AdminReadBoundary;

    private const COUNT_READ = ['PERM-F06-COUNT-READ'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function counts(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['status', 'from', 'to', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['status' => ['open', 'review', 'closed'], 'sort_by' => ['id', 'started_at']]);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-010', self::COUNT_READ);
            $query = DB::table('stock_counts');
            if (isset($input['status'])) {
                $query->where('status', $input['status']);
            }
            if (isset($input['from'])) {
                $query->where('started_at', '>=', $input['from'].' 00:00:00');
            }
            if (isset($input['to'])) {
                $query->where('started_at', '<=', $input['to'].' 23:59:59.999999');
            }
            $sort = $input['sort_by'] ?? 'id';
            $direction = $input['sort_direction'];
            $query->orderBy($sort, $direction)->orderBy('id', $direction);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => $this->countSummary($row), $page->items()), $page);
        }, 3);
    }

    public function count(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-011', self::COUNT_READ);
            $count = DB::table('stock_counts')->where('id', $id)->first();
            abort_unless($count, 404);
            $lines = DB::table('stock_count_lines')->where('stock_count_id', $count->id)
                ->orderBy('id')->get();

            return $this->success($this->countDetail($count, $lines))
                ->header('ETag', $this->countEtag((string) $count->id, (int) $count->version));
        }, 3);
    }

    public function adjustments(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request,
            ['status', 'count_line_id', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['status' => ['pending', 'approved', 'rejected', 'posted', 'disputed'], 'sort_by' => ['id']]);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F06-API-016', self::COUNT_READ);
            $query = DB::table('stock_adjustments');
            if (isset($input['status'])) {
                $query->where('status', $input['status']);
            }
            if (isset($input['count_line_id'])) {
                $query->where('count_line_id', $input['count_line_id']);
            }
            $direction = $input['sort_direction'];
            $query->orderBy('id', $direction);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(fn ($row) => $this->adjustmentDto($row), $page->items()), $page);
        }, 3);
    }

    public function adjustment(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F06-API-017', self::COUNT_READ);
            $adjustment = DB::table('stock_adjustments')->where('id', $id)->first();
            abort_unless($adjustment, 404);

            return $this->success($this->adjustmentDto($adjustment))
                ->header('ETag', $this->adjustmentEtag((string) $adjustment->id, (int) $adjustment->version));
        }, 3);
    }

    private function countSummary(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'reference' => $row->reference,
            'counted_by' => (string) $row->counted_by,
            'started_at' => $this->utc($row->started_at),
            'completed_at' => $this->utc($row->completed_at),
            'status' => $row->status,
            'version' => (int) $row->version,
            'items' => [],
        ];
    }

    private function countDetail(object $row, object $lines): array
    {
        return $this->countSummary($row) + ['items' => array_map(fn ($line) => [
            'id' => (string) $line->id,
            'lot_id' => (string) $line->lot_id,
            'bucket' => $line->bucket,
            'system_qty' => (int) $line->system_qty,
            'counted_qty' => (int) $line->counted_qty,
            'recount_qty' => $line->recount_qty === null ? null : (int) $line->recount_qty,
            'balance_version' => (int) $line->balance_version,
        ], $lines->all())];
    }

    private function adjustmentDto(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'count_line_id' => (string) $row->count_line_id,
            'quantity_delta' => (string) $row->quantity_delta,
            'requested_by' => (string) $row->requested_by,
            'checker_id' => $row->checker_id === null ? null : (string) $row->checker_id,
            'approval_id' => $row->approval_id === null ? null : (string) $row->approval_id,
            'status' => $row->status,
            'movement_id' => $row->movement_id === null ? null : (string) $row->movement_id,
            'reason' => $row->reason,
            'version' => (int) $row->version,
        ];
    }

    private function countEtag(string $id, int $version): string
    {
        return '"v'.$version.'-stock-count-'.$id.'-v1"';
    }

    private function adjustmentEtag(string $id, int $version): string
    {
        return '"v'.$version.'-stock-adjustment-'.$id.'-v1"';
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
