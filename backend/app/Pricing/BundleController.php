<?php

namespace App\Pricing;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F10 bundle drafts: list (008), detail (009), create (010) and composition
 * patch (011). No price, no discount, no activation.
 */
final class BundleController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F10-BUNDLE-DRAFT-READ'];

    private const WRITE = ['PERM-F10-BUNDLE-DRAFT-WRITE'];

    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly BundleService $bundles) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['status', 'search', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['status' => BundleProjection::FILTER_STATUSES, 'sort_by' => ['id']]);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F10-API-008', self::READ);
            $query = DB::table('bundles');
            if (isset($input['status'])) {
                $query->where('status', $input['status']);
            }
            if (isset($input['search'])) {
                abort_unless(is_string($input['search']) && mb_strlen($input['search']) <= 100, 422);
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $input['search']).'%';
                $query->where(fn ($inner) => $inner->where('code', 'like', $term)
                    ->orWhere('name_ar', 'like', $term)->orWhere('name_en', 'like', $term));
            }
            $direction = $input['sort_direction'];
            $page = $query->orderBy('id', $direction)->paginate($input['per_page'], ['*'], 'page', $input['page']);
            $lines = DB::table('bundle_lines')->whereIn('bundle_id', array_map(
                static fn ($row) => (string) $row->id, $page->items()))->orderBy('sku_id')->orderBy('id')->get()
                ->groupBy('bundle_id');

            return $this->successList(array_map(static fn ($row) => BundleProjection::row(
                $row, ($lines[(string) $row->id] ?? collect())->all()), $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F10-API-009', self::READ);
            $bundle = DB::table('bundles')->where('id', $id)->first();
            abort_unless($bundle, 404);
            $lines = DB::table('bundle_lines')->where('bundle_id', $id)->orderBy('sku_id')->orderBy('id')->get();

            return $this->success(BundleProjection::row($bundle, $lines->all()))
                ->header('ETag', BundleProjection::etag($id, (int) $bundle->version))
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 32768);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F10-API-010', self::WRITE);
        $input = $this->composition($body);
        $reauthorize = fn (?string $evidenceType = null) => $this->authorization->authorize(
            $request, 'F10-API-010', self::WRITE);

        return $this->respond($this->bundles->create($input, $key, (string) $user->id, $reauthorize));
    }

    public function update(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $id = $this->decimalId($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 32768);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F10-API-011', self::WRITE);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-bundle-[1-9][0-9]*-v1"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }
        $input = $this->composition($body);
        $reauthorize = fn (?string $evidenceType = null) => $this->authorization->authorize(
            $request, 'F10-API-011', self::WRITE);

        return $this->respond($this->bundles->update($id, $input, $etagValues[0], $key, (string) $user->id, $reauthorize));
    }

    /** @return array<string,mixed> */
    private function composition(array $body): array
    {
        // A body reaching for a price, discount, campaign, rule or a live status is
        // answered by name rather than treated as a typo.
        if (BundleService::gatedFields($body) !== []) {
            $this->error(409, 'POLICY_NOT_APPROVED');
        }
        $allowed = ['code', 'name_ar', 'name_en', 'items'];
        abort_unless(array_diff(array_keys($body), $allowed) === [], 422);
        abort_unless(array_diff($allowed, array_keys($body)) === [], 422);
        foreach (['code', 'name_ar', 'name_en'] as $field) {
            abort_unless(is_string($body[$field]) && trim($body[$field]) !== ''
                && $body[$field] === trim($body[$field]), 422);
        }
        abort_unless(mb_strlen($body['code']) <= 60 && mb_strlen($body['name_ar']) <= 180
            && mb_strlen($body['name_en']) <= 180, 422);
        abort_unless(is_array($body['items']) && $body['items'] !== [] && array_is_list($body['items']), 422);
        $items = [];
        foreach ($body['items'] as $item) {
            $keys = is_array($item) ? array_keys($item) : [];
            sort($keys);
            abort_unless($keys === ['quantity', 'sku_id'], 422);
            $items[] = ['sku_id' => $this->id($item['sku_id']), 'quantity' => $this->quantity($item['quantity'])];
        }
        abort_unless(count(array_unique(array_column($items, 'sku_id'))) === count($items), 422);

        return ['code' => $body['code'], 'name_ar' => $body['name_ar'], 'name_en' => $body['name_en'],
            'items' => $items];
    }

    private function id(mixed $value): string
    {
        abort_unless(is_string($value) && preg_match('/\A[1-9]\d{0,19}\z/', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0), 422);

        return $value;
    }

    private function quantity(mixed $value): int
    {
        abort_unless(is_int($value) && $value > 0 && $value <= 4294967295, 422);

        return $value;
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

    private function respond(array $result): Response
    {
        $response = response()->json($result['body'], $result['status'])
            ->header('ETag', $result['etag'])->header('Cache-Control', 'no-store');
        if ($result['location'] !== null) {
            $response->headers->set('Location', $result['location']);
        }

        return $response;
    }

    private function error(int $status, string $code): never
    {
        abort(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)
            ->header('Cache-Control', 'no-store'));
    }
}
