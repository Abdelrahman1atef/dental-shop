<?php

namespace App\Reports;

use App\Idempotency\IdempotencyGuard;
use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * F11-API-005 to 008: what delivery cost and what running the shop costs.
 *
 * Four operations over two append-only records. A cost or an expense is money the shop spent, so neither is ever edited:
 * a correction is another row that names what it corrects. Both writes require evidence staged by this admin, because a
 * figure without a receipt is a claim.
 *
 * A shipment cost may carry a null amount, and that null is a fact: "we do not know what this delivery cost" is not
 * zero, and the reports that read it must be able to say incomplete instead of counting a zero.
 */
final class CostController
{
    use AdminReadBoundary;

    private const COST_READ = ['PERM-19'];

    private const COST_WRITE = ['PERM-19'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function shipmentCostIndex(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['shipment_id', 'cost_type', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['sort_by' => ['id']]);
        if (isset($input['shipment_id'])) {
            $input['shipment_id'] = $this->decimalId((string) $input['shipment_id']);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F11-API-005', self::COST_READ);
            $query = DB::table('shipment_costs');
            if (isset($input['shipment_id'])) {
                $query->where('shipment_id', $input['shipment_id']);
            }
            if (isset($input['cost_type'])) {
                $query->where('cost_type', $input['cost_type']);
            }
            $query->orderBy($input['sort_by'] ?? 'id', $input['sort_direction']);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(static fn ($row): array => CostProjection::shipmentCost($row), $page->items()), $page);
        }, 3);
    }

    public function shipmentCostStore(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->shipmentCostInput(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F11-API-006', self::COST_WRITE);
        $result = app(IdempotencyGuard::class)->run('admin:'.$user->id, 'F11-API-006', $key, ['input' => $input],
            'shipment_cost', fn (): array => $this->writeShipmentCost($input, (string) $user->id));

        return response()->json($result['body'], $result['status'])->header('Cache-Control', 'no-store');
    }

    public function expenseIndex(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['from', 'to', 'classification', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['classification' => ['fixed', 'variable', 'unclassified'], 'sort_by' => ['id', 'incurred_on']]);

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F11-API-007', self::COST_READ);
            $query = DB::table('operating_expenses');
            if (isset($input['from'])) {
                $query->whereDate('incurred_on', '>=', $input['from']);
            }
            if (isset($input['to'])) {
                $query->whereDate('incurred_on', '<=', $input['to']);
            }
            if (isset($input['classification'])) {
                $query->where('classification', $input['classification']);
            }
            $query->orderBy($input['sort_by'] ?? 'id', $input['sort_direction']);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(static fn ($row): array => CostProjection::expense($row), $page->items()), $page);
        }, 3);
    }

    public function expenseStore(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->expenseInput(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F11-API-008', self::COST_WRITE);
        $result = app(IdempotencyGuard::class)->run('admin:'.$user->id, 'F11-API-008', $key, ['input' => $input],
            'operating_expense', fn (): array => $this->writeExpense($input, (string) $user->id));

        return response()->json($result['body'], $result['status'])->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array{shipment_id: string, cost_type: string, amount: ?string, evidence_id: ?string}  $input
     * @return array{body: array, status: int, result_id: string, etag: string}
     */
    private function writeShipmentCost(array $input, string $actorId): array
    {
        $shipment = DB::table('shipments')->where('id', $input['shipment_id'])->lockForUpdate()->first();
        abort_unless($shipment !== null, 404);
        if ($input['amount'] !== null) {
            $this->assertEvidence($input['evidence_id'], $actorId);
        }
        // One row per shipment, cost type and evidence-free retry: the key is deterministic so a duplicate cannot slip
        // past the unique index, and a genuine second cost of the same type needs its own distinguishing evidence.
        $operationKey = 'F11-006:'.$shipment->id.':'.mb_strtolower($input['cost_type']);
        if (DB::table('shipment_costs')->where('operation_key', $operationKey)->exists()) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        DB::table('shipment_costs')->insert(['created_at' => now(), 'shipment_id' => (string) $shipment->id,
            'cost_type' => $input['cost_type'], 'amount' => $input['amount'], 'evidence_id' => $input['evidence_id'],
            'recorded_by' => $actorId, 'operation_key' => $operationKey]);
        $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        $this->audit($actorId, 'reporting.shipment_cost_recorded', $id, ['shipment_id' => (string) $shipment->id]);
        $row = DB::table('shipment_costs')->where('id', $id)->first();

        return ['body' => ['status' => true, 'message' => '', 'data' => CostProjection::shipmentCost($row)],
            'status' => 201, 'result_id' => $id, 'etag' => ''];
    }

    /**
     * @param  array{expense_type: string, classification: string, order_id: ?string, amount: string, incurred_on: string, evidence_id: string}  $input
     * @return array{body: array, status: int, result_id: string, etag: string}
     */
    private function writeExpense(array $input, string $actorId): array
    {
        if ($input['order_id'] !== null) {
            abort_unless(DB::table('orders')->where('id', $input['order_id'])->exists(), 404);
        }
        $this->assertEvidence($input['evidence_id'], $actorId);
        // Deterministic again: one expense of a type on a day, so a retry with a fresh key cannot double the month.
        $operationKey = 'F11-008:'.$input['expense_type'].':'.$input['incurred_on'];
        if (DB::table('operating_expenses')->where('operation_key', $operationKey)->exists()) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        DB::table('operating_expenses')->insert(['created_at' => now(), 'expense_type' => $input['expense_type'],
            'classification' => $input['classification'], 'order_id' => $input['order_id'], 'amount' => $input['amount'],
            'incurred_on' => $input['incurred_on'], 'evidence_id' => $input['evidence_id'], 'recorded_by' => $actorId,
            'operation_key' => $operationKey]);
        $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        $this->audit($actorId, 'reporting.expense_recorded', $id, ['expense_type' => $input['expense_type']]);
        $row = DB::table('operating_expenses')->where('id', $id)->first();

        return ['body' => ['status' => true, 'message' => '', 'data' => CostProjection::expense($row)],
            'status' => 201, 'result_id' => $id, 'etag' => ''];
    }

    private function assertEvidence(?string $evidenceId, string $actorId): void
    {
        $evidence = $evidenceId === null ? null
            : DB::table('document_evidence')->where('id', $evidenceId)->first();
        if ($evidence === null || (string) $evidence->document_type !== 'expense_evidence'
            || (string) $evidence->provided_by_admin_id !== $actorId) {
            $this->error(422, 'VALIDATION_ERROR');
        }
    }

    private function audit(string $actorId, string $event, string $id, array $metadata): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $actorId,
            'event_type' => $event, 'subject_type' => 'reporting', 'subject_id' => $id,
            'correlation_id' => (string) Str::uuid(), 'safe_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }

    /** @return array{shipment_id: string, cost_type: string, amount: ?string, evidence_id: ?string} */
    private function shipmentCostInput(mixed $body): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body), ['shipment_id', 'cost_type', 'amount', 'evidence_id']) === [], 422);
        $type = $body['cost_type'] ?? null;
        abort_unless(is_string($type) && trim($type) !== '' && mb_strlen($type) <= 40, 422);
        $amount = $body['amount'] ?? null;
        if ($amount !== null) {
            abort_unless(is_string($amount) && preg_match('/\A(?:0|[1-9][0-9]{0,11})\.[0-9]{2}\z/', $amount) === 1, 422);
        }
        $evidence = $body['evidence_id'] ?? null;

        return ['shipment_id' => $this->decimalId((string) ($body['shipment_id'] ?? '')),
            'cost_type' => trim($type), 'amount' => $amount,
            'evidence_id' => $evidence === null ? null : $this->decimalId((string) $evidence)];
    }

    /** @return array{expense_type: string, classification: string, order_id: ?string, amount: string, incurred_on: string, evidence_id: string} */
    private function expenseInput(mixed $body): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body),
            ['expense_type', 'classification', 'order_id', 'amount', 'incurred_on', 'evidence_id']) === [], 422);
        $type = $body['expense_type'] ?? null;
        $classification = $body['classification'] ?? null;
        $amount = $body['amount'] ?? null;
        $incurred = $body['incurred_on'] ?? null;
        abort_unless(is_string($type) && trim($type) !== '' && mb_strlen($type) <= 40, 422);
        abort_unless(in_array($classification, ['fixed', 'variable', 'unclassified'], true), 422);
        abort_unless(is_string($amount) && preg_match('/\A[1-9][0-9]{0,11}\.[0-9]{2}\z/', $amount) === 1, 422);
        abort_unless(is_string($incurred) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $incurred) === 1, 422);
        abort_if(new \DateTimeImmutable($incurred) > new \DateTimeImmutable('tomorrow'), 422);
        $orderId = $body['order_id'] ?? null;

        return ['expense_type' => trim($type), 'classification' => $classification,
            'order_id' => $orderId === null ? null : $this->decimalId((string) $orderId), 'amount' => $amount,
            'incurred_on' => $incurred, 'evidence_id' => $this->decimalId((string) ($body['evidence_id'] ?? ''))];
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
