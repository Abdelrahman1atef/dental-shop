import { PublicMetadata } from "@/core/ui/PublicMetadata";
import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link, useParams } from "react-router";
import { ApiError } from "@/core/api/client";
import { catalogApi, isCatalogId, type ProductDetail } from "./catalogApi";
import {
  availability,
  axesOf,
  cartAction,
  formatMoney,
  packLabel,
  priceRange,
  valueAvailable,
  variantFor,
} from "./presentation";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";

/**
 * The product page (F02-API-028): the product and its published variants in one
 * answer.
 *
 * A product holds no price and no stock of its own, so the page shows the
 * derived range until a combination is chosen, and the chosen variant's own
 * price and stock after that. Both come from the API: the range is
 * `price_from`/`price_to` and a variant's state is its own fields.
 */
export function ProductPage({
  onAddToCart,
}: {
  onAddToCart: (skuId: string, quantity: number) => Promise<unknown>;
}) {
  const { id } = useParams();
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);

  const [product, setProduct] = useState<ProductDetail | null>(null);
  const [error, setError] = useState<"missing" | "failed" | null>(null);
  const [selection, setSelection] = useState<Record<string, string>>({});
  const [adding, setAdding] = useState(false);
  const [addFailed, setAddFailed] = useState(false);
  const [added, setAdded] = useState(false);
  // The picture the buyer is looking at, and the quantity they asked for. Both are the page's own
  // state: neither is a fact about the catalogue.
  const [activeImage, setActiveImage] = useState(0);
  const [quantity, setQuantity] = useState(1);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    const controller = new AbortController();
    setProduct(null);
    setAdded(false);
    setAddFailed(false);
    setError(null);
    setSelection({});
    setActiveImage(0);
    setQuantity(1);
    if (id === undefined || !isCatalogId(id)) {
      setError("missing");
      return () => controller.abort();
    }
    catalogApi
      .product(id, controller.signal)
      .then((result) => {
        if (controller.signal.aborted) return;
        setProduct(result.body.data);
        // A single-variant product has nothing to choose: preselect it so the
        // price and the buy state are on screen from the first paint.
        const only = result.body.data.variants[0];
        if (
          result.body.data.variants.length === 1 &&
          only !== undefined &&
          only.option_values.length > 0
        ) {
          setSelection(
            Object.fromEntries(
              only.option_values.map((option) => [
                option.option_code,
                option.value_en,
              ]),
            ),
          );
        }
      })
      .catch((failure) => {
        if (controller.signal.aborted) return;
        if (
          failure instanceof ApiError &&
          (failure.kind === "cancelled" || failure.status === 404)
        ) {
          setError("missing");
          return;
        }
        setError("failed");
      });
    return () => controller.abort();
  }, [id]);

  if (error !== null) {
    return (
      <StorefrontChrome>
        <meta name="robots" content="noindex" />
        <p className="notice" role="alert">
          {error === "missing"
            ? t(
                "That product is not in the catalogue.",
                "هذا المنتج غير موجود في المتجر.",
              )
            : t("The product could not be loaded.", "تعذر تحميل المنتج.")}
        </p>
        <Link className="button-secondary" to="/catalogue">
          {t("Back to the catalogue", "العودة إلى المتجر")}
        </Link>
      </StorefrontChrome>
    );
  }

  if (product === null) {
    return (
      <StorefrontChrome>
        <p className="shop-empty">{t("Loading…", "جارٍ التحميل…")}</p>
      </StorefrontChrome>
    );
  }

  const axes = axesOf(product.variants);
  /**
   * A product with no axes has one variant and nothing to choose, so the buyer is already looking at it.
   *
   * `variantFor` answers "no selection" for an empty selection, which is right for a product whose axes are open and
   * wrong for one that has none: every single-package product had its add button disabled forever, so it could not be
   * bought at all.
   */
  const selected =
    variantFor(product.variants, selection) ??
    (axes.length === 0 ? product.variants[0] : undefined);
  const complete = axes.every((axis) => selection[axis.code] !== undefined);
  const action = cartAction(selected ?? product);
  /**
   * What the buyer still has to choose before the button will add anything.
   *
   * The button is disabled until a variant is chosen, and a disabled control with no reason is the
   * dead end this page used to be: it names the axis that is still open instead of going grey.
   */
  const missing =
    selected !== undefined || axes.length === 0
      ? null
      : (() => {
          const open = axes.find((axis) => selection[axis.code] === undefined);
          return open === undefined
            ? t(
                "That combination is not in the catalogue.",
                "هذه التركيبة غير موجودة في المتجر.",
              )
            : t(`Choose the ${open.name[0]}`, `اختر ${open.name[1]}`);
        })();

  const stock = availability(selected ?? product);
  const range = priceRange(product.price_from, product.price_to);
  const price =
    selected === undefined ? range : formatMoney(selected.current_price);

  const previous = formatMoney(selected?.compare_at_price ?? null);

  const choose = (code: string, key: string) => {
    setSelection((current) => {
      // Choosing the value that is already chosen clears it, which is how a
      // buyer backs out of an axis without a separate reset control.
      if (current[code] === key) {
        const next = { ...current };
        delete next[code];
        return next;
      }
      return { ...current, [code]: key };
    });
  };

  return (
    <StorefrontChrome>
      <PublicMetadata
        arabic={ar}
        title={ar ? product.name_ar : product.name_en}
        description={
          ar
            ? product.description_ar || product.name_ar
            : product.description_en || product.name_en
        }
        path={"/products/" + encodeURIComponent(product.id)}
      />
      <nav
        className="shop-breadcrumb"
        aria-label={t("Breadcrumb", "مسار التنقل")}
      >
        <Link to="/catalogue">{t("Catalogue", "المتجر")}</Link>
        <span aria-hidden="true">/</span>
        <span>{ar ? product.name_ar : product.name_en}</span>
      </nav>

      <div
        className={
          product.images.length > 0
            ? "shop-product"
            : "shop-product shop-product-no-media"
        }
      >
        {product.images.length > 0 && (
          <div className="shop-product-media">
            {/*
             * One picture at a time with the rest as thumbnails, which is the prototype's gallery.
             * Stacking them full width put a second screen of placeholder between the buyer and the
             * price, and gave no way to look at the other angles at all.
             */}
            <img
              className="shop-product-main"
              src={product.images[activeImage]?.url ?? product.images[0].url}
              alt={
                (ar
                  ? product.images[activeImage]?.alt_ar
                  : product.images[activeImage]?.alt_en) ??
                (ar ? product.name_ar : product.name_en)
              }
            />
            {product.images.length > 1 && (
              <ul className="shop-product-images">
                {product.images.map((image, index) => (
                  <li key={image.id}>
                    <button
                      type="button"
                      className="shop-product-thumb"
                      aria-pressed={index === activeImage}
                      aria-label={t(
                        `Picture ${index + 1}`,
                        `الصورة ${index + 1}`,
                      )}
                      onClick={() => setActiveImage(index)}
                    >
                      <img src={image.url} alt="" loading="lazy" />
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
        )}

        <div className="shop-product-body">
          <span className="shop-brand-chip">
            {product.brand ?? t("Dental supplies", "مستلزمات أسنان")}
          </span>
          <h1 className="page-title">
            {ar ? product.name_ar : product.name_en}
          </h1>
          <p className="shop-product-sub">
            {ar ? product.name_en : product.name_ar}
          </p>

          <p className="shop-product-price" data-testid="product-price">
            <span dir="ltr">
              {price ?? t("Price on request", "السعر عند الطلب")}
            </span>
            {previous !== null && (
              <span className="shop-price-comparison">
                {" "}
                <s
                  dir="ltr"
                  aria-label={t(
                    `Before discount: ${previous}`,
                    `قبل الخصم: ${previous}`,
                  )}
                >
                  {previous}
                </s>{" "}
                <span className="shop-badge shop-badge-sale">
                  {t("Sale", "خصم")}
                </span>
              </span>
            )}
          </p>
          {selected === undefined && axes.length > 0 && (
            <p className="shop-product-hint">
              {complete
                ? t(
                    "That combination is not in the catalogue.",
                    "هذه التركيبة غير موجودة في المتجر.",
                  )
                : t(
                    "The range over the available options. Choose one to see its price.",
                    "النطاق بين الخيارات المتاحة. اختر خيارًا لرؤية سعره.",
                  )}
            </p>
          )}

          {axes.map((axis) => (
            <fieldset key={axis.code} className="shop-axis">
              <legend>{t(axis.name[0], axis.name[1])}</legend>
              <div className="shop-axis-values">
                {axis.values.map((entry) => {
                  const available = valueAvailable(
                    product.variants,
                    selection,
                    axis.code,
                    entry.key,
                  );
                  return (
                    <button
                      key={entry.key}
                      type="button"
                      className="shop-chip"
                      aria-pressed={selection[axis.code] === entry.key}
                      disabled={!available}
                      onClick={() => choose(axis.code, entry.key)}
                    >
                      {t(entry.value[0], entry.value[1])}
                    </button>
                  );
                })}
              </div>
            </fieldset>
          ))}

          <dl className="shop-spec">
            <dt>{t("Pack", "العبوة")}</dt>
            <dd>
              {packLabel(
                selected?.pack_variant ?? product.variants[0]?.pack_variant,
                ar,
              ) ?? t("Not listed", "غير محدد")}
            </dd>
            <dt>{t("Code", "الرمز")}</dt>
            <dd>
              {selected?.sku_code ?? t("Choose an option", "اختر خيارًا")}
              {/* The code is what he types into the quick order on the home screen, so the page
                  offers it as one tap rather than a selection to retype. */}
              {selected !== undefined && (
                <button
                  type="button"
                  className="shop-copy"
                  onClick={() => {
                    void navigator.clipboard
                      ?.writeText(selected.sku_code)
                      .then(() => setCopied(true))
                      .catch(() => setCopied(false));
                  }}
                >
                  {copied ? t("Copied", "تم النسخ") : t("Copy", "نسخ")}
                </button>
              )}
            </dd>
            <dt>{t("Availability", "التوفر")}</dt>
            <dd>
              <span className={`shop-badge shop-badge-${stock.kind}`}>
                {t(stock.label[0], stock.label[1])}
              </span>
            </dd>
            {selected?.shade !== null && selected?.shade !== undefined && (
              <>
                <dt>{t("Shade", "الدرجة")}</dt>
                <dd>{selected.shade}</dd>
              </>
            )}
          </dl>

          {/*
           * The stepper and the add button are one row, as the prototype has them. A disabled button
           * that does not say what is missing is a dead end on a phone: the buyer sees a grey control
           * and no reason, so the label names the choice that is still open.
           */}
          <div className="shop-buyrow">
            <div className="shop-stepper">
              <button
                type="button"
                aria-label={t("One fewer", "أقل بواحد")}
                disabled={quantity <= 1}
                onClick={() =>
                  setQuantity((current) => Math.max(1, current - 1))
                }
              >
                −
              </button>
              <span aria-live="polite" data-testid="product-quantity">
                {quantity}
              </span>
              <button
                type="button"
                aria-label={t("One more", "أكثر بواحد")}
                onClick={() => setQuantity((current) => current + 1)}
              >
                +
              </button>
            </div>
            <button
              type="button"
              className="button-primary shop-buy"
              disabled={
                action.kind !== "add" || selected === undefined || adding
              }
              onClick={() => {
                if (selected === undefined) return;
                setAddFailed(false);
                setAdding(true);
                setAdded(false);
                void onAddToCart(selected.id, quantity)
                  .then(() => setAdded(true))
                  .catch(() => setAddFailed(true))
                  .finally(() => setAdding(false));
              }}
            >
              {t(action.label[0], action.label[1])}
            </button>
          </div>
          {selected === undefined && missing !== null && (
            <p className="shop-product-hint" data-testid="missing-choice">
              {missing}
            </p>
          )}
          {addFailed && (
            <p role="alert" className="notice">
              {t(
                "Could not confirm the addition. Check your cart before trying again.",
                "تعذر تأكيد الإضافة. راجع السلة قبل إعادة المحاولة.",
              )}{" "}
              <Link to="/cart">{t("Open the cart", "افتح السلة")}</Link>
            </p>
          )}
          {added && (
            <p role="status">
              {t("Added to the cart.", "تمت الإضافة إلى السلة.")}{" "}
              <Link to="/cart">{t("Open the cart", "افتح السلة")}</Link>
            </p>
          )}
          {selected !== undefined &&
            selected.eligibility_status === "sign_in_required" && (
              <p className="shop-product-hint">
                {t(
                  "You can add it now; you sign in when you check out.",
                  "يمكنك إضافته الآن، وتسجّل الدخول عند إتمام الشراء.",
                )}
              </p>
            )}

          {((ar ? product.description_ar : product.description_en) ?? "") !==
            "" && (
            <p className="shop-product-description">
              {ar ? product.description_ar : product.description_en}
            </p>
          )}
        </div>
      </div>
    </StorefrontChrome>
  );
}
