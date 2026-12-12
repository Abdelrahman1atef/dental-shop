<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F07 landed cost capture: the read list (018) and the capture command (019).
 *
 * The list is nonfinancial beyond what the document stated, and the command
 * refuses anything derived so the DEP-013 boundary is enforced at the edge.
 */
final class LandedCostController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F07-LANDED-COST-READ'];

    private const WRITE = ['PERM-F07-LANDED-COST-WRITE'];

    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly LandedCostService $costs) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->readBoundary($request);
        $input = $this->filters($request, ['receipt_line_id', 'cost_type', 'cost_status', 'from', 'to',
            'sort_by', 'sort_direction', 'page', 'per_page'], ['cost_type' => LandedCostProjection::COST_TYPES,
                'cost_status' => LandedCostProjection::COST_STATUSES, 'sort_by' => ['id', 'created_at']]);
        if (isset($input['receipt_line_id'])) {
            $input['receipt_line_id'] = $this->decimalId((string) $input['receipt_line_id']);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F07-API-018', self::READ);
            $query = DB::table('landed_cost_allocations');
            foreach (['receipt_line_id', 'cost_type', 'cost_status'] as $column) {
                if (isset($input[$column])) {
                    $query->where($column, $input[$column]);
                }
            }
            if (isset($input['from'])) {
                $query->where('created_at', '>=', $input['from'].' 00:00:00');
            }
            if (isset($input['to'])) {
                $query->where('created_at', '<=', $input['to'].' 23:59:59.999999');
            }
            $sort = $input['sort_by'] ?? 'id';
            $direction = $input['sort_direction'];
            $page = $query->orderBy($sort, $direction)->orderBy('id', $direction)
                ->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(
                static fn ($row) => LandedCostProjection::row($row), $page->items()), $page);
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 16384);
        $key = $this->key($request);
        // Authorize before revealing whether the evidence or the line exists.
        [$user] = $this->authorization->authorize($request, 'F07-API-019', self::WRITE);
        $input = $this->costInput($body);
        $reauthorize = fn (?string $evidenceType = null) => $this->authorization->authorize(
            $request, 'F07-API-019', self::WRITE);

        return $this->respond($this->costs->create($input, $key, (string) $user->id, $reauthorize));
    }

    /** @return array<string,mixed> */
    private function costInput(array $body): array
    {
        // A request that asks for a derived figure is answered, not ignored.
        if (LandedCostService::derivedFields($body) !== []) {
            $this->error(409, 'POLICY_NOT_APPROVED');
        }
        $required = ['receipt_line_id', 'cost_type', 'amount', 'currency', 'allocation_basis', 'evidence_id'];
        $allowed = array_merge($required, ['original_allocation_id', 'cost_status']);
        abort_unless(array_diff($required, array_keys($body)) === [], 422);
        abort_unless(array_diff(array_keys($body), $allowed) === [], 422);

        $input = [
            'receipt_line_id' => $this->id($body['receipt_line_id']),
            'cost_type' => $body['cost_type'],
            'amount' => $body['amount'],
            'currency' => $body['currency'],
            'allocation_basis' => $body['allocation_basis'],
            'evidence_id' => $this->id($body['evidence_id']),
            'original_allocation_id' => isset($body['original_allocation_id']) && $body['original_allocation_id'] !== null
                ? $this->id($body['original_allocation_id']) : null,
            'cost_status' => $body['cost_status'] ?? 'documented',
        ];
        abort_unless(is_string($input['cost_type']) && in_array($input['cost_type'], LandedCostProjection::COST_TYPES, true), 422);
        abort_unless(is_string($input['currency']) && $input['currency'] === 'EGP', 422);
        abort_unless(is_string($input['amount']) && preg_match('/\A-?(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?\z/', $input['amount'])
            && trim($input['amount'], '-0.') !== '', 422);
        abort_unless(is_string($input['allocation_basis']) && trim($input['allocation_basis']) !== ''
            && mb_strlen($input['allocation_basis']) <= 120, 422);
        abort_unless(is_string($input['cost_status']) && in_array($input['cost_status'], LandedCostProjection::COST_STATUSES, true), 422);
        $input['allocation_basis'] = trim($input['allocation_basis']);

        return $input;
    }

    private function id(mixed $value): string
    {
        abort_unless(is_string($value) && preg_match('/\A[1-9]\d{0,19}\z/', $value)
            && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0), 422);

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
