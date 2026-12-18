<?php

namespace App\Catalog;

use App\Identity\AdminIdentity;
use App\Identity\IdentityInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class SupplierController
{
    public function __invoke(Request $request, SupplierIntake $intake, AdminIdentity $identity): JsonResponse
    {
        $rate = 'supplier-access:'.$request->ip();
        abort_if(RateLimiter::tooManyAttempts($rate, 60), 429);
        RateLimiter::hit($rate, 60);
        $token = $request->bearerToken();
        abort_unless(count($request->headers->all('Authorization')) === 1 && is_string($token)
            && preg_match('/\A[0-9a-f]{64}\z/', $token) && $request->header('Authorization') === 'Bearer '.$token, 401);
        $identity->ensureReachable();
        $digest = hash('sha256', $token);

        return DB::transaction(function () use ($request, $digest, $intake): JsonResponse {
            $supplier = DB::table('supplier_accounts')->where('key_digest', $digest)->whereNull('revoked_at')->lockForUpdate()->first();
            abort_unless($supplier, 401);
            $input = IdentityInput::read($request);
            if ($request->isMethod('POST')) {
                $key = $request->header('Idempotency-Key');
                abort_unless(is_string($key) && Str::isUuid($key, 4) && count($request->headers->all('Idempotency-Key')) === 1, 400);
                $row = $intake->submit($supplier, $input, strtolower($key));

                return response()->json(['status' => true, 'message' => '', 'data' => SupplierIntake::product($row)], 201)->header('Cache-Control', 'no-store');
            }
            abort_if(array_diff_key($input, ['page' => true]), 422);
            $page = validator($input, ['page' => 'sometimes|integer|min:1|max:1000000'])->validate()['page'] ?? 1;
            $rows = DB::table('supplier_submissions')->where('supplier_id', $supplier->id)->orderByDesc('id')->paginate(20, ['*'], 'page', (int) $page);

            return response()->json(['status' => true, 'message' => '', 'data' => array_map(SupplierIntake::product(...), $rows->items()),
                'pagination' => ['current_page' => $rows->currentPage(), 'per_page' => 20, 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'has_more' => $rows->hasMorePages()]])->header('Cache-Control', 'no-store');
        }, 3);
    }
}
