<?php

namespace App\Purchasing;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class DistributorController
{
    public function __construct(private readonly AdminIdentity $identity) {}

    public function index(Request $request): Response
    {
        $this->identity->ensureReachable();
        $this->readRequest($request);
        $filters = $this->filters($request);

        return DB::transaction(function () use ($request, $filters): Response {
            $user = $this->authorized($request, 'F07-API-001');
            $query = DB::table('distributors');
            if (isset($filters['status'])) {
                $query->where('status', $filters['status']);
            }
            if (isset($filters['search'])) {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']);
                $query->where('legal_name', 'like', '%'.$escaped.'%');
            }
            $sort = $filters['sort_by'] ?? 'id';
            $direction = $filters['sort_direction'] ?? 'desc';
            $query->orderBy($sort, $direction);
            if ($sort !== 'id') {
                $query->orderBy('id', $direction);
            }
            $page = $query->paginate($filters['per_page'], ['*'], 'page', $filters['page']);
            $this->touch($request);

            return response()->json(['status' => true, 'message' => '',
                'data' => array_map(fn (stdClass $row): array => $this->dto($row), $page->items()),
                'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                    'last_page' => $page->lastPage(), 'total' => $page->total(), 'has_more' => $page->hasMorePages()]])
                ->header('Cache-Control', 'no-store');
        }, 3);
    }

    public function show(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        $this->readRequest($request);
        $this->noQuery($request);
        $id = $this->id($id, 'id');

        return DB::transaction(function () use ($request, $id): Response {
            $this->authorized($request, 'F07-API-002');
            $row = DB::table('distributors')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->touch($request);

            return $this->resource($this->dto($row), $this->etag($row));
        }, 3);
    }

    public function store(Request $request): Response
    {
        $this->identity->ensureReachable();
        $this->noQuery($request);
        $input = $this->body($request);
        $this->noPrecondition($request);
        $data = $this->validateDistributor($input, true);
        $key = $request->header('Idempotency-Key');
        abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
        $key = strtolower($key);
        $observed = $this->identity->session($request);
        abort_unless($observed, 401);
        $scope = 'admin:'.$observed->admin_user_id;
        $hash = hash('sha256', $this->canonical([$data, $request->path(), null]));

        return DB::transaction(function () use ($request, $data, $key, $scope, $hash): Response {
            // S03 rank: reserve/lock scoped idempotency before current actor/grant locks.
            $insertedReceipt = DB::table('idempotency_records')->insertOrIgnore([
                'actor_scope' => $scope, 'operation' => 'F07-API-003', 'request_key' => $key,
                'request_hash' => $hash, 'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)
                ->where('operation', 'F07-API-003')->where('request_key', $key)->lockForUpdate()->first();
            abort_unless($receipt, 500);
            $user = $this->authorized($request, 'F07-API-003');
            if (! hash_equals($receipt->request_hash, $hash)) {
                $this->error(409, 'IDEMPOTENCY_CONFLICT');
            }
            if ($receipt->state === 'completed') {
                $result = json_decode($receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);
                $this->touch($request);
                $summary = ['id' => $result['id'], 'legal_name' => '[redacted]',
                    'contact_details' => null, 'terms_document_id' => null,
                    'status' => $result['status'], 'version' => $result['version']];

                return $this->created($summary, $this->receiptEtagFromDto($summary), "/api/v1/admin/distributors/{$result['id']}");
            }
            if ($receipt->state === 'processing' && $insertedReceipt === 0) {
                $this->error(409, 'REQUEST_IN_PROGRESS');
            }
            abort_unless($receipt->state === 'processing' && $insertedReceipt === 1, 409);
            if (($data['terms_document_id'] ?? null) !== null) {
                [$evidenceUser, $evidenceSession] = $this->authorizeEvidenceBinding($request);
                abort_unless((string) $evidenceUser->id === (string) $user->id, 401);
                $this->consumeDistributorTerms((string) $data['terms_document_id'], $evidenceUser, $evidenceSession);
            }

            $now = now();
            DB::table('distributors')->insert([
                'created_at' => $now, 'updated_at' => $now, 'legal_name' => $data['legal_name'],
                'contact_details' => $data['contact_details'] ?? null,
                'terms_document_id' => $data['terms_document_id'] ?? null,
                'status' => 'pending', 'version' => 1,
            ]);
            $id = (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
            $row = DB::table('distributors')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 500);
            $dto = $this->dto($row);
            $this->audit($request, $user, 'F07-API-003', $id, null, 1, array_keys($data));
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', 'F07-API-003')
                ->where('request_key', $key)->update(['state' => 'completed', 'result_type' => 'distributor',
                    'result_id' => $id, 'response_status' => 201, 'safe_result' => json_encode([
                        'id' => $id, 'status' => $dto['status'], 'version' => $dto['version'],
                    ], JSON_THROW_ON_ERROR),
                    'updated_at' => now()]);
            $this->touch($request);

            return $this->created($dto, $this->etag($row), "/api/v1/admin/distributors/$id");
        }, 3);
    }

    public function update(Request $request, string $id): Response
    {
        $this->identity->ensureReachable();
        $this->noQuery($request);
        $input = $this->body($request);
        abort_if($request->headers->has('Idempotency-Key'), 400);
        $id = $this->id($id, 'id');
        $data = $this->validateDistributor($input, false);

        return DB::transaction(function () use ($request, $id, $data): Response {
            $user = $this->authorized($request, 'F07-API-004');
            $observedTerms = array_key_exists('terms_document_id', $data)
                ? DB::table('distributors')->where('id', $id)->value('terms_document_id') : null;
            $binding = null;
            if ($observedTerms === null && array_key_exists('terms_document_id', $data) && $data['terms_document_id'] !== null
                && (string) $observedTerms !== (string) $data['terms_document_id']) {
                $binding = $this->authorizeEvidenceBinding($request);
                abort_unless((string) $binding[0]->id === (string) $user->id, 401);
            }
            $row = DB::table('distributors')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->precondition($request, $row);
            if (array_key_exists('terms_document_id', $data)) {
                $currentEvidenceId = $row->terms_document_id === null ? null : (string) $row->terms_document_id;
                $requestedEvidenceId = $data['terms_document_id'];
                if ($currentEvidenceId !== null && $requestedEvidenceId !== $currentEvidenceId) {
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
                if ($currentEvidenceId === null && $requestedEvidenceId !== null) {
                    abort_unless($binding !== null, 403);
                    $this->consumeDistributorTerms((string) $requestedEvidenceId, $binding[0], $binding[1]);
                }
                if ($currentEvidenceId !== null && $requestedEvidenceId === null) {
                    $this->error(409, 'INVALID_STATE_TRANSITION');
                }
            }
            $changes = [];
            foreach ($data as $field => $value) {
                $current = $row->{$field};
                $same = $field === 'terms_document_id'
                    ? (($current === null && $value === null) || ($current !== null && $value !== null
                        && (string) $current === (string) $value))
                    : $current === $value;
                if (! $same) {
                    $changes[$field] = $value;
                }
            }
            if ($changes !== []) {
                $next = (int) $row->version + 1;
                DB::table('distributors')->where('id', $id)->update($changes + ['version' => $next, 'updated_at' => now()]);
                $this->audit($request, $user, 'F07-API-004', $id, (int) $row->version, $next, array_keys($changes));
                $row = DB::table('distributors')->where('id', $id)->lockForUpdate()->first();
                abort_unless($row, 500);
            }
            $this->touch($request);

            return $this->resource($this->dto($row), $this->etag($row));
        }, 3);
    }

    private function authorized(Request $request, string $operation): stdClass
    {
        $observed = $this->identity->session($request);
        abort_unless($observed, 401);
        $user = $this->identity->lockedCurrentUser($observed);
        abort_unless($user, 401);
        $session = $this->identity->session($request, true);
        abort_unless($session && $session->stage === 'active'
            && (string) $session->admin_user_id === (string) $user->id
            && (string) $session->auth_version === (string) $user->auth_version, 401);
        $finance = str_starts_with($operation, 'F14-API-03');
        if (($finance || $user->mfa_initialized_at !== null || $this->identity->owner($user))
            && ! $this->identity->proof($session, 'mfa')) {
            $this->identity->mfaRequired();
        }
        $this->identity->csrf($request, $session);
        abort_unless($this->identity->currentPurchasingGrant($user, $operation), 403);
        $request->attributes->set('purchasingUser', $user);
        $request->attributes->set('purchasingSession', $session);

        return $user;
    }

    /** @return array{0:stdClass,1:stdClass} */
    private function authorizeEvidenceBinding(Request $request): array
    {
        $user = $this->authorized($request, 'F14-API-034');
        $session = $request->attributes->get('purchasingSession');
        abort_unless($session instanceof stdClass, 401);

        return [$user, $session];
    }

    private function consumeDistributorTerms(string $evidenceId, stdClass $user, stdClass $session): void
    {
        $stage = DB::table('procurement_evidence_staging')->where('evidence_id', $evidenceId)->lockForUpdate()->first();
        abort_unless($stage && $stage->document_type === AdminIdentity::DISTRIBUTOR_TERMS
            && (string) $stage->actor_admin_id === (string) $user->id
            && hash_equals($stage->session_binding, $session->handle_hash)
            && $stage->state === 'staged' && Carbon::parse($stage->expires_at)->gt(now()), 404);
        $evidence = DB::table('document_evidence')->where('id', $evidenceId)->first();
        abort_unless($evidence && $evidence->document_type === AdminIdentity::DISTRIBUTOR_TERMS
            && (string) $evidence->provided_by_admin_id === (string) $user->id, 404);
        DB::table('procurement_evidence_staging')->where('id', $stage->id)->update([
            'state' => 'consumed', 'consumed_at' => now(),
        ]);
    }

    private function readRequest(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->getContent() !== '' || $request->headers->has('Idempotency-Key')
            || $request->headers->has('If-Match'), 400);
        $origin = $request->headers->get('Origin');
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function body(Request $request): array
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        abort_if($request->headers->get('Origin') !== config('admin_identity.origin'), 419);
        abort_if(strlen($request->getContent()) > 65536, 413);
        $contentType = strtolower(trim((string) $request->header('Content-Type')));
        abort_if(count($request->headers->all('Content-Type')) !== 1, 400);
        abort_unless(preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/', $contentType), 415);
        abort_if($request->getContent() === '', 400);

        return IdentityInput::read($request, 65536);
    }

    private function noPrecondition(Request $request): void
    {
        abort_if($request->headers->has('If-Match'), 400);
    }

    private function validateDistributor(array $input, bool $create): array
    {
        $allowed = ['legal_name', 'contact_details', 'terms_document_id'];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $rules = ['legal_name' => 'sometimes|string|min:1|max:255',
            'contact_details' => 'sometimes|nullable|string|max:255', 'terms_document_id' => 'sometimes|nullable|string'];
        if ($create) {
            $rules['legal_name'] = 'required|string|min:1|max:255';
        }
        $data = validator($input, $rules)->validate();
        foreach (['legal_name', 'contact_details'] as $field) {
            if (isset($data[$field])) {
                if (trim($data[$field]) !== $data[$field] || $data[$field] === '') {
                    throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
                }
            }
        }
        if (array_key_exists('terms_document_id', $data) && $data['terms_document_id'] !== null) {
            $data['terms_document_id'] = $this->id($data['terms_document_id'], 'terms_document_id');
        }

        return $data;
    }

    private function filters(Request $request): array
    {
        $query = $request->query->all();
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
        $allowed = ['status', 'search', 'sort_by', 'sort_direction', 'page', 'per_page'];
        $unknown = array_diff(array_keys($query), $allowed);
        if ($unknown !== []) {
            throw ValidationException::withMessages(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $data = validator($query, ['status' => 'sometimes|in:pending,approved,disabled',
            'search' => 'sometimes|string|min:1|max:100', 'sort_by' => 'sometimes|in:id,legal_name',
            'sort_direction' => 'sometimes|in:asc,desc', 'page' => 'sometimes|string',
            'per_page' => 'sometimes|string'])->validate();
        foreach (['page' => 2147483647, 'per_page' => 100] as $field => $max) {
            if (! isset($data[$field])) {
                $data[$field] = $field === 'page' ? 1 : 20;

                continue;
            }
            if (! preg_match('/\A[1-9][0-9]*\z/', $data[$field]) || strlen($data[$field]) > strlen((string) $max)
                || (int) $data[$field] > $max) {
                throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
            }
            $data[$field] = (int) $data[$field];
        }
        if (isset($data['search'])) {
            $data['search'] = trim($data['search']);
            if ($data['search'] === '') {
                throw ValidationException::withMessages(['search' => [__('api.VALIDATION_ERROR')]]);
            }
        }

        return $data;
    }

    private function id(string $id, string $field): string
    {
        if (! preg_match('/\A[1-9][0-9]{0,19}\z/', $id)
            || (strlen($id) === 20 && strcmp($id, '18446744073709551615') > 0)) {
            throw ValidationException::withMessages([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return $id;
    }

    private function dto(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'legal_name' => $row->legal_name,
            'contact_details' => $row->contact_details, 'terms_document_id' => $row->terms_document_id === null
                ? null : (string) $row->terms_document_id,
            'status' => $row->status, 'version' => (int) $row->version];
    }

    private function etag(stdClass $row): string
    {
        return '"distributor-'.$row->id.'-v'.$row->version.'"';
    }

    private function receiptEtagFromDto(array $dto): string
    {
        return '"distributor-'.$dto['id'].'-v'.$dto['version'].'-receipt"';
    }

    private function precondition(Request $request, stdClass $row): void
    {
        $header = $request->header('If-Match');
        abort_unless(is_string($header), 428);
        abort_if(count($request->headers->all('If-Match')) !== 1
            || ! preg_match('/\A"distributor-[1-9][0-9]{0,19}-v[1-9][0-9]*(?:-receipt)?"\z/', $header), 400);
        abort_unless(hash_equals($this->etag($row), $header), 412);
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

            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function audit(Request $request, stdClass $user, string $operation, string $id,
        ?int $before, int $after, array $fields): void
    {
        DB::table('audit_events')->insert(['created_at' => now(), 'actor_type' => 'admin', 'actor_admin_id' => $user->id,
            'event_type' => $operation === 'F07-API-003' ? 'purchasing.distributor_created' : 'purchasing.distributor_updated',
            'subject_type' => 'distributor', 'subject_id' => $id,
            'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid(),
            'safe_metadata' => json_encode(['operation' => $operation, 'before_version' => $before,
                'after_version' => $after, 'changed_fields' => array_values($fields)], JSON_THROW_ON_ERROR),
            'occurred_at' => now()]);
    }

    private function touch(Request $request): void
    {
        $session = $this->identity->session($request, true);
        if ($session) {
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)
                ->whereNull('revoked_at')->update(['last_activity_at' => now()]);
        }
    }

    private function resource(array $data, string $etag): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])
            ->header('ETag', $etag)->header('Cache-Control', 'no-store');
    }

    private function created(array $data, string $etag, string $location): JsonResponse
    {
        return $this->resource($data, $etag)->setStatusCode(201)->header('Location', $location);
    }

    private function error(int $status, string $code): never
    {
        throw new HttpResponseException(response()->json(['status' => false, 'message' => __('api.'.$code),
            'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }
}
