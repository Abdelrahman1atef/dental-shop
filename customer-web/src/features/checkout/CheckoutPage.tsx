import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { ApiError } from "@/core/api/client";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import { formatMoney } from "@/core/utils";
import {
  readAddressDraft,
  saveAddressDraft,
  clearAddressDraft,
  type AddressDraft,
} from "./addressDraft";
import { deliveryAreasApi, type DeliveryArea } from "./deliveryAreasApi";
import { storefrontTextApi, type PaymentOption } from "./storefrontTextApi";
import {
  checkoutCartApi,
  type CheckoutCart,
  type CheckoutSku,
} from "./checkoutCartApi";
import {
  checkoutApi,
  type CheckoutAddress,
  type CheckoutPreview,
  type PaymentProof,
  type PlacedOrder,
} from "./checkoutApi";

/**
 * The owner's cash-on-delivery option code, seeded with the storefront text.
 * Every other option is a transfer, which the order records as `online`: the
 * API's enum is cod|online, so the rail is a display choice and the method is
 * the pair it belongs to.
 */
const CASH_ON_DELIVERY = "cash_on_delivery";

/**
 * Checkout: the address first, the sign-in at the moment of buying, then the
 * order.
 *
 * The address is typed before there is an account and kept in sessionStorage so
 * it survives the sign-in round trip; it is cleared once the order is placed.
 * The review is F03-API-007 and the placement is F03-API-008: the quote token
 * the review returns is the only thing that makes the placement lawful, so the
 * buyer sees the total the server will charge before anything is created.
 *
 * An online order is not paid by placing it. The buyer is shown where to send
 * the transfer, from the owner's own words, and uploads the screenshot
 * (F03-API-009); the owner confirms the money.
 */
export function CheckoutPage({ signedIn }: { signedIn: boolean }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);

  const [address, setAddress] = useState<AddressDraft>(readAddressDraft);
  const [areas, setAreas] = useState<DeliveryArea[] | null>(null);
  const [cart, setCart] = useState<CheckoutCart | null | undefined>(undefined);
  // A failed read is not an empty cart: the buyer must not be told there is
  // nothing to buy when the shop simply did not answer.
  const [cartFailed, setCartFailed] = useState(false);
  const [names, setNames] = useState<Record<string, CheckoutSku>>({});
  const [options, setOptions] = useState<PaymentOption[] | null>(null);
  const [optionCode, setOptionCode] = useState("");
  const [preview, setPreview] = useState<CheckoutPreview | null>(null);
  const [placed, setPlaced] = useState<PlacedOrder | null>(null);
  const [proof, setProof] = useState<PaymentProof | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState<"review" | "place" | "proof" | null>(null);
  const [error, setError] = useState<string | null>(null);
  // One key per thing attempted, not per click: if the response is lost the
  // server may already have committed, so the retry has to be the same request
  // for the server to answer with what it did instead of a 404.
  const placeKey = useRef<{ quote: string; key: string } | null>(null);
  const proofKey = useRef<{ order: string; file: File; key: string } | null>(
    null,
  );

  const keyForQuote = (quote: string) => {
    if (placeKey.current === null || placeKey.current.quote !== quote) {
      placeKey.current = { quote, key: crypto.randomUUID() };
    }
    return placeKey.current.key;
  };

  const keyForProof = (order: string, file: File) => {
    const current = proofKey.current;
    if (current !== null && current.order === order && current.file === file) {
      return current.key;
    }
    const key = crypto.randomUUID();
    proofKey.current = { order, file, key };
    return key;
  };

  useEffect(() => {
    const controller = new AbortController();
    deliveryAreasApi
      .list(controller.signal)
      .then((result) => {
        if (!controller.signal.aborted) setAreas(result.body.data);
      })
      .catch(() => {
        if (!controller.signal.aborted) setAreas([]);
      });
    storefrontTextApi
      .read(controller.signal)
      .then((result) => {
        if (controller.signal.aborted) return;
        setOptions(result.body.data.payment_options);
        const first = result.body.data.payment_options[0];
        if (first !== undefined)
          setOptionCode((current) => current || first.code);
      })
      .catch(() => {
        if (!controller.signal.aborted) setOptions([]);
      });
    return () => controller.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    void (async () => {
      try {
        const result = await checkoutCartApi.read(controller.signal);
        if (controller.signal.aborted) return;
        setCart(result.body.data);
        setCartFailed(false);
        const items = result.body.data?.items ?? [];
        const details = await Promise.all(
          items.map((item) =>
            checkoutCartApi
              .sku(item.sku_id, controller.signal)
              .then((answer) => answer.body.data)
              .catch(() => undefined),
          ),
        );
        if (controller.signal.aborted) return;
        setNames(
          Object.fromEntries(
            details
              .filter((sku): sku is CheckoutSku => sku !== undefined)
              .map((sku) => [sku.id, sku]),
          ),
        );
      } catch (failure) {
        if (controller.signal.aborted) return;
        console.error("checkout cart read failed", failure);
        setCartFailed(true);
      }
    })();
    return () => controller.abort();
  }, []);

  const change = (field: keyof AddressDraft, value: string) => {
    setAddress((current) => {
      const next = { ...current, [field]: value };
      saveAddressDraft(next);
      return next;
    });
    // The review quoted the address it was given. Editing the form makes it a review of an
    // address the buyer no longer has, and the server would refuse the stale quote only after
    // they pressed place, so the review goes back to being unreviewed.
    setPreview(null);
  };

  const chosen = (options ?? []).find((option) => option.code === optionCode);
  const method: "cod" | "online" =
    chosen?.code === CASH_ON_DELIVERY ? "cod" : "online";
  const complete =
    address.recipient_name.trim() !== "" &&
    address.mobile.trim() !== "" &&
    address.street_details.trim() !== "" &&
    address.region_code !== "" &&
    chosen !== undefined;

  const payload = (): CheckoutAddress => ({
    recipient_name: address.recipient_name.trim(),
    mobile: address.mobile.trim(),
    street_details: address.street_details.trim(),
    region_code: address.region_code,
    delivery_notes:
      address.delivery_notes.trim() === ""
        ? null
        : address.delivery_notes.trim(),
  });

  const failure = (cause: unknown) => {
    const code = cause instanceof ApiError ? cause.code : undefined;
    // Each refusal has its own cause, and the buyer is told the one that
    // happened: a stale review is not a bad address.
    // Only the proof refusal, not every 403: a disabled account, an unverified
    // email or a required MFA are also 403s, and reloading cannot change any of
    // them. Those keep the generic message.
    if (code === "CSRF_FAILED") {
      setError(
        t(
          "Your session could not be verified. Reload the page and try again.",
          "تعذر التحقق من جلستك. أعد تحميل الصفحة وحاول مرة أخرى.",
        ),
      );
      return;
    }
    if (code === "CART_VERSION_CONFLICT") {
      setError(
        t(
          "The cart changed in another tab. Reload before trying again.",
          "تغيرت السلة في نافذة أخرى. أعد التحميل قبل المحاولة مرة أخرى.",
        ),
      );
      return;
    }
    if (code === "QUOTE_INVALID") {
      setPreview(null);
      setError(
        t(
          "This review is out of date. Review the order again before placing it.",
          "هذه المراجعة قديمة. راجع الطلب مرة أخرى قبل تأكيده.",
        ),
      );
      return;
    }
    if (code === "PRICE_CHANGED_RECONFIRM") {
      setPreview(null);
      setError(
        t(
          "A price changed since you reviewed the order. Review it again.",
          "تغير سعر منذ مراجعتك للطلب. راجعه مرة أخرى.",
        ),
      );
      return;
    }
    if (code === "DELIVERY_AREA_UNAVAILABLE") {
      setError(
        t(
          "The shop does not deliver to that governorate.",
          "المتجر لا يوصل إلى هذه المحافظة.",
        ),
      );
      return;
    }
    if (code === "STOCK_TRACKING_UNSUPPORTED") {
      setError(
        t(
          "One of these lines cannot be ordered as it stands.",
          "أحد السطور لا يمكن طلبه كما هو.",
        ),
      );
      return;
    }
    // The controller refuses a bad address with a bare 422 that carries no
    // code, so a 422 that names nothing else is the address case. A code for it
    // is queued on the backend; until then, saying "check the address" is truer
    // than a generic failure.
    if (cause instanceof ApiError && cause.status === 422) {
      setError(
        t(
          "The shop did not accept the address. Check it and try again.",
          "لم يقبل المتجر العنوان. راجعه وحاول مرة أخرى.",
        ),
      );
      return;
    }
    setError(t("The order could not be completed.", "تعذر إتمام الطلب."));
  };

  const review = async () => {
    if (cart === null || cart === undefined) return;
    setBusy("review");
    setError(null);
    setPreview(null);
    try {
      const result = await checkoutApi.preview({
        cart_version: cart.version,
        payment_method: method,
        address: payload(),
      });
      setPreview(result.body.data);
    } catch (cause) {
      failure(cause);
    } finally {
      setBusy(null);
    }
  };

  const place = async () => {
    if (preview === null || preview.quote_token === null) return;
    setBusy("place");
    setError(null);
    try {
      const result = await checkoutApi.place(
        {
          cart_version: preview.cart_version,
          quote_token: preview.quote_token,
          payment_method: method,
          payment_option: optionCode,
          address: payload(),
        },
        keyForQuote(preview.quote_token),
      );
      clearAddressDraft();
      setPlaced(result.body.data.order);
    } catch (cause) {
      failure(cause);
    } finally {
      setBusy(null);
    }
  };

  const upload = async () => {
    if (placed === null || file === null) return;
    setBusy("proof");
    setError(null);
    try {
      const result = await checkoutApi.uploadProof(
        placed.id,
        file,
        keyForProof(placed.id, file),
      );
      setProof(result.body.data.proof);
    } catch (cause) {
      if (cause instanceof ApiError && cause.code === "CSRF_FAILED") {
        setError(
          t(
            "Your session could not be verified. Reload the page and try again.",
            "تعذر التحقق من جلستك. أعد تحميل الصفحة وحاول مرة أخرى.",
          ),
        );
        return;
      }
      setError(
        t(
          "The screenshot could not be sent. It has to be a JPEG, PNG or WebP image under 5 MB.",
          "تعذر إرسال الصورة. يجب أن تكون صورة JPEG أو PNG أو WebP أقل من 5 ميجابايت.",
        ),
      );
    } finally {
      setBusy(null);
    }
  };

  const name = (item: {
    name_ar_snapshot: string;
    name_en_snapshot: string;
  }) => (ar ? item.name_ar_snapshot : item.name_en_snapshot);

  if (placed !== null) {
    return (
      <StorefrontChrome>
        <h1 className="page-title">{t("Order placed", "تم إنشاء الطلب")}</h1>
        <p className="shop-total" data-testid="placed-number">
          {t("Order number", "رقم الطلب")}:{" "}
          {/* The order number is one unbroken Latin token in an RTL line: without a break
              opportunity it overflows the viewport at 320 and is clipped at the left edge. */}
          <span className="order-number" dir="ltr">
            {placed.order_number}
          </span>
        </p>
        <ul className="shop-summary">
          {placed.items.map((item) => (
            <li key={item.line_key}>
              <span>{name(item)}</span>
              <span>{`× ${item.quantity}`}</span>
              <span dir="ltr">{formatMoney(item.line_total) ?? "—"}</span>
            </li>
          ))}
        </ul>
        <p className="shop-total">
          {t("Total", "الإجمالي")}:{" "}
          <span dir="ltr">{formatMoney(placed.grand_total) ?? "—"}</span>
        </p>

        {placed.payment_method === "online" ? (
          <section aria-label={t("Paying by transfer", "الدفع بالتحويل")}>
            <h2 className="shop-rail-title">
              {t("Send the transfer", "أرسل التحويل")}
            </h2>
            {chosen?.destination != null && (
              <p>
                {t("Send to", "أرسل إلى")}:{" "}
                <span dir="ltr" data-testid="transfer-destination">
                  {chosen.destination}
                </span>
              </p>
            )}
            {chosen?.instructions != null && chosen.instructions !== "" && (
              <p className="shop-product-hint">{chosen.instructions}</p>
            )}
            <p className="shop-product-hint">
              {t(
                "The order is confirmed once the shop sees the transfer.",
                "يُؤكد الطلب بعد أن يرى المتجر التحويل.",
              )}
            </p>
            {proof === null ? (
              <>
                <label className="shop-field">
                  <span>{t("Transfer screenshot", "صورة التحويل")}</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={(event) =>
                      setFile(event.target.files?.[0] ?? null)
                    }
                  />
                </label>
                <button
                  type="button"
                  className="button-primary"
                  disabled={file === null || busy === "proof"}
                  onClick={() => void upload()}
                >
                  {t("Send the screenshot", "إرسال الصورة")}
                </button>
              </>
            ) : (
              <p role="status" data-testid="proof-sent">
                {t(
                  "Screenshot received. The shop will confirm the transfer.",
                  "تم استلام الصورة. سيؤكد المتجر التحويل.",
                )}
              </p>
            )}
          </section>
        ) : (
          <p className="shop-product-hint" role="status">
            {t(
              "Pay the courier in cash when the order arrives.",
              "ادفع للمندوب نقدًا عند وصول الطلب.",
            )}
          </p>
        )}

        {error !== null && (
          <p className="shop-product-hint" role="alert">
            {error}
          </p>
        )}

        <Link className="button-secondary" to="/">
          {t("Keep shopping", "متابعة التسوق")}
        </Link>
      </StorefrontChrome>
    );
  }

  return (
    <StorefrontChrome>
      <h1 className="page-title">{t("Checkout", "إتمام الشراء")}</h1>

      <div className="shop-checkout">
        <section
          className="shop-card shop-checkout-card"
          aria-label={t("Delivery details", "بيانات التوصيل")}
        >
          <h2 className="shop-rail-title">
            {t("Where should it go?", "إلى أين نوصل الطلب؟")}
          </h2>
          <div className="shop-controls">
            <label className="shop-field">
              <span>{t("Recipient", "المستلم")}</span>
              <input
                className="field-control"
                value={address.recipient_name}
                onChange={(event) =>
                  change("recipient_name", event.target.value)
                }
              />
            </label>
            <label className="shop-field">
              <span>{t("Mobile", "رقم الموبايل")}</span>
              <input
                className="field-control"
                inputMode="tel"
                value={address.mobile}
                onChange={(event) => change("mobile", event.target.value)}
              />
            </label>
            <label className="shop-field">
              <span>{t("Street and number", "الشارع والرقم")}</span>
              <input
                className="field-control"
                value={address.street_details}
                onChange={(event) =>
                  change("street_details", event.target.value)
                }
              />
            </label>
            <label className="shop-field">
              <span>{t("Governorate", "المحافظة")}</span>
              <select
                className="field-control"
                value={address.region_code}
                onChange={(event) => change("region_code", event.target.value)}
              >
                <option value="">{t("Choose one", "اختر")}</option>
                {(areas ?? []).map((area) => (
                  <option
                    key={area.code}
                    value={area.code}
                    disabled={!area.available}
                  >
                    {ar ? area.label_ar : area.label_en}
                  </option>
                ))}
              </select>
            </label>
            <label className="shop-field">
              <span>{t("Notes (optional)", "ملاحظات (اختياري)")}</span>
              <input
                className="field-control"
                value={address.delivery_notes}
                onChange={(event) =>
                  change("delivery_notes", event.target.value)
                }
              />
            </label>
          </div>
          {areas !== null && areas.length === 0 && (
            <p className="shop-product-hint" role="status">
              {t(
                "The shop has not opened a delivery area yet.",
                "لم يفتح المتجر منطقة توصيل بعد.",
              )}
            </p>
          )}
        </section>

        <section
          className="shop-card shop-checkout-card"
          aria-label={t("Payment method", "طريقة الدفع")}
        >
          <h2 className="shop-rail-title">
            {t("How will you pay?", "كيف ستدفع؟")}
          </h2>
          {options === null && <p>{t("Loading…", "جارٍ التحميل…")}</p>}
          {options !== null && options.length === 0 && (
            <p className="shop-product-hint" role="status">
              {t(
                "The shop has not opened a payment method yet.",
                "لم يفتح المتجر طريقة دفع بعد.",
              )}
            </p>
          )}
          {(options ?? []).map((option) => (
            <label className="shop-field" key={option.code}>
              <input
                type="radio"
                name="payment-option"
                value={option.code}
                checked={optionCode === option.code}
                onChange={() => {
                  setOptionCode(option.code);
                  setPreview(null);
                }}
              />
              <span>{ar ? option.name_ar : option.name_en}</span>
              {option.destination != null && (
                <span dir="ltr" className="shop-product-hint">
                  {option.destination}
                </span>
              )}
            </label>
          ))}
          {/* Said here rather than discovered on the next screen: a transfer has to be paid first,
            and the screenshot goes with the order the shop has just recorded. */}
          {chosen !== undefined && chosen.destination !== null && (
            <p className="shop-product-hint" data-testid="proof-after-placing">
              {t(
                "You will send the transfer screenshot on the next screen, once the order has a number.",
                "سترسل صورة التحويل في الشاشة التالية، بعد أن يصبح للطلب رقم.",
              )}
            </p>
          )}
        </section>

        <section
          className="shop-card shop-checkout-card"
          aria-label={t("Order summary", "ملخص الطلب")}
        >
          <h2 className="shop-rail-title">
            {t("What you are buying", "ما تشتريه")}
          </h2>
          {cart === undefined && !cartFailed && (
            <p>{t("Loading…", "جارٍ التحميل…")}</p>
          )}
          {cartFailed && (
            <p className="shop-product-hint" role="alert">
              {t(
                "The cart could not be loaded, so this order cannot be reviewed yet.",
                "تعذر تحميل السلة، لذلك لا يمكن مراجعة هذا الطلب بعد.",
              )}
            </p>
          )}
          {cart === null && !cartFailed && (
            <p className="shop-empty">
              {t("Your cart is empty.", "سلتك فارغة.")}
            </p>
          )}
          {cart !== null && cart !== undefined && cart.items.length > 0 && (
            <ul className="shop-summary">
              {cart.items.map((item) => (
                <li key={item.sku_id}>
                  <span>
                    {names[item.sku_id] === undefined
                      ? item.sku_id
                      : ar
                        ? names[item.sku_id]?.name_ar
                        : names[item.sku_id]?.name_en}
                  </span>
                  <span>{`× ${item.quantity}`}</span>
                  <span dir="ltr">{formatMoney(item.line_total) ?? "—"}</span>
                </li>
              ))}
            </ul>
          )}
          {cart !== null && cart !== undefined && (
            <div className="shop-cart-sum-row" data-testid="checkout-subtotal">
              <span>{t("Subtotal", "الإجمالي الفرعي")}</span>
              <bdi>{formatMoney(cart.subtotal) ?? "—"}</bdi>
            </div>
          )}
          {preview !== null && (
            <>
              <div
                className="shop-cart-sum-row"
                data-testid="checkout-delivery"
              >
                <span>{t("Delivery", "التوصيل")}</span>
                <bdi data-testid="checkout-delivery-amount">
                  {preview.delivery_fee === null ||
                  preview.delivery_fee === undefined
                    ? // Shipping is unpriced (DR-DLV-002): an order placed now carries no
                      // delivery charge, so the row says that instead of promising one.
                      t("Not charged on this order", "لا يُحتسب في هذا الطلب")
                    : // An explicit zero is free delivery, which is a price; unknown is not a
                      // price, and the two must never read the same. Forward-looking: the field
                      // stays empty and never zero while shipping is unpriced (DR-DLV-002), so no
                      // server response can reach this branch yet. It becomes live the day a
                      // per-governorate rate opens at 0.00.
                      Number(preview.delivery_fee) === 0
                      ? t("Free", "مجاني")
                      : formatMoney(preview.delivery_fee)}
                </bdi>
              </div>
            </>
          )}
        </section>

        {preview !== null && (
          <section
            className="shop-card shop-checkout-card"
            aria-label={t("Review", "المراجعة")}
          >
            <h2 className="shop-rail-title">
              {t("What you will pay", "ما ستدفعه")}
            </h2>
            {preview.grand_total !== null &&
            preview.grand_total !== undefined ? (
              <p className="shop-total" data-testid="preview-total">
                {t("Total", "الإجمالي")}:{" "}
                <span dir="ltr">{formatMoney(preview.grand_total) ?? "—"}</span>
              </p>
            ) : (
              // No grand total at all when the order cannot be placed: the issues below say why.
              <p
                className="shop-product-hint"
                data-testid="checkout-total-pending"
              >
                {t(
                  "The total is set once the order can be placed.",
                  "الإجمالي يُحدد بعد إمكانية تأكيد الطلب.",
                )}
              </p>
            )}
            {preview.issues.length > 0 && (
              <ul className="shop-summary" role="status">
                {preview.issues.map((entry, index) => (
                  <li key={`${entry.code}-${index}`}>
                    <span>{entry.message}</span>
                  </li>
                ))}
              </ul>
            )}
            {preview.can_place_order && preview.quote_token !== null && (
              <button
                type="button"
                className="button-primary"
                disabled={busy === "place"}
                onClick={() => void place()}
              >
                {t("Place the order", "تأكيد الطلب")}
              </button>
            )}
          </section>
        )}
      </div>

      {error !== null && (
        <p className="shop-product-hint" role="alert">
          {error}
        </p>
      )}

      {cart === null && !cartFailed && (
        <>
          <Link className="button-primary" to="/catalogue">
            {t("Browse the catalogue", "تصفح المتجر")}
          </Link>
          <p className="shop-product-hint">
            {t("There is nothing to check out.", "لا يوجد شيء لإتمام شرائه.")}
          </p>
        </>
      )}

      {cart !== null && cart !== undefined && signedIn && preview === null && (
        <div className="shop-checkout-action">
          <button
            type="button"
            className="button-primary"
            disabled={!complete || busy !== null}
            aria-describedby={complete ? undefined : "checkout-incomplete"}
            onClick={() => void review()}
          >
            {t("Review the order", "مراجعة الطلب")}
          </button>
          {!complete && (
            <p
              className="shop-product-hint"
              id="checkout-incomplete"
              role="status"
            >
              {t(
                "Fill in the address and choose how you will pay.",
                "اكتب العنوان واختر طريقة الدفع.",
              )}
            </p>
          )}
        </div>
      )}

      {cart !== null && cart !== undefined && !signedIn && (
        <>
          <Link className="button-primary" to="/account?next=%2Fcheckout">
            {t("Sign in to continue", "سجّل الدخول للمتابعة")}
          </Link>
          <p className="shop-product-hint">
            {t(
              "Your address stays as you typed it when you come back.",
              "يبقى عنوانك كما كتبته عند عودتك.",
            )}
          </p>
        </>
      )}
    </StorefrontChrome>
  );
}
