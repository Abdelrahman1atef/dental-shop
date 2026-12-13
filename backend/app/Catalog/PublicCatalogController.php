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
        $query = $this->query($request, ['category_id', 'search', 'in_stock', 'sort_by', 'pack_variant', 'code',
            'page', 'per_page']);
        // Published and priced, which is what the facets count and what a buyer can actually buy: a row with
        // no price is one the shop has not decided to sell yet, and listing it opens a product the buyer
        // cannot put in a cart.
        $rows = DB::table('skus')->where('publication_status', 'published')->whereNotNull('current_price');
        // The pack filter runs in SQL for the same reason the in-stock one does: filtering the page in
        // hand would answer a different question from the one the buyer asked.
        if ($query['pack_variant'] !== null) {
            $rows->where('pack_variant', $query['pack_variant']);
        }
        if ($query['category_id'] !== null) {
            $rows->where('category_id', $this->id($query['category_id']));
        }
        if ($query['search'] !== null) {
            $this->search($rows, $query['search'], ['name_ar', 'name_en', 'brand', 'sku_code']);
        }
        // Quick order asks for a code, not for a page of results. A LIKE over the code column can push the
        // exact match off page one, and the panel that then says "no such item" is wrong about a code that
        // exists. This is an equality, so it uses the column's index; the case-insensitivity a buyer expects
        // comes from the column's collation rather than from a function wrapped around it, which would make
        // the comparison unusable to the index. The test pins the behaviour either way.
        if ($query['code'] !== null) {
            $rows->where('sku_code', $query['code']);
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
        $rows = $page->getCollection();
        $options = PublicCatalogProjection::optionValuesFor($rows->map(
            static fn (object $row): string => (string) $row->id)->all());

        $images = PublicCatalogProjection::imagesFor($rows->map(
            static fn (object $row): string => (string) $row->id)->all());

        return $this->list($rows->map(static fn (object $row): array => PublicCatalogProjection::sku(
            $row, $signedIn, $options[(string) $row->id] ?? [], $images[(string) $row->id] ?? []))->all(), $page);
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

    /** F02-API-027, the browsing grid: one row per product. */
    /**
     * F02-API-030: the counts a listing needs before it can describe itself.
     *
     * Two answers, one call, over one population: a row is counted when it is published and priced, which
     * is the rule the catalogue already uses for `is_purchasable`. Counting everything in the table would
     * promise products the shop cannot sell, and the buyer would find an empty shelf behind the number.
     *
     * `product_count` counts the product groups with at least one such SKU, because the storefront's grid
     * is a grid of products; `sku_count` counts the codes. `packs` carries the pack lines with their code
     * counts, which is the same set the `pack_variant` filter on the listing accepts, so a facet and a
     * filter can never disagree about what exists.
     */
    public function facets(Request $request): Response
    {
        $this->query($request, []);
        $counts = DB::table('skus')
            ->where('publication_status', 'published')->whereNotNull('current_price')
            ->groupBy('category_id')
            // A SKU with no product group is its own product: the storefront has no other way to show it, and
            // `count(distinct ...)` silently drops it, which would count codes the grid cannot reach.
            ->selectRaw('category_id, count(*) as sku_count, '
                .'count(distinct product_group_id) + sum(case when product_group_id is null then 1 else 0 end) '
                .'as product_count')
            ->get()->keyBy(static fn (object $row): string => (string) $row->category_id);

        $categories = DB::table('categories')->where('active', true)->orderBy('id')->get()
            ->map(static function (object $row) use ($counts): array {
                $count = $counts->get((string) $row->id);

                return PublicCatalogProjection::category($row) + [
                    'product_count' => $count === null ? 0 : (int) $count->product_count,
                    'sku_count' => $count === null ? 0 : (int) $count->sku_count,
                ];
            })->all();

        $packs = DB::table('skus')
            ->where('publication_status', 'published')->whereNotNull('current_price')
            ->groupBy('pack_variant')
            ->selectRaw('pack_variant, count(*) as sku_count')
            ->orderByDesc('sku_count')->orderBy('pack_variant')->get()
            ->map(static fn (object $row): array => ['pack_variant' => (string) $row->pack_variant,
                'sku_count' => (int) $row->sku_count])->all();

        return response()->json(['status' => true, 'message' => '',
            'data' => ['categories' => $categories, 'packs' => $packs]], 200)
            ->header('Cache-Control', 'public, max-age=60');
    }

    /**
     * F02-API-029: the photograph of a published SKU, for a visitor with no account.
     *
     * The bytes are the same private objects the admin preview serves. What decides whether a
     * stranger may see them is the rule that decides whether the SKU is visible at all:
     * publication_status is published. A draft, a SKU under review and a disabled SKU answer 404
     * rather than 403, for the same reason the detail route does.
     *
     * The URL is stable for the stored object and its bytes change only when the owner replaces the
     * image, so the response carries a validator and a public cache directive, and a conditional
     * request revalidates instead of downloading the same picture again.
     */
    public function image(Request $request, string $id, string $media): Response
    {
        $this->query($request, []);
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1, 404);
        abort_unless(preg_match('/\A[1-9][0-9]{0,19}\z/', $media) === 1, 404);
        $sku = DB::table('skus')->where('id', $id)->where('publication_status', 'published')->first();
        abort_unless($sku !== null, 404);
        $row = DB::table('sku_media')->where('id', $media)->where('sku_id', (string) $sku->id)
            ->whereNull('unlinked_at')->first();
        abort_unless($row !== null, 404);

        $etag = '"media-'.$row->id.'-'.substr(hash('sha256', (string) $row->storage_key), 0, 16).'"';
        // Symfony recomputes the directive list from what it parses, so the value written here is
        // the value a client receives: `max-age=300, public`, in that order.
        $headers = ['Cache-Control' => 'max-age=300, public', 'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff'];
        if (in_array($etag, $request->getETags(), true)) {
            return response('', 304, $headers);
        }
        [$bytes, $mime] = app(CatalogPrivateStorage::class)->openImage((string) $row->storage_key);

        return response($bytes, 200, $headers + ['Content-Type' => $mime,
            'Content-Length' => (string) strlen($bytes)]);
    }

    public function products(Request $request): Response
    {
        $query = $this->query($request, ['category_id', 'search', 'in_stock', 'sort_by', 'page', 'per_page']);
        $rows = DB::table('products');
        if ($query['category_id'] !== null) {
            $rows->where('category_id', $this->id($query['category_id']));
        }
        if ($query['search'] !== null) {
            $this->search($rows, $query['search'], ['name_ar', 'name_en', 'brand']);
        }
        // A product with no published variant is not on sale, so it is not in
        // the list and not in the total either.
        $rows->whereExists(static function ($exists): void {
            $exists->select(DB::raw(1))->from('skus')
                ->whereColumn('skus.product_group_id', 'products.id')
                ->where('skus.publication_status', 'published')
                ->whereNotNull('skus.current_price');
        });
        if ($query['in_stock'] !== null) {
            PublicCatalogProjection::applyProductsInStock($rows, $this->flag($query['in_stock']));
        }
        $sort = $this->sort($query['sort_by'], ['id', 'name_ar', 'name_en', 'price_from'], 'id');
        if ($sort === 'price_from') {
            // `price_from` is the range over the purchasable variants, so the
            // order has to be the same expression rather than a column. A
            // product with nothing purchasable sorts last, not first.
            $price = PublicCatalogProjection::priceFromSql();
            $rows->orderByRaw('('.$price.') IS NULL')->orderByRaw($price.' ASC');
        } else {
            $rows->orderBy($sort);
        }
        $page = $rows->orderBy('id')->paginate($this->perPage($request), ['*'], 'page', $this->page($request));

        $signedIn = $this->signedIn($request);
        $images = PublicCatalogProjection::productImagesFor($page->getCollection()->map(
            static fn (object $row): string => (string) $row->id)->all());
        $items = [];
        foreach ($page->getCollection() as $product) {
            $items[] = PublicCatalogProjection::product($product, $this->variants((string) $product->id, $signedIn),
                $signedIn, false, $images[(string) $product->id] ?? []);
        }

        return $this->list($items, $page);
    }

    /** F02-API-028, the product page: the product with its variants in one answer. */
    public function product(Request $request, string $id): Response
    {
        $this->query($request, []);
        $product = DB::table('products')->where('id', $this->id($id))->first();
        abort_if($product === null, 404);
        $variants = $this->variants((string) $product->id, $this->signedIn($request));
        // A product whose every variant is unpublished is not on sale, so a
        // visitor gets the same answer as a product that does not exist.
        abort_if($variants === [], 404);

        return response()->json(['status' => true, 'message' => '',
            'data' => PublicCatalogProjection::product($product, $variants, $this->signedIn($request), true,
                PublicCatalogProjection::productImagesFor([(string) $product->id])[(string) $product->id] ?? [])], 200)
            ->header('ETag', '"product-'.(int) $product->version.'-'.substr(hash('sha256', (string) $product->name_en), 0, 8).'"')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * The product's published variants, each projected as a Sku with its option
     * values, in one query for the SKUs and one for their options.
     *
     * @return list<array<string,mixed>>
     */
    private function variants(string $productId, bool $signedIn): array
    {
        $rows = DB::table('skus')->where('product_group_id', $productId)
            ->where('publication_status', 'published')->whereNotNull('current_price')->orderBy('id')->get();
        $ids = $rows->map(static fn (object $row): string => (string) $row->id)->all();
        $options = PublicCatalogProjection::optionValuesFor($ids);
        $images = PublicCatalogProjection::imagesFor($ids);

        return $rows->map(static fn (object $row): array => PublicCatalogProjection::sku(
            $row, $signedIn, $options[(string) $row->id] ?? [], $images[(string) $row->id] ?? []))->all();
    }

    /** @param list<string> $allowed */
    private function query(Request $request, array $allowed): array
    {
        $all = $request->query->all();
        abort_unless(array_diff(array_keys($all), $allowed) === [], 400);
        $out = [];
        foreach (['parent_id', 'category_id', 'search', 'sort_by', 'in_stock', 'pack_variant', 'code'] as $key) {
            $value = $request->query($key);
            abort_if($value !== null && ! is_string($value), 400);
            $out[$key] = $value === null || $value === '' ? null : $value;
        }
        if ($out['search'] !== null) {
            abort_unless(mb_strlen($out['search']) <= 100, 422);
        }
        if ($out['pack_variant'] !== null) {
            abort_unless(mb_strlen($out['pack_variant']) <= 180, 422);
        }
        if ($out['code'] !== null) {
            abort_unless(mb_strlen($out['code']) <= 80, 422);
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
