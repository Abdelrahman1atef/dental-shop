<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Purchasing\PurchasingAuthorization;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F06 Stage 3 maker commands: create a count (012), append a recount (013) and
 * submit for review (014).
 */
final class CountCommandController
{
    private const MAKER = ['PERM-10'];

    private const CHECKER = ['PERM-11'];

    // F06-013 is the one count command a stock checker may also make.
    private const RECOUNTER = ['PERM-10', 'PERM-11'];

    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly CountCommandService $commands) {}

    public function create(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->countInput(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-012', self::MAKER);
        if ($request->headers->has('If-Match')) {
            $this->error(400, 'BAD_REQUEST');
        }

        return $this->respond($this->commands->create($input, $key, (string) $user->id,
            fn () => $this->authorization->authorize($request, 'F06-API-012', self::MAKER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function recount(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->recountInput(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-013', self::RECOUNTER);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->recount($id, $input, $etag, $key, (string) $user->id,
            fn () => $this->authorization->authorize($request, 'F06-API-013', self::RECOUNTER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function submit(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        IdentityInput::read($request, 65536);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-014', self::MAKER);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->submit($id, $etag, $key, (string) $user->id,
            fn () => $this->authorization->authorize($request, 'F06-API-014', self::MAKER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function requestAdjustment(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        abort_unless(array_keys($body) === ['count_line_id', 'reason'] && is_string($body['reason'])
            && trim($body['reason']) !== '' && mb_strlen($body['reason']) <= 500, 422);
        $input = ['count_line_id' => $this->id($body['count_line_id']), 'reason' => trim($body['reason'])];
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-018', self::MAKER);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->requestAdjustment($id, $input, $etag, $key, (string) $user->id,
            fn () => $this->authorization->authorize($request, 'F06-API-018', self::MAKER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function approveAdjustment(Request $request, string $id): Response
    {
        return $this->decideAdjustment($request, $id, 'F06-API-019', approve: true);
    }

    public function rejectAdjustment(Request $request, string $id): Response
    {
        return $this->decideAdjustment($request, $id, 'F06-API-020', approve: false);
    }

    private function decideAdjustment(Request $request, string $id, string $operation, bool $approve): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        abort_unless(array_keys($body) === ['reason'] && is_string($body['reason'])
            && trim($body['reason']) !== '' && mb_strlen($body['reason']) <= 500, 422);
        $input = ['reason' => trim($body['reason'])];
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, $operation, ['PERM-11']);
        $etag = $this->precondition($request, 'stock-adjustment');

        return $this->respond($approve
            ? $this->commands->approveAdjustment($id, $input, $etag, $key, (string) $user->id,
                fn () => $this->authorization->authorize($request, $operation, ['PERM-11']),
                (string) ($request->attributes->get('requestId') ?? ''))
            : $this->commands->rejectAdjustment($id, $input, $etag, $key, (string) $user->id,
                fn () => $this->authorization->authorize($request, $operation, ['PERM-11']),
                (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function raiseDispute(Request $request, string $id, string $lineId): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $lineId = $this->id($lineId);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        abort_unless(array_keys($body) === ['reason'] && is_string($body['reason'])
            && trim($body['reason']) !== '' && mb_strlen($body['reason']) <= 500, 422);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-021', self::MAKER);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->raiseDispute($id, $lineId, ['reason' => trim($body['reason'])],
            $etag, $key, (string) $user->id,
            fn () => $this->authorization->authorize($request, 'F06-API-021', self::MAKER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function resolveDispute(Request $request, string $lineId): Response
    {
        $this->identity()->ensureReachable();
        $lineId = $this->id($lineId);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        abort_unless(array_keys($body) === ['resolution', 'reason'] && is_string($body['reason'])
            && trim($body['reason']) !== '' && mb_strlen($body['reason']) <= 500
            && in_array($body['resolution'], ['recount', 'accept_variance', 'dismiss'], true), 422);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-022', self::CHECKER);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->resolveDispute($lineId,
            ['resolution' => $body['resolution'], 'reason' => trim($body['reason'])], $etag, $key,
            (string) $user->id, fn () => $this->authorization->authorize($request, 'F06-API-022', self::CHECKER),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function close(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        abort_unless(array_keys($body) === ['reason'] && is_string($body['reason'])
            && trim($body['reason']) !== '' && mb_strlen($body['reason']) <= 500, 422);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-015', ['PERM-11']);
        $etag = $this->precondition($request, 'stock-count');

        return $this->respond($this->commands->close($id, ['reason' => trim($body['reason'])], $etag, $key,
            (string) $user->id, fn () => $this->authorization->authorize($request, 'F06-API-015', ['PERM-11']),
            (string) ($request->attributes->get('requestId') ?? '')));
    }

    private function countInput(array $input): array
    {
        abort_unless(array_keys($input) === ['items'] && is_array($input['items']) && array_is_list($input['items'])
            && $input['items'] !== [], 422);
        $items = [];
        foreach ($input['items'] as $item) {
            abort_unless(is_array($item) && array_keys($item) === ['lot_id', 'bucket', 'counted_qty'], 422);
            abort_unless(in_array($item['bucket'], ['released', 'quarantine', 'blocked'], true), 422);
            abort_unless(is_int($item['counted_qty']) && $item['counted_qty'] >= 0 && $item['counted_qty'] <= 4294967295, 422);
            $items[] = ['lot_id' => $this->id($item['lot_id']), 'bucket' => $item['bucket'],
                'counted_qty' => $item['counted_qty']];
        }

        return ['items' => $items];
    }

    private function recountInput(array $input): array
    {
        abort_unless(array_keys($input) === ['items', 'reason'] && is_array($input['items']) && array_is_list($input['items'])
            && $input['items'] !== [] && is_string($input['reason']) && trim($input['reason']) !== ''
            && mb_strlen($input['reason']) <= 500, 422);
        $items = [];
        $seen = [];
        foreach ($input['items'] as $item) {
            abort_unless(is_array($item) && array_keys($item) === ['line_id', 'recount_qty', 'balance_version'], 422);
            $lineId = $this->id($item['line_id']);
            abort_if(isset($seen[$lineId]), 422);
            $seen[$lineId] = true;
            abort_unless(is_int($item['recount_qty']) && $item['recount_qty'] >= 0 && $item['recount_qty'] <= 4294967295, 422);
            abort_unless(is_int($item['balance_version']) && $item['balance_version'] >= 1, 422);
            $items[] = ['line_id' => $lineId, 'recount_qty' => $item['recount_qty'],
                'balance_version' => $item['balance_version']];
        }

        return ['items' => $items, 'reason' => trim($input['reason'])];
    }

    private function precondition(Request $request, string $aggregate): string
    {
        $values = $request->headers->all('If-Match');
        if ($values === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($values) !== 1 || ! is_string($values[0])
            || ! preg_match('/\A"v[1-9][0-9]*-'.$aggregate.'-[1-9][0-9]*-v1"\z/', $values[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        return $values[0];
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
        $response = response()->json(['status' => true, 'message' => '', 'data' => $result['data']],
            $result['status'])->header('ETag', $result['etag'])->header('Cache-Control', 'no-store');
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
