import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { ShopShell } from "@/core/ui/ShopShell";
import { formatMoney } from "@/core/utils";
import {
  checkoutCartApi,
  type CheckoutCart,
  type CheckoutSku,
} from "./checkoutCartApi";
import {
  readAddressDraft,
  saveAddressDraft,
  type AddressDraft,
} from "./addressDraft";
import { deliveryAreasApi, type DeliveryArea } from "./deliveryAreasApi";

/**
 * Checkout: the address first, the sign-in at the moment of buying, then the
 * order.
 *
 * The address is typed before there is an account and kept in sessionStorage so
 * it survives the sign-in round trip; the cart needs none of that, because the
 * server already carries it across the merge.
 *
 * The preview and the placement are not wired yet: the customer delivery-areas
 * read does not return the region code the address has to carry, so there is
 * nothing valid to send. The form and the summary are here, and the region
 * selector says plainly when the shop has no area it can name a code for.
 */
export function CheckoutPage({ signedIn }: { signedIn: boolean }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);

  const [address, setAddress] = useState<AddressDraft>(readAddressDraft);
  const [areas, setAreas] = useState<DeliveryArea[] | null>(null);
  const [cart, setCart] = useState<CheckoutCart | null | undefined>(undefined);
  const [names, setNames] = useState<Record<string, CheckoutSku>>({});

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
    return () => controller.abort();
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    void (async () => {
      try {
        const result = await checkoutCartApi.read(controller.signal);
        if (controller.signal.aborted) return;
        setCart(result.body.data);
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
      } catch {
        if (!controller.signal.aborted) setCart(null);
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
  };

  const regions = (areas ?? []).flatMap((area) =>
    area.regions.map((region) => ({ ...region, area: area.code })),
  );
  const hasCodes = regions.some((region) => region.code !== undefined);

  return (
    <ShopShell>
      <h1 className="page-title">{t("Checkout", "إتمام الشراء")}</h1>

      <section aria-label={t("Delivery details", "بيانات التوصيل")}>
        <h2 className="shop-rail-title">
          {t("Where should it go?", "إلى أين نوصل الطلب؟")}
        </h2>
        <div className="shop-controls">
          <label className="shop-field">
            <span>{t("Recipient", "المستلم")}</span>
            <input
              className="field-control"
              value={address.recipient_name}
              onChange={(event) => change("recipient_name", event.target.value)}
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
              onChange={(event) => change("street_details", event.target.value)}
            />
          </label>
          <label className="shop-field">
            <span>{t("Governorate", "المحافظة")}</span>
            <select
              className="field-control"
              value={address.region_code}
              disabled={!hasCodes}
              onChange={(event) => change("region_code", event.target.value)}
            >
              <option value="">{t("Choose one", "اختر")}</option>
              {regions.map((region) => (
                <option
                  key={`${region.area}-${region.name_en}`}
                  value={region.code ?? ""}
                  disabled={region.code === undefined}
                >
                  {ar ? region.name_ar : region.name_en}
                </option>
              ))}
            </select>
          </label>
          <label className="shop-field">
            <span>{t("Notes (optional)", "ملاحظات (اختياري)")}</span>
            <input
              className="field-control"
              value={address.delivery_notes}
              onChange={(event) => change("delivery_notes", event.target.value)}
            />
          </label>
        </div>
        {!hasCodes && areas !== null && (
          <p
            className="shop-product-hint"
            role="status"
            id="checkout-delivery-blocked"
          >
            {t(
              "The shop cannot name a delivery area yet, so this step cannot be completed.",
              "لا يمكن للمتجر تحديد منطقة توصيل بعد، لذلك لا يمكن إكمال هذه الخطوة.",
            )}
          </p>
        )}
      </section>

      <section aria-label={t("Order summary", "ملخص الطلب")}>
        <h2 className="shop-rail-title">
          {t("What you are buying", "ما تشتريه")}
        </h2>
        {cart === undefined && <p>{t("Loading…", "جارٍ التحميل…")}</p>}
        {cart === null && (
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
          <p className="shop-total" data-testid="checkout-subtotal">
            {t("Subtotal", "الإجمالي الفرعي")}:{" "}
            <span dir="ltr">{formatMoney(cart.subtotal) ?? "—"}</span>
          </p>
        )}
      </section>

      {cart === null && (
        <>
          <Link className="button-primary" to="/">
            {t("Browse the catalogue", "تصفح المتجر")}
          </Link>
          <p className="shop-product-hint">
            {t("There is nothing to check out.", "لا يوجد شيء لإتمام شرائه.")}
          </p>
        </>
      )}

      {cart !== null && cart !== undefined && signedIn && (
        <>
          {/* Placement is not wired: the address needs a region code the
              delivery-areas read does not return yet. The action stays on
              screen, disabled, and the reason is the one already stated above
              the form. */}
          {/* The reason is what a screen reader has to reach too, so the shut
              button names the element that holds it. */}
          <button
            type="button"
            className="button-primary"
            disabled
            aria-describedby={
              hasCodes
                ? "checkout-placement-blocked"
                : "checkout-delivery-blocked"
            }
          >
            {t("Place the order", "تأكيد الطلب")}
          </button>
          {hasCodes && (
            <p
              className="shop-product-hint"
              role="status"
              id="checkout-placement-blocked"
            >
              {t(
                "Placing the order is not available yet.",
                "تأكيد الطلب غير متاح بعد.",
              )}
            </p>
          )}
        </>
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
    </ShopShell>
  );
}
