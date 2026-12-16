<?php

namespace App\Picking;

use App\Catalog\PreviewCatalog;
use App\Identity\AdminIdentity;
use App\Inventory\StockReservationService;
use App\Orders\AdminOrderProjection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One demo order with a pick on it, for the picking screen's populated frame (#271).
 *
 * The capture job's stack is a catalogue and an owner, and a pick only exists once someone starts one from an
 * order, so the picking screen could only ever be photographed empty. This writes the smallest order that can
 * carry a pick: a confirmed cash order for two of the preview catalogue's own SKUs, its holds, and then the pick
 * itself through `PickCommandService::create` - the same call the admin surface makes. Nothing here writes a pick
 * row: if the service refuses, the seed refuses with it, so the frame can never show a pick the API would not
 * have created.
 *
 * Cash, not online: an online order's holds carry a fifteen-minute window (DR-GAP14-COD-001) and this order is
 * already being picked, so a window on it would be a deadline nothing is waiting for. A cash order reserves at
 * confirmation with no timer, which is the state the shop's own COD flow produces.
 *
 * `orders.seed_batch` marks every row this writes, which is the column that exists so the owner's orders list can
 * tell a demo order from a sale. Running it twice adds nothing.
 */
final class PreviewPick
{
    public const SEED_BATCH = 'preview-pick-1';

    /**
     * Two lines with different quantities, so the detail view's unit list is not the same number twice.
     *
     * @var list<int>
     */
    private const QUANTITIES = [2, 1];

    /**
     * @return array{created: bool, order_id: ?string, pick_id: ?string}
     */
    public function seed(): array
    {
        // The same guard every other preview tool calls: this writes demo rows, and it has no business running
        // anywhere but the isolated synthetic database.
        app(AdminIdentity::class)->ensureSynthetic();

        $existing = DB::table('orders')->where('seed_batch', self::SEED_BATCH)->first();
        if ($existing !== null) {
            return ['created' => false, 'order_id' => (string) $existing->id,
                'pick_id' => $this->pickId((string) $existing->id)];
        }

        return DB::transaction(fn (): array => $this->write());
    }

    /**
     * @return array{created: bool, order_id: string, pick_id: string}
     */
    private function write(): array
    {
        $now = Carbon::now();
        $ownerId = DB::table('admin_owner_bootstrap')->where('marker', 1)->value('owner_id');
        if ($ownerId === null) {
            throw new RuntimeException('The preview pick needs an owner to start it: run identity:bootstrap-owner first.');
        }
        $skus = $this->sellableSkus(count(self::QUANTITIES));

        $customerId = $this->customer($now);
        $cartId = $this->cart($customerId, $now);

        $subtotal = '0.00';
        $lines = [];
        foreach ($skus as $position => $sku) {
            $quantity = self::QUANTITIES[$position];
            $lineTotal = bcmul((string) $sku->current_price, (string) $quantity, 2);
            $subtotal = bcadd($subtotal, $lineTotal, 2);
            $lines[] = ['sku' => $sku, 'quantity' => $quantity, 'line_total' => $lineTotal];
        }

        $orderId = $this->order($customerId, $cartId, $subtotal, $now);
        $this->address($orderId, $now);

        $holds = [];
        foreach ($lines as $line) {
            $lineId = $this->orderLine($orderId, $line, $now);
            $holds[] = ['order_line_id' => $lineId, 'sku_id' => (string) $line['sku']->id,
                'quantity' => $line['quantity']];
        }
        // No expiry: this order is confirmed cash, which reserves without a timer, and the pick below is already
        // taking the units off the shelf.
        app(StockReservationService::class)->reserve($orderId, $holds, null);

        $pick = $this->startPick($orderId, $ownerId);

        return ['created' => true, 'order_id' => $orderId, 'pick_id' => $pick];
    }

    /**
     * The pick, created the way the admin surface creates one: the order's own tag, the service's own refusals.
     */
    private function startPick(string $orderId, mixed $ownerId): string
    {
        $order = DB::table('orders')->where('id', $orderId)->first();
        $items = [];
        foreach (DB::table('reservations')->where('order_id', $orderId)->orderBy('id')->get() as $reservation) {
            $items[] = ['reservation_id' => (string) $reservation->id, 'quantity' => (int) $reservation->quantity];
        }

        $created = app(PickCommandService::class)->create(
            ['order_id' => $orderId, 'items' => $items],
            AdminOrderProjection::etag($order),
            'preview-pick-'.$orderId,
            (string) $ownerId,
            (string) Str::uuid(),
        );

        return (string) $created['body']['data']['id'];
    }

    /**
     * Two published SKUs from the preview catalogue that actually have the units on the shelf.
     *
     * Read from the catalogue rather than named here, so a change to the catalogue cannot leave this seeding a SKU
     * that no longer exists. `available` is the same released-minus-reserved the stock reads use.
     *
     * @return list<object>
     */
    private function sellableSkus(int $count): array
    {
        $sellable = [];
        $candidates = DB::table('skus')->where('seed_batch', PreviewCatalog::SEED_BATCH)
            ->where('publication_status', 'published')->orderBy('sku_code')->get();
        foreach ($candidates as $sku) {
            $balance = DB::table('stock_balances')->where('sku_id', $sku->id)->whereNull('lot_id')->first();
            if ($balance === null) {
                continue;
            }
            $available = (int) $balance->released_qty - (int) $balance->reserved_qty;
            if ($available >= self::QUANTITIES[count($sellable)]) {
                $sellable[] = $sku;
            }
            if (count($sellable) === $count) {
                break;
            }
        }
        if (count($sellable) < $count) {
            throw new RuntimeException('The preview catalogue has nothing to pick: run catalog:seed-preview first.');
        }

        return $sellable;
    }

    private function customer(Carbon $now): string
    {
        $uid = 'preview-pick-'.Str::lower(Str::random(10));
        DB::table('customers')->insert(['public_id' => (string) Str::ulid(),
            'firebase_project_id' => 'synthetic-project', 'firebase_uid' => $uid,
            'email' => $uid.'@example.invalid', 'mobile' => '01022322742', 'display_name' => 'عميل تجريبي',
            'locale' => 'ar', 'status' => 'active', 'version' => 1, 'auth_version' => 1,
            'created_at' => $now, 'updated_at' => $now]);

        return (string) DB::table('customers')->where('firebase_uid', $uid)->value('id');
    }

    private function cart(string $customerId, Carbon $now): string
    {
        DB::table('carts')->insert(['created_at' => $now, 'updated_at' => $now,
            'customer_id' => $customerId, 'state' => 'ordered', 'version' => 1]);

        return (string) DB::table('carts')->where('customer_id', $customerId)->orderByDesc('id')->value('id');
    }

    private function order(string $customerId, string $cartId, string $subtotal, Carbon $now): string
    {
        $number = 'ORD-PREVIEW-PICK';
        DB::table('orders')->insert(['created_at' => $now, 'updated_at' => $now, 'order_number' => $number,
            'seed_batch' => self::SEED_BATCH, 'public_id' => (string) Str::ulid(), 'customer_id' => $customerId,
            'cart_id' => $cartId, 'payment_method' => 'cod', 'order_state' => 'confirmed',
            'payment_state' => 'unpaid', 'delivery_state' => 'not_dispatched', 'confirmed_at' => $now,
            'subtotal' => $subtotal, 'discount_total' => '0.00', 'grand_total' => $subtotal, 'currency' => 'EGP',
            'price_assent_hash' => hash('sha256', self::SEED_BATCH), 'price_assented_at' => $now,
            'current_revision' => 1, 'version' => 1]);

        return (string) DB::table('orders')->where('order_number', $number)->value('id');
    }

    private function address(string $orderId, Carbon $now): void
    {
        DB::table('order_addresses')->insert(['created_at' => $now, 'order_id' => $orderId, 'revision' => 1,
            'recipient_name' => 'عيادة تجريبية', 'mobile' => '01022322742',
            'street_details' => '12 شارع الجمهورية، المنصورة', 'region_code' => 'DK']);
    }

    /**
     * @param  array{sku: object, quantity: int, line_total: string}  $line
     */
    private function orderLine(string $orderId, array $line, Carbon $now): string
    {
        $key = (string) Str::ulid();
        DB::table('order_lines')->insert(['created_at' => $now, 'order_id' => $orderId,
            'sku_id' => (string) $line['sku']->id, 'line_key' => $key, 'revision' => 1,
            'sku_code_snapshot' => (string) $line['sku']->sku_code,
            'name_ar_snapshot' => (string) $line['sku']->name_ar,
            'name_en_snapshot' => (string) $line['sku']->name_en,
            'pack_snapshot' => (string) $line['sku']->pack_variant, 'quantity' => $line['quantity'],
            'unit_price' => (string) $line['sku']->current_price, 'discount_amount' => '0.00',
            'line_total' => $line['line_total']]);

        return (string) DB::table('order_lines')->where('line_key', $key)->value('id');
    }

    private function pickId(string $orderId): ?string
    {
        $pick = DB::table('picks')->where('order_id', $orderId)->value('id');

        return $pick === null ? null : (string) $pick;
    }
}
