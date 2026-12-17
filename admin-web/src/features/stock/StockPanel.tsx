import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { failureSentence } from "@/core/api/failureSentence";
import { refusalFor } from "@/core/api/readRefusal";

import { stockApi, type SkuStock } from "./stockApi";

type Access = { read_operations: string[] };

/**
 * Whether the table has columns the reader cannot see yet.
 *
 * The seven columns do not fit a phone, and a table that ends exactly at the screen edge reads as the whole table.
 * The edge hint shows while there is more to reveal and goes when the reader reaches the end, so it never claims
 * content that is not there. Written as its own function because jsdom has no layout to scroll: this is the part a
 * test can hold.
 */
export function edgeHintVisible(metrics: {
  scrollWidth: number;
  clientWidth: number;
  scrollLeft: number;
}): boolean {
  const hidden = metrics.scrollWidth - metrics.clientWidth;
  if (hidden <= 1) return false;
  // A scroller's offset runs negative in RTL in the engines this app targets, so the distance already revealed is
  // the magnitude of the offset either way.
  return Math.abs(metrics.scrollLeft) < hidden - 1;
}

/** Which side the hidden columns are on: the inline end of the reading direction. */
function edgeSide(direction: "rtl" | "ltr"): "left" | "right" {
  return direction === "rtl" ? "left" : "right";
}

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
  // Memoised because the load callback reads it: a plain closure here makes that callback's dependency list change on
  // every render, which the lint rule rightly refuses.
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );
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
  const [edgeHint, setEdgeHint] = useState(false);
  const generation = useRef(0);
  const scroller = useRef<HTMLDivElement | null>(null);
  const direction = ar ? "rtl" : "ltr";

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
        const refusal = refusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
        // A failed read asks the one helper for its words. The bare sentence this panel used to print read as a
        // failure a retry could fix, so a 200 whose body the panel cannot decode - a contract rejection - was the one
        // fact the screen did not say (#323, the class #257 fixed in twelve screens and missed here).
        setError(
          failureSentence(
            failure,
            t,
            "Could not load stock.",
            "تعذر تحميل المخزون.",
          ),
        );
      } finally {
        if (owner === generation.current) setBusy(false);
      }
    },
    [canRead, onAuthorizationFailure, t],
  );

  useEffect(() => {
    void load(1);
  }, [load]);

  // Recomputed on every scroll and on a resize, because whether the columns fit is a property of the screen the
  // reader is holding, not of the data.
  const measureEdge = useCallback(() => {
    const element = scroller.current;
    if (!element) return;
    setEdgeHint(
      edgeHintVisible({
        scrollWidth: element.scrollWidth,
        clientWidth: element.clientWidth,
        scrollLeft: element.scrollLeft,
      }),
    );
  }, []);

  useEffect(() => {
    measureEdge();
    window.addEventListener("resize", measureEdge);
    return () => window.removeEventListener("resize", measureEdge);
  }, [measureEdge, rows]);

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
      {error === null && loaded && rows.length === 0 ? (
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
          <div className="admin-table-scroll">
            <div
              className="admin-table-wrap"
              role="region"
              aria-label={t("Stock quantities", "كميات المخزون")}
              tabIndex={0}
              ref={scroller}
              onScroll={measureEdge}
            >
              <table className="admin-table">
                <thead>
                  <tr>
                    <th scope="col" className="admin-table-sticky-start">
                      {t("SKU code", "كود الصنف")}
                    </th>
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
                      <td className="admin-table-sticky-start whitespace-nowrap">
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
            {edgeHint ? (
              <div
                aria-hidden="true"
                className={`admin-table-fade admin-table-fade-${edgeSide(direction)}`}
              />
            ) : null}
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
