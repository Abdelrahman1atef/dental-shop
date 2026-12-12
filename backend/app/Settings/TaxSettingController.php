<?php

namespace App\Settings;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F14-API-037/038, the single admin tax setting.
 *
 * The value is recorded by hand and read back. Nothing computes with it: a
 * body asking for a computed amount, an applied rate or a per-product value is
 * refused by name, because none of those exist.
 */
final class TaxSettingController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F14-TAX-SETTING-READ'];

    private const WRITE = ['PERM-F14-TAX-SETTING-WRITE'];

    private const GATED = ['tax_amount', 'tax_rate_applied', 'computed_for', 'sku_id', 'product_id'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly TaxSettingService $settings,
    ) {}

    public function show(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);

        return DB::transaction(function () use ($request): Response {
            $this->authorization->authorize($request, 'F14-API-037', self::READ);
            $row = DB::table('admin_settings')->where('key', 'tax')->first();
            abort_unless($row, 404);

            return $this->success(TaxSettingProjection::row($row))
                ->header('ETag', TaxSettingProjection::etag((int) $row->version))
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function update(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 8192);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F14-API-038', self::WRITE);
        // A tax label and rate is business policy: the owner writes it, and the
        // permission alone does not make a staff account an owner.
        abort_unless($this->identity()->owner($user), 403);
        $value = $this->value($body);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-tax-setting-v1"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        $result = $this->settings->record($value, $key, $etagValues[0], (string) $user->id);

        return response()->json($result['body'], $result['status'])
            ->header('ETag', $result['etag'])->header('Cache-Control', 'no-store');
    }

    /** @return array{label:string,rate_percent:string|null,note:string|null,recorded_manually:true} */
    private function value(array $body): array
    {
        if (array_intersect(array_keys($body), self::GATED) !== []) {
            $this->error(409, 'POLICY_NOT_APPROVED');
        }
        $allowed = ['label', 'rate_percent', 'note'];
        abort_unless(array_diff(array_keys($body), $allowed) === [], 422);
        abort_unless(array_key_exists('label', $body), 422);
        $label = $body['label'];
        abort_unless(is_string($label) && trim($label) !== '' && $label === trim($label)
            && mb_strlen($label) <= 80, 422);
        $rate = $body['rate_percent'] ?? null;
        if ($rate !== null) {
            abort_unless(is_string($rate) && preg_match('/\A(?:0|[1-9]\d{0,2})(?:\.\d{1,2})?\z/', $rate)
                && (float) $rate <= 100, 422);
        }
        $note = $body['note'] ?? null;
        if ($note !== null) {
            abort_unless(is_string($note) && mb_strlen($note) <= 500, 422);
        }

        return ['label' => $label, 'rate_percent' => $rate, 'note' => $note, 'recorded_manually' => true];
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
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

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
