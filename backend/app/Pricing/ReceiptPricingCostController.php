<?php

namespace App\Pricing;

use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ReceiptPricingCostController
{
    use AdminReadBoundary;

    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly ReceiptPricingCostService $costs) {}

    public function update(Request $request, string $id): Response
    {
        $this->authorization->identity()->ensureReachable();
        $this->noQuery($request);
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(count($request->headers->all('Content-Type')) === 1
            && preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
        $id = $this->decimalId($id);
        $input = IdentityInput::read($request, 8192);
        abort_unless(count($input) === 3 && array_diff(array_keys($input), ['unit_cost', 'evidence_id', 'reason']) === [], 422);
        abort_unless(is_string($input['unit_cost']) && preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{6}\z/', $input['unit_cost']), 422);
        abort_unless(is_string($input['reason']) && $input['reason'] !== ''
            && $input['reason'] === trim($input['reason']) && mb_strlen($input['reason']) <= 200, 422);
        abort_unless(is_string($input['evidence_id']), 422);
        $evidence = $this->decimalId($input['evidence_id']);
        $keys = $request->headers->all('Idempotency-Key');
        abort_unless(count($keys) === 1 && preg_match('/\A[A-Za-z0-9._:-]{8,120}\z/', $keys[0]), 400);
        $tags = $request->headers->all('If-Match');
        if ($tags === []) {
            $this->costs->error(428, 'PRECONDITION_REQUIRED');
        }
        abort_unless(count($tags) === 1 && preg_match('/\A"receipt-cost-[1-9][0-9]{0,19}-v(?:0|[1-9][0-9]*)"\z/', $tags[0]), 400);

        return DB::transaction(function () use ($request, $id, $input, $evidence, $keys, $tags): Response {
            [$user, $session] = $this->authorization->authorize($request, ReceiptPricingCostService::OPERATION,
                [ReceiptPricingCostService::PERMISSION], ['F06-API-005'], true);
            $data = $this->costs->update($id, $input['unit_cost'], $evidence, $input['reason'], $keys[0], $tags[0], $user, $session);

            return $this->success($data)->header('ETag', $data['etag'])->header('Cache-Control', 'no-store');
        }, 3);
    }
}
