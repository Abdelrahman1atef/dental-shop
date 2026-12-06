<?php

namespace App\Identity\Customer;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class CustomerIdentityResponse
{
    public static function success(Request $request, mixed $data, int $status = 200, array $headers = []): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => __('api.SUCCESS'),
            'data' => $data,
        ], $status, $headers)->header('X-Request-ID', $request->attributes->get('requestId') ?? (string) Str::uuid());
    }

    public static function fail(Request $request, int $status, string $code, array $errors = [], array $headers = []): never
    {
        $body = [
            'status' => false,
            'message' => __("api.$code"),
            'code' => $code,
            'data' => null,
        ];
        if ($errors !== []) {
            $body['errors'] = (object) $errors;
        }

        throw new HttpResponseException(response()->json($body, $status, $headers)
            ->header('X-Request-ID', $request->attributes->get('requestId') ?? (string) Str::uuid()));
    }
}
