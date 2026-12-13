<?php

namespace App\Pricing;

use App\Inventory\LotShelfLife;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ReceiptCostBasis
{
    /** @return array{method:string,unit_cost:?string,below_cost:bool} */
    public static function forSku(object $sku, ?string $price): array
    {
        $tracked = $sku->tracking_mode === 'batch';
        $costs = $tracked ? self::batch($sku) : self::untracked((string) $sku->id);

        return ['method' => $tracked ? 'sellable_batch_weighted' : 'cumulative_approved_receipts',
            'unit_cost' => $costs?->display(), 'below_cost' => $price !== null && $costs !== null && $costs->isAbovePrice($price)];
    }

    private static function batch(object $sku): ?AdvisoryUnitCost
    {
        $rows = DB::table('lots')->join('stock_balances', 'stock_balances.lot_id', '=', 'lots.id')
            ->leftJoin('receipt_lines as line', 'line.lot_id', '=', 'lots.id')
            ->leftJoin('purchase_order_lines as po_line', function ($join): void {
                $join->on('po_line.id', '=', 'line.po_line_id')->on('po_line.sku_id', '=', 'lots.sku_id');
            })
            ->where('lots.sku_id', $sku->id)->where('stock_balances.sku_id', $sku->id)->where('lots.blocked', 0)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('lot_active_holds')->whereColumn('lot_id', 'lots.id'))
            ->whereColumn('stock_balances.released_qty', '>', 'stock_balances.reserved_qty')
            ->selectRaw('lots.expiry_date, po_line.id AS matches_sku, stock_balances.released_qty - stock_balances.reserved_qty AS quantity')
            ->selectSub(self::currentCost(), 'unit_cost')->get();
        $approved = [];
        $today = CarbonImmutable::now('UTC');
        foreach ($rows as $row) {
            if (! LotShelfLife::allows($row->expiry_date, (bool) $sku->expiry_required,
                $sku->min_remaining_days === null ? null : (int) $sku->min_remaining_days, $today)) {
                continue;
            }
            if ($row->matches_sku === null || $row->unit_cost === null) {
                return null;
            }
            $approved[] = ['cost' => (string) $row->unit_cost, 'quantity' => (int) $row->quantity];
        }

        return AdvisoryUnitCost::fromApprovedRows($approved);
    }

    private static function untracked(string $skuId): ?AdvisoryUnitCost
    {
        $rows = DB::table('receipt_lines as line')->join('purchase_order_lines as po_line', 'po_line.id', '=', 'line.po_line_id')
            ->where('po_line.sku_id', $skuId)->whereNull('line.lot_id')->select('line.received_qty')
            ->selectSub(self::currentCost(), 'unit_cost')->cursor();
        $approved = (static function () use ($rows): \Generator {
            foreach ($rows as $row) {
                if ($row->unit_cost !== null) {
                    yield ['cost' => (string) $row->unit_cost, 'quantity' => (int) $row->received_qty];
                }
            }
        })();

        return AdvisoryUnitCost::fromApprovedRows($approved);
    }

    private static function currentCost(): Builder
    {
        return DB::table('receipt_pricing_costs as cost')->whereColumn('cost.receipt_line_id', 'line.id')
            ->orderByDesc('cost.version')->limit(1)->select('cost.unit_cost');
    }
}
