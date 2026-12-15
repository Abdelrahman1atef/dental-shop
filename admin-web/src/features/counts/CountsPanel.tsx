import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import {
  countsApi,
  type Count,
  type LotOption,
  type Resolution,
} from "./countsApi";

type Access = { read_operations: string[]; write_operations: string[] };

const newKey = () => crypto.randomUUID();

export function CountsPanel({
  access,
  scope,
  onAuthorizationFailure,
}: {
  access: Access;
  scope: string;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = (en: string, arabic: string) => (ar ? arabic : en);
  const canList = access.read_operations.includes("F06-API-010");
  const canListLots = access.read_operations.includes("F06-API-001");
  const canDetail = access.read_operations.includes("F06-API-011");
  const canAdjustments = access.read_operations.includes("F06-API-016");
  const canCreate = access.write_operations.includes("F06-API-012");
  const canRecount = access.write_operations.includes("F06-API-013");
  const canSubmit = access.write_operations.includes("F06-API-014");
  const canClose = access.write_operations.includes("F06-API-015");
  const canRequest = access.write_operations.includes("F06-API-018");
  const canDecide = access.write_operations.includes("F06-API-019");
  const canReject = access.write_operations.includes("F06-API-020");
  const canDispute = access.write_operations.includes("F06-API-021");
  const canResolve = access.write_operations.includes("F06-API-022");

  const [counts, setCounts] = useState<
    Array<{ id: string; reference: string; status: string; version: number }>
  >([]);
  const [adjustments, setAdjustments] = useState<
    Array<{ id: string; status: string; quantity_delta: string }>
  >([]);
  const [lots, setLots] = useState<LotOption[]>([]);
  const [selected, setSelected] = useState<Count | null>(null);
  const [etag, setEtag] = useState("");
  const [lotId, setLotId] = useState("");
  const [countedQty, setCountedQty] = useState("");
  const [recountQty, setRecountQty] = useState("");
  const [reason, setReason] = useState("");
  const [resolution, setResolution] = useState<Resolution>("dismiss");
  const [lineId, setLineId] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const generation = useRef(0);
  const accessKey = JSON.stringify([
    [...access.read_operations].sort(),
    [...access.write_operations].sort(),
  ]);

  const showError = useCallback(
    (error: unknown) => {
      if (error instanceof ApiError && error.status === 403)
        void onAuthorizationFailure?.();
      setNotice(
        error instanceof ApiError
          ? (error.code ?? error.kind)
          : ar
            ? "تعذر تنفيذ الطلب."
            : "The request failed.",
      );
    },
    [onAuthorizationFailure, ar],
  );

  const loadDetail = useCallback(
    async (id: string) => {
      const owner = generation.current;
      try {
        const result = await countsApi.count(id);
        if (owner !== generation.current) return;
        setSelected(result.body.data);
        setEtag(result.etag ?? "");
        setLineId(result.body.data.items[0]?.id ?? "");
      } catch (error) {
        if (owner === generation.current) showError(error);
      }
    },
    [showError],
  );

  const refresh = useCallback(async () => {
    const owner = generation.current;
    try {
      if (canList) {
        const result = await countsApi.counts({
          page: 1,
          per_page: 30,
          sort_by: "id",
        });
        if (owner !== generation.current) return;
        setCounts(result.body.data);
      }
      if (canListLots) {
        const result = await countsApi.lots({
          page: 1,
          per_page: 50,
          sort_by: "id",
          sort_direction: "desc",
        });
        if (owner !== generation.current) return;
        setLots(result.body.data);
      }
      if (canAdjustments) {
        const result = await countsApi.adjustments({
          page: 1,
          per_page: 30,
          sort_by: "id",
        });
        if (owner !== generation.current) return;
        setAdjustments(result.body.data);
      }
    } catch (error) {
      if (owner === generation.current) showError(error);
    }
  }, [canList, canListLots, canAdjustments, showError]);

  useEffect(() => {
    generation.current++;
    setCounts([]);
    setLots([]);
    setAdjustments([]);
    setSelected(null);
    setEtag("");
    setNotice("");
    void refresh();
  }, [scope, accessKey, refresh]);

  const act = async (run: () => Promise<void>) => {
    setBusy(true);
    setNotice("");
    try {
      await run();
      await refresh();
    } catch (error) {
      showError(error);
    } finally {
      setBusy(false);
    }
  };

  const applyCount = (next: Count) => {
    setSelected(next);
    // Keep a line selected after a refresh so the next action needs no extra click.
    setLineId((current) =>
      next.items.some((line) => line.id === current)
        ? current
        : (next.items[0]?.id ?? ""),
    );
  };

  return (
    <section aria-label={t("Stock counts", "الجرد")}>
      <h3>{t("Stock counts", "الجرد")}</h3>
      {notice !== "" && <p role="alert">{notice}</p>}

      {canList && (
        <table>
          <caption>{t("Open counts", "الجرد المفتوح")}</caption>
          <thead>
            <tr>
              <th scope="col">{t("Reference", "المرجع")}</th>
              <th scope="col">{t("Status", "الحالة")}</th>
              <th scope="col">{t("Action", "إجراء")}</th>
            </tr>
          </thead>
          <tbody>
            {counts.map((row) => (
              <tr key={row.id}>
                <td>{row.reference}</td>
                <td>{row.status}</td>
                <td>
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={!canDetail || busy}
                    onClick={() => void act(() => loadDetail(row.id))}
                  >
                    {t("Open", "فتح")}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      {canCreate && (
        <fieldset>
          <legend>{t("Start a count", "بدء جرد")}</legend>
          {lots.length > 0 ? (
            <label>
              {t("Lot", "اللوط")}
              <select
                value={lotId}
                onChange={(event) => setLotId(event.target.value)}
              >
                <option value="">{t("Select a lot", "اختر لوطاً")}</option>
                {lots.map((lot) => (
                  <option key={lot.id} value={lot.id}>
                    {lot.internal_code} — {lot.stock.released_qty}
                  </option>
                ))}
              </select>
            </label>
          ) : (
            <label>
              {t("Lot id", "رقم اللوط")}
              <input
                value={lotId}
                onChange={(event) => setLotId(event.target.value)}
              />
            </label>
          )}
          <label>
            {t("Counted quantity", "الكمية المعدودة")}
            <input
              value={countedQty}
              onChange={(event) => setCountedQty(event.target.value)}
            />
          </label>
          <button
            className="admin-button-secondary"
            type="button"
            disabled={busy || lotId === "" || countedQty === ""}
            onClick={() =>
              void act(async () => {
                const result = await countsApi.create(
                  {
                    items: [
                      {
                        lot_id: lotId,
                        bucket: "released",
                        counted_qty: Number(countedQty),
                      },
                    ],
                  },
                  newKey(),
                );
                applyCount(result.body.data);
                setEtag(result.etag ?? "");
                setNotice(t("Count created.", "تم إنشاء الجرد."));
              })
            }
          >
            {t("Create count", "إنشاء جرد")}
          </button>
        </fieldset>
      )}

      {selected !== null && (
        <div>
          <h4>
            {selected.reference} — {selected.status}
          </h4>
          <table>
            <caption>{t("Lines", "السطور")}</caption>
            <thead>
              <tr>
                <th scope="col">{t("Line", "السطر")}</th>
                <th scope="col">{t("Bucket", "الخزانة")}</th>
                <th scope="col">{t("System", "النظام")}</th>
                <th scope="col">{t("Counted", "المعدود")}</th>
              </tr>
            </thead>
            <tbody>
              {selected.items.map((line) => (
                <tr key={line.id}>
                  <td>
                    <button
                      className="admin-button-secondary"
                      type="button"
                      aria-pressed={lineId === line.id}
                      onClick={() => setLineId(line.id)}
                    >
                      {line.id}
                    </button>
                  </td>
                  <td>{line.bucket}</td>
                  <td>{line.system_qty}</td>
                  <td>{line.recount_qty ?? line.counted_qty}</td>
                </tr>
              ))}
            </tbody>
          </table>

          <label>
            {t("Reason", "السبب")}
            <input
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          </label>

          {canRecount && (
            <>
              <label>
                {t("Recount quantity", "كمية إعادة العد")}
                <input
                  value={recountQty}
                  onChange={(event) => setRecountQty(event.target.value)}
                />
              </label>
              <button
                className="admin-button-secondary"
                type="button"
                disabled={busy || lineId === "" || recountQty === ""}
                onClick={() =>
                  void act(async () => {
                    const line = selected.items.find(
                      (item) => item.id === lineId,
                    );
                    const result = await countsApi.recount(
                      selected.id,
                      {
                        items: [
                          {
                            line_id: lineId,
                            recount_qty: Number(recountQty),
                            balance_version: line?.balance_version ?? 1,
                          },
                        ],
                        reason: reason === "" ? "Recount" : reason,
                      },
                      etag,
                      newKey(),
                    );
                    applyCount(result.body.data);
                    setEtag(result.etag ?? "");
                  })
                }
              >
                {t("Record recount", "تسجيل إعادة العد")}
              </button>
            </>
          )}

          {canSubmit && selected.status === "open" && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy}
              onClick={() =>
                void act(async () => {
                  const result = await countsApi.submit(
                    selected.id,
                    etag,
                    newKey(),
                  );
                  applyCount(result.body.data);
                  setEtag(result.etag ?? "");
                })
              }
            >
              {t("Submit for review", "إرسال للمراجعة")}
            </button>
          )}

          {canRequest && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || lineId === "" || reason === ""}
              onClick={() =>
                void act(async () => {
                  await countsApi.requestAdjustment(
                    selected.id,
                    { count_line_id: lineId, reason },
                    etag,
                    newKey(),
                  );
                  setNotice(t("Adjustment requested.", "تم طلب التسوية."));
                })
              }
            >
              {t("Request adjustment", "طلب تسوية")}
            </button>
          )}

          {canDispute && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || lineId === "" || reason === ""}
              onClick={() =>
                void act(async () => {
                  const result = await countsApi.raiseDispute(
                    selected.id,
                    lineId,
                    { reason },
                    etag,
                    newKey(),
                  );
                  applyCount(result.body.data);
                  setEtag(result.etag ?? "");
                })
              }
            >
              {t("Dispute this line", "الاعتراض على السطر")}
            </button>
          )}

          {canResolve && selected.status === "review" && (
            <>
              <label>
                {t("Resolution", "طريقة الحل")}
                <select
                  value={resolution}
                  onChange={(event) =>
                    setResolution(event.target.value as Resolution)
                  }
                >
                  <option value="dismiss">dismiss</option>
                  <option value="recount">recount</option>
                  <option value="accept_variance">accept_variance</option>
                </select>
              </label>
              <button
                className="admin-button-secondary"
                type="button"
                disabled={busy || lineId === "" || reason === ""}
                onClick={() =>
                  void act(async () => {
                    const result = await countsApi.resolveDispute(
                      lineId,
                      { resolution, reason },
                      etag,
                      newKey(),
                    );
                    applyCount(result.body.data);
                    setEtag(result.etag ?? "");
                  })
                }
              >
                {t("Resolve dispute", "حل الاعتراض")}
              </button>
            </>
          )}

          {canClose && selected.status === "review" && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || reason === ""}
              onClick={() =>
                void act(async () => {
                  const result = await countsApi.close(
                    selected.id,
                    { reason },
                    etag,
                    newKey(),
                  );
                  applyCount(result.body.data);
                  setEtag(result.etag ?? "");
                })
              }
            >
              {t("Close count", "إغلاق الجرد")}
            </button>
          )}
        </div>
      )}

      {canAdjustments && (
        <table>
          <caption>{t("Adjustments", "التسويات")}</caption>
          <thead>
            <tr>
              <th scope="col">{t("Id", "المعرف")}</th>
              <th scope="col">{t("Delta", "الفرق")}</th>
              <th scope="col">{t("Status", "الحالة")}</th>
              <th scope="col">{t("Action", "إجراء")}</th>
            </tr>
          </thead>
          <tbody>
            {adjustments.map((row) => (
              <tr key={row.id}>
                <td>{row.id}</td>
                <td>{row.quantity_delta}</td>
                <td>{row.status}</td>
                <td>
                  {canDecide && row.status === "pending" && (
                    <button
                      className="admin-button-secondary"
                      type="button"
                      disabled={busy || reason === ""}
                      onClick={() =>
                        void act(async () => {
                          const current = await countsApi.adjustment(row.id);
                          await countsApi.approveAdjustment(
                            row.id,
                            { reason },
                            current.etag ?? "",
                            newKey(),
                          );
                        })
                      }
                    >
                      {t("Approve", "اعتماد")}
                    </button>
                  )}
                  {canReject && row.status === "pending" && (
                    <>
                      <button
                        className="admin-button-secondary"
                        type="button"
                        disabled={busy || reason === ""}
                        onClick={() =>
                          void act(async () => {
                            const current = await countsApi.adjustment(row.id);
                            await countsApi.rejectAdjustment(
                              row.id,
                              { reason },
                              current.etag ?? "",
                              newKey(),
                            );
                          })
                        }
                      >
                        {t("Reject", "رفض")}
                      </button>
                    </>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </section>
  );
}
