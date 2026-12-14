<?php

namespace App\Inventory;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Shared invariant checked projections for receiving and stock representations. */
final class InventoryProjection
{
    public function receipt(object $receipt, bool $detail, bool $command = false): array
    {
        $items = DB::table('receipt_lines')->where('goods_receipt_id', $receipt->id)->orderBy('id')->get();
        $dto = ['id' => (string) $receipt->id, 'receipt_number' => $receipt->receipt_number,
            'purchase_order_id' => (string) $receipt->purchase_order_id, 'source_document_id' => (string) $receipt->source_document_id,
            'received_at' => Carbon::parse($receipt->received_at, 'UTC')->format('Y-m-d\\TH:i:s.u\\Z'),
            'status' => $receipt->status, 'version' => (int) $receipt->version,
            'items' => $items->map(function ($line) use ($detail, $command): array {
                $result = ['id' => (string) $line->id, 'goods_receipt_id' => (string) $line->goods_receipt_id,
                    'po_line_id' => (string) $line->po_line_id, 'lot_id' => $line->lot_id === null ? null : (string) $line->lot_id,
                    'received_qty' => (int) $line->received_qty, 'accepted_qty' => (int) $line->accepted_qty,
                    'rejected_qty' => (int) $line->rejected_qty];
                if ($detail || $command) {
                    $records = DB::table('qc_records')->where('receipt_line_id', $line->id)->orderBy('id')->get();
                    $accepted = (int) $records->where('result', 'release')->sum('quantity');
                    $rejected = (int) $records->where('result', 'reject')->sum('quantity');
                    $blocked = (int) $records->where('result', 'block')->sum('quantity');
                    $allocated = $accepted + $rejected + $blocked;
                    $uninspected = (int) $line->received_qty - $allocated;
                    abort_unless($line->received_qty >= 0 && $line->accepted_qty >= 0 && $line->rejected_qty >= 0
                        && $accepted === (int) $line->accepted_qty && $rejected === (int) $line->rejected_qty
                        && $allocated <= (int) $line->received_qty && $uninspected >= 0, 500);
                    if ($detail) {
                        $result['qc_records'] = $records->map(fn ($record) => ['id' => (string) $record->id,
                            'quantity' => (int) $record->quantity, 'result' => $record->result,
                            'inspected_at' => Carbon::parse($record->inspected_at, 'UTC')->format('Y-m-d\\TH:i:s.u\\Z')])->all();
                    }
                    $result['qc_summary'] = ['accepted_qty' => $accepted, 'rejected_qty' => $rejected,
                        'blocked_pending_qty' => $blocked, 'uninspected_qty' => $uninspected,
                        'unresolved_qty' => $uninspected + $blocked];
                }

                return $result;
            })->all()];

        return $dto;
    }

    public function lot(object $row): array
    {
        abort_unless($row->balance_id !== null, 500);
        $stock = ['id' => (string) $row->balance_id, 'lot_id' => (string) $row->id] + $this->quantities($row);
        $stock['version'] = (int) $row->balance_version;

        return ['id' => (string) $row->id, 'sku_id' => (string) $row->public_id, 'internal_code' => $row->internal_code,
            'manufacturer_lot' => $row->manufacturer_lot, 'expiry_date' => $row->expiry_date,
            'manufactured_date' => $row->manufactured_date, 'blocked' => (bool) $row->blocked,
            'block_reason' => $row->block_reason, 'version' => (int) $row->version, 'stock' => $stock];
    }

    /**
     * One lot's balance: its buckets, and the two numbers the reads promise from them.
     *
     * The only place the arithmetic lives. `lot()` states a lot with it and `skuStock()` sums it over a SKU's
     * lots, so the total a screen shows cannot drift from the rows it totals. A blocked lot is on the shelf and
     * not sellable, so it contributes nothing available - the same rule in both reads, because it is the same
     * function.
     *
     * @return array{released_qty:int,quarantine_qty:int,blocked_qty:int,reserved_qty:int,physical_qty:int,available_qty:int}
     */
    private function quantities(object $row): array
    {
        abort_unless((int) $row->released_qty >= 0 && (int) $row->quarantine_qty >= 0
            && (int) $row->blocked_qty >= 0 && (int) $row->reserved_qty >= 0
            && (int) $row->reserved_qty <= (int) $row->released_qty, 500);
        $released = (int) $row->released_qty;
        $quarantine = (int) $row->quarantine_qty;
        $blocked = (int) $row->blocked_qty;

        return ['released_qty' => $released, 'quarantine_qty' => $quarantine, 'blocked_qty' => $blocked,
            'reserved_qty' => (int) $row->reserved_qty, 'physical_qty' => $released + $quarantine + $blocked,
            'available_qty' => (bool) $row->blocked ? 0 : $released - (int) $row->reserved_qty];
    }

    /**
     * What each of these SKUs holds across all of its lots.
     *
     * The sum of the rows `lot()` states, not a second arithmetic over the same columns: the owner asked what one
     * SKU holds across its lots, and a screen that added up a page of lots itself would be a second answer to a
     * question the server already answers. `available_qty` sums because a blocked lot contributes zero to it, so
     * the total is what can be sold rather than what is on the shelf.
     *
     * @param  array<int,string>  $skuIds  the decimal SKU ids on this page
     * @return array<string,array{lot_count:int,released_qty:int,quarantine_qty:int,blocked_qty:int,reserved_qty:int,physical_qty:int,available_qty:int}>
     */
    public function skuStock(array $skuIds): array
    {
        $totals = [];
        foreach ($skuIds as $skuId) {
            $totals[(string) $skuId] = ['lot_count' => 0, 'released_qty' => 0, 'quarantine_qty' => 0,
                'blocked_qty' => 0, 'reserved_qty' => 0, 'physical_qty' => 0, 'available_qty' => 0];
        }
        if ($totals === []) {
            return [];
        }
        $rows = DB::table('lots as l')->join('stock_balances as b', 'b.lot_id', '=', 'l.id')
            ->whereIn('l.sku_id', array_map(static fn (string $skuId): string => $skuId, array_keys($totals)))
            ->orderBy('l.id')
            ->get(['l.sku_id', 'l.blocked', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty', 'b.reserved_qty']);
        foreach ($rows as $row) {
            $key = (string) $row->sku_id;
            if (! isset($totals[$key])) {
                continue;
            }
            $totals[$key]['lot_count']++;
            foreach ($this->quantities($row) as $name => $quantity) {
                $totals[$key][$name] += $quantity;
            }
        }

        return $totals;
    }

    /**
     * One `stock_movements` row, as S02's `Movement` DTO states it.
     *
     * The deltas are integer-strings, not JSON numbers: they are signed BIGINTs whose range a JSON float
     * cannot carry, and the DTO says so.
     */
    public function movement(object $row): array
    {
        return ['id' => (string) $row->id, 'lot_id' => (string) $row->lot_id, 'sku_id' => (string) $row->sku_id,
            'movement_type' => (string) $row->movement_type,
            'released_delta' => (string) $row->released_delta, 'quarantine_delta' => (string) $row->quarantine_delta,
            'blocked_delta' => (string) $row->blocked_delta,
            'source_type' => (string) $row->source_type, 'source_id' => (string) $row->source_id,
            'occurred_at' => Carbon::parse($row->occurred_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'),
            'reason' => $row->reason];
    }

    public function lotRow(string $lotId): object
    {
        $row = DB::table('lots as l')->join('skus as s', 's.id', '=', 'l.sku_id')
            ->join('stock_balances as b', 'b.lot_id', '=', 'l.id')->where('l.id', $lotId)
            ->first(['l.*', 's.public_id', 'b.id as balance_id', 'b.released_qty', 'b.quarantine_qty', 'b.blocked_qty',
                'b.reserved_qty', 'b.version as balance_version']);
        abort_unless($row, 404);

        return $row;
    }

    /**
     * The holds on one lot, as both the lot read and the unblock response state them.
     *
     * One place, because a second copy of this mapping would drift from the contract in one of the two
     * responses and nothing would notice.
     */
    public function activeHolds(string $lotId): array
    {
        return DB::table('lot_active_holds as active')->join('lot_hold_events as event', 'event.id', '=', 'active.hold_event_id')
            ->where('active.lot_id', $lotId)->orderBy('active.hold_event_id')->get()
            ->map(fn ($hold): array => ['hold_event_id' => (string) $hold->hold_event_id,
                'source_qc_record_id' => (string) $hold->source_qc_record_id,
                'goods_receipt_id' => (string) $hold->goods_receipt_id, 'scope' => $hold->scope,
                'reason' => $hold->reason,
                'created_at' => Carbon::parse($hold->created_at, 'UTC')->format('Y-m-d\TH:i:s.u\Z'),
                'lot_count' => $this->holdGroup($hold)->count()])->all();
    }

    /**
     * The holds one hold's group covers: every lot of that receipt for that QC record, or the hold itself.
     *
     * This is the one expression of the group rule. The unblock's removal builds its group from this call and the
     * lot read counts what it returns, so a change here cannot make the read promise a group the press does not
     * lift. The count is what a screen warns him with, so the two have to be the same query rather than two that
     * agree today.
     *
     * @return Collection<int,object>
     */
    public function holdGroup(object $hold): Collection
    {
        if ($hold->scope !== 'consignment') {
            return collect([$hold]);
        }

        return DB::table('lot_active_holds')->where('goods_receipt_id', (string) $hold->goods_receipt_id)
            ->where('source_qc_record_id', (string) $hold->source_qc_record_id)->orderBy('lot_id')->get();
    }

    public function lotEtag(object $row): string
    {
        return '"v'.(int) $row->version.'-s'.(int) $row->balance_version.'-lot-'.$row->id.'-inventory-v1"';
    }

    public function receiptEtag(object $receipt): string
    {
        return '"v'.(int) $receipt->version.'-receipt-'.$receipt->id.'-v1"';
    }
}
