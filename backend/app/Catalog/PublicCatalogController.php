<?php

namespace App\Catalog;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * F02-API-001/002/003, the catalogue a visitor browses before they have an
 * account.
 *
 * Public by contract (flag P), so no customer session is read here. What is
 * public is a published SKU and an active category, and nothing else: an
 * unpublished SKU answers 404 on its detail rather than 403, because a visitor
 * has no business learning that it exists.
 */
final class PublicCatalogController
{
    // S02 line 16: 1..100 with a default of 20. A caller asking for more than
    // the ceiling is clamped, and the response says what it actually got.
    private const PER_PAGE = 20;

    private const MAX_PER_PAGE = 100;

    public function categories(Request $request): Response
    {
        $query = $this->query($request, ['parent_id', 'search', 'sort_by', 'page', 'per_page']);
        $rows = DB::table('categories')->where('active', true);
        if ($query['parent_id'] !== null) {
            $rows->where('parent_id', $this->id($query['parent_id']));
        }
        if ($query['search'] !== null) {
            $this->search($rows, $query['search'], ['name_ar', 'name_en']);
        }
        $sort = $this->sort($query['sort_by'], ['id', 'name_ar', 'name_en'], 'id');
        $page = $rows->orderBy($sort)->orderBy('id')->paginate($this->perPage($request), ['*'], 'page',
            $this->page($request));

        return $this->list($page->getCollection()->map(
            static fn (object $row): array => PublicCatalogProjection::category($row))->all(), $page);
    }

    public function skus(Request $request): Response
    {
        $query = $this->query($request, ['category_id', 'search', 'in_stock', 'sort_by', 'page', 'per_page']);
        $rows = DB::table('skus')->where('publication_status', 'published');
        if ($query['category_id'] !== null) {
            $rows->where('category_id', $this->id($query['category_id']));
        }
        if ($query['search'] !== null) {
            $this->search($rows, $query['search'], ['name_ar', 'name_en', 'brand', 'sku_code']);
        }
        // The in-stock filter runs in SQL, before the page is cut: filtering the
        // rows already fetched would make `total` and `last_page` describe a
        // different set from the one returned (S02 line 16 wants an exact total).
        if ($query['in_stock'] !== null) {
            PublicCatalogProjection::applyInStock($rows, $this->flag($query['in_stock']));
        }
        $sort = $this->sort($query['sort_by'], ['id', 'name_ar', 'name_en', 'current_price'], 'id');
        $page = $rows->orderBy($sort)->orderBy('id')->paginate($this->perPage($request), ['*'], 'page',
            $this->page($request));

        $signedIn = $this->signedIn($request);

        return $this->list($page->getCollection()->map(
            static fn (object $row): array => PublicCatalogProjection::sku($row, $signedIn))->all(), $page);
    }

    public function sku(Request $request, string $id): Response
    {
        $this->query($request, []);
        $row = DB::table('skus')->where('id', $this->id($id))->where('publication_status', 'published')->first();
        abort_if($row === null, 404);

        return response()->json(['status' => true, 'message' => '',
            'data' => PublicCatalogProjection::sku($row, $this->signedIn($request))], 200)
            ->header('ETag', PublicCatalogProjection::etag($row))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * These routes are public, so they are not behind AuthenticateCustomer and
     * carry no `customerSession` attribute. A buyer who is signed in still gets
     * their own answer here: the session cookie is read when it is present, and
     * a bad or expired one simply means "not signed in" rather than an error,
     * because browsing must never fail because of a stale cookie.
     */
    private function signedIn(Request $request): bool
    {
        $handle = $request->cookie(config('customer_identity.session_cookie'));
        if (! is_string($handle) || preg_match('/\A[a-f0-9]{64}\z/', $handle) !== 1) {
            return false;
        }
        $session = DB::table('customer_web_sessions')->where('handle_hash', hash('sha256', $handle))
            ->whereNull('revoked_at')->first();

        return $session !== null && now()->lessThan($session->expires_at);
    }

    /** @param list<string> $allowed */
    private function query(Request $request, array $allowed): array
    {
        $all = $request->query->all();
        abort_unless(array_diff(array_keys($all), $allowed) === [], 400);
        $out = [];
        foreach (['parent_id', 'category_id', 'search', 'sort_by', 'in_stock'] as $key) {
            $value = $request->query($key);
            abort_if($value !== null && ! is_string($value), 400);
            $out[$key] = $value === null || $value === '' ? null : $value;
        }
        if ($out['search'] !== null) {
            abort_unless(mb_strlen($out['search']) <= 100, 422);
        }

        return $out;
    }

    private function search(object $rows, string $search, array $columns): void
    {
        // A visitor types % or _ as ordinary characters; escaping them keeps a
        // search for "50%" from matching everything.
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $rows->where(function ($query) use ($columns, $escaped): void {
            foreach ($columns as $column) {
                $query->orWhere($column, 'like', '%'.$escaped.'%');
            }
        });
    }

    /** @param list<string> $allowed */
    private function sort(?string $value, array $allowed, string $default): string
    {
        if ($value === null) {
            return $default;
        }
        abort_unless(in_array($value, $allowed, true), 422);

        return $value;
    }

    private function id(string $value): string
    {
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $value) === 1, 422);

        return $value;
    }

    private function flag(string $value): bool
    {
        abort_unless(in_array($value, ['true', 'false', '1', '0'], true), 422);

        return $value === 'true' || $value === '1';
    }

    private function perPage(Request $request): int
    {
        $value = $request->query('per_page');
        if ($value === null) {
            return self::PER_PAGE;
        }
        // The same answer the admin lists give for the same input: a page size
        // above the ceiling is refused rather than quietly reduced, so a caller
        // never pages from a number it did not ask for.
        abort_unless(is_string($value) && preg_match('/\A[1-9][0-9]{0,2}\z/', $value) === 1, 422);
        abort_if((int) $value > self::MAX_PER_PAGE, 422);

        return (int) $value;
    }

    private function page(Request $request): int
    {
        $value = $request->query('page');
        if ($value === null) {
            return 1;
        }
        abort_unless(is_string($value) && preg_match('/\A[1-9][0-9]{0,5}\z/', $value) === 1, 422);

        return (int) $value;
    }

    /** @param list<array<string,mixed>> $items */
    private function list(array $items, object $page): Response
    {
        return response()->json(['status' => true, 'message' => '', 'data' => $items,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'last_page' => max(1, $page->lastPage()), 'total' => $page->total(),
                'has_more' => $page->currentPage() < $page->lastPage()]])
            ->header('Cache-Control', 'no-store');
    }
}
