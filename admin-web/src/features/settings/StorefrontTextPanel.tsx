import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import {
  settingsApi,
  type PaymentOption,
  type StorefrontText,
} from "./settingsApi";

const newKey = () => crypto.randomUUID();

/**
 * A stale ETag comes back as 412 VERSION_CONFLICT, not 409: these endpoints
 * write no idempotency record, so 409 never reaches them. Saying so is the only
 * way the next attempt can work, because the tag in state is still stale.
 */
function conflictMessage(
  failure: unknown,
  t: (en: string, ar: string) => string,
  what: string,
) {
  if (failure instanceof ApiError && failure.status === 412) {
    return t(
      `Someone else changed this ${what}. Reload the page before saving again.`,
      "غيّر شخص آخر هذه البيانات. أعد تحميل الصفحة قبل الحفظ مرة أخرى.",
    );
  }
  if (failure instanceof ApiError && failure.status === 422) {
    return t(
      "The server refused this change. Check the fields and try again.",
      "رفض الخادم هذا التغيير. راجع الحقول وحاول مرة أخرى.",
    );
  }

  return t(`Could not save the ${what}.`, "تعذر الحفظ.");
}

/**
 * The words the customer reads: the refund policy and the payment options.
 *
 * A payment option that needs a destination and has none is not shown to the
 * customer at all, so the destination is the field that matters on this screen.
 * Each save carries the ETag the read returned, so two administrators cannot
 * overwrite each other silently.
 */
export function StorefrontTextPanel({
  onAuthorizationFailure,
}: {
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [text, setText] = useState<StorefrontText | null>(null);
  const [etag, setEtag] = useState("");
  const [refund, setRefund] = useState("");
  const [options, setOptions] = useState<PaymentOption[]>([]);
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const keyRef = useRef(newKey());

  const apply = useCallback((next: StorefrontText) => {
    setText(next);
    setRefund(next.refund_policy.body);
    setOptions(next.payment_options);
  }, []);

  const load = useCallback(async () => {
    setError(null);
    try {
      const result = await settingsApi.storefrontText();
      apply(result.body.data);
      setEtag(result.etag ?? "");
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        await onAuthorizationFailure?.();
        return;
      }
      setError(
        t("Could not load the storefront text.", "تعذر تحميل نصوص المتجر."),
      );
    }
  }, [apply, onAuthorizationFailure, t]);

  useEffect(() => {
    void load();
  }, [load]);

  async function saveRefund() {
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      const result = await settingsApi.updateRefundPolicy(
        { refund_policy: refund.trim() },
        etag,
        keyRef.current,
      );
      apply(result.body.data);
      setEtag(result.etag ?? "");
      keyRef.current = newKey();
      setStatus(t("Refund policy saved.", "تم حفظ سياسة الاسترداد."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        await onAuthorizationFailure?.();
        return;
      }
      setError(conflictMessage(failure, t, "refund policy"));
    } finally {
      setBusy(false);
    }
  }

  async function saveOption(option: PaymentOption) {
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      const result = await settingsApi.updatePaymentOption(
        {
          payment_option: {
            code: option.code,
            destination:
              option.destination === null ? null : option.destination,
            instructions: option.instructions,
            is_enabled: option.is_enabled,
            sort_order: option.sort_order,
          },
        },
        etag,
        keyRef.current,
      );
      apply(result.body.data);
      setEtag(result.etag ?? "");
      keyRef.current = newKey();
      setStatus(t("Payment option saved.", "تم حفظ طريقة الدفع."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        await onAuthorizationFailure?.();
        return;
      }
      setError(
        t("Could not save the payment option.", "تعذر حفظ طريقة الدفع."),
      );
    } finally {
      setBusy(false);
    }
  }

  if (text === null) {
    return error === null ? null : (
      <p role="alert" className="admin-panel-error">
        {error}
      </p>
    );
  }

  const needsDestination = (option: PaymentOption) =>
    option.requires_destination && (option.destination ?? "") === "";

  const change = (code: string, patch: Partial<PaymentOption>) =>
    setOptions((rows) =>
      rows.map((row) => (row.code === code ? { ...row, ...patch } : row)),
    );

  return (
    <section id="storefront-text" className="admin-panel">
      <h2>{t("Storefront text", "نصوص المتجر")}</h2>
      <p>
        {t(
          "These are the words the customer reads at checkout. A payment option that needs a destination and has none is not shown at all.",
          "هذه هي النصوص التي يقرأها العميل عند إتمام الطلب. طريقة الدفع التي تحتاج رقمًا أو رابطًا ولا يوجد لها لن تظهر إطلاقًا.",
        )}
      </p>
      {status !== null && <p role="status">{status}</p>}
      {error !== null && <p role="alert">{error}</p>}

      <h3>{t("Payment options", "طرق الدفع")}</h3>
      <ul className="admin-settings-list">
        {options.map((option) => (
          <li key={option.code}>
            <strong>{ar ? option.name_ar : option.name_en}</strong>
            <code>{option.code}</code>
            <label>
              {t("Destination", "رقم أو رابط التحويل")}
              <input
                value={option.destination ?? ""}
                onChange={(event) =>
                  change(option.code, {
                    destination:
                      event.target.value === "" ? null : event.target.value,
                  })
                }
                maxLength={180}
              />
            </label>
            <label>
              <input
                type="checkbox"
                checked={option.is_enabled}
                disabled={needsDestination(option)}
                onChange={(event) =>
                  change(option.code, { is_enabled: event.target.checked })
                }
              />
              {t("Shown to the customer", "معروضة للعميل")}
            </label>
            {needsDestination(option) && (
              <p role="note">
                {t(
                  "This option cannot be shown until it has a destination.",
                  "لا يمكن عرض هذه الطريقة قبل إضافة رقم أو رابط التحويل.",
                )}
              </p>
            )}
            <button
              type="button"
              disabled={busy}
              onClick={() => void saveOption(option)}
            >
              {t("Save option", "حفظ الطريقة")}
            </button>
          </li>
        ))}
      </ul>

      <h3>{t("Refund policy", "سياسة الاسترداد")}</h3>
      <label>
        {t(
          "His own words. Leave it empty rather than writing a placeholder.",
          "كلماته هو. اتركها فارغة بدل كتابة نص مؤقت.",
        )}
        <textarea
          aria-label={t("Refund policy", "سياسة الاسترداد")}
          value={refund}
          onChange={(event) => setRefund(event.target.value)}
          rows={6}
          maxLength={8000}
        />
      </label>
      <button type="button" disabled={busy} onClick={() => void saveRefund()}>
        {t("Save refund policy", "حفظ سياسة الاسترداد")}
      </button>
    </section>
  );
}
