import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { ApiError } from "@/core/api/client";
import type { Pagination } from "@/core/api/client";
import { catalogApi, type Category, type Product } from "./catalogApi";
import { availability, cartAction, priceRange } from "./presentation";
import { ShopShell } from "@/core/ui/ShopShell";

/**
 * The catalogue grid (F02-API-027), the first thing a visitor sees.
 *
 * Every answer on a card is one the API derived: the price range over the
 * purchasable variants, the stock state and the eligibility. Nothing here adds
 * the variants up again, so a card and the product page can never disagree.
 */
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

  const [category, setCategory] = useState("");
  const [search, setSearch] = useState("");
  const [inStock, setInStock] = useState(false);
  const [sort, setSort] = useState<"name_ar" | "name_en" | "price_from">(
    "name_en",
  );
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(12);

  // The rail is the whole tree, not the first hundred: the endpoint pages at
  // 100, so the pages are followed until the last one. The bound is there so a
  // broken answer cannot spin: past it the rail says what it is showing.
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
        if (!controller.signal.aborted) setCategories(rows);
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
  }, [category, search, inStock, sort, page, perPage, t]);

  const change = (apply: () => void) => {
    apply();
    setPage(1);
  };

  return (
    <ShopShell>
      <section className="shop-hero">
        <p className="page-eyebrow">
          {t("Dental supplies", "مستلزمات طب الأسنان")}
        </p>
        <h1 className="page-title">
          {t(
            "Everything the clinic uses, in one catalogue",
            "كل ما تحتاجه العيادة في متجر واحد",
          )}
        </h1>
        <p className="page-description">
          {t(
            "Browse without an account. Prices are per pack, in Egyptian pounds.",
            "تصفّح بدون حساب. الأسعار للعبوة الواحدة بالجنيه المصري.",
          )}
        </p>
      </section>

      <div className="shop-layout">
        <aside className="shop-rail" aria-label={t("Categories", "الفئات")}>
          <h2 className="shop-rail-title">{t("Categories", "الفئات")}</h2>
          <ul className="shop-rail-list">
            <li>
              <button
                type="button"
                className="shop-rail-item"
                aria-pressed={category === ""}
                onClick={() => change(() => setCategory(""))}
              >
                {t("All products", "كل المنتجات")}
              </button>
            </li>
            {categories.map((row) => (
              <li key={row.id}>
                <button
                  type="button"
                  className="shop-rail-item"
                  aria-pressed={category === row.id}
                  onClick={() => change(() => setCategory(row.id))}
                >
                  {ar ? row.name_ar : row.name_en}
                </button>
              </li>
            ))}
          </ul>
          {railTruncated && (
            <p className="shop-rail-note">
              {t("The first 500 categories are shown.", "تظهر أول 500 فئة.")}
            </p>
          )}
        </aside>

        <div className="shop-results">
          <div className="shop-controls">
            <label className="shop-field shop-field-search">
              <span>{t("Search", "بحث")}</span>
              <input
                type="search"
                className="field-control"
                value={search}
                placeholder={t(
                  "Product, brand or code",
                  "منتج أو ماركة أو رمز",
                )}
                onChange={(event) =>
                  change(() => setSearch(event.target.value))
                }
              />
            </label>
            <label className="shop-field">
              <span>{t("Sort", "ترتيب")}</span>
              <select
                className="field-control"
                value={sort}
                onChange={(event) =>
                  change(() => setSort(event.target.value as typeof sort))
                }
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
                onChange={(event) =>
                  change(() => setPerPage(Number(event.target.value)))
                }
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
                  change(() => setInStock(event.target.checked))
                }
              />
              {t("In stock only", "المتوفر فقط")}
            </label>
          </div>

          {error !== null && (
            <p role="alert" className="notice">
              {error}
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

          <ul className="shop-grid">
            {(products ?? []).map((row) => {
              const action = cartAction(row);
              const stock = availability(row);
              const price = priceRange(row.price_from, row.price_to);
              return (
                <li key={row.id} className="shop-card">
                  {row.images.length > 0 && (
                    // The card shows the primary image only; the rest belong to
                    // the product page, where they are listed in order.
                    <img
                      className="shop-card-image"
                      src={row.images[0]}
                      alt=""
                      loading="lazy"
                    />
                  )}
                  <div className="shop-card-top">
                    <span className="shop-brand-chip">
                      {row.brand ?? t("Dental supplies", "مستلزمات أسنان")}
                    </span>
                    <span className={`shop-badge shop-badge-${stock.kind}`}>
                      {t(stock.label[0], stock.label[1])}
                    </span>
                  </div>
                  <h3 className="shop-card-name">
                    <Link to={`/product/${row.id}`}>
                      {ar ? row.name_ar : row.name_en}
                    </Link>
                  </h3>
                  <p className="shop-card-meta">
                    {row.variant_count === 1
                      ? t("1 option", "خيار واحد")
                      : t(
                          `${row.variant_count} options`,
                          `${row.variant_count} خيارات`,
                        )}
                  </p>
                  <p className="shop-card-price">
                    <span dir="ltr">
                      {price ?? t("Price on request", "السعر عند الطلب")}
                    </span>
                  </p>
                  {action.kind === "add" ? (
                    <Link
                      className="button-primary shop-card-action"
                      to={`/product/${row.id}`}
                    >
                      {t("Choose options", "اختر المواصفات")}
                    </Link>
                  ) : (
                    <button
                      type="button"
                      className="button-secondary shop-card-action"
                      disabled
                    >
                      {t(action.label[0], action.label[1])}
                    </button>
                  )}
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
                onClick={() => setPage(pagination.current_page - 1)}
              >
                {t("Previous", "السابق")}
              </button>
              <span className="shop-paging-status">
                {t(
                  `Page ${pagination.current_page} of ${pagination.last_page} · ${pagination.total} products`,
                  `صفحة ${pagination.current_page} من ${pagination.last_page} · ${pagination.total} منتج`,
                )}
              </span>
              <button
                type="button"
                className="button-secondary"
                disabled={!pagination.has_more}
                onClick={() => setPage(pagination.current_page + 1)}
              >
                {t("Next", "التالي")}
              </button>
            </div>
          )}
        </div>
      </div>
    </ShopShell>
  );
}
