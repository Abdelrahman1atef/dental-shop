import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import {
  shipmentsApi,
  type ShipmentDetail,
  type ShipmentSummary,
} from "./shipmentsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const filters = { order_number: "", carrier_code: "", from: "", to: "" };

/**
 * F05-API-010 and F05-API-011: what left the shop, and the paper that says so.
 *
 * Read-only on purpose. There is no handover button, no retry and no status edit
 * here, because every one of those is a different operation with its own
 * decision, and delivery attempts and the return receipt are still unbuilt. The
 * detail shows the handover document, the moment it was staged and the moment
 * the handover consumed it as one fact; a shipment the server cannot vouch for
 * comes back as a refusal and is shown as one, never as a row with a document.
 */
export function ShipmentsPanel({
  access,
  onAuthorizationFailure,
}: {
  access: Access;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );
  const canList = access.read_operations.includes("F05-API-010");
  const canRead = access.read_operations.includes("F05-API-011");

  const [query, setQuery] = useState(filters);
  const pageRef = useRef(1);
  const [hasMore, setHasMore] = useState(false);
  const [rows, setRows] = useState<ShipmentSummary[]>([]);
  const [selected, setSelected] = useState<ShipmentDetail | null>(null);
  const [unbacked, setUnbacked] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const detailRequest = useRef<AbortController | null>(null);

  // The console's own locale and zone, so a moment reads the way every other
  // surface in the shell reads it rather than as a raw ISO string.
  const moment = useCallback(
    (iso: string) =>
      new Intl.DateTimeFormat(ar ? "ar-EG" : "en-GB", {
        dateStyle: "medium",
        timeStyle: "short",
      }).format(new Date(iso)),
    [ar],
  );

  const load = useCallback(
    async (signal: AbortSignal, requested: number) => {
      if (!canList) return;
      setError(null);
      try {
        const params: Record<string, string | number> = {
          per_page: 30,
          page: requested,
        };
        for (const [key, value] of Object.entries(query)) {
          if (value.trim() !== "") params[key] = value.trim();
        }
        const answer = await shipmentsApi.list(params, signal);
        if (signal.aborted) return;
        // Every page the server has, or a filter change would silently hide the
        // shipments past the first thirty.
        setRows((current) =>
          requested === 1
            ? answer.body.data
            : [...current, ...answer.body.data],
        );
        setHasMore(answer.body.pagination.has_more);
      } catch (failure) {
        if (
          signal.aborted ||
          (failure instanceof ApiError && failure.kind === "cancelled")
        )
          return;
        if (failure instanceof ApiError && failure.status === 403) {
          // A refusal is not an empty list. The refresh may restore the session, but the reader is told what happened
          // meanwhile: "No shipment matches." for a refused read is a false statement about their own data.
          setError(
            t(
              "The server refused this read, so this is not an empty list. Refresh the session and try again.",
              "رفض الخادم هذه القراءة، فهذه ليست قائمة فارغة. حدّث الجلسة وحاول مرة أخرى.",
            ),
          );
          await onAuthorizationFailure?.();
          return;
        }
        setError(t("Could not load shipments.", "تعذر تحميل الشحنات."));
      }
    },
    [canList, onAuthorizationFailure, query, t],
  );

  useEffect(() => {
    // A keystroke in a filter replaces the request rather than queueing behind
    // it: the answer to a query nobody is looking at any more is not an answer.
    const controller = new AbortController();
    pageRef.current = 1;
    void load(controller.signal, 1);
    return () => controller.abort();
  }, [load]);

  const more = () => {
    // The ref is what makes a double click safe: the second click reads the page the first one already asked for and
    // moves past it, rather than sending the same page twice and appending it twice.
    const next = pageRef.current + 1;
    pageRef.current = next;
    void load(new AbortController().signal, next);
  };

  if (!canList) return null;

  const open = async (shipment: ShipmentSummary) => {
    if (!canRead) return;
    detailRequest.current?.abort();
    const controller = new AbortController();
    detailRequest.current = controller;
    setError(null);
    setUnbacked(false);
    setSelected(null);
    try {
      const answer = await shipmentsApi.detail(shipment.id, controller.signal);
      if (controller.signal.aborted) return;
      setSelected(answer.body.data);
    } catch (failure) {
      if (
        controller.signal.aborted ||
        (failure instanceof ApiError && failure.kind === "cancelled")
      )
        return;
      if (failure instanceof ApiError && failure.status === 403) {
        setError(
          t(
            "The server refused this read, so nothing is shown for this shipment.",
            "رفض الخادم هذه القراءة، فلا يُعرض شيء عن هذه الشحنة.",
          ),
        );
        await onAuthorizationFailure?.();
        return;
      }
      // The server refuses a shipment whose handover document its own handover
      // never consumed. Saying so is the honest rendering: the alternative is a
      // detail page that shows a document the record cannot back.
      if (failure instanceof ApiError && failure.status === 409) {
        setUnbacked(true);
        return;
      }
      setError(t("Could not load the shipment.", "تعذر تحميل الشحنة."));
    }
  };

  return (
    <section className="admin-card" aria-label={t("Shipments", "الشحنات")}>
      <h2 className="admin-section-title">{t("Shipments", "الشحنات")}</h2>
      {error ? <p role="alert">{error}</p> : null}
      <label className="admin-field">
        {t("Order reference", "رقم الطلب")}
        <input
          value={query.order_number}
          onChange={(event) =>
            setQuery({ ...query, order_number: event.target.value })
          }
        />
      </label>
      <label className="admin-field">
        {t("Carrier", "شركة التوصيل")}
        <input
          value={query.carrier_code}
          onChange={(event) =>
            setQuery({ ...query, carrier_code: event.target.value })
          }
        />
      </label>
      <label className="admin-field">
        {t("Handed over from", "تاريخ التسليم من")}
        <input
          type="date"
          value={query.from}
          onChange={(event) => setQuery({ ...query, from: event.target.value })}
        />
      </label>
      <label className="admin-field">
        {t("Handed over to", "تاريخ التسليم إلى")}
        <input
          type="date"
          value={query.to}
          onChange={(event) => setQuery({ ...query, to: event.target.value })}
        />
      </label>
      {error ? null : rows.length === 0 ? (
        <p>{t("No shipment matches.", "لا توجد شحنة مطابقة.")}</p>
      ) : (
        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr>
                <th>{t("Order", "الطلب")}</th>
                <th>{t("Carrier", "شركة التوصيل")}</th>
                <th>{t("Reference", "المرجع")}</th>
                <th>{t("Handed over", "وقت التسليم")}</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => (
                <tr key={row.id}>
                  <td>
                    <button
                      type="button"
                      className="admin-button-secondary"
                      onClick={() => void open(row)}
                    >
                      {row.order_number}
                    </button>
                  </td>
                  <td>{row.carrier_code}</td>
                  <td>{row.carrier_reference}</td>
                  <td>{moment(row.handover_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {hasMore ? (
        <button type="button" className="admin-button-secondary" onClick={more}>
          {t("Load older shipments", "تحميل شحنات أقدم")}
        </button>
      ) : null}
      {unbacked ? (
        <p role="alert" className="admin-notice">
          {t(
            "This shipment's handover document was not consumed by its own handover, so the record cannot be shown.",
            "مستند التسليم لهذه الشحنة لم يستهلكه تسليمها، لذلك لا يمكن عرض السجل.",
          )}
        </p>
      ) : null}
      {selected ? (
        <article aria-label={t("Shipment detail", "تفاصيل الشحنة")}>
          <h3>{selected.order_number}</h3>
          <dl className="admin-details">
            <dt>{t("Carrier", "شركة التوصيل")}</dt>
            <dd>{selected.carrier_code}</dd>
            <dt>{t("Reference", "المرجع")}</dt>
            <dd>{selected.carrier_reference}</dd>
            <dt>{t("Handed over", "وقت التسليم")}</dt>
            <dd>{moment(selected.handover_at)}</dd>
            <dt>{t("Dispatched by", "سلّمها")}</dt>
            <dd>{selected.dispatched_by}</dd>
            <dt>{t("Handover document", "مستند التسليم")}</dt>
            <dd>{selected.evidence.original_name ?? selected.evidence.id}</dd>
            <dt>{t("Staged", "أُعد")}</dt>
            <dd>{moment(selected.evidence.staged_at)}</dd>
            <dt>{t("Consumed by the handover", "استهلكه التسليم")}</dt>
            <dd>{moment(selected.evidence.consumed_at)}</dd>
          </dl>
        </article>
      ) : null}
    </section>
  );
}
