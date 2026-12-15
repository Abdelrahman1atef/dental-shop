import { useCallback, useEffect, useState } from "react";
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
  const [rows, setRows] = useState<ShipmentSummary[]>([]);
  const [selected, setSelected] = useState<ShipmentDetail | null>(null);
  const [unbacked, setUnbacked] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(async () => {
    if (!canList) return;
    setError(null);
    try {
      const params: Record<string, string | number> = { per_page: 30 };
      for (const [key, value] of Object.entries(query)) {
        if (value.trim() !== "") params[key] = value.trim();
      }
      const page = await shipmentsApi.list(params);
      setRows(page.body.data);
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        await onAuthorizationFailure?.();
        return;
      }
      setError(t("Could not load shipments.", "تعذر تحميل الشحنات."));
    }
  }, [canList, onAuthorizationFailure, query, t]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!canList) return null;

  const open = async (shipment: ShipmentSummary) => {
    if (!canRead) return;
    setError(null);
    setUnbacked(false);
    setSelected(null);
    try {
      const answer = await shipmentsApi.detail(shipment.id);
      setSelected(answer.body.data);
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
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
    <section aria-label={t("Shipments", "الشحنات")}>
      <h2>{t("Shipments", "الشحنات")}</h2>
      {error ? <p role="alert">{error}</p> : null}
      <label>
        {t("Order reference", "رقم الطلب")}
        <input
          value={query.order_number}
          onChange={(event) =>
            setQuery({ ...query, order_number: event.target.value })
          }
        />
      </label>
      <label>
        {t("Carrier", "شركة التوصيل")}
        <input
          value={query.carrier_code}
          onChange={(event) =>
            setQuery({ ...query, carrier_code: event.target.value })
          }
        />
      </label>
      <label>
        {t("Handed over from", "تاريخ التسليم من")}
        <input
          type="date"
          value={query.from}
          onChange={(event) => setQuery({ ...query, from: event.target.value })}
        />
      </label>
      <label>
        {t("Handed over to", "تاريخ التسليم إلى")}
        <input
          type="date"
          value={query.to}
          onChange={(event) => setQuery({ ...query, to: event.target.value })}
        />
      </label>
      <button type="button" onClick={() => void load()}>
        {t("Load", "تحميل")}
      </button>
      {rows.length === 0 ? (
        <p>{t("No shipment matches.", "لا توجد شحنة مطابقة.")}</p>
      ) : (
        <table>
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
                  <button type="button" onClick={() => void open(row)}>
                    {row.order_number}
                  </button>
                </td>
                <td>{row.carrier_code}</td>
                <td>{row.carrier_reference}</td>
                <td>{row.handover_at}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {unbacked ? (
        <p role="alert">
          {t(
            "This shipment's handover document was not consumed by its own handover, so the record cannot be shown.",
            "مستند التسليم لهذه الشحنة لم يستهلكه تسليمها، لذلك لا يمكن عرض السجل.",
          )}
        </p>
      ) : null}
      {selected ? (
        <article aria-label={t("Shipment detail", "تفاصيل الشحنة")}>
          <h3>{selected.order_number}</h3>
          <dl>
            <dt>{t("Carrier", "شركة التوصيل")}</dt>
            <dd>{selected.carrier_code}</dd>
            <dt>{t("Reference", "المرجع")}</dt>
            <dd>{selected.carrier_reference}</dd>
            <dt>{t("Handed over", "وقت التسليم")}</dt>
            <dd>{selected.handover_at}</dd>
            <dt>{t("Dispatched by", "سلّمها")}</dt>
            <dd>{selected.dispatched_by}</dd>
            <dt>{t("Handover document", "مستند التسليم")}</dt>
            <dd>{selected.evidence.original_name ?? selected.evidence.id}</dd>
            <dt>{t("Staged", "أُعد")}</dt>
            <dd>{selected.evidence.staged_at}</dd>
            <dt>{t("Consumed by the handover", "استهلكه التسليم")}</dt>
            <dd>{selected.evidence.consumed_at}</dd>
          </dl>
        </article>
      ) : null}
    </section>
  );
}
