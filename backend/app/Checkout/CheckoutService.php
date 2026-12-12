<?php

namespace App\Checkout;

use App\Cart\CartProjection;
use App\Cart\CartService;
use App\Settings\DeliveryCoverageProjection;
use App\Settings\StorefrontTextProjection;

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
    public function __construct(private readonly CartService $carts) {}

    /** @param array{cart_version:int,payment_method:string,address:array<string,mixed>} $input */
    public function preview(string $customerId, array $input): array
    {
        $cart = $this->carts->show($customerId);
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

        $subtotal = $cartView['subtotal'];
        $canPlace = $issues === [] && $subtotal !== null;
        $quote = $canPlace ? CheckoutQuote::issue(['cart_version' => (int) $cart->version,
            'payment_method' => $input['payment_method'],
            'address_digest' => self::digest($input['address']), 'subtotal' => (string) $subtotal]) : null;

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
