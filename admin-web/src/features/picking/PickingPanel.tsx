import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import {
  pickingApi,
  pickStatuses,
  type Pick,
  type PickDetail,
} from "./pickingApi";

type Access = { read_operations: string[]; write_operations: string[] };

const statusWords: Record<string, [string, string]> = {
  picking: ["Being picked", "قيد التجهيز"],
  exception: ["Paused, something is wrong", "متوقفة، هناك مشكلة"],
  packed: ["Packed", "تم التغليف"],
  validated: ["Checked and ready to hand over", "تم التحقق وجاهزة للتسليم"],
};

/**
 * The picks a picker works from (F05-API-001, F05-API-002).
 *
 * The screen is a reader: the pick's own status is the state machine, the server owns every move, and the next slice
 * adds the pack and validate steps this one only names. Starting a pick is not here - it happens on the order that
 * holds the stock, because the order is what carries the holds a pick names (see PickingSeam).
 */
export function PickingPanel({
  access,
  id = "picking",
  onAuthorizationFailure,
}: {
  access: Access;
  id?: string;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );
  const stamp = useCallback(
    (value: string | null) =>
      value === null
        ? null
        : new Intl.DateTimeFormat(ar ? "ar-EG" : "en-GB", {
            dateStyle: "medium",
            timeStyle: "short",
          }).format(new Date(value)),
    [ar],
  );

  const canRead = access.read_operations.includes("F05-API-001");
  const [status, setStatus] = useState("");
  const [rows, setRows] = useState<Pick[] | null>(null);
  const [notice, setNotice] = useState("");
  const [failed, setFailed] = useState(false);
  const [detail, setDetail] = useState<{
    row: PickDetail;
    etag: string;
  } | null>(null);
  const [busy, setBusy] = useState(false);
  const request = useRef<AbortController | undefined>(undefined);

  const showError = useCallback(
    (error: unknown) => {
      if (error instanceof ApiError && error.status === 403)
        void onAuthorizationFailure?.();
      setNotice(
        error instanceof ApiError
          ? (error.code ?? error.kind)
          : t("The request failed.", "تعذر تنفيذ الطلب."),
      );
    },
    [onAuthorizationFailure, t],
  );

  const load = useCallback(async () => {
    if (!canRead) return;
    request.current?.abort();
    const controller = new AbortController();
    request.current = controller;
    try {
      const page = await pickingApi.list(
        status === "" ? {} : { status: status as Pick["status"] },
        controller.signal,
      );
      setRows(page.body.data);
      setNotice("");
      setFailed(false);
    } catch (error) {
      if (controller.signal.aborted) return;
      // A failed read is not an empty shop: the list stays out of the way and the notice is the only thing shown,
      // because "nothing has been picked yet" would be a fact the screen does not have.
      setRows([]);
      setFailed(true);
      showError(error);
    }
  }, [canRead, showError, status]);

  useEffect(() => {
    void load();
    return () => request.current?.abort();
  }, [load]);

  const open = async (pick: Pick) => {
    setBusy(true);
    try {
      const result = await pickingApi.pick(pick.id);
      setDetail({ row: result.body.data, etag: result.etag ?? "" });
      setNotice("");
    } catch (error) {
      showError(error);
    } finally {
      setBusy(false);
    }
  };

  if (!canRead) {
    return (
      <section
        className="admin-card"
        id={id}
        aria-label={t("Picking", "التجهيز")}
      >
        <h2 className="admin-section-title">{t("Picking", "التجهيز")}</h2>
        <p className="admin-hint">
          {t(
            "Your grant does not include reading picks, so this screen has nothing to show you. Ask the owner for the picking read if you need it.",
            "صلاحيتك لا تشمل قراءة عمليات التجهيز، لذلك لا يوجد ما تعرضه هذه الشاشة. اطلب من المالك صلاحية القراءة إن كنت تحتاجها.",
          )}
        </p>
      </section>
    );
  }

  return (
    <section
      className="admin-card"
      id={id}
      aria-label={t("Picking", "التجهيز")}
    >
      <h2 className="admin-section-title">{t("Picking", "التجهيز")}</h2>
      <p className="admin-hint">
        {t(
          "A pick is the shop taking an order's reserved units off the shelf. One pick belongs to one order, and it appears here the moment someone starts it from that order.",
          "التجهيز هو أخذ الوحدات المحجوزة لطلب من الرف. كل طلب له تجهيز واحد، ويظهر هنا بمجرد أن يبدأه أحد من شاشة الطلب.",
        )}
      </p>

      <div className="admin-field">
        <label htmlFor={`${id}-status`}>{t("Status", "الحالة")}</label>
        <select
          id={`${id}-status`}
          value={status}
          onChange={(event) => {
            setStatus(event.target.value);
            setDetail(null);
          }}
        >
          <option value="">{t("All", "الكل")}</option>
          {pickStatuses.map((value) => (
            <option key={value} value={value}>
              {t(statusWords[value][0], statusWords[value][1])}
            </option>
          ))}
        </select>
      </div>

      {notice !== "" && (
        <p role="alert" className="admin-hint">
          {notice}
        </p>
      )}

      {failed ? null : rows === null ? (
        <p className="admin-hint">{t("Loading…", "جارٍ التحميل…")}</p>
      ) : rows.length === 0 ? (
        <p className="admin-hint">
          {t(
            "Nothing has been picked yet. Confirm an order, open it, and start its pick there - that is what turns the order's holds into a list of units to take off the shelf.",
            "لم يبدأ تجهيز أي طلب بعد. أكّد الطلب وافتحه وابدأ تجهيزه من هناك، فهذا ما يحوّل حجوزات الطلب إلى قائمة وحدات تُؤخذ من الرف.",
          )}
        </p>
      ) : (
        <ul className="admin-list">
          {rows.map((pick) => (
            <li key={pick.id} className="admin-row">
              <span className="admin-token">#{pick.id}</span>{" "}
              <span>
                {t("order", "الطلب")}{" "}
                <span className="admin-token">#{pick.order_id}</span>
              </span>{" "}
              <span>
                {t(statusWords[pick.status][0], statusWords[pick.status][1])}
              </span>{" "}
              <span>{stamp(pick.created_at)}</span>
              <button
                type="button"
                disabled={busy}
                onClick={() => void open(pick)}
              >
                {t("Open", "فتح")}
              </button>
            </li>
          ))}
        </ul>
      )}

      {detail !== null && (
        <div className="admin-detail">
          <h3 className="admin-section-title">
            {t("Pick", "التجهيز")}{" "}
            <span className="admin-token">#{detail.row.id}</span>
          </h3>
          <dl className="admin-facts">
            <dt>{t("Order", "الطلب")}</dt>
            <dd>
              <span className="admin-token">#{detail.row.order_id}</span>
            </dd>
            <dt>{t("State", "الحالة")}</dt>
            <dd>
              {t(
                statusWords[detail.row.status][0],
                statusWords[detail.row.status][1],
              )}
            </dd>
            <dt>{t("Revision", "المراجعة")}</dt>
            <dd>{detail.row.revision}</dd>
            <dt>{t("Started", "بدأ")}</dt>
            <dd>{stamp(detail.row.created_at)}</dd>
          </dl>

          <h4 className="admin-section-title">{t("Units", "الوحدات")}</h4>
          <ul className="admin-list">
            {detail.row.lines.map((line) => (
              <li key={line.pick_pack_line_id} className="admin-row">
                <span className="admin-token">#{line.reservation_id}</span>{" "}
                <span>{line.quantity}</span>{" "}
                <span>
                  {line.lot_id === null
                    ? t("no lot", "بدون تشغيلة")
                    : `${t("lot", "تشغيلة")} ${line.lot_id}`}
                </span>{" "}
                <span>
                  {line.status === "allocated"
                    ? t("allocated", "مخصص")
                    : t("reversed", "معكوس")}
                </span>
                {line.reversal_reason !== null && (
                  <span className="admin-hint">{line.reversal_reason}</span>
                )}
              </li>
            ))}
          </ul>

          {detail.row.exceptions.length > 0 && (
            <>
              <h4 className="admin-section-title">
                {t("What went wrong", "ما الذي حدث")}
              </h4>
              <ul className="admin-list">
                {detail.row.exceptions.map((entry) => (
                  <li key={entry.id} className="admin-row">
                    <span className="admin-token">#{entry.reservation_id}</span>{" "}
                    <span>{entry.reason}</span>{" "}
                    <span>{stamp(entry.recorded_at)}</span>
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}
    </section>
  );
}
