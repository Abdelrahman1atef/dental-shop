import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import { PopularRow } from "./PopularRow";
import { catalogApi, type Category, type StorefrontText } from "./catalogApi";
import { cartAction } from "./presentation";

/**
 * The front page, to the owner's prototype: the band, the code off the box, the promises he
 * wrote, the specialities with the catalogue's own counts, and the most-ordered row.
 *
 * Nothing here invents a fact. The promises are his stored strip items, the counts are the
 * facets' own numbers, and the row waits for a source rather than presenting the newest items as
 * popularity. A section with nothing true to show is left out rather than filled with a
 * placeholder that reads as content.
 */
const QUICK_ROWS = 3;

/** One icon per position in his strip; a fifth item reuses the first rather than showing nothing. */
const TRUST_ICONS = [
  <svg
    key="pay"
    viewBox="0 0 24 24"
    width="15"
    height="15"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.7"
    aria-hidden="true"
  >
    <ellipse cx="12" cy="7" rx="7" ry="3" />
    <path d="M5 7v5c0 1.7 3.1 3 7 3s7-1.3 7-3V7M5 12v5c0 1.7 3.1 3 7 3s7-1.3 7-3v-5" />
  </svg>,
  <svg
    key="delivery"
    viewBox="0 0 24 24"
    width="15"
    height="15"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.7"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M2 7h11v9H2zM13 10h4l4 3v3h-8" />
    <circle cx="6" cy="18" r="1.6" />
    <circle cx="17" cy="18" r="1.6" />
  </svg>,
  <svg
    key="exchange"
    viewBox="0 0 24 24"
    width="15"
    height="15"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.7"
    strokeLinecap="round"
    aria-hidden="true"
  >
    <path d="M20 11a8 8 0 1 0-2.3 6.4" />
    <path d="M20 5v6h-6" />
  </svg>,
  <svg
    key="minimum"
    viewBox="0 0 24 24"
    width="15"
    height="15"
    fill="none"
    stroke="currentColor"
    strokeWidth="1.7"
    strokeLinejoin="round"
    aria-hidden="true"
  >
    <path d="M12 3 5 6v6c0 4.2 3 7.4 7 9 4-1.6 7-4.8 7-9V6z" />
    <path d="m9 12 2 2 4-4" />
  </svg>,
];

/** The stepper never reaches zero: a row at zero is a row he has to retype. */
const step = (value: string, by: number): string => {
  const current = Number.parseInt(value, 10);
  const next = (Number.isFinite(current) ? current : 1) + by;

  return String(Math.min(999, Math.max(1, next)));
};

type Row = { code: string; quantity: string };

type RowState = {
  status: "idle" | "adding" | "added" | "missing" | "unavailable" | "failed";
};

export function HomePage({
  onAddToCart,
}: {
  onAddToCart: (skuId: string, quantity: number) => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";

  const [text, setText] = useState<StorefrontText | null>(null);
  const [categories, setCategories] = useState<Category[] | null>(null);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [error, setError] = useState<string | null>(null);
  const [rows, setRows] = useState<Row[]>(
    Array.from({ length: QUICK_ROWS }, () => ({ code: "", quantity: "1" })),
  );
  const [rowState, setRowState] = useState<RowState[]>(
    Array.from({ length: QUICK_ROWS }, () => ({ status: "idle" as const })),
  );
  useEffect(() => {
    const controller = new AbortController();

    Promise.all([
      catalogApi.categories(1, controller.signal),
      // The counts are the catalogue's own: a speciality with nothing published says zero rather
      // than disappearing, which is why this is a read and not a length.
      catalogApi.facets(controller.signal).catch(() => null),
      // The words are the owner's, written in the admin. A failed read leaves the built-in copy in
      // place rather than an empty band.
      catalogApi
        .storefrontText(ar ? "ar" : "en", controller.signal)
        .catch(() => null),
    ])
      .then(([categoryResult, facetResult, textResult]) => {
        setCategories(categoryResult.body.data);
        setCounts(
          facetResult === null
            ? {}
            : Object.fromEntries(
                facetResult.body.data.categories.map((row) => [
                  row.id,
                  row.sku_count,
                ]),
              ),
        );
        if (textResult !== null) setText(textResult.body.data);
      })
      .catch(() => {
        if (!controller.signal.aborted) {
          setError(ar ? "تعذر تحميل المتجر." : "The shop could not be loaded.");
        }
      });

    return () => controller.abort();
  }, [ar]);

  // The stored strip items carry no id of their own; the position is the identity, and the strip is
  // replaced wholesale when he edits it, so a position is what is stable across a read.
  const trustItems = (text?.content.trust ?? []).map((item, index) => ({
    ...item,
    id: `${index}:${item.title}`,
  }));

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

  return (
    <StorefrontChrome>
      {/* The band: what the shop is, in his words, and the two ways in. */}
      <section className="home-hero">
        <p className="home-hero-eyebrow">
          {ar ? "مستلزمات طب الأسنان" : "Dental supplies"}
        </p>
        <h1 className="home-hero-title">
          {text?.content.hero.title ??
            (ar
              ? "كل مستلزمات العيادة بالكود وبالبوكس"
              : "Everything the clinic uses, by the code and by the box")}
        </h1>
        <p className="home-hero-lede">
          {text?.content.hero.subtitle ??
            (ar
              ? "اطلب بالكود أو من الكتالوج. الأسعار شاملة الضريبة والتوصيل لكل المحافظات."
              : "Order by the code off the box or browse the catalogue. Prices include tax, and delivery reaches every governorate.")}
        </p>
        <div className="home-hero-actions">
          <a className="home-button" href="#catalogue">
            {text?.content.hero.cta_label ??
              (ar ? "تسوّق الكتالوج" : "Browse the catalogue")}
          </a>
          <a className="home-button home-button-quiet" href="#quick-order">
            {ar ? "اطلب بالكود" : "Order by code"}
          </a>
        </div>
        {/* The promises are the owner's own strip items, not sentences this screen invented: the
            first three of them, in the order he put them in. */}
        {trustItems.length > 0 && (
          <p className="home-hero-meta">
            {trustItems.slice(0, 3).map((item, index) => (
              <span key={item.id}>
                {index > 0 && <span className="home-hero-dot">·</span>}
                {item.title}
              </span>
            ))}
          </p>
        )}
      </section>

      {/* The code off the box: the way a clinic that has ordered before buys. */}
      <section className="home-quick" id="quick-order">
        <div className="home-quick-head">
          <div>
            <h2 className="home-section-title">
              {ar ? "اطلب بالكود" : "Order by code"}
            </h2>
            <p className="home-quick-note">
              {ar
                ? "اكتب كود الصنف والكمية زي ما هي على العلبة."
                : "The code and the quantity, as they are on the box."}
            </p>
          </div>
          <span className="home-pill">{ar ? "أسرع طريقة" : "Fastest way"}</span>
        </div>
        {rows.map((row, index) => (
          <form
            className="home-quick-row"
            key={index}
            onSubmit={(event) => {
              event.preventDefault();
              void addByCode(index);
            }}
          >
            <input
              className="home-field home-field-code"
              aria-label={ar ? "كود الصنف" : "Item code"}
              placeholder={ar ? "كود الصنف" : "Item code"}
              value={row.code}
              onChange={(event) => setRow(index, { code: event.target.value })}
              dir="ltr"
            />
            <div className="home-stepper">
              <button
                type="button"
                aria-label={
                  ar ? `زيادة الصف ${index + 1}` : `More of row ${index + 1}`
                }
                onClick={() =>
                  setRow(index, { quantity: step(row.quantity, 1) })
                }
              >
                +
              </button>
              <span>{row.quantity}</span>
              <button
                type="button"
                aria-label={
                  ar ? `تقليل الصف ${index + 1}` : `Less of row ${index + 1}`
                }
                onClick={() =>
                  setRow(index, { quantity: step(row.quantity, -1) })
                }
              >
                −
              </button>
            </div>
            <button
              className="home-add"
              type="submit"
              disabled={rowState[index].status === "adding"}
            >
              {ar ? "أضف" : "Add"}
            </button>
            {rowState[index].status === "missing" && (
              <p className="home-quick-error" role="alert">
                {ar ? "لا يوجد صنف بهذا الكود." : "No item has that code."}
              </p>
            )}
            {rowState[index].status === "unavailable" && (
              <p className="home-quick-error" role="alert">
                {ar ? "هذا الكود غير متوفر." : "That code is out of stock."}
              </p>
            )}
            {rowState[index].status === "failed" && (
              <p className="home-quick-error" role="alert">
                {ar
                  ? "تعذر التحقق من الكود."
                  : "That code could not be checked."}
              </p>
            )}
            {rowState[index].status === "added" && (
              <p className="home-quick-added" role="status">
                {ar ? "تمت الإضافة إلى السلة." : "Added to the cart."}
              </p>
            )}
          </form>
        ))}
        <div className="home-quick-foot">
          <span>
            {ar
              ? "تعرف كود الصنف من العلبة أو من فاتورة قديمة."
              : "The code is on the box, or on an old invoice."}
          </span>
        </div>
      </section>

      {/* What the shop promises, in his words and his order. */}
      {trustItems.length > 0 && (
        <section
          className="home-trust"
          aria-label={ar ? "ما يضمنه المتجر" : "What the shop promises"}
        >
          {trustItems.map((item, index) => (
            <div key={item.id} className="home-trust-item">
              <span className="home-trust-icon" aria-hidden="true">
                {TRUST_ICONS[index % TRUST_ICONS.length]}
              </span>
              <span>
                <b>{item.title}</b>
                <small>{item.subtitle}</small>
              </span>
            </div>
          ))}
        </section>
      )}

      {/* The specialities, with the catalogue's own counts. */}
      {categories !== null && categories.length > 0 && (
        <section
          className="home-specs"
          aria-label={ar ? "التخصصات" : "Specialities"}
        >
          <div className="home-section-head">
            <h2 className="home-section-title">
              {ar ? "تخصصات" : "Specialities"}
            </h2>
            <Link to="/catalogue">{ar ? "كل الأقسام" : "All departments"}</Link>
          </div>
          <div className="home-spec-card">
            {categories.map((row) => (
              <Link
                key={row.id}
                className="home-spec-row"
                to={`/catalogue?category_id=${row.id}`}
              >
                <span className="home-spec-name">
                  {ar ? row.name_ar : row.name_en}
                </span>
                <span className="home-spec-count">
                  {counts[row.id] === undefined
                    ? ""
                    : ar
                      ? `${counts[row.id]} صنفًا`
                      : `${counts[row.id]} items`}
                </span>
                <span className="home-spec-chev" aria-hidden="true">
                  ‹
                </span>
              </Link>
            ))}
          </div>
        </section>
      )}

      {/* The row the shop actually sells most, or the order he picked. Its source is the setting,
          so the page never presents an arbitrary order as popularity. */}
      {text !== null && text.popular.skus.length > 0 && (
        <PopularRow cards={text.popular.skus} onAddToCart={onAddToCart} />
      )}
      {error !== null && <p className="shop-empty">{error}</p>}
    </StorefrontChrome>
  );
}
