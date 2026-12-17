import { useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";
import { StorefrontChrome } from "@/core/ui/StorefrontChrome";
import { formatMoment, formatMoney } from "@/core/utils";
import { ordersApi, type CustomerOrder } from "./ordersApi";

/** The order states the API uses, said in the buyer's language. */
const states: Record<string, [string, string]> = {
  created: ["Placed, waiting for the shop", "تم الطلب، في انتظار المتجر"],
  awaiting_payment: ["Waiting for the transfer", "في انتظار التحويل"],
  confirmed: ["Confirmed", "مؤكد"],
  picking: ["Being prepared", "قيد التجهيز"],
  packed: ["Packed", "تم التغليف"],
  handed_to_carrier: ["With the courier", "مع المندوب"],
  delivered: ["Delivered", "تم التسليم"],
  cancelled: ["Cancelled", "ملغي"],
  return_to_sender: ["Returning to the shop", "عائد إلى المتجر"],
  return_in_progress: ["Return in progress", "مرتجع قيد التنفيذ"],
  closed: ["Closed", "مغلق"],
  exception: ["Needs the shop's attention", "يحتاج متابعة من المتجر"],
};

export function stateLabel(code: string, ar: boolean) {
  const pair = states[code];
  if (pair === undefined) return code;
  return ar ? pair[1] : pair[0];
}

/**
 * The buyer's own orders, newest first.
 *
 * The API is the one that scopes them to the session, so this screen filters
 * nothing and asks for the order it wants to read: newest first, ten at a time.
 */
export function OrdersPage({ signedIn }: { signedIn: boolean }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);

  const [page, setPage] = useState(1);
  const [orders, setOrders] = useState<CustomerOrder[] | null>(null);
  const [lastPage, setLastPage] = useState(1);
  // A failed read is its own state, not the same as still reading: a buyer who
  // is left on "Loading…" has no way to tell a slow shop from a broken one.
  const [state, setState] = useState<"loading" | "ready" | "failed">("loading");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    if (!signedIn) return;
    const controller = new AbortController();
    setOrders(null);
    setState("loading");
    ordersApi
      .list(page, controller.signal)
      .then((result) => {
        if (controller.signal.aborted) return;
        setOrders(result.body.data);
        setLastPage(result.body.pagination.last_page);
        setState("ready");
      })
      .catch(() => {
        if (!controller.signal.aborted) setState("failed");
      });
    return () => controller.abort();
  }, [page, signedIn, attempt]);

  return (
    <StorefrontChrome>
      <h1 className="page-title">{t("My orders", "طلباتي")}</h1>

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

      {signedIn && state === "loading" && (
        <p>{t("Loading…", "جارٍ التحميل…")}</p>
      )}

      {signedIn && state === "failed" && (
        <>
          <p className="shop-product-hint" role="alert">
            {t(
              "Your orders could not be loaded. Nothing was lost: try again.",
              "تعذر تحميل طلباتك. لم يضع شيء: حاول مرة أخرى.",
            )}
          </p>
          <button
            type="button"
            className="button-secondary"
            onClick={() => setAttempt((current) => current + 1)}
          >
            {t("Try again", "حاول مرة أخرى")}
          </button>
          <Link className="button-quiet" to="/">
            {t("Back to the shop", "العودة إلى المتجر")}
          </Link>
        </>
      )}

      {signedIn &&
        state === "ready" &&
        orders !== null &&
        orders.length === 0 && (
          <>
            <p className="shop-empty">
              {t("You have not ordered yet.", "لم تقم بأي طلب بعد.")}
            </p>
            <Link className="button-primary" to="/catalogue">
              {t("Browse the catalogue", "تصفح المتجر")}
            </Link>
          </>
        )}

      {signedIn &&
        state === "ready" &&
        orders !== null &&
        orders.length > 0 && (
          <div
            className="shop-table-scroll"
            role="region"
            aria-label={t("My orders", "طلباتي")}
            tabIndex={0}
          >
            <table className="shop-table">
              <thead>
                <tr>
                  <th scope="col">{t("Order", "الطلب")}</th>
                  <th scope="col">{t("Placed", "تاريخ الطلب")}</th>
                  <th scope="col">{t("State", "الحالة")}</th>
                  <th scope="col">{t("Total", "الإجمالي")}</th>
                  <th scope="col">{t("Payment", "الدفع")}</th>
                </tr>
              </thead>
              <tbody>
                {orders.map((order) => (
                  <tr key={order.id}>
                    <td>
                      <Link to={`/orders/${order.id}`}>
                        <span dir="ltr">{order.order_number}</span>
                      </Link>
                    </td>
                    <td>
                      {formatMoment(order.created_at, ar ? "ar" : "en") ?? "—"}
                    </td>
                    <td>{stateLabel(order.order_state, ar)}</td>
                    <td dir="ltr">{formatMoney(order.grand_total) ?? "—"}</td>
                    <td>
                      {order.payment_method === "cod"
                        ? t("Cash on delivery", "الدفع عند الاستلام")
                        : t("Transfer", "تحويل")}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

      {signedIn && state === "ready" && lastPage > 1 && (
        <div className="shop-paging">
          <button
            type="button"
            className="button-secondary"
            disabled={page <= 1}
            onClick={() => setPage((current) => Math.max(1, current - 1))}
          >
            {t("Newer", "الأحدث")}
          </button>
          <span className="shop-product-hint">
            {t(`Page ${page} of ${lastPage}`, `صفحة ${page} من ${lastPage}`)}
          </span>
          <button
            type="button"
            className="button-secondary"
            disabled={page >= lastPage}
            onClick={() => setPage((current) => current + 1)}
          >
            {t("Older", "الأقدم")}
          </button>
        </div>
      )}
    </StorefrontChrome>
  );
}
