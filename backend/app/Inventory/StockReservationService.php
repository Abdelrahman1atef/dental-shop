<?php

namespace App\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The holds a placed order takes on stock, and the release when it lets them go.
 *
 * The rules are in docs/development/F06_SALE_DEPLETION_PROPOSED.md. In short: a hold is taken inside the placement
 * transaction, against the same rows the listing's in-stock filter counts, so a buyer is never refused something the
 * shop said it had and never offered something it does not. A tracked SKU is picked first-expired-first-out over the
 * lots the filter counts; an untracked SKU has one aggregate balance row and no lot to pick.
 *
 * A hold is not a physical movement, so nothing is written to stock_movements: the reservations rows and the balance
 * counters are the record, and the ledger stays a record of what actually left a shelf.
 */
final class StockReservationService
{
    public const HELD = 'held';

    public const RELEASED = 'released';

    /**
     * Take the holds for one placed order.
     *
     * @param  list<array{order_line_id: string, sku_id: string, quantity: int}>  $lines
     * @param  string|null  $expiresAt  the moment the hold lapses, or null when it does not
     * @return int the number of reservations written
     */
    public function reserve(string $orderId, array $lines, ?string $expiresAt): int
    {
        $written = 0;
        foreach ($lines as $line) {
            $sku = DB::table('skus')->where('id', $line['sku_id'])->first();
            if ($sku === null) {
                throw new RuntimeException('A placed line names a SKU that does not exist: '.$line['sku_id']);
            }
            $written += $this->reserveLine($orderId, $line, (string) $sku->sku_code, $expiresAt);
        }

        return $written;
    }

    /**
     * Give back every hold an order still has. Idempotent: a hold already released is left alone, so a replay or a
     * second cancel path cannot release the same stock twice.
     */
    public function release(string $orderId): int
    {
        $held = DB::table('reservations')->where('order_id', $orderId)->where('status', self::HELD)
            ->orderBy('id')->lockForUpdate()->get();
        foreach ($held as $reservation) {
            $this->releaseOne($reservation);
        }

        return $held->count();
    }

    private function releaseOne(object $reservation): void
    {
        $balance = $this->balanceFor($reservation);
        if ($balance === null) {
            throw new RuntimeException('A held reservation has no balance row to release: '.$reservation->id);
        }
        DB::table('stock_balances')->where('id', $balance->id)->update([
            'reserved_qty' => DB::raw('reserved_qty - '.(int) $reservation->quantity),
            'version' => (int) $balance->version + 1, 'updated_at' => now()]);
        DB::table('reservations')->where('id', $reservation->id)->where('status', self::HELD)->update([
            'status' => self::RELEASED, 'released_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The balance rows a line may be held against, in the order they should be taken: a tracked SKU's eligible lots
     * earliest expiry first, an untracked SKU's single aggregate row.
     *
     * A lot must be unblocked and meet the same SKU shelf-life rule the catalogue applies.
     *
     * @return list<object>
     */
    private function eligibleBalances(string $skuId): array
    {
        $today = CarbonImmutable::now('UTC')->toDateString();
        $rows = DB::table('stock_balances')
            ->leftJoin('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->join('skus', 'skus.id', '=', 'stock_balances.sku_id')
            ->where('stock_balances.sku_id', $skuId)
            ->where(function ($query) use ($today): void {
                $query->where(function ($untracked): void {
                    $untracked->whereNull('stock_balances.lot_id')->where('skus.tracking_mode', 'untracked')
                        ->where('skus.expiry_required', false)->whereNull('skus.min_remaining_days');
                })->orWhere(function ($tracked) use ($today): void {
                    $tracked->where('skus.tracking_mode', 'batch')->where('lots.blocked', 0)
                        ->whereRaw(LotShelfLife::sql(), [$today]);
                });
            })
            // First expired, first out, and every placement takes the same rows in the same order, so two placements
            // cannot deadlock by locking the same two lots from opposite ends.
            ->orderByRaw('CASE WHEN lots.expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('lots.expiry_date')->orderBy('stock_balances.lot_id')->orderBy('stock_balances.id')
            ->lockForUpdate()
            ->get(['stock_balances.id', 'stock_balances.lot_id', 'stock_balances.released_qty',
                'stock_balances.reserved_qty', 'stock_balances.version', 'lots.expiry_date']);

        return $rows->all();
    }

    /** @param array{order_line_id: string, sku_id: string, quantity: int} $line */
    private function reserveLine(string $orderId, array $line, string $skuCode, ?string $expiresAt): int
    {
        $quantity = (int) $line['quantity'];
        $balances = $this->eligibleBalances($line['sku_id']);
        $available = 0;
        foreach ($balances as $balance) {
            $available += max(0, (int) $balance->released_qty - (int) $balance->reserved_qty);
        }
        if ($available < $quantity) {
            // The whole placement is refused, not the part that fits: a short order the shop cannot fill is worse
            // than a refusal, and the buyer's next question is how many there are.
            throw new StockShortage($skuCode, $quantity, $available);
        }

        $written = 0;
        $remaining = $quantity;
        foreach ($balances as $balance) {
            if ($remaining === 0) {
                break;
            }
            $free = max(0, (int) $balance->released_qty - (int) $balance->reserved_qty);
            if ($free === 0) {
                continue;
            }
            $take = min($free, $remaining);
            DB::table('stock_balances')->where('id', $balance->id)->update([
                'reserved_qty' => DB::raw('reserved_qty + '.$take),
                'version' => (int) $balance->version + 1, 'updated_at' => now()]);
            DB::table('reservations')->insert([
                'created_at' => now(), 'updated_at' => now(), 'order_id' => $orderId,
                'order_line_id' => $line['order_line_id'], 'sku_id' => $line['sku_id'],
                'lot_id' => $balance->lot_id, 'quantity' => $take, 'status' => self::HELD,
                'expires_at' => $expiresAt,
                // One hold per line per lot, in the design's own shape: a replayed placement cannot take the same
                // stock twice. An untracked SKU has no lot, and 0 is the key its aggregate row takes.
                'operation_key' => 'order:'.$orderId.':line:'.$line['order_line_id'].':lot:'
                    .($balance->lot_id ?? '0'),
                'committed_at' => null, 'released_at' => null]);
            $remaining -= $take;
            $written++;
        }

        return $written;
    }

    private function balanceFor(object $reservation): ?object
    {
        return DB::table('stock_balances')->where('sku_id', $reservation->sku_id)
            ->where(function ($query) use ($reservation): void {
                if ($reservation->lot_id === null) {
                    $query->whereNull('lot_id');

                    return;
                }
                $query->where('lot_id', $reservation->lot_id);
            })->lockForUpdate()->first();
    }
}
