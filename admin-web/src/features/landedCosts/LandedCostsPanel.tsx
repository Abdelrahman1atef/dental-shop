import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";

import {
  costType,
  landedCostsApi,
  type CostType,
  type LandedCost,
} from "./landedCostsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const newKey = () => crypto.randomUUID();

const emptyForm = {
  receipt_line_id: "",
  cost_type: "freight" as CostType,
  amount: "",
  allocation_basis: "",
  evidence_id: "",
  original_allocation_id: "",
};

export function LandedCostsPanel({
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
  const canList = access.read_operations.includes("F07-API-018");
  const canCapture = access.write_operations.includes("F07-API-019");

  const [rows, setRows] = useState<LandedCost[]>([]);
  const [lineFilter, setLineFilter] = useState("");
  const [form, setForm] = useState(emptyForm);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // One key per attempt: a retry after a failure replays instead of recording twice.
  const keyRef = useRef(newKey());

  const load = useCallback(async () => {
    if (!canList) return;
    setError(null);
    try {
      const query: Record<string, string | number> = { per_page: 30 };
      if (lineFilter.trim() !== "") query.receipt_line_id = lineFilter.trim();
      const page = await landedCostsApi.list(query);
      setRows(page.body.data);
    } catch (failure) {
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
          "Could not load landed costs.",
          "تعذر تحميل التكاليف.",
        ),
      );
    }
  }, [canList, lineFilter, onAuthorizationFailure, t]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!canList && !canCapture) return null;

  const capture = async () => {
    setBusy(true);
    setError(null);
    try {
      await landedCostsApi.capture(
        {
          receipt_line_id: form.receipt_line_id.trim(),
          cost_type: form.cost_type,
          amount: form.amount.trim(),
          allocation_basis: form.allocation_basis.trim(),
          evidence_id: form.evidence_id.trim(),
          original_allocation_id:
            form.original_allocation_id.trim() === ""
              ? null
              : form.original_allocation_id.trim(),
        },
        keyRef.current,
      );
      keyRef.current = newKey();
      setForm(emptyForm);
      await load();
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(
        t(
          "The cost was not recorded. Check the line, the amount and the evidence.",
          "لم يتم تسجيل التكلفة. راجع البند والمبلغ والمستند.",
        ),
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <section aria-label={t("Landed costs", "التكاليف على الشراء")}>
      <h2>{t("Landed costs", "التكاليف على الشراء")}</h2>
      {error ? <p role="alert">{error}</p> : null}
      {canList ? (
        <>
          <label>
            {t("Filter by receipt line", "تصفية ببند الاستلام")}
            <input
              value={lineFilter}
              onChange={(event) => setLineFilter(event.target.value)}
              inputMode="numeric"
            />
          </label>
          <button
            className="admin-button-secondary"
            type="button"
            onClick={() => void load()}
          >
            {t("Load", "تحميل")}
          </button>
          {error === null && rows.length === 0 ? (
            <p>
              {t(
                "No cost recorded for this line.",
                "لا توجد تكلفة مسجلة لهذا البند.",
              )}
            </p>
          ) : (
            <table>
              <thead>
                <tr>
                  <th>{t("Line", "البند")}</th>
                  <th>{t("Type", "النوع")}</th>
                  <th>{t("Amount", "المبلغ")}</th>
                  <th>{t("Basis", "الأساس")}</th>
                  <th>{t("Corrects", "يصحح")}</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => (
                  <tr key={row.id}>
                    <td>{row.receipt_line_id}</td>
                    <td>{row.cost_type}</td>
                    <td>
                      {row.amount} {row.currency}
                    </td>
                    <td>{row.allocation_basis}</td>
                    <td>{row.original_allocation_id ?? ""}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </>
      ) : null}
      {canCapture ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void capture();
          }}
        >
          <h3>{t("Record a cost", "تسجيل تكلفة")}</h3>
          <label>
            {t("Receipt line", "بند الاستلام")}
            <input
              value={form.receipt_line_id}
              onChange={(event) =>
                setForm({ ...form, receipt_line_id: event.target.value })
              }
              inputMode="numeric"
              required
            />
          </label>
          <label>
            {t("Cost type", "نوع التكلفة")}
            <select
              value={form.cost_type}
              onChange={(event) =>
                setForm({ ...form, cost_type: event.target.value as CostType })
              }
            >
              {costType.options.map((option) => (
                <option key={option} value={option}>
                  {option}
                </option>
              ))}
            </select>
          </label>
          <label>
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
          <label>
            {t("Basis on the document", "الأساس في المستند")}
            <input
              value={form.allocation_basis}
              onChange={(event) =>
                setForm({ ...form, allocation_basis: event.target.value })
              }
              maxLength={120}
              required
            />
          </label>
          <label>
            {t("Evidence document", "المستند")}
            <input
              value={form.evidence_id}
              onChange={(event) =>
                setForm({ ...form, evidence_id: event.target.value })
              }
              inputMode="numeric"
              required
            />
          </label>
          <label>
            {t("Corrects cost (optional)", "يصحح تكلفة (اختياري)")}
            <input
              value={form.original_allocation_id}
              onChange={(event) =>
                setForm({ ...form, original_allocation_id: event.target.value })
              }
              inputMode="numeric"
            />
          </label>
          <button className="admin-button" type="submit" disabled={busy}>
            {t("Record", "تسجيل")}
          </button>
        </form>
      ) : null}
    </section>
  );
}
