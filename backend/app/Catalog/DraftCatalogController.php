<?php

namespace App\Catalog;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class DraftCatalogController
{
    private const CATEGORY_FIELDS = ['parent_id', 'name_ar', 'name_en', 'regulatory_class', 'active'];

    private const SKU_FIELDS = ['sku_code', 'category_id', 'name_ar', 'name_en', 'description_ar', 'description_en', 'brand', 'shade', 'pack_variant', 'pack_units', 'tracking_mode', 'expiry_required', 'min_remaining_days', 'low_stock_threshold', 'near_expiry_days'];

    public function __construct(private readonly AdminIdentity $identity) {}

    public function categories(Request $request): Response
    {
        $user = $this->reader($request, 'F02-API-007');
        $filters = $this->query($request, ['parent_id', 'active', 'search', 'sort_by', 'sort_direction', 'page', 'per_page']);
        $query = DB::table('categories');
        if (isset($filters['parent_id'])) {
            $query->where('parent_id', $filters['parent_id'] === 'null' ? null : $filters['parent_id']);
        }
        if (isset($filters['active'])) {
            $query->where('active', $filters['active'] === 'true');
        }
        $this->search($query, $filters['search'] ?? null, ['name_ar', 'name_en']);
        $sort = $filters['sort_by'] ?? 'id';
        $direction = $filters['sort_direction'] ?? 'desc';
        $page = $query->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));

        return $this->listing($page, fn (stdClass $row): array => $this->category($row));
    }

    public function categoryDetail(Request $request, string $id): Response
    {
        $this->reader($request, 'F02-API-008');
        abort_if($request->query->all() !== [], 400);
        $row = DB::table('categories')->where('id', $this->id($id))->first();
        abort_unless($row, 404);

        return $this->resource($this->category($row), $this->etag('category', $row));
    }

    public function createCategory(Request $request): Response
    {
        return $this->command($request, 'F02-API-009', function (stdClass $user, array $input) use ($request): Response {
            $data = $this->validateCategory($input, true);
            $this->parent($data['parent_id'] ?? null);
            $now = now();
            $id = DB::table('categories')->insertGetId([
                'parent_id' => $data['parent_id'] ?? null, 'name_ar' => $data['name_ar'], 'name_en' => $data['name_en'],
                'regulatory_class' => $data['regulatory_class'] ?? null, 'active' => false, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $row = DB::table('categories')->where('id', (string) $id)->first();
            $this->audit($request, $user, 'F02-API-009', 'category', (string) $id, 1, ['parent_id', 'name_ar', 'name_en', 'regulatory_class']);

            return $this->created($this->category($row), $this->etag('category', $row), "/api/v1/admin/categories/$id");
        }, 'category', 201);
    }

    public function updateCategory(Request $request, string $id): Response
    {
        return $this->command($request, 'F02-API-010', function (stdClass $user, array $input) use ($request, $id): Response {
            $id = $this->id($id);
            $row = DB::table('categories')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->precondition($request, $row, 'category');
            $data = $this->validateCategory($input, false);
            if (array_key_exists('parent_id', $data)) {
                $this->parent($data['parent_id'], $id);
            }
            $changes = $this->changes($row, $data);
            if ($changes !== []) {
                $data['version'] = (int) $row->version + 1;
                $data['updated_at'] = now();
                DB::table('categories')->where('id', $id)->update($data);
                $this->audit($request, $user, 'F02-API-010', 'category', $id, $data['version'], array_keys($changes));
                $row = DB::table('categories')->where('id', $id)->first();
            }

            return $this->resource($this->category($row), $this->etag('category', $row));
        }, 'category');
    }

    public function skus(Request $request): Response
    {
        $this->reader($request, 'F02-API-011');
        $filters = $this->query($request, ['category_id', 'publication_status', 'search', 'sort_by', 'sort_direction', 'page', 'per_page']);
        $query = DB::table('skus');
        if (isset($filters['category_id'])) {
            $query->where('category_id', $this->id($filters['category_id']));
        }
        if (isset($filters['publication_status'])) {
            $query->where('publication_status', $filters['publication_status']);
        }
        $this->search($query, $filters['search'] ?? null, ['sku_code', 'name_ar', 'name_en']);
        $sort = $filters['sort_by'] ?? 'id';
        $direction = $filters['sort_direction'] ?? 'desc';
        $page = $query->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));

        return $this->listing($page, fn (stdClass $row): array => $this->sku($row));
    }

    public function skuDetail(Request $request, string $id): Response
    {
        $this->reader($request, 'F02-API-012');
        abort_if($request->query->all() !== [], 400);
        $publicId = $this->publicSkuId($id);
        $row = DB::table('skus')->where('public_id', $publicId)->first();
        abort_unless($row, 404);

        return $this->resource($this->sku($row), $this->etag('sku', $row));
    }

    public function createSku(Request $request): Response
    {
        return $this->command($request, 'F02-API-013', function (stdClass $user, array $input) use ($request): Response {
            $data = $this->validateSku($input, true);
            $this->skuState($data);
            $this->categoryExists($data['category_id']);
            if (DB::table('skus')->where('sku_code', $data['sku_code'])->exists()) {
                $this->error(409, 'DUPLICATE_REFERENCE');
            }
            $now = now();
            $id = DB::table('skus')->insertGetId($data + [
                'public_id' => (string) Str::ulid(), 'publication_status' => 'draft', 'current_price' => null, 'currency' => 'EGP',
                'version' => 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $row = DB::table('skus')->where('id', (string) $id)->first();
            $this->audit($request, $user, 'F02-API-013', 'sku', (string) $id, 1, array_keys($data));

            return $this->created($this->sku($row), $this->etag('sku', $row), "/api/v1/admin/skus/$id");
        }, 'sku', 201);
    }

    public function updateSku(Request $request, string $id): Response
    {
        return $this->command($request, 'F02-API-014', function (stdClass $user, array $input) use ($request, $id): Response {
            $publicId = $this->publicSkuId($id);
            $row = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
            abort_unless($row, 404);
            $id = (string) $row->id;
            $this->precondition($request, $row, 'sku');
            abort_unless($row->publication_status === 'draft', 409);
            $data = $this->validateSku($input, false);
            $merged = array_merge((array) $row, $data);
            $this->skuState($merged);
            $this->categoryExists($merged['category_id']);
            if (isset($data['sku_code']) && DB::table('skus')->where('sku_code', $data['sku_code'])->where('id', '<>', $id)->exists()) {
                $this->error(409, 'DUPLICATE_REFERENCE');
            }
            $changes = $this->changes($row, $data);
            if ($changes !== []) {
                $data['version'] = (int) $row->version + 1;
                $data['updated_at'] = now();
                DB::table('skus')->where('id', $id)->update($data);
                $this->audit($request, $user, 'F02-API-014', 'sku', $id, $data['version'], array_keys($changes));
                $row = DB::table('skus')->where('id', $id)->first();
            }

            return $this->resource($this->sku($row), $this->etag('sku', $row));
        }, 'sku');
    }

    private function reader(Request $request, string $operation): stdClass
    {
        $this->identity->ensureSynthetic();
        $this->origin($request, false);
        abort_if($request->getContent() !== '' || $request->headers->has('Authorization'), 400);
        $session = $this->identity->session($request);
        abort_unless($session, 401);
        $user = $this->identity->user($session);
        $this->permission($user, $session, $operation, false);
        DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);

        return $user;
    }

    private function command(Request $request, string $operation, callable $effect, string $resultType, int $status = 200): Response
    {
        $this->identity->ensureSynthetic();
        $input = $this->body($request);
        if (array_key_exists('sku_code', $input) && is_string($input['sku_code'])) {
            $input['sku_code'] = trim($input['sku_code']);
        }
        $idempotent = in_array($operation, ['F02-API-009', 'F02-API-013'], true);
        $key = $request->header('Idempotency-Key');
        if ($idempotent) {
            abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
                && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
        } else {
            abort_if($request->headers->has('Idempotency-Key'), 400);
        }
        $etag = $request->header('If-Match');
        $hash = hash('sha256', $this->canonical([$input, $request->path(), $etag]));

        return DB::transaction(function () use ($request, $operation, $effect, $resultType, $input, $key, $hash, $idempotent): Response {
            $observedSession = $this->identity->session($request);
            abort_unless($observedSession, 401);
            $user = $this->identity->user($observedSession, true);
            $session = $this->identity->session($request, true);
            abort_unless($session && (string) $session->admin_user_id === (string) $user->id
                && (string) $session->auth_version === (string) $user->auth_version, 401);
            $user = $this->identity->user($session);
            $this->identity->csrf($request, $session);
            $this->permission($user, $session, $operation, true);
            $rateKey = bin2hex($this->identity->digest('catalog-sensitive-rate-limit', (string) $request->ip().'|'.$user->id));
            if (RateLimiter::tooManyAttempts($rateKey, 20)) {
                abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($rateKey)]);
            }
            RateLimiter::hit($rateKey, 60);
            if (! $idempotent) {
                $response = $effect($user, $input);
                DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);

                return $response;
            }
            $scope = 'admin:'.$user->id;
            $receipt = DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)
                ->where('request_key', $key)->lockForUpdate()->first();
            if ($receipt) {
                if (! hash_equals($receipt->request_hash, $hash)) {
                    $this->error(409, 'IDEMPOTENCY_CONFLICT');
                }
                if ($receipt->state !== 'completed') {
                    $this->error(409, 'REQUEST_IN_PROGRESS');
                }
                $result = json_decode($receipt->safe_result, true, flags: JSON_THROW_ON_ERROR);

                return $this->replayResponse($result, (int) $receipt->response_status, $receipt->result_type, (string) $receipt->result_id);
            }
            $receiptId = DB::table('idempotency_records')->insertGetId([
                'actor_scope' => $scope, 'operation' => $operation, 'request_key' => $key, 'request_hash' => $hash,
                'state' => 'processing', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $response = $effect($user, $input);
            $result = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
            $location = $response->headers->get('Location');
            $responseStatus = $response->getStatusCode();
            $resultId = $resultType === 'sku'
                ? (string) DB::table('skus')->where('public_id', $result['id'])->value('id')
                : (string) $result['id'];
            DB::table('idempotency_records')->where('id', (string) $receiptId)->update([
                'state' => 'completed', 'result_type' => $resultType, 'result_id' => $resultId,
                'response_status' => $responseStatus,
                'safe_result' => json_encode(['id' => $result['id'], 'version' => $result['version']], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);

            return $this->mutationResponse($result, $responseStatus, $resultType, (string) $resultId, $location);
        }, 3);
    }

    private function permission(stdClass $user, stdClass $session, string $operation, bool $write): void
    {
        abort_unless($this->identity->owner($user) && $this->identity->ownerPermission($user, $operation), 403);
        if (! $this->identity->proof($session, $write ? 'fresh' : 'mfa')) {
            $this->identity->mfaRequired();
        }
    }

    private function origin(Request $request, bool $write): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 403);
        if ($write) {
            abort_unless($origin === config('admin_identity.origin'), 403);
        }
    }

    private function body(Request $request): array
    {
        $this->origin($request, true);
        abort_if(strlen($request->getContent()) > 65536, 413);
        $contentType = strtolower(trim((string) $request->header('Content-Type')));
        abort_if(count($request->headers->all('Content-Type')) !== 1, 400);
        abort_unless(preg_match('/\Aapplication\/json(?:\s*;\s*charset=utf-8)?\z/', $contentType), 415);
        abort_if($request->getContent() === '', 400);

        return IdentityInput::read($request, 65536);
    }

    private function query(Request $request, array $allowed): array
    {
        abort_if(array_diff(array_keys($request->query->all()), $allowed) !== [], 400);
        $data = $request->query->all();
        $rules = ['parent_id' => 'sometimes|nullable|string|regex:/\A[1-9][0-9]{0,19}\z/', 'active' => 'sometimes|in:true,false',
            'category_id' => 'sometimes|string|regex:/\A[1-9][0-9]{0,19}\z/', 'publication_status' => 'sometimes|in:draft,review,published,disabled',
            'search' => 'sometimes|string|min:1|max:100', 'sort_by' => 'sometimes|string', 'sort_direction' => 'sometimes|in:asc,desc',
            'page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100'];
        $validated = validator($data, array_intersect_key($rules, array_flip($allowed)))->validate();
        $sorts = in_array('parent_id', $allowed, true) ? ['id', 'name_ar', 'name_en'] : ['id', 'sku_code', 'name_ar'];
        abort_if(isset($validated['sort_by']) && ! in_array($validated['sort_by'], $sorts, true), 422);

        return $validated;
    }

    private function validateCategory(array $input, bool $create): array
    {
        $allowed = $create ? ['parent_id', 'name_ar', 'name_en', 'regulatory_class'] : self::CATEGORY_FIELDS;
        abort_if(array_diff(array_keys($input), $allowed) !== [], 422);
        $rules = ['parent_id' => 'sometimes|nullable|string|regex:/\A[1-9][0-9]{0,19}\z/',
            'name_ar' => ($create ? 'required' : 'sometimes').'|string|min:1|max:180', 'name_en' => ($create ? 'required' : 'sometimes').'|string|min:1|max:180',
            'regulatory_class' => 'sometimes|nullable|string|max:80', 'active' => 'sometimes|boolean'];
        $validated = validator($input, $rules)->validate();
        if (! $create && $validated === []) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }
        if (isset($validated['parent_id'])) {
            $validated['parent_id'] = $this->id((string) $validated['parent_id']);
        }

        return $validated;
    }

    private function validateSku(array $input, bool $create): array
    {
        abort_if(array_diff(array_keys($input), self::SKU_FIELDS) !== [], 422);
        $required = $create ? 'required' : 'sometimes';
        $rules = ['sku_code' => "$required|string|min:1|max:80", 'category_id' => "$required|string|regex:/\\A[1-9][0-9]{0,19}\\z/",
            'name_ar' => "$required|string|min:1|max:255", 'name_en' => "$required|string|min:1|max:255",
            'description_ar' => 'sometimes|nullable|string|max:4000', 'description_en' => 'sometimes|nullable|string|max:4000',
            'brand' => 'sometimes|nullable|string|max:120', 'shade' => 'sometimes|nullable|string|max:80', 'pack_variant' => "$required|string|min:1|max:180",
            'pack_units' => 'sometimes|nullable|integer|min:1|max:4294967295', 'tracking_mode' => "$required|in:batch,untracked",
            'expiry_required' => "$required|boolean", 'min_remaining_days' => 'sometimes|nullable|integer|min:0|max:4294967295',
            'low_stock_threshold' => 'sometimes|nullable|integer|min:0|max:4294967295', 'near_expiry_days' => 'sometimes|nullable|integer|min:0|max:4294967295'];
        $validated = validator($input, $rules)->validate();
        if (! $create && $validated === []) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }
        if (isset($validated['category_id'])) {
            $validated['category_id'] = $this->id($validated['category_id']);
        }
        if (isset($validated['sku_code'])) {
            $validated['sku_code'] = trim($validated['sku_code']);
            if ($validated['sku_code'] === '') {
                throw ValidationException::withMessages(['sku_code' => [__('api.VALIDATION_ERROR')]]);
            }
        }

        return $validated;
    }

    private function skuState(array $data): void
    {
        if (($data['tracking_mode'] ?? null) === 'untracked'
            && ((bool) ($data['expiry_required'] ?? true) || ($data['min_remaining_days'] ?? null) !== null || ($data['near_expiry_days'] ?? null) !== null)) {
            throw ValidationException::withMessages(['tracking_mode' => [__('api.VALIDATION_ERROR')]]);
        }
    }

    private function parent(?string $parentId, ?string $categoryId = null): void
    {
        if ($parentId === null) {
            return;
        }
        $parentId = $this->id($parentId);
        $chain = [];
        $cursor = $parentId;
        while ($cursor !== null) {
            abort_if($cursor === $categoryId || in_array($cursor, $chain, true), 422);
            $chain[] = $cursor;
            $row = DB::table('categories')->where('id', $cursor)->first();
            abort_unless($row, 422);
            $cursor = $row->parent_id === null ? null : (string) $row->parent_id;
        }
        usort($chain, static fn (string $a, string $b): int => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
        DB::table('categories')->whereIn('id', $chain)->orderBy('id')->lockForUpdate()->get();
    }

    private function categoryExists(string $id): void
    {
        abort_unless(DB::table('categories')->where('id', $id)->lockForUpdate()->exists(), 422);
    }

    private function sku(stdClass|array $row): array
    {
        return ['id' => (string) $row->public_id, 'sku_code' => $row->sku_code, 'category_id' => (string) $row->category_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en, 'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand, 'shade' => $row->shade, 'pack_variant' => $row->pack_variant, 'pack_units' => $row->pack_units === null ? null : (int) $row->pack_units,
            'tracking_mode' => $row->tracking_mode, 'expiry_required' => (bool) $row->expiry_required,
            'min_remaining_days' => $row->min_remaining_days === null ? null : (int) $row->min_remaining_days,
            'low_stock_threshold' => $row->low_stock_threshold === null ? null : (int) $row->low_stock_threshold,
            'near_expiry_days' => $row->near_expiry_days === null ? null : (int) $row->near_expiry_days,
            'publication_status' => $row->publication_status, 'current_price' => $row->current_price === null ? null : (string) $row->current_price,
            'currency' => $row->currency, 'version' => (int) $row->version, 'images' => [], 'documents' => []];
    }

    private function category(stdClass $row): array
    {
        return ['id' => (string) $row->id, 'parent_id' => $row->parent_id === null ? null : (string) $row->parent_id,
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en, 'regulatory_class' => $row->regulatory_class,
            'active' => (bool) $row->active, 'version' => (int) $row->version];
    }

    private function etag(string $type, stdClass $row): string
    {
        $id = $type === 'sku' ? $row->public_id : $row->id;

        return '"'.$type.'-'.$id.'-v'.$row->version.'"';
    }

    private function precondition(Request $request, stdClass $row, string $type): void
    {
        $header = $request->header('If-Match');
        abort_unless(is_string($header), 428);
        abort_if(count($request->headers->all('If-Match')) !== 1
            || ! preg_match('/\A"(?:category-[1-9][0-9]{0,19}|sku-[0-9A-HJKMNP-TV-Z]{26})-v[1-9][0-9]*"\z/', $header), 400);
        abort_unless(hash_equals($this->etag($type, $row), $header), 412);
    }

    private function changes(stdClass $row, array $data): array
    {
        return array_filter($data, static fn ($value, $key): bool => (string) ($row->{$key} ?? '') !== (string) ($value ?? ''), ARRAY_FILTER_USE_BOTH);
    }

    private function audit(Request $request, stdClass $user, string $operation, string $type, string $id, int $version, array $fields): void
    {
        DB::table('audit_events')->insert(['actor_type' => 'admin', 'actor_admin_id' => $user->id, 'subject_type' => $type, 'subject_id' => $id,
            'event_type' => $type === 'category' ? 'catalog.category_changed' : 'catalog.sku_changed',
            'safe_metadata' => json_encode(['outcome' => 'success', 'operation' => $operation, 'version' => $version, 'changed_fields' => array_values($fields)], JSON_THROW_ON_ERROR),
            'occurred_at' => now(), 'created_at' => now(), 'correlation_id' => $request->attributes->get('requestId') ?? (string) Str::uuid()]);
    }

    private function listing($page, callable $projection): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => array_map($projection, $page->items()),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'has_more' => $page->hasMorePages()]])->header('Cache-Control', 'no-store');
    }

    private function resource(array $data, string $etag): JsonResponse
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data])->header('ETag', $etag)->header('Cache-Control', 'no-store');
    }

    private function created(array $data, string $etag, string $location): JsonResponse
    {
        return $this->resource($data, $etag)->setStatusCode(201)->header('Location', $location);
    }

    private function mutationResponse(array $data, int $status, ?string $type, string $id, ?string $location = null): JsonResponse
    {
        $response = response()->json(['status' => true, 'message' => '', 'data' => $data], $status)->header('Cache-Control', 'no-store');
        if ($type === 'category') {
            $row = DB::table('categories')->where('id', $id)->first();
            if ($row) {
                $response->header('ETag', $this->etag($type, $row));
            }
        } elseif ($type === 'sku') {
            $internalId = DB::table('skus')->where('public_id', $data['id'])->value('id');
            $row = $internalId ? DB::table('skus')->where('id', (string) $internalId)->first() : null;
            if ($row) {
                $response->header('ETag', $this->etag($type, $row));
            }
        }
        if ($location) {
            $response->header('Location', $location);
        }

        return $response;
    }

    private function replayResponse(array $receipt, int $status, ?string $type, string $internalId): JsonResponse
    {
        if ($type === 'category') {
            $row = DB::table('categories')->where('id', $internalId)->first();
            abort_unless($row, 404);
            $data = $this->category($row);
            $tag = $this->etag($type, $row);
            $location = '/api/v1/admin/categories/'.$row->id;
        } elseif ($type === 'sku') {
            $row = DB::table('skus')->where('id', $internalId)->first();
            abort_unless($row, 404);
            $data = $this->sku($row);
            $tag = $this->etag($type, $row);
            $location = '/api/v1/admin/skus/'.$row->public_id;
        } else {
            $this->error(409, 'REQUEST_IN_PROGRESS');
        }

        $response = $this->resource($data, $tag)->setStatusCode($status);

        return $status === 201 ? $response->header('Location', $location) : $response;
    }

    private function id(string $id): string
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $id) && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0), 404);

        return $id;
    }

    private function publicSkuId(string $id): string
    {
        abort_unless(preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/', $id), 404);

        return $id;
    }

    private function search($query, ?string $search, array $columns): void
    {
        if ($search === null) {
            return;
        }
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $query->where(function ($nested) use ($columns, $escaped): void {
            foreach ($columns as $column) {
                $nested->orWhere($column, 'like', '%'.$escaped.'%');
            }
        });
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

    private function error(int $status, string $code): never
    {
        throw new HttpResponseException(response()->json(['status' => false, 'message' => __('api.'.$code), 'code' => $code, 'data' => null], $status)->header('Cache-Control', 'no-store'));
    }
}
