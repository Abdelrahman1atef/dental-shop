<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class DistributorQuoteController
{
    public function __construct(private readonly PurchasingAuthorization $authorization) {}

    public function index(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readRequest($request);
        $filters = $this->filters($request, false);

        return DB::transaction(function () use ($request, $filters): Response {
            [, $session] = $this->authorization->authorize($request, 'F07-API-006');
            $query = DB::table('distributor_quotes');
            if (isset($filters['sku_id'])) {
                $skuId = DB::table('skus')->where('public_id', $filters['sku_id'])->value('id');
                if (! $skuId) {
                    return $this->listResponse(collect(), 0, $filters, $session);
                }
                $query->where('sku_id', (string) $skuId);
            }
            if (isset($filters['distributor_id'])) {
                $query->where('distributor_id', $filters['distributor_id']);
            }
            if (isset($filters['from'])) {
                $query->where('quote_date', '>=', $filters['from']);
            }
            if (isset($filters['to'])) {
                $query->where('quote_date', '<=', $filters['to']);
            }

            return $this->paginate($query, $filters, $session);
        }, 3);
    }

    public function compare(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->readRequest($request);
        $filters = $this->filters($request, true);

        return DB::transaction(function () use ($request, $filters): Response {
            [, $session] = $this->authorization->authorize($request, 'F07-API-009');
            $skuId = DB::table('skus')->where('public_id', $filters['sku_id'])->value('id');
            $query = DB::table('distributor_quotes')->where('sku_id', $skuId ?? '0');

            return $this->paginate($query, $filters, $session, true);
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity()->ensureReachable();
        $this->readRequest($request);
        $this->noQuery($request);
        $id = $this->decimalId($id, 'id');

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorization->authorize($request, 'F07-API-007');
            $row = DB::table('distributor_quotes')->where('id', $id)->first();
            abort_unless($row, 404);
            $dto = $this->dto($row);

            return $this->success($dto);
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity()->ensureReachable();
        $this->noQuery($request);
        $input = $this->body($request);
        $data = $this->validateQuote($input);
        $this->noPrecondition($request);
        $key = $this->idempotencyKey($request);
        $observed = $this->identity()->session($request);
        abort_unless($observed, 401);
        $scope = 'admin:'.$observed->admin_user_id;
        $hash = hash('sha256', $this->canonical(['F07-API-008', '/'.$request->path(), $data]));

        return DB::transaction(function () use ($request, $data, $key, $scope, $hash): Response {
            $inserted = DB::table('idempotency_records')->insertOrIgnore([
                'actor_scope' => $scope, 'operation' => 'F07-API-008', 'request_key' => $key,
                'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F07-API-008')
                ->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($receipt, 500);
            [$user, $quoteSession] = $this->authorization->authorize($request, 'F07-API-008');
            if (! hash_equals($receipt->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($receipt->state === 'completed') {
                $row = DB::table('distributor_quotes')->where('id', $receipt->result_id)->first();
                abort_unless($row, 404);

                return $this->created($this->dto($row));
            }
            if ($receipt->state !== 'processing' || (int) $inserted !== 1) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }

            if (($data['terms_document_id'] ?? null) !== null || ($data['quality_document_id'] ?? null) !== null) {
                [$evidenceUser, $evidenceSession] = $this->authorization->authorize($request, 'F14-API-034');
                abort_unless((string) $evidenceUser->id === (string) $user->id
                    && hash_equals($evidenceSession->handle_hash, $quoteSession->handle_hash), 401);
            }

            $distributor = DB::table('distributors')->where('id', $data['distributor_id'])->lockForUpdate()->first();
            abort_unless($distributor, 404);
            $sku = DB::table('skus')->where('public_id', $data['sku_id'])->lockForUpdate()->first();
            abort_unless($sku, 404);
            $stages = $this->lockEvidence($data, $user);

            DB::table('distributor_quotes')->insert([
                'created_at' => now(), 'distributor_id' => (string) $distributor->id,
                'sku_id' => (string) $sku->id, 'unit_cost' => $data['unit_cost'], 'currency' => 'EGP',
                'quote_date' => $data['quote_date'], 'valid_until' => $data['valid_until'] ?? null,
                'terms_document_id' => $data['terms_document_id'] ?? null,
                'quality_document_id' => $data['quality_document_id'] ?? null, 'pack_basis' => $data['pack_basis'],
            ]);
            $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            foreach ($stages as $stage) {
                DB::table('procurement_evidence_staging')->where('id', $stage->id)->update([
                    'state' => 'consumed', 'consumed_at' => now(),
                ]);
            }
            $row = DB::table('distributor_quotes')->where('id', $id)->first();
            abort_unless($row, 500);
            $dto = $this->dto($row);
            $this->audit($request, 'F07-API-008', $id, ['distributor_id' => $dto['distributor_id'], 'sku_id' => $dto['sku_id']]);
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F07-API-008')
                ->where('request_key', $key)->update(['state' => 'completed', 'result_type' => 'distributor_quote',
                    'result_id' => $id, 'response_status' => 201, 'safe_result' => json_encode(['id' => $id], JSON_THROW_ON_ERROR),
                    'updated_at' => now()]);

            return $this->created($dto);
        }, 3);
    }

    /** @return list<stdClass> */
    private function lockEvidence(array $data, stdClass $user): array
    {
        $expected = [];
        foreach (['terms_document_id' => AdminIdentity::QUOTE_TERMS, 'quality_document_id' => AdminIdentity::QUOTE_QUALITY] as $field => $type) {
            if (isset($data[$field])) {
                $id = (string) $data[$field];
                abort_if(isset($expected[$id]), 422);
                $expected[$id] = ['field' => $field, 'type' => $type];
            }
        }
        if ($expected === []) {
            return [];
        }
        $session = request()->attributes->get('purchasingSession');
        abort_unless($session instanceof stdClass, 401);
        $rows = DB::table('procurement_evidence_staging')->whereIn('evidence_id', array_keys($expected))
            ->orderBy('id')->lockForUpdate()->get();
        abort_if($rows->count() !== count($expected), 404);
        $locked = [];
        foreach ($rows as $stage) {
            abort_unless((string) $stage->actor_admin_id === (string) $user->id
                && hash_equals($stage->session_binding, $session->handle_hash)
                && $stage->state === 'staged' && Carbon::parse($stage->expires_at)->gt(now())
                && ($expected[(string) $stage->evidence_id]['type'] ?? null) === $stage->document_type, 404);
            $evidence = DB::table('document_evidence')->where('id', $stage->evidence_id)->first();
            abort_unless($evidence && (string) $evidence->provided_by_admin_id === (string) $user->id
                && $evidence->document_type === $stage->document_type, 404);
            $locked[] = $stage;
        }

        return $locked;
    }

    private function paginate($query, array $filters, stdClass $session, bool $comparison = false): Response
    {
        $sort = $filters['sort_by'] ?? 'id';
        $direction = $filters['sort_direction'] ?? 'desc';
        $query->orderBy($sort, $direction);
        if ($sort !== 'id') {
            $query->orderBy('id', $direction);
        }
        $page = $query->paginate($filters['per_page'], ['*'], 'page', $filters['page']);
        $data = array_map(function (stdClass $row) use ($comparison): array {
            $dto = $this->dto($row);
            if ($comparison) {
                $dto['comparison_status'] = 'unknown';
                $dto['comparison_reason'] = 'criteria_unapproved';
            }

            return $dto;
        }, $page->items());

        return response()->json(['status' => true, 'message' => '', 'data' => $data,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage(), 'has_more' => $page->hasMorePages()]])
            ->header('Cache-Control', 'no-store');
    }

    private function listResponse($rows, int $total, array $filters, stdClass $session): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => [], 'pagination' => [
            'current_page' => $filters['page'], 'per_page' => $filters['per_page'], 'total' => $total,
            'last_page' => 1, 'has_more' => false,
        ]])->header('Cache-Control', 'no-store');
    }

    private function filters(Request $request, bool $comparison): array
    {
        $query = $request->query->all();
        $this->uniqueQueryKeys($request);
        $allowed = $comparison ? ['sku_id', 'sort_by', 'sort_direction', 'page', 'per_page']
            : ['sku_id', 'distributor_id', 'from', 'to', 'sort_by', 'sort_direction', 'page', 'per_page'];
        $unknown = array_diff(array_keys($query), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $rules = ['sku_id' => 'sometimes|string|regex:/\\A[0-9A-HJKMNP-TV-Z]{26}\\z/i',
            'distributor_id' => 'sometimes|string', 'from' => 'sometimes|string', 'to' => 'sometimes|string',
            'sort_by' => $comparison ? 'sometimes|in:id,quote_date,unit_cost' : 'sometimes|in:id,quote_date,unit_cost',
            'sort_direction' => 'sometimes|in:asc,desc', 'page' => 'sometimes|string', 'per_page' => 'sometimes|string'];
        if ($comparison) {
            $rules['sku_id'] = 'required|string|regex:/\\A[0-9A-HJKMNP-TV-Z]{26}\\z/i';
        }
        $data = validator($query, $rules)->validate();
        foreach (['distributor_id'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = $this->decimalId($data[$field], $field);
            }
        }
        foreach (['from', 'to'] as $field) {
            if (isset($data[$field]) && ! $this->validDate($data[$field])) {
                throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        if (isset($data['from'], $data['to']) && $data['from'] > $data['to']) {
            throw ValidationException::withMessages(['to' => [__('api.VALIDATION_ERROR')]]);
        }
        $data['page'] = $this->positiveInt($data['page'] ?? '1', 'page', 2147483647);
        $data['per_page'] = $this->positiveInt($data['per_page'] ?? '20', 'per_page', 100);

        return $data;
    }

    private function validateQuote(array $input): array
    {
        $allowed = ['distributor_id', 'sku_id', 'unit_cost', 'quote_date', 'valid_until', 'terms_document_id',
            'quality_document_id', 'pack_basis'];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $data = validator($input, ['distributor_id' => 'required|string',
            'sku_id' => 'required|string|regex:/\\A[0-9A-HJKMNP-TV-Z]{26}\\z/i',
            'unit_cost' => ['required', 'string', 'regex:/\\A(?:0|[1-9][0-9]{0,11})\\.[0-9]{6}\\z/'],
            'quote_date' => 'required|string', 'valid_until' => 'sometimes|nullable|string',
            'terms_document_id' => 'sometimes|nullable|string', 'quality_document_id' => 'sometimes|nullable|string',
            'pack_basis' => 'required|string|min:1|max:180'])->validate();
        if (isset($data['terms_document_id'], $data['quality_document_id'])
            && (string) $data['terms_document_id'] === (string) $data['quality_document_id']) {
            throw ValidationException::withMessages(['quality_document_id' => [__('api.VALIDATION_ERROR')]]);
        }
        $data['distributor_id'] = $this->decimalId($data['distributor_id'], 'distributor_id');
        foreach (['terms_document_id', 'quality_document_id'] as $field) {
            if (($data[$field] ?? null) !== null) {
                $data[$field] = $this->decimalId($data[$field], $field);
            }
        }
        foreach (['quote_date', 'valid_until'] as $field) {
            if (($data[$field] ?? null) !== null && ! $this->validDate($data[$field])) {
                throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        if (trim($data['pack_basis']) !== $data['pack_basis']) {
            throw ValidationException::withMessages(['pack_basis' => [__('api.VALIDATION_ERROR')]]);
        }

        return $data;
    }

    private function dto(stdClass $row): array
    {
        $sku = DB::table('skus')->where('id', $row->sku_id)->value('public_id');
        abort_unless(is_string($sku), 404);
        $cost = (string) $row->unit_cost;
        abort_unless(preg_match('/\\A([0-9]+)(?:\\.([0-9]{1,6}))?\\z/', $cost, $parts) === 1, 503);
        $cost = $parts[1].'.'.str_pad($parts[2] ?? '', 6, '0');

        return ['id' => (string) $row->id, 'distributor_id' => (string) $row->distributor_id, 'sku_id' => $sku,
            'unit_cost' => $cost, 'currency' => 'EGP',
            'quote_date' => (string) $row->quote_date, 'valid_until' => $row->valid_until === null ? null : (string) $row->valid_until,
            'terms_document_id' => $row->terms_document_id === null ? null : (string) $row->terms_document_id,
            'quality_document_id' => $row->quality_document_id === null ? null : (string) $row->quality_document_id,
            'pack_basis' => $row->pack_basis];
    }

    private function audit(Request $request, string $operation, string $id, array $facts = []): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin',
            'actor_admin_id' => request()->attributes->get('purchasingUser')?->id,
            'event_type' => 'purchasing.quote_recorded', 'subject_type' => 'distributor_quote', 'subject_id' => $id,
            'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
            'safe_metadata' => json_encode(['operation' => $operation] + $facts, JSON_THROW_ON_ERROR), 'occurred_at' => now()]);
    }

    private function readRequest(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->getContent() !== '' || $request->headers->has('Idempotency-Key') || $request->headers->has('If-Match'), 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
    }

    private function body(Request $request): array
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_unless($request->headers->get('Origin') === config('admin_identity.origin'), 419);
        abort_if(strlen($request->getContent()) > 65536, 413);
        abort_if(count($request->headers->all('Content-Type')) !== 1, 400);
        abort_unless(preg_match('/\\Aapplication\\/json(?:\\s*;\\s*charset=utf-8)?\\z/i', (string) $request->header('Content-Type')), 415);
        abort_if($request->getContent() === '', 400);

        return IdentityInput::read($request, 65536);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function noPrecondition(Request $request): void
    {
        abort_if($request->headers->has('If-Match'), 400);
    }

    private function idempotencyKey(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\\z/i', $key), 400);

        return strtolower($key);
    }

    private function uniqueQueryKeys(Request $request): void
    {
        $seen = [];
        foreach (explode('&', (string) $request->server->get('QUERY_STRING', '')) as $part) {
            if ($part === '') {
                continue;
            }
            [$key] = array_pad(explode('=', $part, 2), 2, '');
            $key = urldecode(str_replace('+', ' ', $key));
            if (isset($seen[$key])) {
                throw ValidationException::withMessages([$key => [__('api.VALIDATION_ERROR')]]);
            }
            $seen[$key] = true;
        }
    }

    private function decimalId(string $id, string $field): string
    {
        if (! preg_match('/\\A[1-9][0-9]{0,19}\\z/', $id) || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return $id;
    }

    private function positiveInt(string $value, string $field, int $maximum): int
    {
        if (! preg_match('/\\A[1-9][0-9]*\\z/', $value) || strlen($value) > strlen((string) $maximum) || (int) $value > $maximum) {
            throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return (int) $value;
    }

    private function validDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function canonical(mixed $value): string
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as &$child) {
                $child = json_decode($this->canonical($child), true);
            }
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function identity(): AdminIdentity
    {
        return $this->authorization->identity();
    }

    private function success(array $data): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])->header('Cache-Control', 'no-store');
    }

    private function created(array $data): Response
    {
        return $this->success($data)->setStatusCode(201);
    }

    private function error(int $status, string $code): never
    {
        throw new HttpResponseException(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }
}
