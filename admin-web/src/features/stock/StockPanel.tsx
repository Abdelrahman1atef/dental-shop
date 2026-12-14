import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { stockApi, type SkuStock } from "./stockApi";

type Access = { read_operations: string[] };

/**
 * What each product holds, added up across its lots by the server.
 *
 * The gap list the assistant gave the owner named this: no screen said the total of one SKU across its lots. The
 * number comes from F06-API-025 rather than from this panel adding up lots: a total the screen derives is a second
 * answer to a question the server already answers, and the two disagree the first time one changes.
 */
export function StockPanel({
  access,
  onAuthorizationFailure,
}: {
  access: Access;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const canRead = access.read_operations.includes("F06-API-025");
  const [rows, setRows] = useState<SkuStock[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [search, setSearch] = useState("");
  const searchRef = useRef("");
  const [error, setError] = useState<string | null>(null);
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const generation = useRef(0);

  const load = useCallback(
    async (targetPage: number) => {
      if (!canRead) return;
      const owner = ++generation.current;
      setBusy(true);
      setError(null);
      try {
        const query: Record<string, string | number> = {
          page: targetPage,
          per_page: 50,
        };
        if (searchRef.current.trim() !== "")
          query.search = searchRef.current.trim();
        const result = await stockApi.list(query);
        if (owner !== generation.current) return;
        setRows(result.body.data);
        setTotal(result.body.pagination.total);
        setPage(result.body.pagination.current_page);
        setLastPage(result.body.pagination.last_page);
        setLoaded(true);
      } catch (failure) {
        if (owner !== generation.current) return;
        if (failure instanceof ApiError && failure.status === 403) {
          await onAuthorizationFailure?.();
          return;
        }
        setError(
          failure instanceof ApiError
            ? (failure.code ?? failure.kind)
            : ar
              ? "تعذر تنفيذ الطلب."
              : "The request failed.",
        );
      } finally {
        if (owner === generation.current) setBusy(false);
      }
    },
    [canRead, onAuthorizationFailure, ar],
  );

  useEffect(() => {
    void load(1);
  }, [load]);

  if (!canRead) return null;

  return (
    <section id="stock-levels" aria-labelledby="stock-levels-title">
      <h2 id="stock-levels-title">
        {t("Stock by product", "المخزون لكل صنف")}
      </h2>
      <p>
        {t(
          "Each product's quantity added up across its lots, from the same numbers the lot read reports.",
          "كمية كل صنف مجموع الدفعات بتاعته، من نفس الأرقام اللي قراءة الدفعة بتقولها.",
        )}
      </p>
      {error ? <p role="alert">{error}</p> : null}
      <label>
        {t("Search by SKU code", "بحث بكود الصنف")}
        <input
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            searchRef.current = event.target.value;
          }}
        />
      </label>
      <button
        type="button"
        className="admin-button"
        disabled={busy}
        onClick={() => void load(1)}
      >
        {busy ? t("Loading", "جارٍ التحميل") : t("Load", "تحميل")}
      </button>
      {loaded && rows.length === 0 ? (
        <p>
          {t(
            "No stock has been received for this search.",
            "لا يوجد مخزون مستلم لهذا البحث.",
          )}
        </p>
      ) : null}
      {rows.length > 0 ? (
        <>
          {/* The count sits outside the scrolling table: inside it, a phone clipped the end of the line. */}
          <p>
            {t(
              `Showing ${rows.length} of ${total} products, page ${page} of ${lastPage}`,
              `عرض ${rows.length} من ${total} صنف، صفحة ${page} من ${lastPage}`,
            )}
          </p>
          <div className="admin-table-wrap">
            <table className="admin-table">
              <thead>
                <tr>
                  <th scope="col">{t("SKU code", "كود الصنف")}</th>
                  <th scope="col">{t("Lots", "الدفعات")}</th>
                  <th scope="col">{t("Available", "متاح")}</th>
                  <th scope="col">{t("Reserved", "محجوز")}</th>
                  <th scope="col">{t("Quarantine", "حجر")}</th>
                  <th scope="col">{t("Blocked", "محظور")}</th>
                  <th scope="col">{t("Physical", "فعلي")}</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => (
                  <tr key={row.sku_id}>
                    <td className="whitespace-nowrap">
                      <span dir="ltr">{row.sku_code}</span>
                    </td>
                    <td className="tabular-nums">{row.lot_count}</td>
                    <td className="tabular-nums">{row.available_qty}</td>
                    <td className="tabular-nums">{row.reserved_qty}</td>
                    <td className="tabular-nums">{row.quarantine_qty}</td>
                    <td className="tabular-nums">{row.blocked_qty}</td>
                    <td className="tabular-nums">{row.physical_qty}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {/* A shop passes fifty SKUs, so the table has to reach the rest of them. */}
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy || page <= 1}
              onClick={() => void load(page - 1)}
            >
              {t("Previous page", "الصفحة السابقة")}
            </button>
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy || page >= lastPage}
              onClick={() => void load(page + 1)}
            >
              {t("Next page", "الصفحة التالية")}
            </button>
          </div>
        </>
      ) : null}
    </section>
  );
}
