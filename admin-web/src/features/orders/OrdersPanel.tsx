import { Fragment, useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import type { ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";

import type { Pagination } from "@/core/api/client";
import {
  deliveryStates,
  orderStates,
  ordersApi,
  paymentStates,
  type AdminOrder,
  type AdminOrderDetail,
  type DeliveryState,
  type Order,
  type OrderQuery,
  type OrderState,
  type PaymentState,
} from "./ordersApi";

const newKey = () => crypto.randomUUID();

/**
 * The order states a cash-on-delivery order can have its cash recorded in.
 *
 * `AdminOrderService::CASH_COLLECTABLE`, kept here only to decide whether the
 * button is worth showing: the endpoint refuses every other state with
 * INVALID_STATE_TRANSITION, and this screen does not offer an action it knows
 * the server will refuse.
 */
const cashCollectable = new Set([
  "confirmed",
  "picking",
  "packed",
  "handed_to_carrier",
  "delivered",
]);

const stateLabels: Record<OrderState, [string, string]> = {
  created: ["Created", "تم الإنشاء"],
  awaiting_payment: ["Awaiting payment", "بانتظار الدفع"],
  confirmed: ["Confirmed", "مؤكد"],
  picking: ["Picking", "قيد التجهيز"],
  packed: ["Packed", "تم التغليف"],
  handed_to_carrier: ["Handed to carrier", "سلّم للناقل"],
  delivered: ["Delivered", "تم التوصيل"],
  cancelled: ["Cancelled", "ملغي"],
  return_to_sender: ["Return to sender", "راجع للمرسل"],
  return_in_progress: ["Return in progress", "المرتجع قيد التنفيذ"],
  closed: ["Closed", "مغلق"],
  exception: ["Exception", "استثناء"],
};

const paymentLabels: Record<PaymentState, [string, string]> = {
  unpaid: ["Unpaid", "غير مدفوع"],
  pending: ["Payment pending", "الدفع معلق"],
  unknown: ["Payment unknown", "الدفع غير معروف"],
  paid: ["Paid", "مدفوع"],
  failed: ["Payment failed", "فشل الدفع"],
  review_required: ["Payment needs review", "الدفع يحتاج مراجعة"],
};

const deliveryLabels: Record<DeliveryState, [string, string]> = {
  not_dispatched: ["Not dispatched", "لم يُرسل"],
  handed_over: ["Handed over", "تم التسليم للناقل"],
  in_delivery: ["In delivery", "في الطريق"],
  delivered: ["Delivered", "تم التوصيل"],
  rts_pending: ["Return pending", "مرتجع معلق"],
  rts_received: ["Return received", "تم استلام المرتجع"],
  exception: ["Exception", "استثناء"],
};

/**
 * What the buyer ordered, what he paid and where it goes (F04-API-010/011), and
 * the two commands this sequence authorizes: confirming a transfer order
 * (F04-API-020) and recording the cash on a cash-on-delivery one (F04-API-022).
 *
 * The customer's payment screenshot is read through F04-API-021, and only when
 * he asks for it: an order with no screenshot answers 404, which is a fact about
 * that order rather than an error worth printing on the row.
 */
export function OrdersPanel({
  owner,
  pickingSeam,
  dispatchSeam,
  id = "orders",
  onAuthorizationFailure,
}: {
  owner: boolean;
  /**
   * The seam that turns a confirmed order into something to pick, supplied by the shell rather than imported: the
   * order feature may not import the picking feature (ARCH-WEB-003), and the seam needs the order this panel holds.
   */
  pickingSeam?: (args: {
    order: AdminOrderDetail;
    etag: string;
    onStarted: () => Promise<void>;
  }) => ReactNode;
  /**
   * The seam that hands a packed order over to a carrier, supplied by the shell for the same reason the picking seam
   * is: the order feature may not import the picking feature (ARCH-WEB-003), and the seam needs the order this panel
   * holds - including the pick's status, which is the gate the server applies.
   */
  dispatchSeam?: (args: {
    order: AdminOrderDetail;
    etag: string;
    onDispatched: () => Promise<void>;
  }) => ReactNode;
  id?: string;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [rows, setRows] = useState<AdminOrder[] | null>(null);
  const [pagination, setPagination] = useState<Pagination | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const [search, setSearch] = useState("");
  const [orderState, setOrderState] = useState("");
  const [paymentState, setPaymentState] = useState("");
  const [deliveryState, setDeliveryState] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [sortBy, setSortBy] = useState<"id" | "created_at">("created_at");
  const [sortDirection, setSortDirection] = useState<"asc" | "desc">("desc");
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(20);

  /**
   * Whether the person narrowed the list themselves. The empty message may only blame the filters when one is set;
   * an unfiltered empty list means the shop has taken no orders, and saying "no orders match these filters" there is a
   * small untruth that reads as the console guessing. Sorting and page size are not filters: they cannot empty a list.
   */
  const filtered =
    search !== "" ||
    orderState !== "" ||
    paymentState !== "" ||
    deliveryState !== "" ||
    from !== "" ||
    to !== "";

  const [detail, setDetail] = useState<{
    row: AdminOrderDetail;
    etag: string;
  }>();
  const [proof, setProof] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const detailRequest = useRef<AbortController | undefined>(undefined);
  const proofRequest = useRef<AbortController | undefined>(undefined);
  const proofUrl = useRef<string | null>(null);

  const releaseProof = useCallback(() => {
    proofRequest.current?.abort();
    if (proofUrl.current !== null) {
      URL.revokeObjectURL(proofUrl.current);
      proofUrl.current = null;
    }
    setProof(null);
  }, []);

  useEffect(() => releaseProof, [releaseProof]);

  const query = useCallback((): OrderQuery => {
    return {
      search,
      order_state: orderState === "" ? undefined : (orderState as OrderState),
      payment_state:
        paymentState === "" ? undefined : (paymentState as PaymentState),
      delivery_state:
        deliveryState === "" ? undefined : (deliveryState as DeliveryState),
      from,
      to,
      sort_by: sortBy,
      sort_direction: sortDirection,
      page,
      per_page: perPage,
    };
  }, [
    search,
    orderState,
    paymentState,
    deliveryState,
    from,
    to,
    sortBy,
    sortDirection,
    page,
    perPage,
  ]);

  const load = useCallback(
    async (signal: AbortSignal) => {
      setError(null);
      try {
        const result = await ordersApi.list(query(), signal);
        if (signal.aborted) return;
        setRows(result.body.data);
        setPagination(result.body.pagination);
      } catch (failure) {
        if (
          signal.aborted ||
          (failure instanceof ApiError && failure.kind === "cancelled")
        )
          return;
        const refusal = refusalFor(failure, t);
        if (refusal !== null) {
          // A refused read is not an empty order book: the rows are cleared so nothing stale stands, and the empty
          // sentence is gated on there being no error.
          setRows([]);
          setPagination(null);
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
        setRows([]);
        setPagination(null);
        setError(
          failureSentence(
            failure,
            t,
            "Could not load the orders.",
            "تعذر تحميل الطلبات.",
          ),
        );
      }
    },
    [onAuthorizationFailure, query, t],
  );

  useEffect(() => {
    const controller = new AbortController();
    void load(controller.signal);
    return () => controller.abort();
  }, [load]);

  const open = useCallback(
    async (idValue: string) => {
      detailRequest.current?.abort();
      releaseProof();
      const controller = new AbortController();
      detailRequest.current = controller;
      setError(null);
      setNotice(null);
      setReason("");
      try {
        const result = await ordersApi.order(idValue, controller.signal);
        if (controller.signal.aborted) return;
        setDetail({ row: result.body.data, etag: result.etag ?? "" });
      } catch (failure) {
        if (
          controller.signal.aborted ||
          (failure instanceof ApiError && failure.kind === "cancelled")
        )
          return;
        if (failure instanceof ApiError && failure.status === 403) {
          const refusal = refusalFor(failure, t);
          if (refusal !== null) {
            setError(refusal);
            await onAuthorizationFailure?.();
            return;
          }
        }
        setError(
          failureSentence(
            failure,
            t,
            "Could not open that order.",
            "تعذر فتح هذا الطلب.",
          ),
        );
      }
    },
    [onAuthorizationFailure, releaseProof, t],
  );

  /**
   * A command answers with the buyer's `Order`, which carries no customer id, so
   * the row he opened supplies the one the command result does not send.
   */
  const applyCommand = useCallback(
    (result: Order | AdminOrder, etag: string | undefined) => {
      setDetail((current) =>
        current === undefined
          ? current
          : {
              row: {
                ...result,
                customer_id: current.row.customer_id,
                // A command answers with the buyer's order, which carries no holds. The ones already read stay
                // until the next open() re-reads them, and the picking seam refuses on its own if one has lapsed.
                reservations: current.row.reservations,
                // The same for the pick: a command answers with the buyer's order, which never carries one.
                pick: current.row.pick,
              },
              etag: etag ?? current.etag,
            },
      );
      setRows((current) =>
        current === null
          ? current
          : current.map((row) =>
              row.id === result.id
                ? { ...result, customer_id: row.customer_id }
                : row,
            ),
      );
    },
    [],
  );

  const refuse = useCallback(
    (failure: unknown, fallback: string) => {
      if (failure instanceof ApiError && failure.status === 409) {
        const named: Record<string, [string, string]> = {
          INVALID_STATE_TRANSITION: [
            "The order is no longer in a state that accepts this action.",
            "الطلب لم يعد في حالة تقبل هذا الإجراء.",
          ],
          NOT_CASH_ON_DELIVERY: [
            "Only a cash-on-delivery order records its cash here.",
            "تسجيل النقد متاح لطلب الدفع عند الاستلام فقط.",
          ],
          PAYMENT_ALREADY_RECORDED: [
            "The cash for this order is already recorded.",
            "نقد هذا الطلب مسجل بالفعل.",
          ],
          POLICY_NOT_APPROVED: [
            "This action waits on a policy decision, so nothing was changed.",
            "هذا الإجراء ينتظر قرارًا تنظيميًا، ولم يتغير شيء.",
          ],
        };
        const known =
          failure.code === undefined ? undefined : named[failure.code];
        setError(known === undefined ? fallback : t(known[0], known[1]));
        return;
      }
      setError(fallback);
    },
    [t],
  );

  const command = useCallback(
    async (
      action: (
        idValue: string,
        key: string,
      ) => Promise<{
        body: { data: Order };
        etag?: string;
      }>,
      success: [string, string],
      fallback: [string, string],
    ) => {
      if (detail === undefined) return;
      setBusy(true);
      setError(null);
      setNotice(null);
      try {
        const result = await action(detail.row.id, newKey());
        applyCommand(result.body.data, result.etag);
        setNotice(t(success[0], success[1]));
      } catch (failure) {
        if (failure instanceof ApiError && failure.status === 403) {
          const refusal = commandRefusalFor(failure, t);
          if (refusal !== null) {
            setError(refusal);
            await onAuthorizationFailure?.();
            return;
          }
        }
        refuse(failure, t(fallback[0], fallback[1]));
      } finally {
        setBusy(false);
      }
    },
    [applyCommand, detail, onAuthorizationFailure, refuse, t],
  );

  /**
   * The cancel the projection offered, decided against the version this panel
   * read and recorded with the reason the operator typed. A 412 means someone
   * else moved the order first, so the cancel did not happen and the panel says
   * so rather than showing a state the server never wrote.
   */
  const cancel = useCallback(async () => {
    if (detail === undefined) return;
    const written = reason.trim();
    if (written === "" || detail.etag === "") return;
    setBusy(true);
    setError(null);
    setNotice(null);
    const edit = `${detail.etag}:${written}`;
    try {
      const result = await ordersApi.cancel(
        detail.row.id,
        cancelKeyFor(edit),
        detail.etag,
        written,
      );
      // The list row is the order too: a cancel that leaves it reading
      // "confirmed" with a cancel offer is the screen contradicting the server.
      applyCommand(result.body.data, result.etag);
      cancelKey.current = null;
      setReason("");
      setNotice(t("Order cancelled.", "تم إلغاء الطلب."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      if (failure instanceof ApiError && failure.status === 412) {
        setError(
          t(
            "The order changed since you read it, so nothing was cancelled. Open it again and decide on what is there now.",
            "تغيّر الطلب بعد قراءتك له، ولم يُلغَ شيء. أعد فتحه وقرر بناءً على حالته الآن.",
          ),
        );
        return;
      }
      refuse(failure, t("Could not cancel the order.", "تعذر إلغاء الطلب."));
    } finally {
      setBusy(false);
    }
  }, [applyCommand, detail, onAuthorizationFailure, reason, refuse, t]);

  // The key belongs to the decision it was minted for: a retry of the same
  // version and the same reason is the same cancel, not a second one.
  const cancelKey = useRef<{ edit: string; key: string } | null>(null);
  const cancelKeyFor = (edit: string) => {
    if (cancelKey.current === null || cancelKey.current.edit !== edit) {
      cancelKey.current = { edit, key: newKey() };
    }
    return cancelKey.current.key;
  };

  const showProof = useCallback(async () => {
    if (detail === undefined) return;
    releaseProof();
    const controller = new AbortController();
    proofRequest.current = controller;
    setError(null);
    try {
      const result = await ordersApi.paymentProof(
        detail.row.id,
        controller.signal,
      );
      if (controller.signal.aborted) return;
      const url = URL.createObjectURL(result.body);
      proofUrl.current = url;
      setProof(url);
    } catch (failure) {
      if (
        controller.signal.aborted ||
        (failure instanceof ApiError && failure.kind === "cancelled")
      )
        return;
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = refusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      if (failure instanceof ApiError && failure.status === 404) {
        setNotice(
          t(
            "No payment screenshot was uploaded for this order.",
            "لم يُرفع إيصال دفع لهذا الطلب.",
          ),
        );
        return;
      }
      setError(
        failureSentence(
          failure,
          t,
          "Could not load the payment screenshot.",
          "تعذر تحميل إيصال الدفع.",
        ),
      );
    }
  }, [detail, onAuthorizationFailure, releaseProof, t]);

  // The API sends UTC to the microsecond; he reads a local date and time.
  // The cancel needs a version to be decided against and a reason to be
  // recorded; without either the button would send a request the endpoint refuses.
  const canCancel =
    owner &&
    detail !== undefined &&
    detail.etag !== "" &&
    reason.trim() !== "" &&
    !busy;

  const moment = (value: string | null) => formatMoment(value, ar);

  const label = <K extends string>(
    labels: Record<K, [string, string]>,
    value: K,
  ) => t(labels[value][0], labels[value][1]);

  const filter = (apply: () => void) => {
    apply();
    setPage(1);
    setDetail(undefined);
    releaseProof();
  };

  const goToPage = (next: number) => {
    setPage(next);
    setDetail(undefined);
    releaseProof();
  };

  const canConfirm = owner && detail?.row.order_state === "created";
  const canCollect =
    owner === true &&
    detail?.row.payment_method === "cod" &&
    detail?.row.payment_state !== "paid" &&
    cashCollectable.has(detail?.row.order_state ?? "");

  return (
    <section id={id} className="admin-panel">
      <h2>{t("Orders", "الطلبات")}</h2>
      <p>
        {t(
          "Every order placed in the shop, the state it is in, and what it is worth.",
          "كل طلب في المتجر وحالته وقيمته.",
        )}
      </p>
      {notice !== null && <p role="status">{notice}</p>}
      {error !== null && <p role="alert">{error}</p>}

      <div className="admin-form-grid">
        <label className="admin-field">
          <span>{t("Order number", "رقم الطلب")}</span>
          <input
            type="search"
            value={search}
            aria-label={t("Search orders", "البحث في الطلبات")}
            onChange={(event) => filter(() => setSearch(event.target.value))}
          />
        </label>
        <label className="admin-field">
          <span>{t("Order state", "حالة الطلب")}</span>
          <select
            value={orderState}
            aria-label={t("Order state filter", "تصفية حالة الطلب")}
            onChange={(event) =>
              filter(() => setOrderState(event.target.value))
            }
          >
            <option value="">{t("All states", "كل الحالات")}</option>
            {orderStates.map((state) => (
              <option key={state} value={state}>
                {label(stateLabels, state)}
              </option>
            ))}
          </select>
        </label>
        <label className="admin-field">
          <span>{t("Payment state", "حالة الدفع")}</span>
          <select
            value={paymentState}
            aria-label={t("Payment state filter", "تصفية حالة الدفع")}
            onChange={(event) =>
              filter(() => setPaymentState(event.target.value))
            }
          >
            <option value="">
              {t("All payment states", "كل حالات الدفع")}
            </option>
            {paymentStates.map((state) => (
              <option key={state} value={state}>
                {label(paymentLabels, state)}
              </option>
            ))}
          </select>
        </label>
        <label className="admin-field">
          <span>{t("Delivery state", "حالة التوصيل")}</span>
          <select
            value={deliveryState}
            aria-label={t("Delivery state filter", "تصفية حالة التوصيل")}
            onChange={(event) =>
              filter(() => setDeliveryState(event.target.value))
            }
          >
            <option value="">
              {t("All delivery states", "كل حالات التوصيل")}
            </option>
            {deliveryStates.map((state) => (
              <option key={state} value={state}>
                {label(deliveryLabels, state)}
              </option>
            ))}
          </select>
        </label>
        <label className="admin-field">
          <span>{t("Placed from", "تاريخ الإنشاء من")}</span>
          <input
            type="date"
            value={from}
            aria-label={t("Orders placed from", "الطلبات من تاريخ")}
            onChange={(event) => filter(() => setFrom(event.target.value))}
          />
        </label>
        <label className="admin-field">
          <span>{t("Placed to", "تاريخ الإنشاء إلى")}</span>
          <input
            type="date"
            value={to}
            aria-label={t("Orders placed to", "الطلبات إلى تاريخ")}
            onChange={(event) => filter(() => setTo(event.target.value))}
          />
        </label>
        <label className="admin-field">
          <span>{t("Sort orders", "ترتيب الطلبات")}</span>
          <select
            value={sortBy}
            aria-label={t("Sort orders by", "ترتيب الطلبات حسب")}
            onChange={(event) =>
              filter(() => setSortBy(event.target.value as "id" | "created_at"))
            }
          >
            <option value="created_at">
              {t("Date placed", "تاريخ الإنشاء")}
            </option>
            <option value="id">{t("Order id", "معرّف الطلب")}</option>
          </select>
        </label>
        <label className="admin-field">
          <span>{t("Sort direction", "اتجاه الترتيب")}</span>
          <select
            value={sortDirection}
            aria-label={t("Sort orders direction", "اتجاه ترتيب الطلبات")}
            onChange={(event) =>
              filter(() =>
                setSortDirection(event.target.value as "asc" | "desc"),
              )
            }
          >
            <option value="asc">{t("Oldest first", "الأقدم أولًا")}</option>
            <option value="desc">{t("Newest first", "الأحدث أولًا")}</option>
          </select>
        </label>
        <label className="admin-field">
          <span>{t("Page size", "حجم الصفحة")}</span>
          <select
            value={perPage}
            aria-label={t("Orders page size", "حجم صفحة الطلبات")}
            onChange={(event) =>
              filter(() => setPerPage(Number(event.target.value)))
            }
          >
            <option value={10}>10</option>
            <option value={20}>20</option>
            <option value={50}>50</option>
            <option value={100}>100</option>
          </select>
        </label>
      </div>

      {rows === null && error === null && (
        <p>{t("Loading…", "جارٍ التحميل…")}</p>
      )}
      {error === null && rows !== null && rows.length === 0 && (
        <p>
          {filtered
            ? t("No orders match these filters.", "لا توجد طلبات بهذه التصفية.")
            : t("No orders yet.", "لا توجد طلبات بعد.")}
        </p>
      )}

      {rows !== null && rows.length > 0 && (
        <div
          className="admin-table-wrap"
          role="region"
          aria-label={t("Order history", "سجل الطلبات")}
          tabIndex={0}
        >
          <table className="admin-table">
            <caption className="sr-only">{t("Orders", "الطلبات")}</caption>
            <thead>
              <tr>
                <th scope="col">{t("Order", "الطلب")}</th>
                <th scope="col">{t("Placed", "تاريخ الإنشاء")}</th>
                <th scope="col">{t("State", "الحالة")}</th>
                <th scope="col">{t("Payment", "الدفع")}</th>
                <th scope="col">{t("Delivery", "التوصيل")}</th>
                <th scope="col">{t("Total", "الإجمالي")}</th>
                <th scope="col">{t("Actions", "إجراءات")}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>{row.order_number}</td>
                  <td>{moment(row.created_at)}</td>
                  <td>{label(stateLabels, row.order_state)}</td>
                  <td>
                    {label(paymentLabels, row.payment_state)} ·{" "}
                    {row.payment_method === "cod"
                      ? t("Cash on delivery", "الدفع عند الاستلام")
                      : t("Online transfer", "تحويل أونلاين")}
                  </td>
                  <td>{label(deliveryLabels, row.delivery_state)}</td>
                  <td>
                    {row.grand_total} {row.currency}
                  </td>
                  <td>
                    <button
                      type="button"
                      className="admin-button-secondary"
                      onClick={() => void open(row.id)}
                    >
                      {t("Open order", "فتح الطلب")}
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {pagination !== null && (
        <div className="admin-actions">
          <button
            type="button"
            className="admin-button-secondary"
            disabled={pagination.current_page <= 1}
            onClick={() => goToPage(pagination.current_page - 1)}
          >
            {t("Previous", "السابق")}
          </button>
          <span className="admin-status">
            {t(
              `Page ${pagination.current_page} of ${pagination.last_page} · ${pagination.total} orders`,
              `صفحة ${pagination.current_page} من ${pagination.last_page} · ${pagination.total} طلب`,
            )}
          </span>
          <button
            type="button"
            className="admin-button-secondary"
            disabled={!pagination.has_more}
            onClick={() => goToPage(pagination.current_page + 1)}
          >
            {t("Next", "التالي")}
          </button>
        </div>
      )}

      {detail !== undefined && (
        <div className="admin-card">
          <h3 className="admin-section-title">
            {t("Order", "الطلب")} {detail.row.order_number}
          </h3>
          <dl className="admin-details">
            <dt>{t("State", "الحالة")}</dt>
            <dd>{label(stateLabels, detail.row.order_state)}</dd>
            <dt>{t("Payment", "الدفع")}</dt>
            <dd>
              {label(paymentLabels, detail.row.payment_state)} ·{" "}
              {detail.row.payment_method === "cod"
                ? t("Cash on delivery", "الدفع عند الاستلام")
                : t("Online transfer", "تحويل أونلاين")}
            </dd>
            <dt>{t("Delivery", "التوصيل")}</dt>
            <dd>{label(deliveryLabels, detail.row.delivery_state)}</dd>
            <dt>{t("Confirmed at", "تاريخ التأكيد")}</dt>
            <dd>
              {moment(detail.row.confirmed_at) ??
                t("Not confirmed", "غير مؤكد")}
            </dd>
            <dt>{t("Self-cancel until", "إلغاء ذاتي حتى")}</dt>
            <dd>
              {moment(detail.row.self_cancel_until) ??
                t("Closed", "انتهت المدة")}
            </dd>
            <dt>{t("Version", "الإصدار")}</dt>
            <dd>{detail.row.version}</dd>
            {detail.row.refund_state !== "none" && (
              <>
                <dt>{t("Refund", "الاسترداد")}</dt>
                <dd>
                  {detail.row.refund_state === "owed"
                    ? t("Owed, settled by hand", "مستحق، يُسدد يدويًا")
                    : t("Settled", "تم تسديده")}
                  {" · "}
                  {t("order total", "إجمالي الطلب")} {detail.row.grand_total}{" "}
                  {detail.row.currency}
                </dd>
              </>
            )}
          </dl>

          {pickingSeam?.({
            order: detail.row,
            etag: detail.etag,
            onStarted: async () => {
              // The order moves to `picking` when a pick is created, so the detail is re-read rather than patched
              // here: the screen shows what the server says, not what the button assumed.
              await open(detail.row.id);
            },
          })}

          {dispatchSeam === undefined ? null : (
            // Keyed by the order: the seam holds a staged document in its own state, and `open()` does not clear the
            // detail while it fetches, so without this an order opened after another keeps the first one's document and
            // would hand it over with the second order's shipment.
            <Fragment key={detail.row.id}>
              {dispatchSeam({
                order: detail.row,
                etag: detail.etag,
                onDispatched: async () => {
                  // A handover moves the order to `handed_to_carrier` and consumes its holds, so the detail is
                  // re-read for the same reason: the seam's own gate then reads the state the server recorded.
                  await open(detail.row.id);
                },
              })}
            </Fragment>
          )}

          <div
            className="admin-table-wrap"
            role="region"
            aria-label={t("Items in this order", "أصناف هذا الطلب")}
            tabIndex={0}
          >
            <table className="admin-table">
              <caption className="sr-only">
                {t("Order lines", "أسطر الطلب")}
              </caption>
              <thead>
                <tr>
                  <th scope="col">{t("Product", "المنتج")}</th>
                  <th scope="col">{t("Pack", "العبوة")}</th>
                  <th scope="col">{t("Quantity", "الكمية")}</th>
                  <th scope="col">{t("Unit price", "سعر الوحدة")}</th>
                  <th scope="col">{t("Line total", "إجمالي السطر")}</th>
                </tr>
              </thead>
              <tbody>
                {detail.row.items.map((item) => (
                  <tr key={item.line_key}>
                    <td>
                      {ar ? item.name_ar_snapshot : item.name_en_snapshot}{" "}
                      <span className="admin-status">
                        {item.sku_code_snapshot}
                      </span>
                    </td>
                    <td>{item.pack_snapshot}</td>
                    <td>{item.quantity}</td>
                    <td>{item.unit_price}</td>
                    <td>{item.line_total}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <dl className="admin-details">
            <dt>{t("Subtotal", "الإجمالي الفرعي")}</dt>
            <dd>
              {detail.row.subtotal} {detail.row.currency}
            </dd>
            <dt>{t("Discount", "الخصم")}</dt>
            <dd>
              {detail.row.discount_total} {detail.row.currency}
            </dd>
            <dt>{t("Tax", "الضريبة")}</dt>
            <dd>
              {detail.row.tax_total ?? "0.00"} {detail.row.currency}
            </dd>
            <dt>{t("Delivery fee", "رسوم التوصيل")}</dt>
            <dd>
              {detail.row.delivery_fee ?? "0.00"} {detail.row.currency}
            </dd>
            <dt>{t("Total", "الإجمالي")}</dt>
            <dd>
              {detail.row.grand_total} {detail.row.currency}
            </dd>
          </dl>

          {detail.row.address === null ? (
            <p>
              {t("This order carries no address.", "لا يوجد عنوان لهذا الطلب.")}
            </p>
          ) : (
            <div>
              <h4>{t("Deliver to", "التوصيل إلى")}</h4>
              <p>
                {detail.row.address.recipient_name} ·{" "}
                {detail.row.address.mobile}
              </p>
              <p>
                {detail.row.address.street_details}
                {detail.row.address.region_label === null
                  ? ""
                  : ` · ${detail.row.address.region_label}`}
              </p>
              {detail.row.address.delivery_notes !== null && (
                <p>{detail.row.address.delivery_notes}</p>
              )}
            </div>
          )}

          {proof !== null && (
            <img
              src={proof}
              alt={t("Payment screenshot", "إيصال الدفع")}
              className="admin-proof"
            />
          )}

          <div className="admin-actions">
            {canConfirm && (
              <button
                className="admin-button-secondary"
                type="button"
                disabled={busy}
                onClick={() =>
                  void command(
                    ordersApi.confirm,
                    ["Order confirmed.", "تم تأكيد الطلب."],
                    ["Could not confirm the order.", "تعذر تأكيد الطلب."],
                  )
                }
              >
                {t("Confirm the payment", "تأكيد الدفع")}
              </button>
            )}
            {canCollect && (
              <button
                className="admin-button-secondary"
                type="button"
                disabled={busy}
                onClick={() =>
                  void command(
                    ordersApi.markCollected,
                    ["Cash recorded.", "تم تسجيل النقد."],
                    ["Could not record the cash.", "تعذر تسجيل النقد."],
                  )
                }
              >
                {t("Record the cash", "تسجيل النقد")}
              </button>
            )}
            {owner && (
              <button
                type="button"
                className="admin-button-secondary"
                disabled={busy}
                onClick={() => void showProof()}
              >
                {t("Show the payment screenshot", "عرض إيصال الدفع")}
              </button>
            )}
            <button
              type="button"
              className="admin-button-secondary"
              onClick={() => {
                setDetail(undefined);
                releaseProof();
              }}
            >
              {t("Close", "إغلاق")}
            </button>
          </div>
          {owner && detail.row.allowed_actions.includes("cancel") && (
            <div className="admin-card">
              <h4>{t("Cancel this order", "إلغاء هذا الطلب")}</h4>
              <p>
                {detail.row.payment_state === "paid"
                  ? t(
                      "The payment for this order is verified, so cancelling records a refund you owe. The amount it owes is the order total:",
                      "الدفع مؤكد، لذلك يسجل الإلغاء مبلغًا مستحقًا عليك. المبلغ المستحق هو إجمالي الطلب:",
                    )
                  : t(
                      "The payment for this order is not verified, so cancelling is free and no refund is recorded.",
                      "الدفع غير مؤكد، لذلك الإلغاء مجاني ولا يُسجل استرداد.",
                    )}
              </p>
              {detail.row.payment_state === "paid" && (
                <p>
                  <strong>
                    {detail.row.grand_total} {detail.row.currency}
                  </strong>{" "}
                  {t("order total", "إجمالي الطلب")}
                </p>
              )}
              <label htmlFor="cancel-reason">
                {t("Why this order is cancelled", "سبب إلغاء هذا الطلب")}
              </label>
              <textarea
                id="cancel-reason"
                maxLength={500}
                required
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
              <button
                className="admin-button-secondary"
                type="button"
                disabled={!canCancel}
                onClick={() => void cancel()}
              >
                {t("Cancel this order", "إلغاء هذا الطلب")}
              </button>
              {detail.etag === "" && (
                <p role="alert">
                  {t(
                    "This order was read without a version, so a cancel cannot be decided against it. Open the order again.",
                    "قُرئ هذا الطلب بدون إصدار، لذلك لا يمكن حسم الإلغاء. أعد فتح الطلب.",
                  )}
                </p>
              )}
            </div>
          )}
        </div>
      )}
    </section>
  );
}
