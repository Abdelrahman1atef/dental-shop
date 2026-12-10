<?php

namespace App\Inventory;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Purchasing\PurchasingAuthorization;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

final class ReceivingCommandController
{
    public function __construct(private readonly PurchasingAuthorization $authorization,
        private readonly ReceivingCommandService $commands) {}

    public function receive(Request $request): Response
    {
        $this->identity()->ensureSynthetic();
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $input = $this->receiptInput(IdentityInput::read($request, 65536));
        $key = $this->key($request);
        // Authorize before revealing a missing or malformed precondition.
        [$user] = $this->authorization->authorize($request, 'F06-API-006');
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-f06-rpo-[1-9][0-9]*-receiving-v1"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        $reauthorize = fn () => $this->authorization->authorize($request, 'F06-API-006');

        return $this->respond($this->commands->receive($input, $etagValues[0], $key, (string) $user->id,
            $reauthorize, (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function inspect(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 65536);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-007');
        $input = $this->qcInput($body);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-f06-receipt-'.$id.'"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        $reauthorize = fn () => $this->authorization->authorize($request, 'F06-API-007');

        return $this->respond($this->commands->inspect($id, $input, $etagValues[0], $key, (string) $user->id,
            $reauthorize, (string) ($request->attributes->get('requestId') ?? '')));
    }

    public function blockLot(Request $request, string $id): Response
    {
        $this->identity()->ensureSynthetic();
        $id = $this->id($id);
        $this->jsonBoundary($request);
        $this->noQuery($request);
        $body = IdentityInput::read($request, 16384);
        $key = $this->key($request);
        [$user] = $this->authorization->authorize($request, 'F06-API-008');
        $required = ['source_qc_record_id', 'reason'];
        $allowed = array_merge($required, ['evidence_id']);
        abort_unless(array_diff($required, array_keys($body)) === [] && array_diff(array_keys($body), $allowed) === [], 422);
        $input = ['source_qc_record_id' => $this->id($body['source_qc_record_id']), 'reason' => $body['reason'],
            'evidence_id' => isset($body['evidence_id']) && $body['evidence_id'] !== null ? $this->id($body['evidence_id']) : null];
        abort_unless(is_string($input['reason']) && trim($input['reason']) !== '' && mb_strlen($input['reason']) <= 500, 422);
        $etagValues = $request->headers->all('If-Match');
        if ($etagValues === []) {
            $this->error(428, 'PRECONDITION_REQUIRED');
        }
        if (count($etagValues) !== 1 || ! is_string($etagValues[0])
            || ! preg_match('/\A"v[1-9][0-9]*-f06-lot-'.$id.'"\z/', $etagValues[0])) {
            $this->error(400, 'BAD_REQUEST');
        }

        $reauthorize = fn () => $this->authorization->authorize($request, 'F06-API-008');

        return $this->respond($this->commands->blockLot($id, $input, $etagValues[0], $key, (string) $user->id,
            $reauthorize, (string) ($request->attributes->get('requestId') ?? '')));
    }

    private function receiptInput(array $input): array
    {
        $allowed = ['purchase_order_id', 'source_document_id', 'received_at', 'items'];
        abort_if(array_diff(array_keys($input), $allowed) !== [] || array_diff($allowed, array_keys($input)) !== [], 422);
        $po = $this->id($input['purchase_order_id']);
        $evidence = $this->id($input['source_document_id']);
        abort_unless(is_string($input['received_at']) && preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z\z/', $input['received_at']), 422);
        $date = new DateTimeImmutable($input['received_at']);
        abort_unless($date->getOffset() === 0, 422);
        abort_unless(is_array($input['items']) && array_is_list($input['items']) && $input['items'] !== [], 422);
        $seen = [];
        $items = [];
        foreach ($input['items'] as $item) {
            abort_unless(is_array($item), 422);
            $optional = ['manufacturer_lot', 'expiry_date', 'manufactured_date'];
            $required = ['po_line_id', 'received_qty'];
            abort_if(array_diff(array_keys($item), array_merge($required, $optional)) !== []
                || array_diff($required, array_keys($item)) !== [], 422);
            $lineId = $this->id($item['po_line_id']);
            abort_if(isset($seen[$lineId]), 422);
            $seen[$lineId] = true;
            $qty = $item['received_qty'];
            abort_unless(is_int($qty) && $qty >= 1 && $qty <= 4294967295, 422);
            $row = ['po_line_id' => $lineId, 'received_qty' => $qty];
            foreach ($optional as $field) {
                $value = $item[$field] ?? null;
                if ($field === 'manufacturer_lot') {
                    abort_unless($value === null || (is_string($value) && trim($value) !== '' && mb_strlen($value) <= 100), 422);
                } else {
                    abort_unless($value === null || (is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)
                        && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))), 422);
                }
                $row[$field] = $value;
            }
            $items[] = $row;
        }

        return ['purchase_order_id' => $po, 'source_document_id' => $evidence,
            'received_at' => Carbon::instance($date)->utc()->format('Y-m-d H:i:s.u'), 'items' => $items];
    }

    private function qcInput(array $input): array
    {
        abort_unless(array_keys($input) === ['items'] && is_array($input['items']) && array_is_list($input['items'])
            && $input['items'] !== [], 422);
        $seen = [];
        $items = [];
        foreach ($input['items'] as $item) {
            abort_unless(is_array($item), 422);
            $required = ['line_id', 'quantity', 'result'];
            $optional = ['reason', 'evidence_id'];
            abort_if(array_diff(array_keys($item), array_merge($required, $optional)) !== []
                || array_diff($required, array_keys($item)) !== [], 422);
            $lineId = $this->id($item['line_id']);
            abort_if(isset($seen[$lineId]), 422);
            $seen[$lineId] = true;
            abort_unless(is_int($item['quantity']) && $item['quantity'] >= 1 && $item['quantity'] <= 4294967295, 422);
            abort_unless(in_array($item['result'], ['release', 'reject', 'block'], true), 422);
            if ($item['result'] === 'release') {
                $this->error(409, 'POLICY_NOT_APPROVED');
            }
            $reason = $item['reason'] ?? null;
            abort_unless($reason === null || (is_string($reason) && trim($reason) !== '' && mb_strlen($reason) <= 500), 422);
            $evidence = $item['evidence_id'] ?? null;
            if ($evidence !== null) {
                $evidence = $this->id($evidence);
            }
            $items[] = ['line_id' => $lineId, 'quantity' => $item['quantity'], 'result' => $item['result'],
                'reason' => $reason, 'evidence_id' => $evidence];
        }

        return ['items' => $items];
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
        abort_unless(is_string($key) && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);

        return strtolower($key);
    }

    private function jsonBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_unless(preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/i', (string) $request->header('Content-Type')), 415);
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
        $response = response()->json($result['body'], $result['status'])->header('ETag', $result['etag'])->header('Cache-Control', 'no-store');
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
