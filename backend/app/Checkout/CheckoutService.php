<?php

namespace App\Checkout;

use App\Cart\CartOwner;
use App\Cart\CartProjection;
use App\Cart\CartService;
use App\Idempotency\IdempotencyGuard;
use App\Inventory\StockReservationService;
use App\Inventory\StockShortage;
use App\Orders\OrderReference;
use App\Settings\DeliveryCoverageProjection;
use App\Settings\StorefrontTextProjection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * F03-API-007, the checkout preview.
 *
 * A POST because the address is the buyer's own data, and read-only because it
 * reserves nothing: it prices what the cart holds against the address they gave
 * and answers whether an order could be placed. A quote token is issued only
 * when the answer is yes, and it carries the numbers the buyer was shown.
 *
 * Assent is enforced here as well as in the cart (BR-011, FR-ORD-007). A line
 * whose price moved is reported and blocks placement rather than being priced
 * silently, and a cart version that no longer matches is refused instead of
 * being repriced under the buyer.
 *
 * Two amounts stay null on purpose: `delivery_fee` because shipping is unpriced
 * (DR-DLV-002: an order placed while it is empty carries no shipping charge
 * rather than a free one) and `tax_total` because no storefront tax rule is
 * authorized. Neither is reported as zero, which would claim a decision.
 */
final class CheckoutService
{
    public function __construct(
        private readonly CartService $carts,
        private readonly IdempotencyGuard $idempotency,
    ) {}

    /** @param array{cart_version:int,payment_method:string,address:array<string,mixed>} $input */
    public function preview(string $customerId, array $input): array
    {
        $owner = CartOwner::customer($customerId);
        $cart = $this->carts->show($owner);
        abort_if($cart === null, 404);
        if ((int) $cart->version !== $input['cart_version']) {
            abort(response()->json(['status' => false, 'message' => __('api.CART_VERSION_CONFLICT'),
                'code' => 'CART_VERSION_CONFLICT', 'data' => null], 409)->header('Cache-Control', 'no-store'));
        }

        $cartView = CartProjection::cart($cart);
        $items = [];
        $issues = [];
        foreach ($cartView['items'] as $line) {
            $lineIssues = [];
            foreach ($line['issues'] as $code) {
                $lineIssues[] = self::issue($code, (string) $line['sku_id'], null);
            }
            $issues = array_merge($issues, $lineIssues);
            $items[] = ['sku_id' => $line['sku_id'], 'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'], 'line_total' => $line['line_total'],
                'is_purchasable' => $line['is_purchasable'], 'issues' => $lineIssues];
        }
        if ($items === []) {
            $issues[] = self::issue('CART_EMPTY', null, null);
        }
        $region = self::openRegion($input['address']['region_code']);
        if ($region === null) {
            $issues[] = self::issue('DELIVERY_AREA_UNAVAILABLE', null, 'region_code');
        }
        // A batch-tracked line is quoted like any other: the preview reserves nothing, so there is nothing to refuse
        // here. Whether the stock is there is answered at placement, which is the only moment a hold is taken.

        $subtotal = $cartView['subtotal'];
        $canPlace = $issues === [] && $subtotal !== null;
        $quote = $canPlace ? CheckoutQuote::issue(['customer_id' => $customerId, 'cart_id' => (string) $cart->id,
            'cart_version' => (int) $cart->version, 'payment_method' => $input['payment_method'],
            'address_hash' => self::digest($input['address']),
            'price_hash' => self::priceHash($items, (string) $subtotal)]) : null;

        return ['cart_version' => (int) $cart->version, 'quote_token' => $quote['quote_token'] ?? null,
            'quote_expires_at' => $quote['quote_expires_at'] ?? null, 'items' => $items,
            'subtotal' => $subtotal, 'discount_total' => $canPlace ? '0.00' : null, 'tax_total' => null,
            'delivery_fee' => null, 'grand_total' => $canPlace ? $subtotal : null, 'currency' => 'EGP',
            'can_place_order' => $canPlace, 'issues' => $issues,
            'payment_options' => StorefrontTextProjection::customer()['payment_options']];
    }

    /**
     * The open region a code names, or null when nothing is delivered there.
     *
     * `AddressInput` carries a region code and no country, so the code has to
     * identify the place on its own; a closed region and an unknown one are the
     * same answer to the buyer, which is that we do not deliver there yet.
     *
     * @return array{code:string,name_ar:string,name_en:string}|null
     */
    public static function openRegion(string $code): ?array
    {
        foreach (DeliveryCoverageProjection::tree() as $country) {
            if (! $country['is_open']) {
                continue;
            }
            foreach ($country['regions'] as $region) {
                if ($region['is_open'] && $region['code'] === $code) {
                    return ['code' => $region['code'], 'name_ar' => $region['name_ar'], 'name_en' => $region['name_en']];
                }
            }
        }

        return null;
    }

    /**
     * F03-API-008, placing the order.
     *
     * The quote is re-checked under the cart lock: the version must still be the
     * one quoted, every line must still be orderable at the price the buyer
     * assented to, and the total must still be the quoted total. Anything else is
     * refused rather than charged, which is what "no auto price assent" means at
     * the moment money would change hands.
     *
     * A cash-on-delivery order is confirmed by this single successful checkout
     * (DR-GAP14-COD-001) and starts its thirty-minute self-cancellation window; a
     * transfer order waits for the owner's confirmation and its payment state says
     * so. No payment record is written: DEP-006 keeps the provider integration out
     * of this sequence, so `payment` is null.
     *
     * @param  array{cart_version:int,payment_method:string,payment_option:string,quote_token:string,address:array<string,mixed>}  $input
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function place(string $customerId, array $input, string $key): array
    {
        return $this->idempotency->run('customer:'.$customerId, 'F03-API-008', $key, [
            'cart_version' => $input['cart_version'], 'payment_method' => $input['payment_method'],
            'payment_option' => $input['payment_option'],
            'address_digest' => self::digest($input['address']),
            'quote_token' => hash('sha256', $input['quote_token']),
        ], 'order', fn (): array => $this->writeOrder($customerId, $input));
    }

    /** @param array<string,mixed> $input */
    private function writeOrder(string $customerId, array $input): array
    {
        $quote = CheckoutQuote::read($input['quote_token']);
        if ($quote === null || $quote['payment_method'] !== $input['payment_method']
            || (string) $quote['customer_id'] !== $customerId
            || hash_equals((string) $quote['address_hash'], self::digest($input['address'])) === false
            || ($quote['policy_version'] ?? null) !== CheckoutQuote::POLICY_VERSION) {
            self::refuse(422, 'QUOTE_INVALID');
        }
        $region = self::openRegion($input['address']['region_code']);
        if ($region === null) {
            self::refuse(422, 'DELIVERY_AREA_UNAVAILABLE');
        }

        $orderId = DB::transaction(function () use ($customerId, $input, $quote, $region): int {
            DB::table('customers')->where('id', $customerId)->lockForUpdate()->first();
            $cart = DB::table('carts')->where('customer_id', $customerId)
                ->where('state', 'active')->lockForUpdate()->first();
            abort_unless($cart, 404);
            if ((int) $cart->version !== (int) $quote['cart_version']
                || (int) $cart->version !== $input['cart_version']
                || (string) $quote['cart_id'] !== (string) $cart->id) {
                self::refuse(409, 'CART_VERSION_CONFLICT');
            }

            // The version check above and this issue check are what keep the
            // promise that the total is still the quoted total: a line that moved
            // in price, lost its publication or needs assent is an issue, and the
            // subtotal is null as soon as any line is unpurchasable.
            $view = CartProjection::cart($cart);
            foreach ($view['items'] as $item) {
                if ($item['issues'] === [] && $item['is_purchasable']) {
                    continue;
                }
                // A price conflict has its own code, because the buyer's next move
                // is a fresh preview and a new assent, not a reload (SC-04).
                if (in_array('PRICE_CHANGED', $item['issues'], true)
                    || $item['unit_price'] !== $item['last_seen_unit_price']) {
                    self::refuse(409, 'PRICE_CHANGED_RECONFIRM');
                }
                self::refuse(409, (string) ($item['issues'][0] ?? 'CART_VERSION_CONFLICT'));
            }
            if ($view['subtotal'] === null
                || hash_equals((string) $quote['price_hash'], self::priceHash($view['items'], (string) $view['subtotal'])) === false) {
                self::refuse(409, 'PRICE_CHANGED_RECONFIRM');
            }

            $skus = DB::table('skus')->whereIn('id', array_column($view['items'], 'sku_id'))->get()->keyBy('id');

            $option = self::paymentOption($input['payment_option'], $input['payment_method']);
            $now = now();
            $cash = $input['payment_method'] === 'cod';
            $facts = array_map(static fn (array $item): string => $item['sku_id'].':'.$item['unit_price'].':'.$item['quantity'],
                $view['items']);
            sort($facts);
            $label = app()->getLocale() === 'ar' ? $region['name_ar'] : $region['name_en'];

            $orderId = (int) DB::table('orders')->insertGetId([
                'created_at' => $now, 'updated_at' => $now,
                // Short and sayable: ORD- and six characters without confusables, checked against the
                // orders table before it is used. The ULID stays as the internal public_id below.
                'order_number' => OrderReference::next(),
                'public_id' => (string) Str::ulid(),
                'customer_id' => $customerId, 'cart_id' => $cart->id,
                'payment_method' => $input['payment_method'],
                'payment_option_code' => $option->code,
                'order_state' => $cash ? 'confirmed' : 'created',
                'payment_state' => $cash ? 'unpaid' : 'pending',
                'delivery_state' => 'not_dispatched',
                'confirmed_at' => $cash ? $now : null,
                'self_cancel_until' => $cash ? $now->copy()->addMinutes(30) : null,
                'subtotal' => $view['subtotal'], 'discount_total' => '0.00',
                'tax_total' => null, 'delivery_fee' => null, 'grand_total' => $view['subtotal'],
                'currency' => 'EGP',
                // Reproducible from the order alone: the cart, the version that was
                // quoted and every line at the price and quantity assented to. No
                // timestamp, so a reader can recompute it and see what was agreed.
                'price_assent_hash' => hash('sha256', json_encode([
                    (string) $quote['cart_id'], (int) $quote['cart_version'], $facts], JSON_THROW_ON_ERROR)),
                'price_assented_at' => $now, 'current_revision' => 1, 'version' => 1]);

            DB::table('order_addresses')->insert(['created_at' => $now, 'order_id' => $orderId, 'revision' => 1,
                'recipient_name' => $input['address']['recipient_name'], 'mobile' => $input['address']['mobile'],
                'street_details' => $input['address']['street_details'],
                'region_code' => $input['address']['region_code'], 'region_label' => $label,
                'delivery_notes' => $input['address']['delivery_notes']]);

            $lines = [];
            foreach ($view['items'] as $item) {
                $sku = $skus->get($item['sku_id']);
                $lineId = DB::table('order_lines')->insertGetId(['created_at' => $now, 'order_id' => $orderId,
                    'sku_id' => $item['sku_id'], 'line_key' => (string) Str::ulid(), 'revision' => 1,
                    'sku_code_snapshot' => (string) $sku->sku_code, 'name_ar_snapshot' => (string) $sku->name_ar,
                    'name_en_snapshot' => (string) $sku->name_en, 'pack_snapshot' => (string) $sku->pack_variant,
                    'quantity' => (int) $item['quantity'], 'unit_price' => (string) $item['unit_price'],
                    'discount_amount' => '0.00', 'tax_amount' => null, 'line_total' => (string) $item['line_total']]);
                $lines[] = ['order_line_id' => (string) $lineId, 'sku_id' => (string) $item['sku_id'],
                    'quantity' => (int) $item['quantity']];
            }

            // The holds are taken in the same transaction as the order, the lines and the cart: a placement that
            // cannot hold its stock is not a placement. The deadline is the hold's own, not the cancel window.
            try {
                // DR-GAP14-COD-001: the online payment reservation is fifteen minutes; cash reserves at confirmation
                // and carries no hold-expiry timer, so its hold has no deadline to lapse on.
                app(StockReservationService::class)->reserve($orderId, $lines,
                    $cash ? null : $now->copy()->addMinutes(15)->toDateTimeString());
            } catch (StockShortage $shortage) {
                // The whole placement is refused, naming the line: a partial hold leaves the buyer with an order the
                // shop cannot fill and no way to tell which line caused it.
                abort(response()->json(['status' => false,
                    'message' => __('api.INSUFFICIENT_STOCK', ['sku' => $shortage->skuCode,
                        'requested' => $shortage->requested, 'available' => $shortage->available]),
                    'code' => 'INSUFFICIENT_STOCK', 'data' => null], 409)->header('Cache-Control', 'no-store'));
            }

            DB::table('carts')->where('id', $cart->id)->update(['state' => 'ordered',
                'version' => (int) $cart->version + 1, 'updated_at' => $now]);

            return $orderId;
        }, 3);

        return ['body' => ['status' => true, 'message' => '',
            'data' => ['order' => CheckoutProjection::order($orderId), 'payment' => null]],
            'status' => 201, 'etag' => '', 'result_id' => (string) $orderId];
    }

    /**
     * F03-API-009, the transfer screenshot.
     *
     * One image, on the buyer's own unconfirmed transfer order, stored privately
     * and never read back by the customer through this API. It is evidence of a
     * claim, not proof of payment: nothing here moves `order_state` or
     * `payment_state`, and only the owner's confirmation does that (DR-PAY-MANUAL-001).
     *
     * @return array{body:array,status:int,etag:string,result_id:string}
     */
    public function uploadProof(string $customerId, string $orderId, UploadedFile $file, string $key): array
    {
        $contents = (string) file_get_contents($file->getRealPath());
        $sha256 = hash('sha256', $contents);

        return $this->idempotency->run('customer:'.$customerId, 'F03-API-009', $key,
            ['order_id' => $orderId, 'sha256' => $sha256, 'byte_size' => strlen($contents)], 'payment_proof',
            fn (): array => $this->writeProof($customerId, $orderId, $file, $contents, $sha256));
    }

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    private function writeProof(string $customerId, string $orderId, UploadedFile $file, string $contents,
        string $sha256): array
    {
        $key = null;
        try {
            return $this->storeProof($customerId, $orderId, $file, $contents, $sha256, $key);
        } catch (\Throwable $exception) {
            // Only a file no committed row points at is removed: if the row landed
            // and something after it failed, the object is what the row references.
            if ($key !== null && DB::table('order_payment_proofs')->where('storage_key', $key)->doesntExist()) {
                Storage::disk('catalog_private')->delete($key);
            }
            throw $exception;
        }
    }

    /** @return array{body:array,status:int,etag:string,result_id:string} */
    private function storeProof(string $customerId, string $orderId, UploadedFile $file, string $contents,
        string $sha256, ?string &$key): array
    {
        $proofId = DB::transaction(function () use ($customerId, $orderId, $file, $contents, $sha256, &$key): int {
            $order = DB::table('orders')->where('id', $orderId)->where('customer_id', $customerId)->lockForUpdate()->first();
            abort_if($order === null, 404);
            if ($order->payment_method !== 'online' || $order->order_state !== 'created') {
                self::refuse(409, 'PAYMENT_PROOF_NOT_APPLICABLE');
            }
            if (DB::table('order_payment_proofs')->where('order_id', $order->id)->exists()) {
                self::refuse(409, 'PAYMENT_PROOF_EXISTS');
            }

            $key = 'payment-proofs/'.Str::random(48).'.'.$this->extension($file->getMimeType());
            abort_unless(Storage::disk('catalog_private')->put($key, $contents), 503);
            abort_unless(Storage::disk('catalog_private')->size($key) === strlen($contents), 503);

            return (int) DB::table('order_payment_proofs')->insertGetId(['created_at' => now(),
                'order_id' => $order->id, 'storage_key' => $key, 'sha256' => $sha256,
                'mime_type' => (string) $file->getMimeType(), 'byte_size' => strlen($contents),
                'original_name' => $file->getClientOriginalName() === '' ? null : mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by_customer_id' => $customerId]);
        }, 3);

        return ['body' => ['status' => true, 'message' => '', 'data' => ['proof' => CheckoutProjection::proof($proofId)]],
            'status' => 201, 'etag' => '', 'result_id' => (string) $proofId];
    }

    private function extension(?string $mime): string
    {
        return match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }

    /** @return never */
    /**
     * The catalogue option the buyer picked, checked against the method he sent.
     *
     * Two refusals, each naming the rail rather than saying the request is invalid:
     * an option the catalogue does not hold or has switched off, and an option whose
     * settlement class is not the method he sent. The second is the one that earns
     * the field: it stops a cash order recorded as an InstaPay transfer.
     */
    private static function paymentOption(string $code, string $method): object
    {
        $option = DB::table('payment_options')->where('code', $code)->first();
        if ($option === null || ! (bool) $option->is_enabled) {
            abort(response()->json(['status' => false, 'message' => __('api.PAYMENT_OPTION_UNAVAILABLE', ['option' => $code]),
                'code' => 'PAYMENT_OPTION_UNAVAILABLE', 'data' => null], 422)->header('Cache-Control', 'no-store'));
        }
        $settles = (string) $option->settlement_class;
        if ($settles !== $method) {
            abort(response()->json(['status' => false, 'message' => __('api.PAYMENT_OPTION_MISMATCH',
                ['option' => $option->code, 'class' => $settles, 'method' => $method]),
                'code' => 'PAYMENT_OPTION_MISMATCH', 'data' => null], 422)->header('Cache-Control', 'no-store'));
        }

        return $option;
    }

    private static function refuse(int $status, string $code): void
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code),
            'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }

    /**
     * The SKUs in the cart that are tracked in batches, which placement refuses
     * because a reservation needs a lot and that table is not built yet.
     *
     * @param  list<array<string,mixed>>  $items
     * @return list<string>
     */

    /**
     * A hash of the whole price breakdown the quote was issued against: every
     * line at its unit price and quantity, and the totals. R05 binds this so a
     * quote cannot be replayed against a differently priced cart.
     *
     * @param  list<array<string,mixed>>  $items
     */
    private static function priceHash(array $items, string $subtotal): string
    {
        $facts = array_map(static fn (array $item): string => $item['sku_id'].':'.$item['unit_price'].':'.$item['quantity'],
            $items);
        sort($facts);

        return hash('sha256', json_encode([CheckoutQuote::POLICY_VERSION, $facts, $subtotal], JSON_THROW_ON_ERROR));
    }

    /** @param array<string,mixed> $address */
    public static function digest(array $address): string
    {
        ksort($address);

        return hash('sha256', json_encode($address, JSON_THROW_ON_ERROR));
    }

    /** @return array{code:string,sku_id:string|null,field:string|null,message:string} */
    private static function issue(string $code, ?string $skuId, ?string $field): array
    {
        return ['code' => $code, 'sku_id' => $skuId, 'field' => $field, 'message' => __('api.'.$code)];
    }
}
