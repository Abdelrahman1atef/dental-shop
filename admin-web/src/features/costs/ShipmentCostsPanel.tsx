import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { commandRefusalFor } from "@/core/api/readRefusal";
import { costsApi, type ShipmentCost } from "./costsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const newKey = () => crypto.randomUUID();

const emptyForm = {
  shipment_id: "",
  cost_type: "",
  amount: "",
  evidence_id: "",
};

/**
 * F11-API-005 and F11-API-006: what delivery cost, and the figure's receipt.
 *
 * A cost is never edited here, because it is never edited anywhere: a
 * correction is another row. The amount may be left empty on purpose, and the
 * list prints that row as unknown rather than as zero, which is the one thing
 * this screen has to get right: a zero is a spend the shop made, and an unknown
 * is a spend the shop cannot report yet.
 */
export function ShipmentCostsPanel({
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
  const canList = access.read_operations.includes("F11-API-005");
  const canRecord = access.write_operations.includes("F11-API-006");

  const [query, setQuery] = useState({ shipment_id: "", cost_type: "" });
  const pageRef = useRef(1);
  const [hasMore, setHasMore] = useState(false);
  const [rows, setRows] = useState<ShipmentCost[]>([]);
  const [form, setForm] = useState(emptyForm);
  const [error, setError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // One key per attempt: a retry after a failure replays instead of recording a
  // second cost, and a fresh key after a success is a new record.
  const keyRef = useRef(newKey());

  const moment = useCallback((iso: string) => formatMoment(iso, ar), [ar]);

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
        const answer = await costsApi.listShipmentCosts(params, signal);
        if (signal.aborted) return;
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
          // A refusal is not an empty list: "No cost matches." for a read the server refused would be a false
          // statement about the shop's own records, and one that looks like a working screen.
          setError(
            t(
              "The server refused this read, so this is not an empty list. Refresh the session and try again.",
              "رفض الخادم هذه القراءة، فهذه ليست قائمة فارغة. حدّث الجلسة وحاول مرة أخرى.",
            ),
          );
          await onAuthorizationFailure?.();
          return;
        }
        // The shipment filter is an id, and an id that names nothing is a 404:
        // saying "no such shipment" is the answer, not a failed screen.
        if (failure instanceof ApiError && failure.status === 404) {
          setRows([]);
          setError(t("No shipment has that id.", "لا توجد شحنة بهذا الرقم."));
          return;
        }
        setError(
          failureSentence(
            failure,
            t,
            "Could not load the costs.",
            "تعذر تحميل التكاليف.",
          ),
        );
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

  if (!canList && !canRecord) return null;

  const more = () => {
    const next = pageRef.current + 1;
    pageRef.current = next;
    void load(new AbortController().signal, next);
  };

  const record = async () => {
    setFormError(null);
    const amount = form.amount.trim();
    const evidence = form.evidence_id.trim();
    // The contract's own rule, said here so a known figure is never sent
    // without the document behind it: "actual evidence required if amount
    // known". An unknown amount needs none, because there is nothing to prove.
    if (amount !== "" && evidence === "") {
      setFormError(
        t(
          "A known amount needs its receipt.",
          "المبلغ المعروف يحتاج إلى مستنده.",
        ),
      );
      return;
    }
    setBusy(true);
    try {
      await costsApi.recordShipmentCost(
        {
          shipment_id: form.shipment_id.trim(),
          cost_type: form.cost_type.trim(),
          amount: amount === "" ? null : amount,
          evidence_id: evidence === "" ? null : evidence,
        },
        keyRef.current,
      );
      keyRef.current = newKey();
      setForm(emptyForm);
      pageRef.current = 1;
      await load(new AbortController().signal, 1);
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      // One cost of a type per shipment is the identity of the fact, so a
      // second one is refused rather than merged: the row already there is the
      // cost, and this attempt is the duplicate.
      if (failure instanceof ApiError && failure.status === 409) {
        setFormError(
          t(
            "That cost type is already recorded for this shipment.",
            "نوع التكلفة هذا مسجل بالفعل لهذه الشحنة.",
          ),
        );
        return;
      }
      if (failure instanceof ApiError && failure.status === 404) {
        setFormError(t("No shipment has that id.", "لا توجد شحنة بهذا الرقم."));
        return;
      }
      setFormError(
        t(
          "The cost was not recorded. Check the amount and the receipt.",
          "لم يتم تسجيل التكلفة. راجع المبلغ والمستند.",
        ),
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <section
      className="admin-card"
      aria-label={t("Shipment costs", "تكاليف الشحن")}
    >
      <h2 className="admin-section-title">
        {t("Shipment costs", "تكاليف الشحن")}
      </h2>
      {error ? (
        <p role="alert" className="admin-notice">
          {error}
        </p>
      ) : null}
      {canList ? (
        <>
          <div className="admin-form-grid">
            <label className="admin-field">
              {t("Filter by shipment", "تصفية بالشحنة")}
              <input
                value={query.shipment_id}
                onChange={(event) =>
                  setQuery({ ...query, shipment_id: event.target.value })
                }
                inputMode="numeric"
              />
            </label>
            <label className="admin-field">
              {t("Filter by cost type", "تصفية بنوع التكلفة")}
              <input
                value={query.cost_type}
                onChange={(event) =>
                  setQuery({ ...query, cost_type: event.target.value })
                }
                maxLength={40}
              />
            </label>
          </div>
          {error ? null : rows.length === 0 ? (
            <p>{t("No cost matches.", "لا توجد تكلفة مطابقة.")}</p>
          ) : (
            <div
              className="admin-table-wrap"
              role="region"
              aria-label={t("Recorded shipping costs", "تكاليف الشحن المسجلة")}
              tabIndex={0}
            >
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>{t("Shipment", "الشحنة")}</th>
                    <th>{t("Type", "النوع")}</th>
                    <th>{t("Amount", "المبلغ")}</th>
                    <th>{t("Recorded", "وقت التسجيل")}</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row) => (
                    <tr key={row.id}>
                      <td>{row.shipment_id}</td>
                      <td>{row.cost_type}</td>
                      <td>
                        {row.amount === null
                          ? t("Unknown", "غير معروف")
                          : `${row.amount} ${row.currency}`}
                      </td>
                      <td>{moment(row.recorded_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {hasMore ? (
            <button
              type="button"
              className="admin-button-secondary"
              onClick={more}
            >
              {t("Load older costs", "تحميل تكاليف أقدم")}
            </button>
          ) : null}
        </>
      ) : null}
      {canRecord ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void record();
          }}
        >
          <h3>{t("Record a cost", "تسجيل تكلفة")}</h3>
          {formError ? (
            <p role="alert" className="admin-notice">
              {formError}
            </p>
          ) : null}
          <div className="admin-form-grid">
            <label className="admin-field">
              {t("Shipment", "الشحنة")}
              <input
                value={form.shipment_id}
                onChange={(event) =>
                  setForm({ ...form, shipment_id: event.target.value })
                }
                inputMode="numeric"
                required
              />
            </label>
            <label className="admin-field">
              {t("Cost type", "نوع التكلفة")}
              <input
                value={form.cost_type}
                onChange={(event) =>
                  setForm({ ...form, cost_type: event.target.value })
                }
                maxLength={40}
                required
              />
            </label>
            <label className="admin-field">
              {t("Amount (EGP)", "المبلغ (ج.م)")}
              <input
                value={form.amount}
                onChange={(event) =>
                  setForm({ ...form, amount: event.target.value })
                }
                inputMode="decimal"
              />
            </label>
            <label className="admin-field">
              {t("Receipt (evidence id)", "المستند (رقم الإثبات)")}
              <input
                value={form.evidence_id}
                onChange={(event) =>
                  setForm({ ...form, evidence_id: event.target.value })
                }
                inputMode="numeric"
              />
            </label>
          </div>
          <button type="submit" className="admin-button" disabled={busy}>
            {t("Record", "تسجيل")}
          </button>
        </form>
      ) : null}
    </section>
  );
}
