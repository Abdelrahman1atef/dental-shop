import { Link } from "react-router";
import { formatMoney } from "@/core/utils";
import type { PlacedOrder } from "./checkoutApi";

type Props = {
  placed: PlacedOrder;
  ar: boolean;
  /** The rail the buyer picked, from the owner's own option text. */
  paymentLabel: string | null;
  destination: string | null;
  instructions: string | null;
  proofSent: boolean;
  file: File | null;
  busy: string | null;
  onFile: (file: File | null) => void;
  onUpload: () => void;
  error: string | null;
};

/**
 * What the buyer sees once the order exists.
 *
 * It answers the four things they ask next: did it land, what happens now, where
 * is it going, and how do they pay. The transfer screenshot belongs here because
 * it needs the order number, which only exists after the order is placed.
 */
export function Confirmation({
  placed,
  ar,
  paymentLabel,
  destination,
  instructions,
  proofSent,
  file,
  busy,
  onFile,
  onUpload,
  error,
}: Props) {
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const orderLink = `/orders/${placed.id}`;
  const address = placed.address;

  const steps = [
    [
      "We confirm the order",
      "نتأكد من الطلب",
      "We call the number on the order to confirm it.",
      "هنتواصل معاك على نفس رقم الموبايل اللي في الطلب.",
    ],
    [
      "We pack it",
      "نجهز العبوات",
      "Packing and delivery take 2 to 4 working days.",
      "التجهيز والتوصيل من ٢ لـ ٤ أيام عمل لكل المحافظات.",
    ],
    [
      "You receive and pay",
      "تستلم وتدفع",
      "Pay the courier on delivery, or send the transfer and its screenshot.",
      "ادفع للمندوب عند الاستلام، أو حوّل وارفع صورة التحويل.",
    ],
  ] as const;

  return (
    <div className="shop-checkout">
      <section
        className="shop-card shop-checkout-card"
        aria-label={t("Order received", "تم استلام طلبك")}
      >
        <h2 className="shop-rail-title">
          {t("Order received", "تم استلام طلبك")}
        </h2>
        <p className="shop-confirm-number" data-testid="placed-number">
          {t("Order number", "رقم الطلب")}{" "}
          {/* One unbroken Latin token in an RTL line: without a break opportunity it
              overflows the viewport at 320 and is clipped at the left edge. */}
          <span className="order-number" dir="ltr">
            {placed.order_number}
          </span>
        </p>
        <p className="shop-total" data-testid="placed-total">
          {t("Total", "الإجمالي")}:{" "}
          <span dir="ltr">{formatMoney(placed.grand_total) ?? "—"}</span>
        </p>
        {paymentLabel !== null && (
          <p className="shop-product-hint" data-testid="placed-payment">
            {paymentLabel}
          </p>
        )}
        <div className="shop-confirm-actions">
          <Link className="button-primary" to={orderLink}>
            {t("Order details", "تفاصيل الطلب")}
          </Link>
          <Link className="button-secondary" to="/">
            {t("Keep shopping", "متابعة التسوق")}
          </Link>
        </div>
      </section>

      <section
        className="shop-card shop-checkout-card"
        aria-label={t("What happens next", "الخطوات القادمة")}
      >
        <h2 className="shop-rail-title">
          {t("What happens next", "الخطوات القادمة")}
        </h2>
        <ol className="shop-steps">
          {steps.map(([en, arabic, enText, arText], index) => (
            <li key={en} className="shop-step">
              <span className="shop-step-number" aria-hidden="true">
                {index + 1}
              </span>
              <span className="shop-step-body">
                <span className="shop-step-title">{t(en, arabic)}</span>
                <span className="shop-product-hint">{t(enText, arText)}</span>
              </span>
            </li>
          ))}
        </ol>
      </section>

      <section
        className="shop-card shop-checkout-card"
        aria-label={t("Delivering to", "التوصيل إلى")}
      >
        <h2 className="shop-rail-title">{t("Delivering to", "التوصيل إلى")}</h2>
        <p className="shop-confirm-address" data-testid="placed-address">
          <span>{address.recipient_name}</span>
          <span>
            {address.street_details}, {address.region_label}
          </span>
          <bdi dir="ltr">{address.mobile}</bdi>
        </p>
        {address.delivery_notes !== null &&
          address.delivery_notes.trim() !== "" && (
            <p className="shop-product-hint">{address.delivery_notes}</p>
          )}
        {/* The address is edited on the order, where the server owns the revision the
            change is made against; nothing is edited blind from here. */}
        <Link className="shop-confirm-link" to={orderLink}>
          {t("Change it", "تعديل")}
        </Link>
      </section>

      <section
        className="shop-card shop-checkout-card"
        aria-label={t("How you pay", "طريقة الدفع")}
      >
        <h2 className="shop-rail-title">{t("How you pay", "طريقة الدفع")}</h2>
        <p className="shop-confirm-method" data-testid="placed-method">
          {paymentLabel ?? t("Payment method", "طريقة الدفع")}
        </p>
        {placed.payment_method === "online" ? (
          <>
            {destination !== null && (
              <p>
                {t("Send to", "أرسل إلى")}:{" "}
                <span dir="ltr" data-testid="transfer-destination">
                  {destination}
                </span>
              </p>
            )}
            {instructions !== null && instructions !== "" && (
              <p className="shop-product-hint">{instructions}</p>
            )}
            <p className="shop-product-hint">
              {t(
                "The order is confirmed once the shop sees the transfer.",
                "يُؤكد الطلب بعد أن يرى المتجر التحويل.",
              )}
            </p>
            {proofSent ? (
              <p role="status" data-testid="proof-sent">
                {t(
                  "Screenshot received. The shop will confirm the transfer.",
                  "تم استلام الصورة. سيؤكد المتجر التحويل.",
                )}
              </p>
            ) : (
              <div className="shop-confirm-proof">
                <label className="shop-field">
                  <span>{t("Transfer screenshot", "صورة التحويل")}</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={(event) =>
                      onFile(event.target.files?.[0] ?? null)
                    }
                  />
                </label>
                <button
                  type="button"
                  className="button-primary"
                  disabled={file === null || busy === "proof"}
                  onClick={onUpload}
                >
                  {t("Send the screenshot", "إرسال الصورة")}
                </button>
              </div>
            )}
          </>
        ) : (
          <p className="shop-product-hint">
            {t(
              "Pay the courier in cash when the order arrives.",
              "ادفع للمندوب نقدًا عند وصول الطلب.",
            )}
          </p>
        )}
      </section>

      {error !== null && (
        <p className="shop-product-hint" role="alert">
          {error}
        </p>
      )}

      <section
        className="shop-card shop-checkout-card"
        aria-label={t("Need to change something?", "محتاج تعدل حاجة؟")}
      >
        <h2 className="shop-rail-title">
          {t("Need to change something?", "محتاج تعدل حاجة؟")}
        </h2>
        <p className="shop-product-hint">
          {t(
            "You can change it from your orders until packing starts.",
            "التعديل متاح من صفحة الطلبات قبل بدء التجهيز.",
          )}
        </p>
        <Link className="button-secondary" to="/orders">
          {t("My orders", "طلباتي")}
        </Link>
      </section>
    </div>
  );
}
