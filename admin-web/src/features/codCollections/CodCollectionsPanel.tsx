import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { refusalFor } from "@/core/api/readRefusal";
import { codCollectionsApi, type CodCollection } from "./codCollectionsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const filters = { shipment_id: "", status: "" };

const statuses = ["pending", "collected", "disputed"] as const;

/**
 * F08-API-004 and F08-API-005: what a courier brought back, and the receipt it rests on.
 *
 * Read-only on purpose. Recording a collection is `POST cod-collections`, a different operation with its own guards -
 * a cash-on-delivery shipment, one collection per shipment, an idempotency key and a receipt this admin uploaded -
 * and it is not on this screen yet. A button here that only appeared to record would be worse than its absence.
 *
 * What the screen deliberately does not show: a fee, a net or a settlement figure. None of those exists until a
 * settlement is recorded, which is why the read carries none of them, and a screen that divided or subtracted its way
 * to one would be printing a number the shop cannot stand behind.
 */
export function CodCollectionsPanel({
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
  const canList = access.read_operations.includes("F08-API-004");
  const canRead = access.read_operations.includes("F08-API-005");

  const [query, setQuery] = useState(filters);
  const pageRef = useRef(1);
  const [hasMore, setHasMore] = useState(false);
  const [rows, setRows] = useState<CodCollection[]>([]);
  const [selected, setSelected] = useState<CodCollection | null>(null);
  const [error, setError] = useState<string | null>(null);
  const detailRequest = useRef<AbortController | null>(null);

  // The console's own locale and zone, so a moment reads the way every other surface in the shell reads it rather
  // than as a raw ISO string.
  const moment = useCallback(
    (iso: string | null) => (iso === null ? null : formatMoment(iso, ar)),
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
        const answer = await codCollectionsApi.list(params, signal);
        if (signal.aborted) return;
        // Every page the server has, or a filter change would silently hide the collections past the first thirty.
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
        const refusal = refusalFor(failure, t);
        if (refusal !== null) {
          // A refusal is not an empty list. The sentence comes from the one helper so two screens cannot drift apart.
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
        setError(
          failureSentence(
            failure,
            t,
            "Could not load the collections.",
            "تعذر تحميل التحصيلات.",
          ),
        );
      }
    },
    [canList, onAuthorizationFailure, query, t],
  );

  useEffect(() => {
    // A keystroke in a filter replaces the request rather than queueing behind it: the answer to a query nobody is
    // looking at any more is not an answer.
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

  const open = async (collection: CodCollection) => {
    if (!canRead) return;
    detailRequest.current?.abort();
    const controller = new AbortController();
    detailRequest.current = controller;
    setError(null);
    setSelected(null);
    try {
      const answer = await codCollectionsApi.detail(
        collection.id,
        controller.signal,
      );
      if (controller.signal.aborted) return;
      setSelected(answer.body.data);
    } catch (failure) {
      if (
        controller.signal.aborted ||
        (failure instanceof ApiError && failure.kind === "cancelled")
      )
        return;
      const refusal = refusalFor(failure, t);
      if (refusal !== null) {
        setError(refusal);
        await onAuthorizationFailure?.();
        return;
      }
      setError(
        failureSentence(
          failure,
          t,
          "Could not load the collection.",
          "تعذر تحميل التحصيل.",
        ),
      );
    }
  };

  return (
    <section
      className="admin-card"
      aria-label={t("Cash on delivery", "التحصيل عند التسليم")}
    >
      <h2 className="admin-section-title">
        {t("Cash on delivery", "التحصيل عند التسليم")}
      </h2>
      {error ? <p role="alert">{error}</p> : null}
      <label className="admin-field">
        {t("Shipment id", "رقم الشحنة")}
        <input
          value={query.shipment_id}
          onChange={(event) =>
            setQuery({ ...query, shipment_id: event.target.value })
          }
        />
      </label>
      <label className="admin-field">
        {t("Status", "الحالة")}
        <select
          value={query.status}
          onChange={(event) =>
            setQuery({ ...query, status: event.target.value })
          }
        >
          <option value="">{t("Any status", "أي حالة")}</option>
          {statuses.map((status) => (
            <option key={status} value={status}>
              {status}
            </option>
          ))}
        </select>
      </label>
      {error ? null : rows.length === 0 ? (
        <p>{t("No collection matches.", "لا يوجد تحصيل مطابق.")}</p>
      ) : (
        <div
          className="admin-table-wrap"
          role="region"
          aria-label={t("Collection records", "سجلات التحصيل")}
          tabIndex={0}
        >
          <table className="admin-table">
            <thead>
              <tr>
                <th>{t("Shipment", "الشحنة")}</th>
                <th>{t("Collected", "المبلغ المحصل")}</th>
                <th>{t("Collected at", "وقت التحصيل")}</th>
                <th>{t("Due", "تاريخ الاستحقاق")}</th>
                <th>{t("Status", "الحالة")}</th>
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
                      {row.shipment_id}
                    </button>
                  </td>
                  <td>{`${row.gross_collected} ${row.currency}`}</td>
                  <td>{moment(row.collected_at)}</td>
                  <td>
                    {moment(row.remittance_due_at) ??
                      t("No due date set", "لا يوجد تاريخ استحقاق")}
                  </td>
                  <td>{row.status}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {hasMore ? (
        <button type="button" className="admin-button-secondary" onClick={more}>
          {t("Load older collections", "تحميل تحصيلات أقدم")}
        </button>
      ) : null}
      {selected ? (
        <article aria-label={t("Collection detail", "تفاصيل التحصيل")}>
          <h3>{`${selected.gross_collected} ${selected.currency}`}</h3>
          <dl className="admin-details">
            <dt>{t("Shipment", "الشحنة")}</dt>
            <dd>{selected.shipment_id}</dd>
            <dt>{t("Collected at", "وقت التحصيل")}</dt>
            <dd>{moment(selected.collected_at)}</dd>
            <dt>{t("Remittance due", "استحقاق التوريد")}</dt>
            <dd>
              {moment(selected.remittance_due_at) ??
                t("No due date set", "لا يوجد تاريخ استحقاق")}
            </dd>
            <dt>{t("Status", "الحالة")}</dt>
            <dd>{selected.status}</dd>
            <dt>{t("Receipt", "الإيصال")}</dt>
            {/* The read carries the receipt's id, not its name: the detail projection joins nothing, so the screen
                prints what the answer has rather than inventing a document title it was never sent. */}
            <dd>{selected.evidence_id}</dd>
            <dt>{t("Recorded by", "سجّله")}</dt>
            {/* An id for the same reason: `recorded_by` is the account's id in the projection. */}
            <dd>{selected.recorded_by}</dd>
            <dt>{t("Recorded at", "وقت التسجيل")}</dt>
            <dd>{moment(selected.recorded_at)}</dd>
          </dl>
        </article>
      ) : null}
    </section>
  );
}
