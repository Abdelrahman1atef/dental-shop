<?php

namespace App\Payments;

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
 * F08-API-004, 005 and 006: cash on delivery, as the shop records it.
 *
 * The three operations are one story. The list and the detail read what a courier reported; the write is the moment a
 * person says how much came back from one handover, with the receipt attached. The write is unique per shipment because a
 * handover collects once, and it never infers a fee, a net or a settlement: those belong to the settlement table, which
 * does not exist yet.
 */
final class CodCollectionController
{
    use AdminReadBoundary;

    private const COD_READ = ['PERM-15', 'PERM-16'];

    private const COD_WRITE = ['PERM-15'];

    private const STATUSES = ['pending', 'collected', 'disputed'];

    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['shipment_id', 'status', 'sort_by', 'sort_direction', 'page', 'per_page'],
            ['status' => self::STATUSES, 'sort_by' => ['id', 'collected_at']]);
        if (isset($input['shipment_id'])) {
            $input['shipment_id'] = $this->decimalId((string) $input['shipment_id']);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F08-API-004', self::COD_READ);
            $query = DB::table('cod_collections');
            if (isset($input['shipment_id'])) {
                $query->where('shipment_id', $input['shipment_id']);
            }
            if (isset($input['status'])) {
                $query->where('status', $input['status']);
            }
            $query->orderBy($input['sort_by'] ?? 'id', $input['sort_direction']);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(static fn ($row): array => CodCollectionProjection::detail($row), $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F08-API-005', self::COD_READ);
            $row = DB::table('cod_collections')->where('id', $id)->first();
            abort_unless($row !== null, 404);

            return response()->json(['status' => true, 'message' => '', 'data' => CodCollectionProjection::detail($row)])
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->input(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F08-API-006', self::COD_WRITE);
        $result = app(IdempotencyGuard::class)->run('admin:'.$user->id, 'F08-API-006', $key, ['input' => $input],
            'cod_collection', fn (): array => $this->write($input, (string) $user->id,
                (string) ($request->attributes->get('requestId') ?? '')));

        // No ETag: a collection is immutable once recorded, so a version tag would be a header that can never change
        // and a caller would be entitled to build a conditional request on nothing. The index row says the same.
        return response()->json($result['body'], $result['status'])->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array{shipment_id: string, gross_collected: string, collected_at: string, remittance_due_at: ?string, evidence_id: string}  $input
     * @return array{body: array, status: int, result_id: string, etag: string}
     */
    private function write(array $input, string $actorId, string $requestId): array
    {
        $shipment = DB::table('shipments')->where('id', $input['shipment_id'])->lockForUpdate()->first();
        // Out of scope reads as absent, the same answer the rest of the admin surface gives.
        abort_unless($shipment !== null, 404);
        // Cash on delivery only. A collection against an order paid by card would put two payments in the ledger for one
        // order, which is the kind of error nobody notices until reconciliation.
        $order = DB::table('orders')->where('id', $shipment->order_id)->first();
        if ($order === null || (string) $order->payment_method !== 'cod') {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        // One handover collects once. A second collection for the same shipment is either a duplicate the idempotency
        // key should have caught, or a correction that needs its own operation, not a second row.
        if (DB::table('cod_collections')->where('shipment_id', $shipment->id)->exists()) {
            $this->error(409, 'INVALID_STATE_TRANSITION');
        }
        $evidence = DB::table('document_evidence')->where('id', $input['evidence_id'])->first();
        // The receipt is what makes the figure a record rather than a claim: it has to be a COD receipt, and this
        // admin's own upload. A product photo with an id would otherwise be attachable as proof that cash came back.
        if ($evidence === null || (string) $evidence->document_type !== AdminIdentity::COD_COLLECTION_RECEIPT
            || (string) $evidence->provided_by_admin_id !== $actorId) {
            $this->error(422, 'VALIDATION_ERROR');
        }
        DB::table('cod_collections')->insert(['created_at' => now(), 'updated_at' => now(),
            'shipment_id' => (string) $shipment->id, 'gross_collected' => $input['gross_collected'],
            'collected_at' => $input['collected_at'], 'remittance_due_at' => $input['remittance_due_at'],
            'evidence_id' => $input['evidence_id'], 'status' => 'collected', 'recorded_by' => $actorId,
            'operation_key' => 'F08-006:'.$shipment->id]);
        $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $actorId,
            'event_type' => 'cod.collection_recorded', 'subject_type' => 'cod_collection', 'subject_id' => $id,
            'correlation_id' => $requestId === '' ? (string) Str::uuid() : $requestId,
            'safe_metadata' => json_encode(['shipment_id' => (string) $shipment->id], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
        $row = DB::table('cod_collections')->where('id', $id)->first();

        // The guard stores an `etag` with every result it replays; this record has no version, so the value is empty and
        // the response carries no tag.
        return ['body' => ['status' => true, 'message' => '', 'data' => CodCollectionProjection::detail($row)],
            'status' => 201, 'result_id' => $id, 'etag' => ''];
    }

    /** @return array{shipment_id: string, gross_collected: string, collected_at: string, remittance_due_at: ?string, evidence_id: string} */
    private function input(mixed $body): array
    {
        abort_unless(is_array($body) && array_diff(array_keys($body),
            ['shipment_id', 'gross_collected', 'collected_at', 'remittance_due_at', 'evidence_id']) === [], 422);
        $gross = $body['gross_collected'] ?? null;
        // A money string, exactly as the contract types it: a positive decimal with two places, never a float.
        abort_unless(is_string($gross) && preg_match('/\A[1-9][0-9]{0,9}\.[0-9]{2}\z/', $gross) === 1, 422);
        $collected = $this->instant($body['collected_at'] ?? null);
        $due = array_key_exists('remittance_due_at', $body) && $body['remittance_due_at'] !== null
            ? $this->instant($body['remittance_due_at']) : null;
        abort_if($due !== null && $due < $collected, 422);

        return ['shipment_id' => $this->decimalId((string) ($body['shipment_id'] ?? '')),
            'gross_collected' => $gross, 'collected_at' => $collected, 'remittance_due_at' => $due,
            'evidence_id' => $this->decimalId((string) ($body['evidence_id'] ?? ''))];
    }

    private function instant(mixed $value): string
    {
        abort_unless(is_string($value)
            && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/', $value) === 1, 422);
        $moment = new \DateTimeImmutable($value);
        abort_if($moment > new \DateTimeImmutable('+1 minute'), 422);

        return $moment->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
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
