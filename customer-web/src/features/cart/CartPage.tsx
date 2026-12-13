import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { ApiError } from "@/core/api/client";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import { formatMoney, packLabel } from "@/core/utils";
import { cartApi, type Cart, type CartIssue, type NamedSku } from "./cartApi";

const issueText: Record<CartIssue, [string, string]> = {
  SKU_NOT_FOUND: [
    "This product is no longer in the shop.",
    "هذا المنتج لم يعد في المتجر.",
  ],
  SKU_NOT_PUBLISHED: [
    "This product is not published.",
    "هذا المنتج غير منشور.",
  ],
  SKU_UNPRICED: ["This product has no price.", "هذا المنتج بلا سعر."],
  PRICE_CHANGED: [
    "The price changed since you added it.",
    "تغيّر السعر بعد إضافته.",
  ],
};

/**
 * The cart (F03-API-001 to 004), for a visitor and for a customer alike: the
 * server decides who the cart belongs to, so the screen never asks.
 *
 * A line carries a SKU id and its prices, not a name, so each line's product is
 * read from the public catalogue. A line whose price moved is shown with the
 * price the buyer saw, and stays unbuyable until they accept the new one.
 */
export function CartPage() {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [cart, setCart] = useState<Cart | null | undefined>(undefined);
  const [etag, setEtag] = useState("");
  const [skus, setSkus] = useState<Record<string, NamedSku>>({});
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // What to repeat when the buyer asks to try again: the last failed operation,
  // so a retry is the same request and not a guess at what they meant.
  const [retry, setRetry] = useState<null | (() => Promise<void>)>(null);

  const load = useCallback(
    async (signal?: AbortSignal) => {
      try {
        const result = await cartApi.read(signal);
        if (signal?.aborted) return;
        setCart(result.body.data);
        setEtag(result.etag ?? "");
        setError(null);
        setRetry(null);
        const items = result.body.data?.items ?? [];
        const details = await Promise.all(
          items.map((item) =>
            cartApi
              .sku(item.sku_id, signal)
              .then((answer) => answer.body.data)
              .catch(() => undefined),
          ),
        );
        if (signal?.aborted) return;
        setSkus((current) => {
          const next = { ...current };
          for (const sku of details) if (sku !== undefined) next[sku.id] = sku;
          return next;
        });
      } catch (failure) {
        if (signal?.aborted) return;
        if (failure instanceof ApiError && failure.kind === "cancelled") return;
        // The detail is for us, not for the buyer: the screen says what
        // happened, the console keeps the code.
        console.error("cart read failed", failure);
        setError(t("The cart could not be loaded.", "تعذر تحميل السلة."));
        setRetry(() => () => load());
      }
    },
    [t],
  );

  useEffect(() => {
    const controller = new AbortController();
    void load(controller.signal);
    return () => controller.abort();
  }, [load]);

  const apply = useCallback(
    async (
      operation: () => Promise<{ body: { data: Cart }; etag?: string }>,
      done: [string, string],
    ) => {
      setBusy(true);
      setError(null);
      setNotice(null);
      setRetry(null);
      try {
        const result = await operation();
        setCart(result.body.data);
        setEtag(result.etag ?? "");
        setNotice(t(done[0], done[1]));
      } catch (failure) {
        // The cart on screen stays what the buyer last saw: a refused write
        // must not empty the screen or look like it worked.
        console.error("cart write failed", failure);
        // The retry has to be the action the message describes: a stale tag is
        // only cured by reading the cart again, and repeating the write with it
        // would fail the same way for ever.
        if (failure instanceof ApiError && failure.status === 412) {
          setRetry(() => () => load());
        } else {
          setRetry(() => () => apply(operation, done));
        }
        if (failure instanceof ApiError && failure.status === 412) {
          setError(
            t(
              "The cart changed in another tab. Reload before trying again.",
              "تغيّرت السلة في نافذة أخرى. أعد التحميل قبل المحاولة مرة أخرى.",
            ),
          );
        } else if (failure instanceof ApiError && failure.status === 404) {
          setError(
            t(
              "That line is no longer in the cart.",
              "هذا السطر لم يعد في السلة.",
            ),
          );
          void load();
        } else {
          setError(t("The cart could not be updated.", "تعذر تحديث السلة."));
        }
      } finally {
        setBusy(false);
      }
    },
    [load, t],
  );

  const setQuantity = (skuId: string, quantity: number, assent = false) =>
    apply(
      () => cartApi.setQuantity(skuId, quantity, assent, etag),
      ["Quantity updated.", "تم تحديث الكمية."],
    );

  const remove = (skuId: string) =>
    apply(
      () => cartApi.remove(skuId, etag),
      ["Line removed.", "تم حذف السطر."],
    );

  const name = (skuId: string) => {
    const sku = skus[skuId];
    if (sku === undefined) return skuId;
    return ar ? sku.name_ar : sku.name_en;
  };

  return (
    <StorefrontChrome>
      <h1 className="page-title">{t("Your cart", "سلتك")}</h1>
      {notice !== null && <p role="status">{notice}</p>}
      {error !== null && (
        <>
          <p role="alert" className="notice">
            {error}
          </p>
          {retry !== null && (
            <button
              type="button"
              className="button-secondary"
              disabled={busy}
              onClick={() => {
                const repeat = retry;
                setRetry(null);
                void repeat();
              }}
            >
              {t("Try again", "حاول مرة أخرى")}
            </button>
          )}
        </>
      )}

      {cart === undefined && error === null && (
        <p className="shop-empty">{t("Loading…", "جارٍ التحميل…")}</p>
      )}

      {/* An empty cart is only empty when the shop said so. A failed read has
          its own message and its own retry above, never this. */}
      {cart === null && (
        <>
          <p className="shop-empty">
            {t("Your cart is empty.", "سلتك فارغة.")}
          </p>
          <Link className="button-primary" to="/catalogue">
            {t("Browse the catalogue", "تصفّح المتجر")}
          </Link>
        </>
      )}

      {cart !== null && cart !== undefined && (
        <>
          {cart.items.length === 0 ? (
            <p className="shop-empty">
              {t("Your cart is empty.", "سلتك فارغة.")}
            </p>
          ) : (
            /*
             * Lines, not a table. A four-column table on a 390 screen clipped its last header to
             * "إج", and a cart line is a product with a picture, a price and a stepper, which is a
             * row of facts about one thing rather than a grid of comparable columns.
             */
            <section className="shop-card shop-cart-lines">
              {cart.items.map((item) => {
                const sku = skus[item.sku_id];
                const pack =
                  sku === undefined ? null : packLabel(sku.pack_variant, ar);
                return (
                  <article
                    className="shop-cart-line"
                    key={item.sku_id}
                    aria-label={name(item.sku_id)}
                  >
                    <div className="shop-cart-thumb">
                      {sku?.images?.[0]?.url !== undefined && (
                        <img src={sku.images[0].url} alt="" loading="lazy" />
                      )}
                    </div>
                    <div className="shop-cart-main">
                      <p className="shop-cart-name">{name(item.sku_id)}</p>
                      <p className="shop-cart-meta">
                        {sku?.brand !== null && sku?.brand !== undefined && (
                          <span>{sku.brand}</span>
                        )}
                        {pack !== null && (
                          <>
                            {sku?.brand != null && <span> · </span>}
                            {/* One run: wrapped, "علبة 100" breaks after the unit word and the
                                number lands beside the code, where "GLV-NIT-S" and "100" read as
                                one code the shop does not sell. */}
                            <bdi className="shop-cart-pack">{pack}</bdi>
                          </>
                        )}
                        {sku !== undefined && (
                          // The dot sits in a plain span outside the code's isolated run and is
                          // glued to it with a non-breaking space. Inside the bdi the dot belongs
                          // to the Latin run, so it renders on the code's outer end and the line
                          // reads "علبة 100 GLV-NIT-M ·" with the dot introducing nothing; a normal
                          // space would let it strand at the end of a line, away from the code.
                          <span>{" ·\u00A0"}</span>
                        )}
                        {sku !== undefined && (
                          <bdi className="shop-cart-code">{sku.sku_code}</bdi>
                        )}
                      </p>
                      {item.issues.map((issue) => (
                        <p key={issue} className="shop-issue">
                          {t(issueText[issue][0], issueText[issue][1])}
                        </p>
                      ))}
                      {item.requires_assent && (
                        <p className="shop-cart-meta">
                          {t("was", "كان")}{" "}
                          <bdi>
                            {formatMoney(item.last_seen_unit_price) ?? "—"}
                          </bdi>
                          <button
                            type="button"
                            className="button-secondary shop-cart-assent"
                            disabled={busy}
                            onClick={() =>
                              void setQuantity(item.sku_id, item.quantity, true)
                            }
                          >
                            {t("Accept the new price", "اقبل السعر الجديد")}
                          </button>
                        </p>
                      )}
                      <div className="shop-cart-row">
                        <div className="shop-quantity">
                          <button
                            type="button"
                            aria-label={t(
                              `Fewer of ${name(item.sku_id)}`,
                              `تقليل ${name(item.sku_id)}`,
                            )}
                            disabled={busy || item.quantity <= 1}
                            onClick={() =>
                              void setQuantity(item.sku_id, item.quantity - 1)
                            }
                          >
                            −
                          </button>
                          <span aria-live="polite">{item.quantity}</span>
                          <button
                            type="button"
                            aria-label={t(
                              `More of ${name(item.sku_id)}`,
                              `زيادة ${name(item.sku_id)}`,
                            )}
                            disabled={busy || item.quantity >= 999}
                            onClick={() =>
                              void setQuantity(item.sku_id, item.quantity + 1)
                            }
                          >
                            +
                          </button>
                        </div>
                        <span className="shop-cart-price">
                          {/* On a line waiting for assent the number that matters is the new unit
                              price, because that is what he is being asked to accept; every other
                              line shows what the line costs. */}
                          <bdi>
                            {formatMoney(
                              item.requires_assent
                                ? item.unit_price
                                : item.line_total,
                            ) ?? "—"}
                          </bdi>
                        </span>
                      </div>
                    </div>
                    <button
                      type="button"
                      className="shop-cart-remove"
                      aria-label={t(
                        `Remove ${name(item.sku_id)}`,
                        `حذف ${name(item.sku_id)}`,
                      )}
                      disabled={busy}
                      onClick={() => void remove(item.sku_id)}
                    >
                      ✕
                    </button>
                  </article>
                );
              })}
            </section>
          )}

          {/*
           * The summary is a card, not a line under a table. Delivery is not known here and the
           * cart read does not carry it, so the card says who decides it rather than printing a
           * total that would be the subtotal wearing a different word.
           */}
          <section className="shop-card shop-cart-sum">
            <div className="shop-cart-sum-row">
              <span>{t("Subtotal", "الإجمالي الفرعي")}</span>
              <bdi data-testid="cart-subtotal">
                {formatMoney(cart.subtotal) ?? "—"}
              </bdi>
            </div>
            <div className="shop-cart-sum-row">
              <span>{t("Delivery", "التوصيل")}</span>
              <span>{t("Set by the governorate", "يُحدد حسب المحافظة")}</span>
            </div>
            {cart.subtotal === null && cart.items.length > 0 && (
              <p className="shop-product-hint">
                {t(
                  "A line in the cart cannot be bought as it stands, so there is no total yet.",
                  "يوجد سطر لا يمكن شراؤه كما هو، لذلك لا يوجد إجمالي بعد.",
                )}
              </p>
            )}
            <Link className="button-primary shop-cart-checkout" to="/checkout">
              {t("Checkout", "إتمام الطلب")}
            </Link>
            <Link className="shop-cart-keep" to="/catalogue">
              {t("Keep shopping", "متابعة التسوق")}
            </Link>
          </section>
        </>
      )}
    </StorefrontChrome>
  );
}
