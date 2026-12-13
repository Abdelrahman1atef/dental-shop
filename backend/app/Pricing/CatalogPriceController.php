<?php

namespace App\Pricing;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class CatalogPriceController
{
    use AdminReadBoundary;

    private const WRITE = ['PERM-F02-CATALOG-PRICE'];

    private const KEYS = ['price', 'compare_at_price', 'reason'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly CatalogPriceService $prices,
    ) {}

    public function update(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 8192);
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

        abort_unless(array_diff(array_keys($body), self::KEYS) === []
            && array_key_exists('price', $body) && array_key_exists('compare_at_price', $body), 422);
        $price = $body['price'];
        $compareAt = $body['compare_at_price'];
        abort_unless(is_string($price) && self::money($price), 422);
        abort_unless($compareAt === null || (is_string($compareAt) && self::money($compareAt)), 422);
        $reason = $body['reason'] ?? null;
        abort_unless($reason === null || (is_string($reason) && $reason !== '' && $reason === trim($reason) && mb_strlen($reason) <= 200), 422);

        $result = DB::transaction(function () use ($request, $id, $price, $compareAt, $reason, $keys, $etags): array {
            [$user] = $this->authorization->authorize($request, CatalogPriceService::OPERATION, self::WRITE, [], true);

            return $this->prices->update($id, $price, $compareAt, $reason, $keys[0], $etags[0], (string) $user->id);
        }, 3);

        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    private static function money(string $value): bool
    {
        return preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{2}\z/', $value) === 1;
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
