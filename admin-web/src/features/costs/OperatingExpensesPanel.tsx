import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError, serverClock } from "@/core/api/client";
import { commandRefusalFor } from "@/core/api/readRefusal";
import { formatMoment } from "@/core/format/moment";
import {
  costsApi,
  expenseClassification,
  type ExpenseClassification,
  type OperatingExpense,
} from "./costsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const newKey = () => crypto.randomUUID();

/** The day the server would call today, as the date input writes it. */
function today(): string {
  return serverClock.now().toISOString().slice(0, 10);
}

const emptyForm = {
  expense_type: "",
  classification: "unclassified" as ExpenseClassification,
  order_id: "",
  amount: "",
  incurred_on: today(),
  evidence_id: "",
};

/**
 * F11-API-007 and F11-API-008: what running the shop costs.
 *
 * The list is a window over the day an expense was incurred, classified fixed,
 * variable or unclassified. Nothing here is edited: an expense is money already
 * spent, and a correction is another row. The write refuses a day after today,
 * which the form mirrors by capping the date at the server's own today rather
 * than the laptop's: a budget is not an expense.
 */
export function OperatingExpensesPanel({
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
  const canList = access.read_operations.includes("F11-API-007");
  const canRecord = access.write_operations.includes("F11-API-008");

  const [query, setQuery] = useState({
    from: "",
    to: "",
    classification: "",
  });
  const pageRef = useRef(1);
  const [hasMore, setHasMore] = useState(false);
  const [rows, setRows] = useState<OperatingExpense[]>([]);
  const [form, setForm] = useState(emptyForm);
  const [error, setError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const keyRef = useRef(newKey());

  // One formatter for the console (#285): a panel that builds its own is how the API's ISO string reached four
  // screens, and a local copy is also what a scan for a raw field cannot see.
  const moment = useCallback((iso: string) => formatMoment(iso, ar), [ar]);

  // A day is a calendar day, not an instant: formatting it as one keeps the
  // shop's date from moving to the day before in a westward timezone.
  const day = useCallback(
    (iso: string) => formatMoment(iso, ar, { dateOnly: true }) ?? iso,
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
        const answer = await costsApi.listExpenses(params, signal);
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
          // A refusal is not an empty list: "No expense matches." for a read the server refused would be a false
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
        setError(
          failureSentence(
            failure,
            t,
            "Could not load the expenses.",
            "تعذر تحميل المصروفات.",
          ),
        );
      }
    },
    [canList, onAuthorizationFailure, query, t],
  );

  useEffect(() => {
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
    const evidence = form.evidence_id.trim();
    // Every expense carries its receipt: there is no unknown-expense case the
    // way there is an unknown delivery cost.
    if (evidence === "") {
      setFormError(
        t("An expense needs its receipt.", "المصروف يحتاج إلى مستنده."),
      );
      return;
    }
    setBusy(true);
    try {
      const orderId = form.order_id.trim();
      await costsApi.recordExpense(
        {
          expense_type: form.expense_type.trim(),
          classification: form.classification,
          order_id: orderId === "" ? null : orderId,
          amount: form.amount.trim(),
          incurred_on: form.incurred_on,
          evidence_id: evidence,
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
      // One expense of a type per day is the identity of the fact: the row
      // already there is that expense, and this attempt is the duplicate.
      if (failure instanceof ApiError && failure.status === 409) {
        setFormError(
          t(
            "That expense type is already recorded for that day.",
            "نوع المصروف هذا مسجل بالفعل في ذلك اليوم.",
          ),
        );
        return;
      }
      setFormError(
        t(
          "The expense was not recorded. Check the type, the amount, the day and the receipt.",
          "لم يتم تسجيل المصروف. راجع النوع والمبلغ واليوم والمستند.",
        ),
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <section
      className="admin-card"
      aria-label={t("Operating expenses", "المصروفات التشغيلية")}
    >
      <h2 className="admin-section-title">
        {t("Operating expenses", "المصروفات التشغيلية")}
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
              {t("Incurred from", "مصروف من تاريخ")}
              <input
                type="date"
                value={query.from}
                onChange={(event) =>
                  setQuery({ ...query, from: event.target.value })
                }
              />
            </label>
            <label className="admin-field">
              {t("Incurred to", "مصروف إلى تاريخ")}
              <input
                type="date"
                value={query.to}
                onChange={(event) =>
                  setQuery({ ...query, to: event.target.value })
                }
              />
            </label>
            <label className="admin-field">
              {t("Filter by classification", "تصفية بالتصنيف")}
              <select
                value={query.classification}
                onChange={(event) =>
                  setQuery({ ...query, classification: event.target.value })
                }
              >
                <option value="">{t("Any", "الكل")}</option>
                {expenseClassification.options.map((option) => (
                  <option key={option} value={option}>
                    {option}
                  </option>
                ))}
              </select>
            </label>
          </div>
          {error ? null : rows.length === 0 ? (
            <p>{t("No expense matches.", "لا يوجد مصروف مطابق.")}</p>
          ) : (
            <div
              className="admin-table-wrap"
              role="region"
              aria-label={t("Recorded expenses", "المصروفات المسجلة")}
              tabIndex={0}
            >
              <table className="admin-table">
                <thead>
                  <tr>
                    <th>{t("Type", "النوع")}</th>
                    <th>{t("Classification", "التصنيف")}</th>
                    <th>{t("Amount", "المبلغ")}</th>
                    <th>{t("Incurred on", "تاريخ المصروف")}</th>
                    <th>{t("Recorded", "وقت التسجيل")}</th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row) => (
                    <tr key={row.id}>
                      <td>{row.expense_type}</td>
                      <td>{row.classification}</td>
                      <td>{`${row.amount} ${row.currency}`}</td>
                      <td>{day(row.incurred_on)}</td>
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
              {t("Load older expenses", "تحميل مصروفات أقدم")}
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
          <h3>{t("Record an expense", "تسجيل مصروف")}</h3>
          {formError ? (
            <p role="alert" className="admin-notice">
              {formError}
            </p>
          ) : null}
          <div className="admin-form-grid">
            <label className="admin-field">
              {t("Expense type", "نوع المصروف")}
              <input
                value={form.expense_type}
                onChange={(event) =>
                  setForm({ ...form, expense_type: event.target.value })
                }
                maxLength={40}
                required
              />
            </label>
            <label className="admin-field">
              {t("Classification", "التصنيف")}
              <select
                value={form.classification}
                onChange={(event) =>
                  setForm({
                    ...form,
                    classification: event.target.value as ExpenseClassification,
                  })
                }
              >
                {expenseClassification.options.map((option) => (
                  <option key={option} value={option}>
                    {option}
                  </option>
                ))}
              </select>
            </label>
            <label className="admin-field">
              {t("Amount (EGP)", "المبلغ (ج.م)")}
              <input
                value={form.amount}
                onChange={(event) =>
                  setForm({ ...form, amount: event.target.value })
                }
                inputMode="decimal"
                required
              />
            </label>
            <label className="admin-field">
              {t("Incurred on", "تاريخ المصروف")}
              <input
                type="date"
                value={form.incurred_on}
                max={today()}
                onChange={(event) =>
                  setForm({ ...form, incurred_on: event.target.value })
                }
                required
              />
            </label>
            <label className="admin-field">
              {t("Order (optional)", "الطلب (اختياري)")}
              <input
                value={form.order_id}
                onChange={(event) =>
                  setForm({ ...form, order_id: event.target.value })
                }
                inputMode="numeric"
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
