<?php

namespace App\Catalog;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use App\Pricing\ReceiptCostBasis;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class DraftCatalogController
{
    private const CATEGORY_FIELDS = ['parent_id', 'name_ar', 'name_en', 'regulatory_class', 'active'];

    private const SKU_FIELDS = ['sku_code', 'category_id', 'product_group_id', 'name_ar', 'name_en', 'description_ar', 'description_en', 'brand', 'shade', 'pack_variant', 'pack_units', 'tracking_mode', 'expiry_required', 'min_remaining_days', 'low_stock_threshold', 'near_expiry_days', 'option_values'];

    private const OPTION_VALUE_FIELDS = ['option_code', 'option_name_ar', 'option_name_en', 'value_ar', 'value_en', 'sort_order'];

    public function __construct(private readonly AdminIdentity $identity, private readonly SkuOptionValues $optionStore, private readonly SupplierIntake $intake = new SupplierIntake) {}

    public function categories(Request $request): Response
    {
        return $this->read($request, 'F02-API-007', function () use ($request): Response {
            $filters = $this->query($request, ['parent_id', 'active', 'search', 'sort_by', 'sort_direction', 'page', 'per_page']);
            $query = DB::table('categories');
            if (isset($filters['parent_id'])) {
                $query->where('parent_id', $filters['parent_id']);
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
        });
    }

    public function categoryDetail(Request $request, string $id): Response
    {
        return $this->read($request, 'F02-API-008', function () use ($request, $id): Response {
            abort_if($request->query->all() !== [], 400);
            $row = DB::table('categories')->where('id', $this->id($id))->lockForUpdate()->first();
            abort_unless($row, 404);

            return $this->resource($this->category($row), $this->etag('category', $row));
        });
    }

    public function createCategory(Request $request): Response
    {
        return $this->command($request, 'F02-API-009', function (stdClass $user, array $input) use ($request): Response {
            $data = $this->validateCategory($input, true);
            $this->parent($data['parent_id'] ?? null);
            $now = now();
            DB::table('categories')->insert([
                'parent_id' => $data['parent_id'] ?? null, 'name_ar' => $data['name_ar'], 'name_en' => $data['name_en'],
                'regulatory_class' => $data['regulatory_class'] ?? null, 'active' => false, 'version' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $id = $this->lastUnsignedInsertId();
            $row = DB::table('categories')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 500);
            $this->audit($request, $user, 'F02-API-009', 'category', $id, null, 1, ['parent_id', 'name_ar', 'name_en', 'regulatory_class']);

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
                $this->audit($request, $user, 'F02-API-010', 'category', $id, (int) $row->version, (int) $data['version'], array_keys($changes));
                $row = DB::table('categories')->where('id', $id)->lockForUpdate()->first();
            }

            return $this->resource($this->category($row), $this->etag('category', $row));
        }, 'category');
    }

    public function skus(Request $request): Response
    {
        return $this->read($request, 'F02-API-011', function (stdClass $user) use ($request): Response {
            $includeMedia = $this->identity->currentOwnerPermission($user, 'F02-API-026');
            $includeEvidence = $this->identity->currentOwnerPermission($user, 'F14-API-023');
            $filters = $this->query($request, ['category_id', 'product_group_id', 'publication_status', 'search', 'sort_by', 'sort_direction', 'page', 'per_page']);
            $query = DB::table('skus');
            if (isset($filters['category_id'])) {
                $query->where('category_id', $filters['category_id']);
            }
            // DR-F02-GROUP-FILTER-001: a filter on this list is a new way to ask for rows, not a new way to see
            // them. It narrows the rows this operation already lists under the caller's grant, and it is applied
            // before the projection, so the media and evidence gates below are untouched by it.
            if (isset($filters['product_group_id'])) {
                $query->where('product_group_id', $filters['product_group_id']);
            }
            if (isset($filters['publication_status'])) {
                $query->where('publication_status', $filters['publication_status']);
            }
            $this->search($query, $filters['search'] ?? null, ['sku_code', 'name_ar', 'name_en']);
            $sort = $filters['sort_by'] ?? 'id';
            $direction = $filters['sort_direction'] ?? 'desc';
            $page = $query->orderBy($sort, $direction)->orderBy('id', $direction)
                ->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));

            $projections = $this->skuProjections($page->items(), $includeMedia, $includeEvidence);
            $page->setCollection(collect($projections));

            return $this->listing($page, fn (array $row): array => $row);
        });
    }

    public function skuDetail(Request $request, string $id): Response
    {
        return $this->read($request, 'F02-API-012', function (stdClass $user) use ($request, $id): Response {
            $includeMedia = $this->identity->currentOwnerPermission($user, 'F02-API-026');
            $includeEvidence = $this->identity->currentOwnerPermission($user, 'F14-API-023');
            abort_if($request->query->all() !== [], 400);
            $publicId = $this->publicSkuId($id);
            $row = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
            abort_unless($row, 404);

            $data = $this->sku($row, $includeMedia, $includeEvidence);
            if ($this->identity->currentOwnerPermission($user, 'PERM-F02-CATALOG-PRICE')
                && $this->identity->currentOwnerPermission($user, 'F02-API-031')) {
                $data['cost_basis'] = ReceiptCostBasis::forSku($row, $data['current_price']);
            }

            return $this->resource($data, $this->etag('sku', $row));
        });
    }

    public function supplierAccounts(Request $request): Response
    {
        return $this->read($request, 'PERM-21', function () use ($request): Response {
            $filters = $this->query($request, ['page']);
            $page = DB::table('supplier_accounts')->orderByDesc('id')->paginate(20, ['id', 'name', 'revoked_at'], 'page', (int) ($filters['page'] ?? 1));

            return $this->listing($page, SupplierIntake::account(...));
        });
    }

    public function submissions(Request $request): Response
    {
        return $this->read($request, 'F02-API-013', function () use ($request): Response {
            $filters = $this->query($request, ['page']);
            $page = DB::table('supplier_submissions as s')->join('supplier_accounts as a', 'a.id', '=', 's.supplier_id')
                ->where('s.status', 'pending')->orderBy('s.id')->paginate(20, ['s.*', 'a.name as supplier'], 'page', (int) ($filters['page'] ?? 1));

            return $this->listing($page, SupplierIntake::inbox(...));
        });
    }

    public function issueSupplier(Request $request): Response
    {
        return $this->command($request, 'supplier.issue', function (stdClass $user, array $input) use ($request): Response {
            abort_if(array_diff_key($input, ['name' => true, 'key_digest' => true]), 422);
            $data = validator($input, ['name' => 'required|string|max:120', 'key_digest' => 'required|string|regex:/\A[0-9a-f]{64}\z/'])->validate();
            $name = trim($data['name']);
            $prior = DB::table('supplier_accounts')->where('key_digest', $data['key_digest'])->lockForUpdate()->first();
            if ($prior) {
                abort_unless($name === $prior->name && $prior->revoked_at === null, 409);
                $id = (string) $prior->id;
            } else {
                DB::table('supplier_accounts')->insert(['name' => $name, 'key_digest' => $data['key_digest'], 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
                $id = $this->lastUnsignedInsertId();
                $this->audit($request, $user, 'supplier.issue', 'supplier_account', $id, null, 1, ['name']);
            }

            return $this->mutationResponse(['id' => $id], 201, null, $id);
        }, 'supplier_account');
    }

    public function revokeSupplier(Request $request, string $id): Response
    {
        return $this->command($request, 'supplier.revoke', function (stdClass $user, array $input) use ($request, $id): Response {
            abort_if($input !== [], 422);
            $row = DB::table('supplier_accounts')->where('id', $this->id($id))->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($row->revoked_at === null) {
                DB::table('supplier_accounts')->where('id', $id)->update(['revoked_at' => now(), 'updated_at' => now()]);
                $this->audit($request, $user, 'supplier.revoke', 'supplier_account', $id, 1, 2, ['revoked_at']);
            }

            return $this->mutationResponse(['id' => $id], 200, null, $id);
        }, 'supplier_account');
    }

    public function decline(Request $request, string $id): Response
    {
        return $this->command($request, 'supplier.decline', function (stdClass $user, array $input) use ($request, $id): Response {
            abort_if($input !== [], 422);
            if ($this->intake->review($this->id($id), $user, null)) {
                $this->audit($request, $user, 'supplier.decline', 'supplier_submission', $id, 1, 2, ['status']);
            }

            return $this->mutationResponse(['id' => $id], 200, null, $id);
        }, 'supplier_submission');
    }

    public function createSku(Request $request): Response
    {
        return $this->command($request, 'F02-API-013', function (stdClass $user, array $input) use ($request): Response {
            $data = $this->validateSku($input, true);
            $submission = $data['supplier_submission_id'] ?? null;
            unset($data['supplier_submission_id']);
            $this->skuState($data);
            $this->categoryExists($data['category_id']);
            $this->productGroupExists($data['product_group_id'] ?? null);
            $options = $data['option_values'] ?? null;
            unset($data['option_values']);
            if (DB::table('skus')->where('sku_code', $data['sku_code'])->lockForUpdate()->exists()) {
                $this->error(409, 'DUPLICATE_REFERENCE');
            }
            $now = now();
            $publicId = (string) Str::ulid();
            try {
                DB::table('skus')->insert($data + [
                    'public_id' => $publicId, 'publication_status' => 'draft', 'current_price' => null, 'currency' => 'EGP',
                    'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } catch (QueryException $exception) {
                $this->throwIfSkuCodeConflict($exception);
                throw $exception;
            }
            $row = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
            $id = (string) $row->id;
            if ($options !== null) {
                $this->optionStore->replace($id, $options, $now);
            }
            $audited = array_keys($data);
            if ($options !== null) {
                $audited[] = 'option_values';
            }
            if ($submission !== null) {
                $this->intake->review($submission, $user, $id);
                $this->audit($request, $user, 'supplier.accept', 'supplier_submission', $submission, 1, 2, ['status', 'sku_id'], ['sku_id' => $id]);
            }
            $this->audit($request, $user, 'F02-API-013', 'sku', $id, null, 1, $audited);

            return $this->created($this->sku($row,
                $this->identity->currentOwnerPermission($user, 'F02-API-026'),
                $this->identity->currentOwnerPermission($user, 'F14-API-023')),
                $this->etag('sku', $row), "/api/v1/admin/skus/$publicId");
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
            if ($row->publication_status !== 'draft') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $data = $this->validateSku($input, false);
            $options = $data['option_values'] ?? null;
            unset($data['option_values']);
            $merged = array_merge((array) $row, $data);
            $this->skuState($merged);
            $this->categoryExists($merged['category_id']);
            $this->productGroupExists($merged['product_group_id'] ?? null);
            if (isset($data['sku_code']) && DB::table('skus')->where('sku_code', $data['sku_code'])
                ->where('id', '<>', $id)->lockForUpdate()->exists()) {
                $this->error(409, 'DUPLICATE_REFERENCE');
            }
            $changes = $this->changes($row, $data);
            if ($options !== null && $this->normaliseOptionValues($options) !== $this->normaliseOptionValues($this->optionStore->stored($id))) {
                $changes['option_values'] = $options;
            }
            if ($changes !== []) {
                $data['version'] = (int) $row->version + 1;
                $data['updated_at'] = now();
                try {
                    DB::table('skus')->where('id', $id)->update($data);
                } catch (QueryException $exception) {
                    $this->throwIfSkuCodeConflict($exception);
                    throw $exception;
                }
                if (array_key_exists('option_values', $changes)) {
                    $this->optionStore->replace($id, $options ?? [], now());
                }
                $this->audit($request, $user, 'F02-API-014', 'sku', $id, (int) $row->version, (int) $data['version'], array_keys($changes));
                $row = DB::table('skus')->where('id', $id)->lockForUpdate()->first();
            }

            return $this->resource($this->sku($row,
                $this->identity->currentOwnerPermission($user, 'F02-API-026'),
                $this->identity->currentOwnerPermission($user, 'F14-API-023')),
                $this->etag('sku', $row));
        }, 'sku');
    }

    /**
     * F02-API-015: the draft is ready to be judged.
     *
     * Nothing becomes visible here. The transition exists because S02 declares publish as
     * review -> published, and because it keeps a half-finished draft one deliberate step away
     * from the storefront instead of one click.
     *
     * S02 also makes review conditional on required source evidence and configured tracking. Tracking
     * is structural rather than waived: tracking_mode is a required column, so every SKU carries one.
     * Source evidence has no operation that records it, and the owner waived it on the same decision
     * that waived publish's gates (DR-F02-PUBLISH-001 carries that waiver), so review asks for a
     * draft, an approved price and the owner's own authority and nothing else.
     */
    public function submitReview(Request $request, string $id): Response
    {
        return $this->command($request, 'F02-API-015', function (stdClass $user, array $input) use ($request, $id): Response {
            $row = $this->lockedSku($id);
            $this->precondition($request, $row, 'sku');
            if ($row->publication_status !== 'draft') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $this->priceApproved($row);
            $row = $this->publishState($request, $user, $row, 'review', 'F02-API-015', []);

            return $this->resource($this->sku($row,
                $this->identity->currentOwnerPermission($user, 'F02-API-026'),
                $this->identity->currentOwnerPermission($user, 'F14-API-023')),
                $this->etag('sku', $row));
        }, 'sku');
    }

    /**
     * F02-API-016: review -> published, the operation that puts a product in front of a buyer.
     *
     * The condition is an approved price, at least one image and the owner's own authority, which is the
     * account that holds this code. S02 also names legal/QC document approval and DG-06 eligibility; the
     * operations that would satisfy them do not exist, and the owner waived them (DR-F02-PUBLISH-001
     * carries the waiver in his words), so the audit row records who published, when and why and says
     * nothing about gates that were never assessed.
     */
    public function publish(Request $request, string $id): Response
    {
        return $this->command($request, 'F02-API-016', function (stdClass $user, array $input) use ($request, $id): Response {
            $row = $this->lockedSku($id);
            $this->precondition($request, $row, 'sku');
            if ($row->publication_status !== 'review') {
                $this->error(409, 'INVALID_STATE_TRANSITION');
            }
            $this->priceApproved($row);
            $images = DB::table('sku_media')->where('sku_id', (string) $row->id)->whereNull('unlinked_at')->count();
            if ($images === 0) {
                $this->error(409, 'IMAGE_REQUIRED');
            }
            $row = $this->publishState($request, $user, $row, 'published', 'F02-API-016', [
                'reason' => $input['reason'],
                'evidence_id' => $input['evidence_id'] ?? null,
            ]);

            return $this->resource($this->sku($row,
                $this->identity->currentOwnerPermission($user, 'F02-API-026'),
                $this->identity->currentOwnerPermission($user, 'F14-API-023')),
                $this->etag('sku', $row));
        }, 'sku');
    }

    private function lockedSku(string $id): stdClass
    {
        $publicId = $this->publicSkuId($id);
        $row = DB::table('skus')->where('public_id', $publicId)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    /** S02 makes an approved price a condition of both publishing steps. */
    private function priceApproved(stdClass $row): void
    {
        if ($row->current_price === null) {
            $this->error(409, 'PRICE_NOT_APPROVED');
        }
    }

    /** @param array<string,mixed> $metadata */
    private function publishState(Request $request, stdClass $user, stdClass $row, string $to, string $operation,
        array $metadata): stdClass
    {
        DB::table('skus')->where('id', (string) $row->id)->update(['publication_status' => $to,
            'version' => (int) $row->version + 1, 'updated_at' => now()]);
        $this->audit($request, $user, $operation, 'sku', (string) $row->id, (int) $row->version,
            (int) $row->version + 1, ['publication_status'], $metadata);

        return DB::table('skus')->where('id', (string) $row->id)->lockForUpdate()->first();
    }

    /** @return array{} */
    private function validateEmptyDecision(array $input): array
    {
        if ($input !== []) {
            $this->validationError(['body' => [__('api.VALIDATION_ERROR')]]);
        }

        return [];
    }

    /** @return array{reason:string,evidence_id:?string} */
    private function validateDecision(array $input): array
    {
        $keys = array_keys($input);
        sort($keys);
        if (! in_array($keys, [['reason'], ['evidence_id', 'reason']], true)
            || ! is_string($input['reason']) || trim($input['reason']) === '' || mb_strlen($input['reason']) > 500) {
            $this->validationError(['reason' => [__('api.VALIDATION_ERROR')]]);
        }
        $evidenceId = null;
        if (array_key_exists('evidence_id', $input)) {
            if (! is_string($input['evidence_id']) || ! preg_match('/\A[1-9][0-9]{0,19}\z/', $input['evidence_id'])) {
                $this->validationError(['evidence_id' => [__('api.VALIDATION_ERROR')]]);
            }
            $evidenceId = $input['evidence_id'];
        }

        return ['reason' => trim($input['reason']), 'evidence_id' => $evidenceId];
    }

    private function read(Request $request, string $operation, callable $effect): Response
    {
        $this->identity->ensureReachable();
        $this->origin($request, false);
        abort_if($request->getContent() !== '' || $request->headers->has('Authorization'), 400);

        return DB::transaction(function () use ($request, $operation, $effect): Response {
            $observedSession = $this->identity->session($request);
            abort_unless($observedSession, 401);
            $user = $this->identity->lockedCurrentUser($observedSession);
            abort_unless($user, 401);
            $session = $this->identity->session($request, true);
            abort_unless($session && (string) $session->admin_user_id === (string) $user->id
                && (string) $session->auth_version === (string) $user->auth_version, 401);
            $this->permission($user, $session, $operation, false);
            DB::table('admin_sessions')->where('handle_hash', $session->handle_hash)->whereNull('revoked_at')->update(['last_activity_at' => now()]);

            return $effect($user);
        }, 1);
    }

    private function command(Request $request, string $operation, callable $effect, string $resultType, int $status = 200): Response
    {
        $this->identity->ensureReachable();
        $input = $this->body($request);
        $idempotent = in_array($operation, ['F02-API-009', 'F02-API-013', 'F02-API-015', 'F02-API-016'], true);
        $key = $request->header('Idempotency-Key');
        if ($idempotent) {
            abort_unless(count($request->headers->all('Idempotency-Key')) === 1 && is_string($key)
                && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $key), 400);
            $key = strtolower($key);
        } else {
            abort_if($request->headers->has('Idempotency-Key'), 400);
        }
        // 009 and 013 create, so a tag would be meaningless; 015 and 016 are I and V together and
        // carry both the key and the tag.
        if (in_array($operation, ['F02-API-009', 'F02-API-013'], true)) {
            abort_if($request->headers->has('If-Match'), 400);
        }
        $etag = $request->header('If-Match');
        $rateRecorded = false;

        return DB::transaction(function () use ($request, $operation, $effect, $resultType, $input, $key, $etag, $idempotent, &$rateRecorded): Response {
            $observedSession = $this->identity->session($request);
            abort_unless($observedSession, 401);
            $user = $this->identity->lockedCurrentUser($observedSession);
            abort_unless($user, 401);
            $session = $this->identity->session($request, true);
            abort_unless($session && (string) $session->admin_user_id === (string) $user->id
                && (string) $session->auth_version === (string) $user->auth_version, 401);
            $this->identity->csrf($request, $session);
            $this->permission($user, $session, $operation, true);
            $rateKey = bin2hex($this->identity->digest('catalog-sensitive-rate-limit', (string) $request->ip().'|'.$user->id));
            if (RateLimiter::tooManyAttempts($rateKey, 20)) {
                abort(429, '', ['Retry-After' => (string) RateLimiter::availableIn($rateKey)]);
            }
            if (! $rateRecorded) {
                RateLimiter::hit($rateKey, 60);
                $rateRecorded = true;
            }
            $input = $this->normalizeInput($operation, $input);
            $hash = hash('sha256', $this->canonical([$input, $request->path(), $etag]));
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

                return $this->replayResponse($result, (int) $receipt->response_status, $receipt->result_type,
                    (string) $receipt->result_id, $user);
            }
            DB::table('idempotency_records')->insert([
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
            DB::table('idempotency_records')->where('actor_scope', $scope)->where('operation', $operation)->where('request_key', $key)->update([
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
        $permission = match ($operation) {
            'supplier.issue','supplier.revoke' => 'PERM-21',
            'supplier.decline' => 'F02-API-013',
            default => $operation,
        };
        abort_unless($this->identity->currentOwnerPermission($user, $permission), 403);
        if (! $this->identity->proof($session, $write ? 'fresh' : 'mfa')) {
            $this->identity->mfaRequired();
        }
    }

    private function origin(Request $request, bool $write): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
        if ($write) {
            abort_unless($origin === config('admin_identity.origin'), 419);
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

    private function normalizeInput(string $operation, array $input): array
    {
        return match ($operation) {
            'F02-API-009' => $this->validateCategory($input, true),
            'F02-API-010' => $this->validateCategory($input, false),
            'F02-API-013' => $this->validateSku($input, true),
            'F02-API-014' => $this->validateSku($input, false),
            'F02-API-015' => $this->validateEmptyDecision($input),
            'F02-API-016' => $this->validateDecision($input),
            default => $input,
        };
    }

    private function inputId(mixed $value, string $field): string
    {
        if (! is_string($value) || ! preg_match('/\A[1-9][0-9]{0,19}\z/', $value)
            || (strlen($value) === 20 && strcmp($value, '18446744073709551615') > 0)) {
            $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
        }

        return $value;
    }

    private function lastUnsignedInsertId(): string
    {
        return (string) DB::scalar('SELECT CAST(LAST_INSERT_ID() AS CHAR)');
    }

    private function rejectDuplicateQueryKeys(Request $request): void
    {
        $query = (string) $request->server->get('QUERY_STRING', '');
        $seen = [];
        foreach (explode('&', $query) as $part) {
            if ($part === '') {
                continue;
            }
            [$name] = array_pad(explode('=', $part, 2), 2, '');
            $name = urldecode(str_replace('+', ' ', $name));
            if (isset($seen[$name])) {
                $this->validationError([$name => [__('api.VALIDATION_ERROR')]]);
            }
            $seen[$name] = true;
        }
    }

    private function validationError(array $errors): never
    {
        throw ValidationException::withMessages($errors);
    }

    private function throwIfSkuCodeConflict(QueryException $exception): void
    {
        $driverCode = $exception->errorInfo[1] ?? null;
        $detail = (string) ($exception->errorInfo[2] ?? '');
        if ($driverCode === 1062 && str_contains($detail, 'skus_code_unique')) {
            $this->error(409, 'DUPLICATE_REFERENCE');
        }
    }

    private function query(Request $request, array $allowed): array
    {
        $this->rejectDuplicateQueryKeys($request);
        $data = $request->query->all();
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            $this->validationError(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        $rules = ['active' => 'sometimes|in:true,false', 'publication_status' => 'sometimes|in:draft,review,published,disabled',
            'search' => 'sometimes|string|min:1|max:100', 'sort_by' => 'sometimes|string', 'sort_direction' => 'sometimes|in:asc,desc'];
        $validated = validator($data, array_intersect_key($rules, array_flip($allowed)))->validate();
        foreach (['parent_id', 'category_id', 'product_group_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $validated[$field] = $this->inputId($data[$field], $field);
            }
        }
        if (isset($validated['search'])) {
            $validated['search'] = trim($validated['search']);
            if ($validated['search'] === '' || mb_strlen($validated['search']) > 100) {
                $this->validationError(['search' => [__('api.VALIDATION_ERROR')]]);
            }
        }
        foreach (['page' => 2147483647, 'per_page' => 100] as $field => $maximum) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            if (! is_string($data[$field]) || ! preg_match('/\A[0-9]+\z/', $data[$field])
                || strlen(ltrim($data[$field], '0')) > strlen((string) $maximum)
                || (int) $data[$field] < 1 || (int) $data[$field] > $maximum) {
                $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
            }
            $validated[$field] = (int) $data[$field];
        }
        $sorts = in_array('parent_id', $allowed, true) ? ['id', 'name_ar', 'name_en'] : ['id', 'sku_code', 'name_ar'];
        if (isset($validated['sort_by']) && ! in_array($validated['sort_by'], $sorts, true)) {
            $this->validationError(['sort_by' => [__('api.VALIDATION_ERROR')]]);
        }

        return $validated;
    }

    private function validateCategory(array $input, bool $create): array
    {
        $allowed = $create ? ['parent_id', 'name_ar', 'name_en', 'regulatory_class'] : self::CATEGORY_FIELDS;
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            $this->validationError(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        foreach (['name_ar', 'name_en'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
                if ($input[$field] === '') {
                    $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
                }
            }
        }
        if (array_key_exists('parent_id', $input) && $input['parent_id'] !== null) {
            $input['parent_id'] = $this->inputId($input['parent_id'], 'parent_id');
        }
        foreach (['name_ar', 'name_en', 'regulatory_class'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null && ! is_string($input[$field])) {
                $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        if (array_key_exists('parent_id', $input) && $input['parent_id'] !== null && ! is_string($input['parent_id'])) {
            $this->validationError(['parent_id' => [__('api.VALIDATION_ERROR')]]);
        }
        if (array_key_exists('active', $input) && ! is_bool($input['active'])) {
            $this->validationError(['active' => [__('api.VALIDATION_ERROR')]]);
        }
        $rules = ['parent_id' => 'sometimes|nullable|string|regex:/\A[1-9][0-9]{0,19}\z/',
            'name_ar' => ($create ? 'required' : 'sometimes').'|string|min:1|max:180', 'name_en' => ($create ? 'required' : 'sometimes').'|string|min:1|max:180',
            'regulatory_class' => 'sometimes|nullable|string|max:80', 'active' => 'sometimes|boolean'];
        $validated = validator($input, $rules)->validate();
        if (! $create && $validated === []) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }

        return $validated;
    }

    private function validateSku(array $input, bool $create): array
    {
        $unknown = array_diff(array_keys($input), self::SKU_FIELDS, $create ? ['supplier_submission_id'] : []);
        if ($create && array_key_exists('supplier_submission_id', $input)) {
            $input['supplier_submission_id'] = $this->inputId($input['supplier_submission_id'], 'supplier_submission_id');
        }
        if ($unknown !== []) {
            $this->validationError(array_fill_keys($unknown, [__('api.VALIDATION_ERROR')]));
        }
        foreach (['sku_code', 'name_ar', 'name_en', 'pack_variant'] as $field) {
            if (array_key_exists($field, $input) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
                if ($input[$field] === '') {
                    $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
                }
            }
        }
        foreach (['description_ar', 'description_en', 'brand', 'shade'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null && ! is_string($input[$field])) {
                $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        if (array_key_exists('category_id', $input)) {
            $input['category_id'] = $this->inputId($input['category_id'], 'category_id');
        }
        if (array_key_exists('product_group_id', $input) && $input['product_group_id'] !== null) {
            $input['product_group_id'] = $this->inputId($input['product_group_id'], 'product_group_id');
        }
        if (array_key_exists('option_values', $input)) {
            $input['option_values'] = $this->optionValues($input['option_values']);
        }
        foreach (['pack_units', 'min_remaining_days', 'low_stock_threshold', 'near_expiry_days'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null && ! is_int($input[$field])) {
                $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        foreach (['tracking_mode'] as $field) {
            if (array_key_exists($field, $input) && ! is_string($input[$field])) {
                $this->validationError([$field => [__('api.VALIDATION_ERROR')]]);
            }
        }
        if (array_key_exists('expiry_required', $input) && ! is_bool($input['expiry_required'])) {
            $this->validationError(['expiry_required' => [__('api.VALIDATION_ERROR')]]);
        }
        $required = $create ? 'required' : 'sometimes';
        $rules = ['sku_code' => "$required|string|min:1|max:80", 'category_id' => "$required|string|regex:/\\A[1-9][0-9]{0,19}\\z/",
            'name_ar' => "$required|string|min:1|max:255", 'name_en' => "$required|string|min:1|max:255",
            'description_ar' => 'sometimes|nullable|string|max:4000', 'description_en' => 'sometimes|nullable|string|max:4000',
            'brand' => 'sometimes|nullable|string|max:120', 'shade' => 'sometimes|nullable|string|max:80', 'pack_variant' => "$required|string|min:1|max:180",
            'pack_units' => 'sometimes|nullable|integer|min:1|max:4294967295', 'tracking_mode' => "$required|in:batch,untracked",
            'expiry_required' => "$required|boolean", 'min_remaining_days' => 'sometimes|nullable|integer|min:0|max:4294967295',
            'low_stock_threshold' => 'sometimes|nullable|integer|min:0|max:4294967295', 'near_expiry_days' => 'sometimes|nullable|integer|min:0|max:4294967295',
            'product_group_id' => 'sometimes|nullable|string|regex:/\A[1-9][0-9]{0,19}\z/', 'option_values' => 'sometimes|array|max:20',
            'option_values.*.option_code' => 'required|string|min:1|max:40', 'option_values.*.option_name_ar' => 'required|string|min:1|max:80',
            'option_values.*.option_name_en' => 'required|string|min:1|max:80', 'option_values.*.value_ar' => 'required|string|min:1|max:80',
            'option_values.*.value_en' => 'required|string|min:1|max:80', 'option_values.*.sort_order' => 'sometimes|integer|min:0|max:4294967295'];
        $validated = validator($input, $rules)->validate();
        if (! $create && $validated === []) {
            throw ValidationException::withMessages(['request' => [__('api.VALIDATION_ERROR')]]);
        }
        if ($create && isset($input['supplier_submission_id'])) {
            $validated['supplier_submission_id'] = $input['supplier_submission_id'];
        }
        if (array_key_exists('option_values', $validated)) {
            $validated['option_values'] = $this->normaliseOptionValues($validated['option_values']);
        }

        return $validated;
    }

    /**
     * One row per axis: the approved row refuses a second row for the same
     * option_code, and sku_option_values enforces it with a unique key.
     *
     * @return list<array<string,mixed>>
     */
    private function optionValues(mixed $input): array
    {
        if (is_array($input) === false || array_is_list($input) === false) {
            $this->validationError(['option_values' => [__('api.VALIDATION_ERROR')]]);
        }
        $seen = [];
        foreach ($input as $option) {
            if (is_array($option) === false || array_diff(array_keys($option), self::OPTION_VALUE_FIELDS) !== []) {
                $this->validationError(['option_values' => [__('api.VALIDATION_ERROR')]]);
            }
            $code = $option['option_code'] ?? null;
            if (is_string($code) === false || isset($seen[$code])) {
                $this->validationError(['option_values' => [__('api.VALIDATION_ERROR')]]);
            }
            $seen[$code] = true;
        }

        return $input;
    }

    /**
     * A fixed key order and an integer sort_order, so a PATCH that repeats the
     * stored values compares equal to what is stored and does not bump the version.
     */
    private function normaliseOptionValues(array $options): array
    {
        $normalised = [];
        foreach ($options as $option) {
            $normalised[] = ['option_code' => (string) $option['option_code'],
                'option_name_ar' => (string) $option['option_name_ar'], 'option_name_en' => (string) $option['option_name_en'],
                'value_ar' => (string) $option['value_ar'], 'value_en' => (string) $option['value_en'],
                'sort_order' => (int) ($option['sort_order'] ?? 0)];
        }
        // The same axes in a different order are the same axes: order canonically
        // so a reordered payload compares equal to what is stored and the version
        // only moves on a real change. sort_order first, then the axis code.
        usort($normalised, static fn (array $left, array $right): int => [$left['sort_order'], $left['option_code']]
            <=> [$right['sort_order'], $right['option_code']]);

        return $normalised;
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
        $chain = [];
        $parents = [];
        $cursor = $parentId;
        while ($cursor !== null) {
            if ($cursor === $categoryId || in_array($cursor, $chain, true)) {
                $this->validationError(['parent_id' => [__('api.VALIDATION_ERROR')]]);
            }
            $chain[] = $cursor;
            $row = DB::table('categories')->where('id', $cursor)->lockForUpdate()->first();
            if (! $row) {
                $this->validationError(['parent_id' => [__('api.VALIDATION_ERROR')]]);
            }
            $parents[(string) $row->id] = $row->parent_id === null ? null : (string) $row->parent_id;
            $cursor = $row->parent_id === null ? null : (string) $row->parent_id;
        }
        // The owner lock serializes catalog hierarchy writes. Reacquire the
        // discovered path in stable order and validate the locked current path.
        usort($chain, static fn (string $a, string $b): int => strlen($a) <=> strlen($b) ?: strcmp($a, $b));
        $locked = DB::table('categories')->whereIn('id', $chain)->orderBy('id')->lockForUpdate()->get();
        $current = $parentId;
        $seen = [];
        while ($current !== null) {
            if ($current === $categoryId || isset($seen[$current])) {
                $this->validationError(['parent_id' => [__('api.VALIDATION_ERROR')]]);
            }
            $seen[$current] = true;
            $row = $locked->firstWhere('id', $current);
            if (! $row || ! array_key_exists($current, $parents)
                || ($row->parent_id === null ? null : (string) $row->parent_id) !== $parents[$current]) {
                $this->validationError(['parent_id' => [__('api.VALIDATION_ERROR')]]);
            }
            $current = $row->parent_id === null ? null : (string) $row->parent_id;
        }
    }

    private function productGroupExists(?string $id): void
    {
        if ($id !== null && DB::table('products')->where('id', $id)->lockForUpdate()->exists() === false) {
            $this->validationError(['product_group_id' => [__('api.VALIDATION_ERROR')]]);
        }
    }

    private function categoryExists(string $id): void
    {
        if (! DB::table('categories')->where('id', $id)->lockForUpdate()->exists()) {
            $this->validationError(['category_id' => [__('api.VALIDATION_ERROR')]]);
        }
    }

    private function skuProjections(array $rows, bool $includeMedia, bool $includeEvidence): array
    {
        $internalIds = array_map(static fn (stdClass $row): string => (string) $row->id, $rows);
        $imageCounts = $includeMedia ? DB::table('sku_media')->select('sku_id', DB::raw('COUNT(*) AS child_count'))
            ->whereIn('sku_id', $internalIds)->whereNull('unlinked_at')->groupBy('sku_id')->get()->keyBy('sku_id') : collect();
        $documentCounts = $includeEvidence ? DB::table('product_documents as pd')->join('document_evidence as de', 'de.id', '=', 'pd.document_id')
            ->select('pd.sku_id', DB::raw('COUNT(*) AS child_count'))->whereIn('pd.sku_id', $internalIds)
            ->where('de.document_type', AdminIdentity::CATALOG_EVIDENCE)->groupBy('pd.sku_id')->get()->keyBy('sku_id') : collect();
        foreach ($rows as $row) {
            abort_if((int) ($imageCounts->get((string) $row->id)->child_count ?? 0) > 20
                || (int) ($documentCounts->get((string) $row->id)->child_count ?? 0) > 20, 503);
        }
        $images = $includeMedia ? DB::table('sku_media')->whereIn('sku_id', $internalIds)->whereNull('unlinked_at')
            ->orderBy('sku_id')->orderBy('sort_order')->orderBy('id')->get()->groupBy('sku_id') : collect();
        $documents = $includeEvidence ? DB::table('product_documents as pd')->join('document_evidence as de', 'de.id', '=', 'pd.document_id')
            ->whereIn('pd.sku_id', $internalIds)->where('de.document_type', AdminIdentity::CATALOG_EVIDENCE)->orderBy('pd.sku_id')->orderBy('pd.id')->get([
                'pd.sku_id', 'pd.id', 'pd.document_id', 'pd.approval_state', 'pd.reviewed_at',
            ])->groupBy('sku_id') : collect();
        $options = DB::table('sku_option_values')->whereIn('sku_id', $internalIds)
            ->orderBy('sku_id')->orderBy('sort_order')->orderBy('option_code')->orderBy('id')->get()->groupBy('sku_id');
        foreach ($rows as $row) {
            abort_if($options->get((string) $row->id, collect())->count() > 20, 503);
        }

        return array_map(fn (stdClass $row): array => $this->sku($row, $includeMedia, $includeEvidence,
            $images->get((string) $row->id, collect())->all(), $documents->get((string) $row->id, collect())->all(),
            $options->get((string) $row->id, collect())->all()), $rows);
    }

    private function sku(stdClass|array $row, bool $includeMedia = false, bool $includeEvidence = false,
        ?array $projectedImages = null, ?array $projectedDocuments = null, ?array $projectedOptions = null): array
    {
        if (is_array($row)) {
            $row = (object) $row;
        }
        $internalId = (string) $row->id;
        $publicId = (string) $row->public_id;
        $images = $projectedImages === null
            ? ($includeMedia ? DB::table('sku_media')->where('sku_id', $internalId)->whereNull('unlinked_at')
                ->orderBy('sort_order')->orderBy('id')->limit(21)->get() : collect())
            : collect($projectedImages);
        $documents = $projectedDocuments === null
            ? ($includeEvidence ? DB::table('product_documents as pd')->join('document_evidence as de', 'de.id', '=', 'pd.document_id')
                ->where('pd.sku_id', $internalId)->where('de.document_type', AdminIdentity::CATALOG_EVIDENCE)->orderBy('pd.id')->limit(21)->get([
                    'pd.id', 'pd.document_id', 'pd.approval_state', 'pd.reviewed_at',
                ]) : collect())
            : collect($projectedDocuments);
        abort_if($images->count() > 20 || $documents->count() > 20, 503);
        $options = $projectedOptions === null ? $this->optionStore->stored($internalId) : $projectedOptions;
        // The same bound the media rows carry, for the same reason: a SKU whose axes
        // a direct write pushed past 20 is a data fault, and serving it quietly would
        // hide it.
        abort_if(count($options) > 20, 503);

        return ['id' => (string) $row->public_id, 'sku_code' => $row->sku_code, 'category_id' => (string) $row->category_id,
            'product_group_id' => $row->product_group_id === null ? null : (string) $row->product_group_id,
            'option_values' => $this->optionProjection($options),
            'name_ar' => $row->name_ar, 'name_en' => $row->name_en, 'description_ar' => $row->description_ar, 'description_en' => $row->description_en,
            'brand' => $row->brand, 'shade' => $row->shade, 'pack_variant' => $row->pack_variant, 'pack_units' => $row->pack_units === null ? null : (int) $row->pack_units,
            'tracking_mode' => $row->tracking_mode, 'expiry_required' => (bool) $row->expiry_required,
            'min_remaining_days' => $row->min_remaining_days === null ? null : (int) $row->min_remaining_days,
            'low_stock_threshold' => $row->low_stock_threshold === null ? null : (int) $row->low_stock_threshold,
            'near_expiry_days' => $row->near_expiry_days === null ? null : (int) $row->near_expiry_days,
            'publication_status' => $row->publication_status, 'current_price' => $row->current_price === null ? null : (string) $row->current_price,
            'compare_at_price' => $row->compare_at_price,
            'currency' => $row->currency, 'version' => (int) $row->version,
            'images' => $images->map(fn (stdClass $media): array => ['id' => (string) $media->id,
                'alt_ar' => $media->alt_ar, 'alt_en' => $media->alt_en, 'sort_order' => (int) $media->sort_order,
                'url' => '/api/v1/admin/skus/'.$publicId.'/media/'.$media->id.'/preview'])->all(),
            'documents' => $documents->map(fn (stdClass $document): array => ['id' => (string) $document->id,
                'sku_id' => $publicId, 'document_id' => (string) $document->document_id,
                'approval_state' => $document->approval_state, 'reviewed_at' => $document->reviewed_at === null
                    ? null : Carbon::parse($document->reviewed_at)->toISOString()])->all()];
    }

    /** The axes as the response carries them, one row per option_code. */
    private function optionProjection(array $options): array
    {
        $projected = [];
        foreach ($options as $option) {
            $row = is_array($option) ? $option : (array) $option;
            $projected[] = ['option_code' => (string) $row['option_code'],
                'option_name_ar' => (string) $row['option_name_ar'], 'option_name_en' => (string) $row['option_name_en'],
                'value_ar' => (string) $row['value_ar'], 'value_en' => (string) $row['value_en'],
                'sort_order' => (int) $row['sort_order']];
        }

        return $projected;
    }

    private function category(stdClass $row): array
    {
        return CategoryProjection::detail($row);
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
        $changes = [];
        foreach ($data as $key => $value) {
            $current = $row->{$key};
            if (in_array($key, ['active', 'expiry_required'], true)) {
                $same = (bool) $current === $value;
            } elseif (in_array($key, ['parent_id', 'category_id', 'pack_units', 'min_remaining_days', 'low_stock_threshold', 'near_expiry_days'], true)) {
                $same = $current === null ? $value === null : $value !== null && (string) $current === (string) $value;
            } else {
                $same = $current === $value;
            }
            if (! $same) {
                $changes[$key] = $value;
            }
        }

        return $changes;
    }

    /** @param array<string,mixed> $extra */
    private function audit(Request $request, stdClass $user, string $operation, string $type, string $id, ?int $beforeVersion, int $afterVersion, array $fields, array $extra = []): void
    {
        $event = match ($operation) {
            'supplier.issue','supplier.revoke','supplier.decline','supplier.accept' => $operation,
            'F02-API-009' => 'catalog.category_created',
            'F02-API-010' => 'catalog.category_updated',
            'F02-API-013' => 'catalog.sku_created',
            'F02-API-014' => 'catalog.sku_updated',
            'F02-API-015' => 'catalog.sku_submitted',
            'F02-API-016' => 'catalog.sku_published',
            default => throw new \LogicException('Unmapped catalog audit operation.'),
        };
        DB::table('audit_events')->insert(['actor_type' => 'admin', 'actor_admin_id' => $user->id, 'subject_type' => $type, 'subject_id' => $id,
            'event_type' => $event,
            'safe_metadata' => json_encode(['outcome' => 'success', 'operation' => $operation, 'before_version' => $beforeVersion,
                'after_version' => $afterVersion, 'changed_fields' => array_values($fields)] + $extra, JSON_THROW_ON_ERROR),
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

    private function replayResponse(array $receipt, int $status, ?string $type, string $internalId, stdClass $user): JsonResponse
    {
        if ($type === 'category') {
            $row = DB::table('categories')->where('id', $internalId)->lockForUpdate()->first();
            abort_unless($row, 404);
            $data = $this->category($row);
            $tag = $this->etag($type, $row);
            $location = '/api/v1/admin/categories/'.$row->id;
        } elseif ($type === 'sku') {
            $row = DB::table('skus')->where('id', $internalId)->lockForUpdate()->first();
            abort_unless($row, 404);
            $data = $this->sku($row,
                $this->identity->currentOwnerPermission($user, 'F02-API-026'),
                $this->identity->currentOwnerPermission($user, 'F14-API-023'));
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
