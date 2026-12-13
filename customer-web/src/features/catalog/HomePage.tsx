import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import {
  catalogApi,
  type Category,
  type Product,
  type ProductQuery,
  type StorefrontText,
} from "./catalogApi";
import {
  availability,
  cartAction,
  packLabel,
  priceLabel,
} from "./presentation";

/**
 * The front page: what the shop is, the two ways in, and the catalogue itself.
 *
 * The band carries the two routes a buyer actually takes. One is the grid below and
 * the specialities; the other is a code off the box, which is how a clinic that has
 * ordered before buys. Everything a promise would be (delivery window, minimum order,
 * exchange) is deliberately absent here: those are the owner's words and none of them
 * exists as stored text yet.
 */
const QUICK_ROWS = 3;

type Row = { code: string; quantity: string };

type RowState = {
  status: "idle" | "adding" | "added" | "missing" | "unavailable" | "failed";
};

export function HomePage({
  onAddToCart,
}: {
  onAddToCart: (skuId: string, quantity: number) => Promise<unknown>;
}) {
  const { t, i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";

  const [text, setText] = useState<StorefrontText | null>(null);
  const [categories, setCategories] = useState<Category[] | null>(null);
  const [products, setProducts] = useState<Product[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [rows, setRows] = useState<Row[]>(
    Array.from({ length: QUICK_ROWS }, () => ({ code: "", quantity: "1" })),
  );
  const [rowState, setRowState] = useState<RowState[]>(
    Array.from({ length: QUICK_ROWS }, () => ({ status: "idle" as const })),
  );
  const [cardState, setCardState] = useState<
    Record<string, "adding" | "added" | "failed">
  >({});

  useEffect(() => {
    const controller = new AbortController();
    const query: ProductQuery = { per_page: 12, sort_by: "id" };

    Promise.all([
      catalogApi.categories(1, controller.signal),
      catalogApi.products(query, controller.signal),
      // The words are the owner's, written in the admin. A failed read leaves the
      // built-in copy in place rather than an empty hero.
      catalogApi
        .storefrontText(ar ? "ar" : "en", controller.signal)
        .catch(() => null),
    ])
      .then(([categoryResult, productResult, textResult]) => {
        setCategories(categoryResult.body.data);
        setProducts(productResult.body.data);
        if (textResult !== null) setText(textResult.body.data);
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setError(t("The shop could not be loaded.", "تعذر تحميل المتجر."));
        }
      });

    return () => controller.abort();
  }, [ar, t]);

  const setRow = (index: number, next: Partial<Row>) => {
    setRows((current) =>
      current.map((row, at) => (at === index ? { ...row, ...next } : row)),
    );
    setRowState((current) =>
      current.map((state, at) =>
        at === index ? { status: "idle" as const } : state,
      ),
    );
  };

  const mark = (index: number, status: RowState["status"]) => {
    setRowState((current) =>
      current.map((state, at) => (at === index ? { status } : state)),
    );
  };

  /**
   * A code has to match a SKU exactly. The endpoint's search also matches names and
   * brands, so a row that only checked "the search returned something" would add a
   * glove because the buyer typed the word for one.
   */
  const addByCode = useCallback(
    async (index: number) => {
      const code = rows[index].code.trim();
      if (code === "") return;
      mark(index, "adding");
      try {
        // F02-API-002's `code` matches sku_code exactly and case-insensitively in
        // SQL, so the row that comes back is the row he typed, and `total` says
        // whether anything matched at all.
        const result = await catalogApi.skus({ code });
        const match = result.body.data[0];
        if (match === undefined || result.body.pagination.total === 0) {
          mark(index, "missing");
          return;
        }
        // The code was found, so "no such item" is the wrong sentence and so is
        // "could not be checked". Whether it can go in the cart is the cart's own
        // rule, and it says why in words this row reuses rather than re-invents.
        if (cartAction(match).kind === "blocked") {
          mark(index, "unavailable");
          return;
        }
        // The quantity he typed is the point of the row; dropping it would add one
        // box and leave the promise above the rows untrue.
        const quantity = Number.parseInt(rows[index].quantity, 10);
        await onAddToCart(
          match.id,
          Number.isFinite(quantity) && quantity > 0 ? quantity : 1,
        );
        mark(index, "added");
      } catch {
        mark(index, "failed");
      }
    },
    [onAddToCart, rows],
  );

  /**
   * A card adds only where there is nothing left to choose: one variant.
   *
   * The grid row carries `variant_count` but no sku id, so the id comes from the
   * detail read this click makes. A product with several variants keeps the link to
   * its own page, because the card cannot pick a size for the buyer.
   */
  const addCard = useCallback(
    async (productId: string) => {
      setCardState((current) => ({ ...current, [productId]: "adding" }));
      try {
        const detail = await catalogApi.product(productId);
        const only = detail.body.data.variants[0];
        if (only === undefined) {
          setCardState((current) => ({ ...current, [productId]: "failed" }));
          return;
        }
        await onAddToCart(only.id, 1);
        setCardState((current) => ({ ...current, [productId]: "added" }));
      } catch {
        setCardState((current) => ({ ...current, [productId]: "failed" }));
      }
    },
    [onAddToCart],
  );

  return (
    <StorefrontChrome>
      <section className="shop-hero">
        <div className="shop-hero-copy">
          <p className="page-eyebrow">
            {t("Dental supplies", "مستلزمات طب الأسنان")}
          </p>
          <h1 className="page-title">
            {text?.content.hero.title ??
              t(
                "Everything the clinic uses, by the code and by the box, in one order",
                "كل ما تحتاجه العيادة، بالكود وبالعبوة، في طلب واحد",
              )}
          </h1>
          <p className="page-description">
            {text?.content.hero.subtitle ??
              t(
                "Order by the code off the box or browse the catalogue. Prices are per pack.",
                "اطلب بالكود أو من الكتالوج. الأسعار للعبوة.",
              )}
          </p>
          <a className="button-primary shop-hero-action" href="#catalogue">
            {text?.content.hero.cta_label ??
              t("Browse the catalogue", "تصفّح المتجر")}
          </a>
        </div>

        <div className="shop-quick">
          <h2 className="shop-quick-title">
            {t("Order by code", "اطلب بالكود")}
          </h2>
          <p className="shop-quick-note">
            {t(
              "The code and the quantity, as they are on the box.",
              "كود الصنف والكمية كما هما على العبوة.",
            )}
          </p>
          {rows.map((row, index) => (
            <form
              className="shop-quick-row"
              key={index}
              onSubmit={(event) => {
                event.preventDefault();
                void addByCode(index);
              }}
            >
              <input
                className="field-control"
                aria-label={t("Item code", "كود الصنف")}
                value={row.code}
                onChange={(event) =>
                  setRow(index, { code: event.target.value })
                }
                dir="ltr"
              />
              <input
                className="field-control"
                aria-label={t("Quantity", "الكمية")}
                value={row.quantity}
                inputMode="numeric"
                onChange={(event) =>
                  setRow(index, { quantity: event.target.value })
                }
              />
              <button
                className="button-secondary"
                type="submit"
                disabled={rowState[index].status === "adding"}
              >
                {t("Add", "أضف")}
              </button>
              {rowState[index].status === "missing" && (
                <p className="shop-quick-error" role="alert">
                  {t("No item has that code.", "لا يوجد صنف بهذا الكود.")}
                </p>
              )}
              {rowState[index].status === "unavailable" && (
                <p className="shop-quick-error" role="alert">
                  {/* The catalogue only carries rows the shop can sell, so the one
                      reachable reason a found code is blocked is that it is sold out. */}
                  {t("That code is out of stock.", "هذا الكود غير متوفر.")}
                </p>
              )}
              {rowState[index].status === "failed" && (
                <p className="shop-quick-error" role="alert">
                  {t(
                    "That code could not be checked.",
                    "تعذر التحقق من الكود.",
                  )}
                </p>
              )}
              {rowState[index].status === "added" && (
                <p className="shop-quick-added" role="status">
                  {t("Added to the cart.", "تمت الإضافة إلى السلة.")}
                </p>
              )}
            </form>
          ))}
        </div>
      </section>

      {categories !== null && categories.length > 0 && (
        <section
          className="shop-strip"
          aria-label={t("Specialities", "التخصصات")}
        >
          <ul className="shop-spec-list">
            {categories.map((row) => (
              <li key={row.id}>
                <Link to={`/catalogue?category_id=${row.id}`}>
                  <span className="shop-spec-name">
                    {ar ? row.name_ar : row.name_en}
                  </span>
                  <span className="shop-spec-go" aria-hidden="true">
                    ←
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      <section className="shop-results" id="catalogue">
        <div className="shop-results-head">
          <h2 className="page-title">{t("The catalogue", "الكتالوج")}</h2>
          <Link to="/catalogue">
            {t("Filters and sorting", "التصفية والترتيب")}
          </Link>
        </div>

        {error !== null && <p className="shop-empty">{error}</p>}
        {error === null && products === null && (
          <p className="shop-empty">{t("Loading…", "جارٍ التحميل…")}</p>
        )}

        {products !== null && products.length === 0 && (
          <p className="shop-empty">
            {t("Nothing is published yet.", "لا توجد أصناف منشورة بعد.")}
          </p>
        )}

        {products !== null && products.length > 0 && (
          <ul className="shop-grid">
            {products.map((row) => {
              const stock = availability(row);
              const action = cartAction(row);
              const packs = [
                ...new Set(
                  row.pack_variants
                    .map((pack) => packLabel(pack, ar))
                    .filter((label): label is string => label !== null),
                ),
              ];
              const packLine =
                packs.length === 0
                  ? null
                  : row.variant_count === 1
                    ? packs[0]
                    : packs.join(" · ");
              return (
                <li key={row.id} className="shop-card">
                  {row.images.length > 0 && (
                    <img
                      className="shop-card-image"
                      src={row.images[0].url}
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
                  <h3>
                    <Link to={`/product/${row.id}`}>
                      {ar ? row.name_ar : row.name_en}
                    </Link>
                  </h3>
                  {packLine !== null && (
                    <p className="shop-card-pack">{packLine}</p>
                  )}
                  <p className="shop-card-price">
                    {priceLabel(row.price_from, row.price_to, ar)}
                  </p>
                  {row.variant_count === 1 && action.kind === "blocked" ? (
                    <button
                      className="button-secondary shop-card-action"
                      type="button"
                      disabled
                    >
                      {/* The badge above already says which kind of blocked this is,
                          and the words are the cart's own, so the two cannot drift. */}
                      {t(action.label[0], action.label[1])}
                    </button>
                  ) : row.variant_count === 1 ? (
                    <button
                      className="button-primary shop-card-action"
                      type="button"
                      disabled={cardState[row.id] === "adding"}
                      onClick={() => void addCard(row.id)}
                    >
                      {cardState[row.id] === "adding"
                        ? t("Adding…", "جارٍ الإضافة…")
                        : cardState[row.id] === "added"
                          ? t("Added", "تمت الإضافة")
                          : cardState[row.id] === "failed"
                            ? t("Try again", "تعذر، حاول ثانية")
                            : t(action.label[0], action.label[1])}
                    </button>
                  ) : (
                    <Link
                      className="button-primary shop-card-action"
                      to={`/product/${row.id}`}
                    >
                      {/* One product, several variants: the card cannot pick a size,
                          so it says what it does instead of promising an add. */}
                      {ar ? "اختر المقاس أو اللون" : "Choose the options"}
                    </Link>
                  )}
                </li>
              );
            })}
          </ul>
        )}
      </section>
    </StorefrontChrome>
  );
}
