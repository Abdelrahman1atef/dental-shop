import { PublicMetadata } from "@/core/ui/PublicMetadata";
import { useCallback, useEffect, useMemo, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link, useSearchParams } from "react-router";
import { ApiError } from "@/core/api/client";
import type { Pagination } from "@/core/api/client";
import { catalogApi, type Category, type Product } from "./catalogApi";
import {
  availability,
  cartAction,
  packLabel,
  priceParts,
  priceRange,
} from "./presentation";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import { CARD_FOOTER_ACTION_SHAPES } from "./cardFooter";

/**
 * The catalogue (F02-API-027), the first thing a visitor sees.
 *
 * The order of the page follows the reference sites rather than a generic shop: a
 * hero band that says what this is, then the specialities a dental buyer shops by,
 * then the brands he recognises, then the grid with its filters in a rail beside it.
 * Every answer on a card is one the API derived: the price range over the purchasable
 * variants, the stock state and the eligibility. Nothing here adds the variants up
 * again, so a card and the product page can never disagree.
 */
// The grid's action is the labelled-navigation shape from the footer contract, not the row's
// compact add: the click opens the product instead of adding to the cart.
const OPTIONS_SHAPE = CARD_FOOTER_ACTION_SHAPES[1];

export function CatalogPage() {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [categories, setCategories] = useState<Category[]>([]);
  const [railTruncated, setRailTruncated] = useState(false);
  const [products, setProducts] = useState<Product[] | null>(null);
  const [pagination, setPagination] = useState<Pagination | null>(null);
  const [error, setError] = useState<string | null>(null);

  // The category lives in the URL: a filtered view is something he can send to a
  // colleague, and the speciality links on the home page are exactly that URL.
  const [params, setParams] = useSearchParams();
  const category = params.get("category_id") ?? "";
  const search = params.get("search") ?? "";
  const inStock = params.get("in_stock") === "1";
  const requestedSort = params.get("sort_by");
  const sort =
    requestedSort === "name_ar" || requestedSort === "price_from"
      ? requestedSort
      : "name_en";
  const requestedPage = Number(params.get("page"));
  const page =
    Number.isSafeInteger(requestedPage) && requestedPage > 0
      ? requestedPage
      : 1;
  const requestedSize = params.get("per_page");
  const perPage =
    requestedSize === "24" || requestedSize === "48"
      ? Number(requestedSize)
      : 12;
  const [retry, setRetry] = useState(0);
  const [railFailed, setRailFailed] = useState(false);
  function update(key: string, value: string) {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key !== "page") next.delete("page");
    setParams(next, { replace: key !== "page" });
  }

  // The speciality strip is the whole tree, not the first hundred: the endpoint pages
  // at 100, so the pages are followed until the last one. The bound is there so a
  // broken answer cannot spin: past it the strip says what it is showing.
  useEffect(() => {
    const controller = new AbortController();
    void (async () => {
      const rows: Category[] = [];
      try {
        for (let page = 1; page <= 5; page += 1) {
          const result = await catalogApi.categories(page, controller.signal);
          if (controller.signal.aborted) return;
          rows.push(...result.body.data);
          if (!result.body.pagination.has_more) break;
          if (page === 5) setRailTruncated(true);
        }
        setCategories(rows);
      } catch {
        if (!controller.signal.aborted) {
          setCategories(rows);
          setRailFailed(true);
        }
      }
    })();
    return () => controller.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    setError(null);
    catalogApi
      .products(
        {
          category_id: category === "" ? undefined : category,
          search,
          in_stock: inStock ? true : undefined,
          sort_by: sort,
          page,
          per_page: perPage,
        },
        controller.signal,
      )
      .then((result) => {
        if (controller.signal.aborted) return;
        setProducts(result.body.data);
        setPagination(result.body.pagination);
      })
      .catch((failure) => {
        if (
          controller.signal.aborted ||
          (failure instanceof ApiError && failure.kind === "cancelled")
        ) {
          return;
        }
        setProducts([]);
        setPagination(null);
        setError(t("The catalogue could not be loaded.", "تعذر تحميل المتجر."));
      });
    return () => controller.abort();
  }, [category, search, inStock, sort, page, perPage, t, retry]);

  /**
   * The brands on this page, in the order the rows carry them.
   *
   * There is no brand filter on the endpoint, only `search`, so a brand chip asks the
   * search for the brand by name. That is a real filter rather than a chip that only
   * looks pressable.
   *
   * What it lists is the brands of the results in view, not everything the shop
   * carries: the catalogue has no endpoint that answers "which brands exist", and
   * inventing one from a single page would be a different lie. When that endpoint
   * lands, this reads it instead.
   */
  const brands = useMemo(() => {
    const seen = new Set<string>();
    for (const row of products ?? []) {
      if (row.brand !== null && row.brand.trim() !== "") seen.add(row.brand);
    }
    return [...seen];
  }, [products]);

  return (
    <StorefrontChrome>
      <PublicMetadata
        arabic={ar}
        title={ar ? "المتجر" : "Catalogue"}
        description={
          ar
            ? "تصفح مستلزمات الأسنان حسب التخصص."
            : "Browse dental supplies by speciality."
        }
        path="/catalogue"
      />
      <div className="wrap">
        <section className="shop-hero">
          <div className="shop-hero-copy">
            <h1 className="page-title">
              {t("Dental supplies", "مستلزمات طب الأسنان")}
            </h1>
            <p className="page-description">
              {t(
                "Prices are per pack in Egyptian pounds.",
                "الأسعار للعبوة الواحدة بالجنيه المصري.",
              )}
            </p>
          </div>
          <a className="shop-hero-action" href="#catalogue">
            {t("Browse the catalogue", "تصفّح المتجر")}
          </a>
        </section>

        {/* Two or more, because these tiles are the only category control on the page:
          hiding them would leave a shop with two specialities no way to filter by
          category at all. One speciality is nothing to choose between, so no strip. */}
        {railFailed && (
          <p role="status" className="notice">
            {t(
              "Some specialities could not be loaded.",
              "تعذر تحميل بعض التخصصات.",
            )}
          </p>
        )}
        {categories.length >= 2 && (
          <section
            className="shop-strip"
            aria-label={t("Specialities", "التخصصات")}
          >
            <ul className="shop-strip-list">
              <li>
                <button
                  type="button"
                  className="shop-strip-tile"
                  aria-pressed={category === ""}
                  onClick={() => update("category_id", "")}
                >
                  {t("All products", "كل المنتجات")}
                </button>
              </li>
              {categories.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    className="shop-strip-tile"
                    aria-pressed={category === row.id}
                    onClick={() => update("category_id", row.id)}
                  >
                    {ar ? row.name_ar : row.name_en}
                  </button>
                </li>
              ))}
            </ul>
            {railTruncated && (
              <p className="shop-strip-note">
                {t(
                  "The first 500 specialities are shown.",
                  "تظهر أول 500 فئة.",
                )}
              </p>
            )}
          </section>
        )}

        {brands.length > 0 && (
          <section
            className="shop-strip"
            aria-label={t("Brands in these results", "الماركات في هذه النتائج")}
          >
            <h2 className="shop-strip-title">
              {t("Brands in these results", "الماركات في هذه النتائج")}
            </h2>
            <ul className="shop-strip-list">
              {brands.map((brand) => (
                <li key={brand}>
                  <button
                    type="button"
                    className="shop-strip-tile"
                    aria-pressed={search === brand}
                    onClick={() => update("search", brand)}
                  >
                    {brand}
                  </button>
                </li>
              ))}
            </ul>
          </section>
        )}

        <div className="shop-layout" id="catalogue">
          <aside
            className="shop-rail"
            aria-label={t("Filters", "عوامل التصفية")}
          >
            <h2 className="shop-rail-title">{t("Filters", "عوامل التصفية")}</h2>
            {(category || search || inStock || requestedSort) && (
              <button
                type="button"
                className="btn btn-secondary"
                onClick={() =>
                  setParams(perPage === 12 ? {} : { per_page: String(perPage) })
                }
              >
                {t("Clear filters", "مسح الفلاتر")}
              </button>
            )}
            <label className="shop-field">
              <span>{t("Search", "بحث")}</span>
              <input
                type="search"
                className="field-control"
                value={search}
                placeholder={t(
                  "Product, brand or code",
                  "منتج أو ماركة أو رمز",
                )}
                onChange={(event) => update("search", event.target.value)}
              />
            </label>
            <label className="shop-field">
              <span>{t("Sort", "ترتيب")}</span>
              <select
                className="field-control"
                value={sort}
                onChange={(event) => update("sort_by", event.target.value)}
              >
                <option value="name_en">
                  {t("Name (A–Z)", "الاسم (أ–ي)")}
                </option>
                <option value="name_ar">
                  {t("Name (Arabic)", "الاسم بالعربية")}
                </option>
                <option value="price_from">
                  {t("Price (low to high)", "السعر (الأقل أولًا)")}
                </option>
              </select>
            </label>
            <label className="shop-field">
              <span>{t("Page size", "حجم الصفحة")}</span>
              <select
                className="field-control"
                value={perPage}
                onChange={(event) => update("per_page", event.target.value)}
              >
                <option value={12}>12</option>
                <option value={24}>24</option>
                <option value={48}>48</option>
              </select>
            </label>
            <label className="shop-toggle">
              <input
                type="checkbox"
                checked={inStock}
                onChange={(event) =>
                  update("in_stock", event.target.checked ? "1" : "")
                }
              />
              {t("In stock only", "المتوفر فقط")}
            </label>
          </aside>

          <div className="shop-results">
            {error !== null && (
              <p role="alert" className="notice">
                {error}{" "}
                <button
                  type="button"
                  className="btn btn-secondary"
                  onClick={() => setRetry((value) => value + 1)}
                >
                  {t("Retry", "إعادة المحاولة")}
                </button>
              </p>
            )}
            {products === null && error === null && (
              <p className="shop-empty">{t("Loading…", "جارٍ التحميل…")}</p>
            )}
            {products !== null && products.length === 0 && error === null && (
              <p className="shop-empty">
                {t(
                  "Nothing in the catalogue matches that.",
                  "لا يوجد في المتجر ما يطابق ذلك.",
                )}
              </p>
            )}

            <ul className="grid-4">
              {(products ?? []).map((row) => {
                const action = cartAction(row);
                const stock = availability(row);
                // The badge tone is the design language, the kind is the business state.
                const tone =
                  stock.kind === "available"
                    ? "success"
                    : stock.kind === "out_of_stock"
                      ? "warn"
                      : "danger";
                const price = priceParts(row.price_from, row.price_to);
                const previous = row.compare_at_price
                  ? priceRange(row.compare_at_price, row.compare_at_price)
                  : null;
                // A buyer compares pack against pack before price. One SKU shows its
                // own pack; a group shows the distinct packs it comes in, never one
                // variant's pack as if it spoke for the group.
                const packs = [
                  ...new Set(
                    row.pack_variants
                      .map((pack) => packLabel(pack, ar))
                      .filter((label): label is string => label !== null),
                  ),
                ];
                const cardPack =
                  packs.length === 0
                    ? null
                    : row.variant_count === 1
                      ? packs[0]
                      : packs.join(" · ");
                return (
                  <li key={row.id} className="pcard">
                    <div className="media">
                      {row.images.length > 0 ? (
                        // The card shows the primary image only; the rest belong to the
                        // product page, where they are listed in order.
                        <img src={row.images[0].url} alt="" loading="lazy" />
                      ) : (
                        <span className="shot" aria-hidden="true" />
                      )}
                      <span className="brand">
                        <span className="badge badge-neutral">
                          {row.brand ?? t("Dental supplies", "مستلزمات أسنان")}
                        </span>
                      </span>
                    </div>
                    <div className="body">
                      <span className={`badge badge-${tone} badge-dot`}>
                        {t(stock.label[0], stock.label[1])}
                      </span>
                      <h3 className="nm">
                        <Link to={`/product/${row.id}`}>
                          {ar ? row.name_ar : row.name_en}
                        </Link>
                      </h3>
                      {cardPack !== null && <p className="pack">{cardPack}</p>}
                      <div className="foot">
                        <span className="price">
                          {price.first === null ? (
                            <span className="now" dir="ltr">
                              {t("Price on request", "السعر عند الطلب")}
                            </span>
                          ) : (
                            <>
                              <span className="now" dir="ltr">
                                {price.first}
                              </span>
                              {price.second !== null && (
                                <>
                                  <span className="dash" aria-hidden="true">
                                    –
                                  </span>
                                  <span className="now" dir="ltr">
                                    {price.second}
                                  </span>
                                </>
                              )}
                            </>
                          )}
                          {previous !== null && (
                            <s
                              className="was"
                              dir="ltr"
                              aria-label={t(
                                `Before discount: ${previous}`,
                                `قبل الخصم: ${previous}`,
                              )}
                            >
                              {previous}
                            </s>
                          )}
                          {previous !== null && (
                            <span className="badge badge-danger">
                              {t("Sale", "خصم")}
                            </span>
                          )}
                        </span>
                        {action.kind === "add" ? (
                          <Link
                            className={`btn btn-primary ${OPTIONS_SHAPE}`}
                            to={`/product/${row.id}`}
                            aria-label={t(
                              `Choose options: ${ar ? row.name_ar : row.name_en}`,
                              `اختر المواصفات: ${ar ? row.name_ar : row.name_en}`,
                            )}
                          >
                            {t("Choose options", "اختر المواصفات")}
                          </Link>
                        ) : (
                          <button
                            type="button"
                            className="btn btn-secondary btn-sm"
                            disabled
                          >
                            {t(action.label[0], action.label[1])}
                          </button>
                        )}
                      </div>
                    </div>
                  </li>
                );
              })}
            </ul>

            {pagination !== null && (
              <div className="shop-paging">
                <button
                  type="button"
                  className="button-secondary"
                  disabled={pagination.current_page <= 1}
                  onClick={() => goToPage(pagination.current_page - 1)}
                >
                  {t("Previous", "السابق")}
                </button>
                <p className="shop-paging-status">
                  {t(
                    `Page ${pagination.current_page} of ${pagination.last_page} · ${pagination.total} products`,
                    `صفحة ${pagination.current_page} من ${pagination.last_page} · ${pagination.total} منتج`,
                  )}
                </p>
                <button
                  type="button"
                  className="button-secondary"
                  disabled={!pagination.has_more}
                  onClick={() => goToPage(pagination.current_page + 1)}
                >
                  {t("Next", "التالي")}
                </button>
              </div>
            )}
          </div>
        </div>
      </div>
    </StorefrontChrome>
  );

  function goToPage(next: number) {
    update("page", String(Math.max(1, next)));
  }
}
