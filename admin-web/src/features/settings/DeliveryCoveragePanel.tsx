import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";
import { settingsApi, type DeliveryCountry } from "./settingsApi";

const newKey = () => crypto.randomUUID();

/**
 * Which governorates he delivers to.
 *
 * A closed country or region is absent from the customer's checkout rather than
 * shown disabled, so this screen is the only place the choice is made. The PUT
 * replaces the whole tree under the ETag the read returned.
 */
export function DeliveryCoveragePanel({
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

  const [countries, setCountries] = useState<DeliveryCountry[] | null>(null);
  const [etag, setEtag] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const keyRef = useRef(newKey());

  const load = useCallback(async () => {
    setError(null);
    try {
      const result = await settingsApi.deliveryCoverage();
      setCountries(result.body.data.countries);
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
          "Could not load the delivery areas.",
          "تعذر تحميل مناطق التوصيل.",
        ),
      );
    }
  }, [onAuthorizationFailure, t]);

  useEffect(() => {
    void load();
  }, [load]);

  async function save() {
    // The button is disabled while a save is in flight, but the button is not the only thing that can reach here: a
    // second dispatch that lands before React re-renders would send the same body under the same idempotency key. The
    // guard costs a line and makes the function safe on its own rather than safe because of how it is called.
    if (countries === null || busy) return;
    setBusy(true);
    setError(null);
    setStatus(null);
    try {
      const result = await settingsApi.updateDeliveryCoverage(
        {
          countries: countries.map((country) => ({
            code: country.code,
            name_ar: country.name_ar,
            name_en: country.name_en,
            is_open: country.is_open,
            sort_order: country.sort_order,
            regions: country.regions.map((region) => ({
              code: region.code,
              name_ar: region.name_ar,
              name_en: region.name_en,
              is_open: region.is_open,
              sort_order: region.sort_order,
            })),
          })),
        },
        etag,
        keyRef.current,
      );
      setCountries(result.body.data.countries);
      setEtag(result.etag ?? "");
      keyRef.current = newKey();
      setStatus(t("Delivery areas saved.", "تم حفظ مناطق التوصيل."));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      // A stale ETag is 412 VERSION_CONFLICT here: these endpoints write no
      // idempotency record, so 409 never reaches them.
      setError(
        failure instanceof ApiError && failure.status === 412
          ? t(
              "Someone else changed these areas. Reload the page before saving again.",
              "غيّر شخص آخر هذه المناطق. أعد تحميل الصفحة قبل الحفظ مرة أخرى.",
            )
          : t("Could not save the delivery areas.", "تعذر حفظ مناطق التوصيل."),
      );
    } finally {
      setBusy(false);
    }
  }

  if (countries === null) {
    return error === null ? null : (
      <p role="alert" className="admin-panel-error">
        {error}
      </p>
    );
  }

  const toggleCountry = (code: string, isOpen: boolean) =>
    setCountries((rows) =>
      rows === null
        ? rows
        : rows.map((row) =>
            row.code === code ? { ...row, is_open: isOpen } : row,
          ),
    );

  const toggleRegion = (
    countryCode: string,
    regionCode: string,
    isOpen: boolean,
  ) =>
    setCountries((rows) =>
      rows === null
        ? rows
        : rows.map((row) =>
            row.code === countryCode
              ? {
                  ...row,
                  regions: row.regions.map((region) =>
                    region.code === regionCode
                      ? { ...region, is_open: isOpen }
                      : region,
                  ),
                }
              : row,
          ),
    );

  return (
    <section id="delivery-coverage" className="admin-panel">
      <h2>{t("Delivery areas", "مناطق التوصيل")}</h2>
      <p>
        {t(
          "A place that is not switched on does not appear to the customer at all.",
          "المكان غير المفعّل لا يظهر للعميل إطلاقًا.",
        )}
      </p>
      {status !== null && <p role="status">{status}</p>}
      {error !== null && <p role="alert">{error}</p>}
      <ul className="admin-settings-list">
        {countries.map((country) => (
          <li key={country.code}>
            <label>
              <input
                type="checkbox"
                checked={country.is_open}
                onChange={(event) =>
                  toggleCountry(country.code, event.target.checked)
                }
              />
              <strong>{ar ? country.name_ar : country.name_en}</strong>
            </label>
            <ul>
              {country.regions.map((region) => (
                <li key={region.code}>
                  <label>
                    <input
                      type="checkbox"
                      checked={region.is_open}
                      onChange={(event) =>
                        toggleRegion(
                          country.code,
                          region.code,
                          event.target.checked,
                        )
                      }
                    />
                    {ar ? region.name_ar : region.name_en}
                  </label>
                </li>
              ))}
            </ul>
          </li>
        ))}
      </ul>
      <button
        className="admin-button"
        type="button"
        disabled={busy}
        onClick={() => void save()}
      >
        {t("Save delivery areas", "حفظ مناطق التوصيل")}
      </button>
    </section>
  );
}
