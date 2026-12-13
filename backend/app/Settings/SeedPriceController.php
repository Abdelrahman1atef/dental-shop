<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F14-API-043, the pilot price edit on a seeded SKU.
 *
 * Owner-only, audited, under the SKU's own ETag and an idempotency key. It is the
 * pilot answer to "every seeded price is editable from the admin" while the only
 * approved writer of `skus.current_price`, F10-API-007, still needs a cost proof
 * that does not exist. The contract row lives in
 * `docs/development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md`.
 */
final class SeedPriceController
{
    use AdminReadBoundary;

    private const WRITE = ['PERM-F14-SEED-PRICE-WRITE'];

    private const KEYS = ['sku_id', 'price', 'reason'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly SeedPriceService $prices,
    ) {}

    public function update(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 8192);
        // A pilot price is a customer-facing number, so the permission alone does not
        // make a staff account the owner: authorize()'s ownerOnly flag refuses it.
        [$user] = $this->authorization->authorize($request, 'F14-API-043', self::WRITE, [], true);

        $etags = $request->headers->all('If-Match');
        if ($etags === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        // The same tag validator the SKU write uses, so one form of tag is accepted
        // everywhere and a tag the SKU endpoints would refuse is refused here too.
        if (count($etags) !== 1 || ! is_string($etags[0])
            || ! preg_match('/\A"sku-[0-9A-HJKMNP-TV-Z]{26}-v[1-9][0-9]*"\z/', $etags[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $keys = $request->headers->all('Idempotency-Key');
        if (count($keys) !== 1 || ! is_string($keys[0]) || ! preg_match('/\A[A-Za-z0-9._:-]{8,120}\z/', $keys[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        abort_unless(array_diff(array_keys($body), self::KEYS) === [] && count($body) === count(self::KEYS), 422);
        $skuId = $body['sku_id'];
        abort_unless(is_string($skuId) && preg_match('/\A[A-Za-z0-9]{1,64}\z/', $skuId), 422);
        $price = $body['price'];
        // A money string, exactly as the column stores it: DECIMAL(14,2).
        abort_unless(is_string($price) && preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{2}\z/', $price), 422);
        $reason = $body['reason'];
        abort_unless(is_string($reason) && $reason !== '' && $reason === trim($reason) && mb_strlen($reason) <= 200, 422);

        $result = $this->prices->update($skuId, $price, $reason, $keys[0], $etags[0], (string) $user->id);

        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    private function jsonBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
