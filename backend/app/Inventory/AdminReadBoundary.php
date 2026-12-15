<?php

namespace App\Inventory;

use App\Identity\ProvidesAdminIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared request/response boundary for the admin read endpoints: strict query
 * allowlists, decimal public IDs, the read-only header contract and the S02
 * success and pagination envelopes.
 */
trait AdminReadBoundary
{
    use ProvidesAdminIdentity;

    private function filters(Request $request, array $allowed, array $enum = []): array
    {
        $input = $request->query->all();
        abort_if(array_diff(array_keys($input), $allowed) !== [], 400);
        foreach ($enum as $key => $values) {
            if (isset($input[$key])) {
                abort_unless(is_string($input[$key]) && in_array($input[$key], $values, true), 422);
            }
        }
        foreach (['from', 'to'] as $key) {
            if (isset($input[$key])) {
                abort_unless(is_string($input[$key]) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $input[$key])
                    && checkdate((int) substr($input[$key], 5, 2), (int) substr($input[$key], 8, 2),
                        (int) substr($input[$key], 0, 4)), 422);
            }
        }
        if (isset($input['count_line_id'])) {
            $input['count_line_id'] = $this->decimalId((string) $input['count_line_id']);
        }
        $input['page'] = $this->positiveInt($input['page'] ?? '1', 2147483647);
        $input['per_page'] = $this->positiveInt($input['per_page'] ?? '20', 100);
        $direction = $input['sort_direction'] ?? 'desc';
        abort_unless(in_array($direction, ['asc', 'desc'], true), 422);
        $input['sort_direction'] = $direction;

        return $input;
    }

    private function positiveInt(mixed $value, int $max): int
    {
        abort_unless((is_string($value) || is_int($value)) && preg_match('/\A[1-9]\d*\z/', (string) $value)
            && strlen((string) $value) <= 10 && (int) $value <= $max, 422);

        return (int) $value;
    }

    private function decimalId(string $id): string
    {
        abort_unless(preg_match('/\A[1-9]\d{0,19}\z/', $id)
            && (strlen($id) < 20 || strcmp($id, '18446744073709551615') <= 0), 404);

        return $id;
    }

    private function readBoundary(Request $request): void
    {
        abort_if($request->headers->has('Authorization'), 401);
        abort_if($request->getContent() !== '' || $request->headers->has('Idempotency-Key') || $request->headers->has('If-Match'), 400);
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403);
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('admin_identity.origin'), 419);
    }

    private function noQuery(Request $request): void
    {
        abort_unless($request->query->all() === [], 400);
    }

    private function success(array $data): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data]);
    }

    private function successList(array $data, object $page): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $data,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'last_page' => max(1, $page->lastPage()), 'total' => $page->total(),
                'has_more' => $page->currentPage() < $page->lastPage()]]);
    }

    private function utc(?string $value): ?string
    {
        return $value === null ? null : Carbon::parse($value, 'UTC')->format('Y-m-d\TH:i:s.u\Z');
    }
}
