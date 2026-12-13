import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link, useParams } from "react-router";
import { ApiError } from "@/core/api/client";
import { ShopShell } from "@/core/ui/ShopShell";
import { formatMoment, formatMoney } from "@/core/utils";
import { ordersApi, type CustomerOrder } from "./ordersApi";
import { stateLabel } from "./OrdersPage";

/**
 * One of the buyer's own orders.
 *
 * The detail is scoped to the session on the server, so an id that belongs to
 * somebody else answers the same 404 as one that never existed: this screen
 * says the order is not here and does not guess that it belongs to someone.
 */
export function OrderPage({ signedIn }: { signedIn: boolean }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const { orderId } = useParams();

  const [order, setOrder] = useState<CustomerOrder | null | undefined>(
    undefined,
  );

  useEffect(() => {
    if (!signedIn || orderId === undefined) return;
    const controller = new AbortController();
    ordersApi
      .show(orderId, controller.signal)
      .then((result) => {
        if (!controller.signal.aborted) setOrder(result.body.data);
      })
      .catch((cause) => {
        if (controller.signal.aborted) return;
        setOrder(
          cause instanceof ApiError && cause.status === 404 ? null : undefined,
        );
      });
    return () => controller.abort();
  }, [orderId, signedIn]);

  const name = (item: {
    name_ar_snapshot: string;
    name_en_snapshot: string;
  }) => (ar ? item.name_ar_snapshot : item.name_en_snapshot);

  return (
    <ShopShell>
      <h1 className="page-title">
        {order === null
          ? t("This order is not here", "هذا الطلب غير موجود")
          : t("Order", "الطلب")}{" "}
        {order != null && <span dir="ltr">{order.order_number}</span>}
      </h1>

      {!signedIn && (
        <>
          <Link className="button-primary" to="/account?next=%2Forders">
            {t("Sign in to see your orders", "سجّل الدخول لرؤية طلباتك")}
          </Link>
          <p className="shop-product-hint">
            {t(
              "Your orders belong to your account, so the shop asks who you are first.",
              "طلباتك مرتبطة بحسابك، لذلك يسأل المتجر من أنت أولًا.",
            )}
          </p>
        </>
      )}

      {signedIn && order === undefined && (
        <p>{t("Loading…", "جارٍ التحميل…")}</p>
      )}

      {signedIn && order === null && (
        <>
          <p className="shop-product-hint">
            {t(
              "The order you asked for is not one of yours, or it no longer exists.",
              "الطلب الذي طلبته ليس من طلباتك، أو لم يعد موجودًا.",
            )}
          </p>
          <Link className="button-secondary" to="/orders">
            {t("All my orders", "كل طلباتي")}
          </Link>
        </>
      )}

      {order != null && (
        <>
          <p className="shop-product-hint">
            {stateLabel(order.order_state, ar)} ·{" "}
            {formatMoment(order.created_at, ar ? "ar" : "en") ?? "—"}
          </p>

          <div className="shop-table-scroll">
            <table className="shop-table">
              <thead>
                <tr>
                  <th scope="col">{t("Item", "الصنف")}</th>
                  <th scope="col">{t("Pack", "العبوة")}</th>
                  <th scope="col">{t("Quantity", "الكمية")}</th>
                  <th scope="col">{t("Unit price", "سعر الوحدة")}</th>
                  <th scope="col">{t("Line total", "إجمالي السطر")}</th>
                </tr>
              </thead>
              <tbody>
                {order.items.map((item) => (
                  <tr key={item.line_key}>
                    <td>{name(item)}</td>
                    <td>{item.pack_snapshot}</td>
                    <td>{item.quantity}</td>
                    <td dir="ltr">{formatMoney(item.unit_price) ?? "—"}</td>
                    <td dir="ltr">{formatMoney(item.line_total) ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <ul className="shop-summary">
            <li>
              <span>{t("Subtotal", "الإجمالي الفرعي")}</span>
              <span dir="ltr">{formatMoney(order.subtotal) ?? "—"}</span>
            </li>
            {order.delivery_fee !== null && (
              <li>
                <span>{t("Delivery", "التوصيل")}</span>
                <span dir="ltr">{formatMoney(order.delivery_fee) ?? "—"}</span>
              </li>
            )}
          </ul>
          <p className="shop-total" data-testid="order-total">
            {t("Total", "الإجمالي")}:{" "}
            <span dir="ltr">{formatMoney(order.grand_total) ?? "—"}</span>
          </p>

          <section aria-label={t("Delivery address", "عنوان التوصيل")}>
            <h2 className="shop-rail-title">
              {t("Where it is going", "إلى أين سيذهب")}
            </h2>
            <p>{order.address.recipient_name}</p>
            <p dir="ltr">{order.address.mobile}</p>
            <p>{order.address.street_details}</p>
            <p>{order.address.region_label ?? order.address.region_code}</p>
            {order.address.delivery_notes !== null &&
              order.address.delivery_notes !== "" && (
                <p className="shop-product-hint">
                  {order.address.delivery_notes}
                </p>
              )}
          </section>

          <Link className="button-secondary" to="/orders">
            {t("All my orders", "كل طلباتي")}
          </Link>
        </>
      )}
    </ShopShell>
  );
}
