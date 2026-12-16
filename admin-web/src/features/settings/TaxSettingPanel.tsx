import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { formatMoment } from "@/core/format/moment";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";
import { settingsApi, type TaxSetting } from "./settingsApi";

const newKey = () => crypto.randomUUID();

/**
 * F14-API-037/038, the tax line the owner records by hand.
 *
 * Nothing computes with it: the label, the rate and the note are his words, and
 * the shop shows them. The write is under the ETag the read returned and an
 * idempotency key, so a retry after a lost response is the same request rather
 * than a second change to the same row.
 */
export function TaxSettingPanel({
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

  const [setting, setSetting] = useState<TaxSetting | null>(null);
  const [label, setLabel] = useState("");
  const [rate, setRate] = useState("");
  const [note, setNote] = useState("");
  const [etag, setEtag] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // The key belongs to the edit it was minted for: a retry of the same body
  // reuses it, a different body gets a new one.
  const keyRef = useRef<{ edit: string; key: string } | null>(null);

  const keyFor = (edit: string) => {
    if (keyRef.current === null || keyRef.current.edit !== edit) {
      keyRef.current = { edit, key: newKey() };
    }
    return keyRef.current.key;
  };

  const load = useCallback(async () => {
    setError(null);
    try {
      const result = await settingsApi.tax();
      setSetting(result.body.data);
      setLabel(result.body.data.label);
      setRate(result.body.data.rate_percent ?? "");
      setNote(result.body.data.note ?? "");
      setEtag(result.etag ?? "");
    } catch (failure) {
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
          "Could not load the tax setting.",
          "تعذر تحميل إعداد الضريبة.",
        ),
      );
    }
  }, [onAuthorizationFailure, t]);

  useEffect(() => {
    void load();
  }, [load]);

  const rateValid =
    rate.trim() === "" ||
    /^(?:0|[1-9]\d{0,2})(?:\.\d{1,2})?$/.test(rate.trim());
  const rateInRange = rate.trim() === "" || Number(rate) <= 100;
  const labelValid = label.trim() !== "" && label.trim().length <= 80;
  // No ETag means no lawful write: the API requires the tag the read returned,
  // so the save stays shut and the panel says why instead of offering a button
  // that can only come back refused.
  const canSave =
    labelValid && rateValid && rateInRange && etag !== "" && !busy;

  async function save() {
    if (!canSave) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    const body = {
      label: label.trim(),
      rate_percent: rate.trim() === "" ? null : rate.trim(),
      note: note.trim() === "" ? null : note.trim(),
    };
    try {
      const result = await settingsApi.updateTax(
        body,
        etag,
        keyFor(`${etag}:${JSON.stringify(body)}`),
      );
      setSetting(result.body.data);
      setEtag(result.etag ?? "");
      setStatus(t("Tax setting saved.", "تم حفظ إعداد الضريبة."));
      keyRef.current = null;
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
            "Someone else changed the tax setting. Reload the page before saving again.",
            "غيّر شخص آخر إعداد الضريبة. أعد تحميل الصفحة قبل الحفظ مرة أخرى.",
          ),
        );
        return;
      }
      if (
        failure instanceof ApiError &&
        failure.code === "IDEMPOTENCY_CONFLICT"
      ) {
        // The same key was already used for a different body: a new key is the
        // honest answer, and the edit itself has not been written.
        keyRef.current = null;
        setError(
          t(
            "The setting changed while saving. Try again.",
            "تغيّر الإعداد أثناء الحفظ. حاول مرة أخرى.",
          ),
        );
        return;
      }
      setError(t("Could not save the tax setting.", "تعذر حفظ إعداد الضريبة."));
    } finally {
      setBusy(false);
    }
  }

  if (setting === null) {
    return error === null ? null : (
      <p role="alert" className="admin-panel-error">
        {error}
      </p>
    );
  }

  return (
    <section
      aria-label={t("Tax setting", "إعداد الضريبة")}
      className="admin-card"
    >
      <h2 className="admin-section-title">{t("Tax", "الضريبة")}</h2>
      <p>
        {t(
          "Recorded by hand and shown as written. Nothing is computed from it.",
          "يُسجّل يدويًا ويُعرض كما هو. لا يُحسب منه شيء.",
        )}
      </p>
      <label className="grid gap-1">
        <span>{t("Label", "الاسم")}</span>
        <input
          value={label}
          maxLength={80}
          onChange={(event) => setLabel(event.target.value)}
          className="rounded border border-gray-400 px-2 py-1"
        />
      </label>
      <label className="grid gap-1">
        <span>{t("Rate percent", "النسبة المئوية")}</span>
        <input
          value={rate}
          inputMode="decimal"
          dir="ltr"
          onChange={(event) => setRate(event.target.value)}
          className="rounded border border-gray-400 px-2 py-1"
        />
      </label>
      {!rateValid && (
        <p role="status" className="text-sm">
          {t(
            "The rate is a number up to 100, with at most two decimals.",
            "النسبة رقم حتى 100، بحد أقصى منزلتين عشريتين.",
          )}
        </p>
      )}
      {rateValid && !rateInRange && (
        <p role="status" className="text-sm">
          {t(
            "The rate cannot be more than 100.",
            "لا يمكن أن تزيد النسبة على 100.",
          )}
        </p>
      )}
      <label className="grid gap-1">
        <span>{t("Note", "ملاحظة")}</span>
        <input
          value={note}
          maxLength={500}
          onChange={(event) => setNote(event.target.value)}
          className="rounded border border-gray-400 px-2 py-1"
        />
      </label>
      <p className="text-sm text-gray-700">
        {t("Version", "الإصدار")}: <span dir="ltr">{setting.version}</span>
        {setting.updated_at !== null && (
          <>
            {" · "}
            <span dir="ltr">{formatMoment(setting.updated_at, ar)}</span>
          </>
        )}
      </p>
      <button
        type="button"
        disabled={!canSave}
        onClick={() => void save()}
        className="admin-button"
      >
        {t("Save tax setting", "حفظ إعداد الضريبة")}
      </button>
      {etag === "" && (
        <p role="status">
          {t(
            "The setting was read without a version, so it cannot be saved. Reload the page.",
            "قُرئ الإعداد بلا إصدار، لذلك لا يمكن حفظه. أعد تحميل الصفحة.",
          )}
        </p>
      )}
      {status !== null && <p role="status">{status}</p>}
      {error !== null && (
        <p role="alert" className="admin-panel-error">
          {error}
        </p>
      )}
    </section>
  );
}
