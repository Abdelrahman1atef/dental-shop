import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { receivingApi, type PricingCost } from "./receivingApi";

export function ReceiptPricingCostPanel({
  initial,
  onAuthorizationFailure,
}: {
  initial: PricingCost;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const t = (en: string, ar: string) =>
    i18n.resolvedLanguage === "en" ? en : ar;
  const [current, setCurrent] = useState(initial);
  const [amount, setAmount] = useState(initial.unit_cost ?? "");
  const [reason, setReason] = useState("");
  const [file, setFile] = useState<File>();
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);
  const active = useRef(true);
  const running = useRef(false);
  const intent = useRef<
    | {
        file: File;
        stageKey: string;
        evidence?: string;
        changeKey: string;
        edit: string;
      }
    | undefined
  >(undefined);
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);
  // Normalize text without passing the cost through a binary floating point number.
  const parsed = /^(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,6}))?$/.exec(
    amount.trim(),
  );
  const cost = parsed
    ? `${parsed[1]}.${(parsed[2] ?? "").padEnd(6, "0")}`
    : null;
  const submit = async (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    if (!cost || !file || !reason.trim() || running.current) return;
    running.current = true;
    setBusy(true);
    setMessage("");
    const edit = JSON.stringify([current.etag, cost, reason.trim()]);
    const prior = intent.current;
    const pending =
      prior?.file === file && prior.edit === edit
        ? prior
        : {
            file,
            stageKey: crypto.randomUUID(),
            changeKey: crypto.randomUUID(),
            edit,
          };
    intent.current = pending;
    try {
      if (!pending.evidence) {
        const staged = await receivingApi.stage(
          file,
          "receipt_pricing_cost",
          pending.stageKey,
        );
        pending.evidence = staged.body.data.id;
      }
      if (!active.current) return;
      const saved = await receivingApi.savePricingCost(
        current.receipt_line_id,
        {
          unit_cost: cost,
          evidence_id: pending.evidence,
          reason: reason.trim(),
        },
        current.etag,
        pending.changeKey,
      );
      if (!active.current) return;
      setCurrent(saved.body.data);
      setAmount(cost);
      setReason("");
      setFile(undefined);
      if (fileInput.current) fileInput.current.value = "";
      intent.current = undefined;
      setMessage(
        t("Advisory unit cost saved.", "تم حفظ تكلفة الوحدة الاسترشادية."),
      );
    } catch (error) {
      if (!active.current) return;
      if (
        error instanceof ApiError &&
        (error.status === 401 || error.status === 403)
      ) {
        await onAuthorizationFailure?.();
      }
      if (!active.current) return;
      if (error instanceof ApiError && error.status === 404)
        intent.current = undefined;
      setMessage(
        error instanceof ApiError && error.status === 412
          ? t(
              "The cost changed. Reopen this receipt before editing.",
              "تغيرت التكلفة. أعد فتح الاستلام قبل التعديل.",
            )
          : t(
              "Cost could not be saved. Check the evidence and try again.",
              "تعذر حفظ التكلفة. تحقق من المستند وحاول مجددًا.",
            ),
      );
    } finally {
      running.current = false;
      if (active.current) setBusy(false);
    }
  };
  return (
    <form
      onSubmit={(event) => void submit(event)}
      className="mt-2 grid gap-2 rounded border p-3"
    >
      <h4>
        {t(
          `Advisory unit cost for receipt line ${current.receipt_line_id}`,
          `تكلفة الوحدة الاسترشادية لسطر الاستلام ${current.receipt_line_id}`,
        )}
      </h4>
      <p>
        {t("Saved cost", "التكلفة المحفوظة")}:{" "}
        {current.unit_cost === null ? (
          t("Unavailable", "غير متاحة")
        ) : (
          <span dir="ltr">{current.unit_cost} EGP</span>
        )}
      </p>
      <fieldset disabled={busy} className="grid gap-2 md:grid-cols-2">
        <label className="grid gap-1">
          {t("Unit cost (EGP)", "تكلفة الوحدة (ج.م.)")}
          <input
            className="rounded border border-gray-400 px-2 py-1"
            inputMode="decimal"
            dir="ltr"
            value={amount}
            onChange={(event) => setAmount(event.target.value)}
          />
        </label>
        <label className="grid gap-1">
          {t("Reason", "السبب")}
          <input
            className="rounded border border-gray-400 px-2 py-1"
            maxLength={200}
            value={reason}
            onChange={(event) => setReason(event.target.value)}
          />
        </label>
        <label className="grid gap-1">
          {t("Cost evidence", "مستند التكلفة")}
          <input
            ref={fileInput}
            type="file"
            accept=".pdf,.jpg,.jpeg,.png"
            onChange={(event) => setFile(event.target.files?.[0])}
          />
        </label>
        <button
          className="admin-button"
          disabled={busy || cost === null || !reason.trim() || !file}
        >
          {t("Save advisory cost", "حفظ التكلفة الاسترشادية")}
        </button>
      </fieldset>
      {message && <p role="status">{message}</p>}
    </form>
  );
}
