<?php

namespace App\Orders;

use App\Identity\AdminIdentity;
use App\Inventory\AdminReadBoundary;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F04-API-010 and F04-API-011, the owner's view of orders.
 *
 * Both are reads: the list filters only on the axes the index row names, and the
 * detail resolves the order it was asked for and returns its version as an ETag
 * so a later command can be guarded against it.
 */
final class AdminOrderController
{
    use AdminReadBoundary;

    private const READ = ['PERM-F04-ORDER-READ'];

    private const OWNER = ['PERM-F04-ORDER-OWNER'];

    private const ORDER_STATES = ['created', 'awaiting_payment', 'confirmed', 'picking', 'packed',
        'handed_to_carrier', 'delivered', 'cancelled', 'return_to_sender', 'return_in_progress', 'closed', 'exception'];

    private const PAYMENT_STATES = ['unpaid', 'pending', 'unknown', 'paid', 'failed', 'review_required'];

    private const DELIVERY_STATES = ['not_dispatched', 'handed_over', 'in_delivery', 'delivered',
        'rts_pending', 'rts_received', 'exception'];

    public function __construct(
        private readonly PurchasingAuthorization $authorization,
        private readonly AdminOrderService $orders,
    ) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $input = $this->filters($request, ['customer_id', 'order_state', 'payment_state', 'delivery_state',
            'search', 'from', 'to', 'sort_by', 'sort_direction', 'page', 'per_page'], [
                'order_state' => self::ORDER_STATES, 'payment_state' => self::PAYMENT_STATES,
                'delivery_state' => self::DELIVERY_STATES, 'sort_by' => ['id', 'created_at'],
            ]);
        if (isset($input['customer_id'])) {
            abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', (string) $input['customer_id']) === 1, 422);
        }
        if (isset($input['search'])) {
            abort_unless(is_string($input['search']) && mb_strlen($input['search']) <= 100, 422);
        }

        return DB::transaction(function () use ($request, $input): Response {
            $this->authorization->authorize($request, 'F04-API-010', self::READ);
            $query = DB::table('orders');
            foreach (['customer_id', 'order_state', 'payment_state', 'delivery_state'] as $column) {
                if (isset($input[$column])) {
                    $query->where($column, $input[$column]);
                }
            }
            if (isset($input['from'])) {
                $query->where('created_at', '>=', $input['from'].' 00:00:00.000000');
            }
            if (isset($input['to'])) {
                $query->where('created_at', '<=', $input['to'].' 23:59:59.999999');
            }
            if (isset($input['search'])) {
                // The term is what the reader typed, not a pattern: % and _ in it are characters to find.
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $input['search']).'%';
                $query->where(static function ($inner) use ($term): void {
                    // The short reference, the value an older order used to show, and the ULID that stays
                    // the internal key: a reader holding any of the three finds the same order.
                    $inner->where('order_number', 'like', $term)
                        ->orWhere('legacy_order_number', 'like', $term)
                        ->orWhere('public_id', 'like', $term);
                });
            }
            $direction = $input['sort_direction'];
            $query->orderBy($input['sort_by'] ?? 'id', $direction)->orderBy('id', $direction);
            $page = $query->paginate($input['per_page'], ['*'], 'page', $input['page']);

            return $this->successList(array_map(static fn (object $row): array => AdminOrderProjection::order($row),
                $page->items()), $page);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F04-API-011', self::READ);
            $row = DB::table('orders')->where('id', $id)->first();
            abort_if($row === null, 404);

            return $this->success(AdminOrderProjection::detail($row))
                ->header('ETag', AdminOrderProjection::etag($row))
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function confirm(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->decimalId($id);
        $key = $this->commandBoundary($request);

        return DB::transaction(function () use ($request, $id, $key): Response {
            [$user] = $this->authorization->authorize($request, 'F04-API-020', self::OWNER);
            // The permission alone does not make a staff account the owner: the
            // same rule the storefront text and the tax setting follow.
            abort_unless($this->identity()->owner($user), 403);

            return $this->command($this->orders->confirm($id, (string) $user->id, $key, $this->requestId($request)));
        }, 3);
    }

    public function markCollected(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->decimalId($id);
        $key = $this->commandBoundary($request);

        return DB::transaction(function () use ($request, $id, $key): Response {
            [$user] = $this->authorization->authorize($request, 'F04-API-022', self::OWNER);
            abort_unless($this->identity()->owner($user), 403);

            return $this->command($this->orders->markCollected($id, (string) $user->id, $key, $this->requestId($request)));
        }, 3);
    }

    /**
     * F04-API-012, the cancel edge DR-F04-CANCEL-001 decides.
     *
     * The tag names the version the decision was taken against, and the order it belongs to, so a
     * tag for one order cannot authorise another. The body is the approved `DecisionInput`: a
     * reason, and optionally the evidence the decision rests on.
     */
    public function cancel(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->decimalId($id);
        $key = $this->commandBoundary($request, true);
        $version = $this->ifMatch($request, $id);
        [$reason, $evidenceId] = $this->decisionInput($request);

        return DB::transaction(function () use ($request, $id, $key, $version, $reason, $evidenceId): Response {
            [$user] = $this->authorization->authorize($request, 'F04-API-012', self::OWNER);
            abort_unless($this->identity()->owner($user), 403);

            return $this->command($this->orders->cancel($id, (string) $user->id, $key,
                $this->requestId($request), $version, $reason, $evidenceId));
        }, 3);
    }

    /** @return array{0:string,1:?string} */
    private function decisionInput(Request $request): array
    {
        $body = json_decode((string) $request->getContent(), true);
        abort_unless(is_array($body), 422);
        $keys = array_keys($body);
        sort($keys);
        abort_unless(in_array($keys, [['reason'], ['evidence_id', 'reason']], true)
            && is_string($body['reason']) && trim($body['reason']) !== ''
            && mb_strlen($body['reason']) <= 500, 422);
        $evidenceId = null;
        if (array_key_exists('evidence_id', $body)) {
            abort_unless(is_string($body['evidence_id']) && preg_match('/\A[1-9][0-9]*\z/', $body['evidence_id']) === 1, 422);
            $evidenceId = $body['evidence_id'];
        }

        return [trim($body['reason']), $evidenceId];
    }

    public function proof(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readBoundary($request);
        $this->noQuery($request);
        $id = $this->decimalId($id);

        return DB::transaction(function () use ($request, $id): Response {
            [$user] = $this->authorization->authorize($request, 'F04-API-021', self::OWNER);
            abort_unless($this->identity()->owner($user), 403);
            $proof = $this->orders->proof($id);
            abort_if($proof === null, 404);

            return response($proof['contents'], 200)->header('Content-Type', $proof['mime'])
                ->header('Content-Disposition', 'inline; filename="payment-proof"')
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    /**
     * The guarded-write tag: 428 when it is missing, 400 when it is malformed, and 400 when it
     * names a different order than the one in the path. Returns the version it carries.
     */
    private function ifMatch(Request $request, string $id): int
    {
        $values = $request->headers->all('If-Match');
        abort_if($values === [], 428);
        abort_unless(count($values) === 1 && is_string($values[0])
            && preg_match('/\A"order-([1-9][0-9]*)-v([1-9][0-9]*)"\z/', $values[0], $matches) === 1, 400);
        abort_unless($matches[1] === $id, 400);

        return (int) $matches[2];
    }

    /** @param array{body:array,status:int,etag:string} $result */
    private function command(array $result): Response
    {
        return response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])
            ->header('Cache-Control', 'no-store');
    }

    private function requestId(Request $request): string
    {
        $id = $request->attributes->get('requestId');

        return is_string($id) ? $id : '';
    }

    /** A command carries no body, and one key: the same key replays, a new one acts. */
    private function commandBoundary(Request $request, bool $allowsBody = false): string
    {
        abort_unless($request->query->all() === [], 400);
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        $body = (string) $request->getContent();
        if ($body !== '' && ! $allowsBody) {
            $decoded = json_decode($body, true);
            abort_unless(is_array($decoded) && $decoded === [], 400);
        }
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }
}
