import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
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

/** The refusals these commands answer with, said as sentences rather than shown as codes. */
const refusals: Record<string, [string, string]> = {
  HOLD_EXPIRED: [
    "The shop has already released that hold, so there is nothing left to pick.",
    "المنشأة أطلقت ذلك الحجز بالفعل، فلا يوجد ما يُجهَّز.",
  ],
  ALLOCATION_EXCEEDED: [
    "That is more than the hold still has. Lower the quantity and try again.",
    "هذا أكثر مما بقي في الحجز. قلّل الكمية وحاول مرة أخرى.",
  ],
  INVALID_STATE_TRANSITION: [
    "The pick is not in a state where that can happen - it may already be paused, or already checked.",
    "التجهيز ليس في حالة تسمح بذلك، فقد يكون متوقفًا بالفعل أو تم التحقق منه.",
  ],
  VERSION_CONFLICT: [
    "The pick changed since you opened it. Reload it and try again.",
    "تغيّر التجهيز منذ أن فتحته. أعد تحميله وحاول مرة أخرى.",
  ],
  RESOURCE_NOT_FOUND: [
    "That line or hold is not on this pick, so there is nothing here to act on. Reload the pick and check the id.",
    "هذا السطر أو الحجز ليس على هذا التجهيز، فلا يوجد ما يُنفَّذ عليه. أعد تحميل التجهيز وتحقّق من المعرّف.",
  ],
  VALIDATION_ERROR: [
    "The server refused the request's shape. Reload the pick and try again.",
    "رفض الخادم شكل الطلب. أعد تحميل التجهيز وحاول مرة أخرى.",
  ],
};

/**
 * The picks a picker works from (F05-API-001, F05-API-002).
 *
 * The screen reads a pick and issues the three commands a pause turns on: recording a problem, giving a line up and
 * allocating a hold. The pick's own status is still the state machine and the server owns every move, so the screen
 * renders the status it was given and never invents a transition. Packing and validating are not here yet; starting a
 * pick is not here either, because it happens on the order that holds the stock (see PickingSeam).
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
  // One formatter for the console: core/format/moment.ts. A panel that writes its own is how four screens ended up
  // rendering the API's ISO string straight into the page (#285).
  const stamp = useCallback(
    (value: string | null) => formatMoment(value, ar),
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
      const words =
        error instanceof ApiError ? refusals[error.code ?? ""] : undefined;
      setNotice(
        words
          ? t(words[0], words[1])
          : error instanceof ApiError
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

  /** The inline form a line's button opens: one at a time, so the panel never shows two forms for one pick. */
  const [form, setForm] = useState<
    | { kind: "exception" | "reversal"; line: PickDetail["lines"][number] }
    | { kind: "allocation" }
    | null
  >(null);
  const [reason, setReason] = useState("");
  const [reservationId, setReservationId] = useState("");
  const [quantity, setQuantity] = useState("");
  const [validationReason, setValidationReason] = useState("");
  const [evidenceId, setEvidenceId] = useState("");

  const applyDetail = (body: PickDetail, etag: string | undefined) => {
    setDetail({ row: body, etag: etag ?? detail?.etag ?? "" });
    setForm(null);
    setReason("");
    setReservationId("");
    setQuantity("");
    setValidationReason("");
    setEvidenceId("");
    // The list shows the pick's state, which these commands change, so it is re-read rather than patched.
    void load();
  };

  const command = async (
    run: (
      key: string,
    ) => Promise<{ body: { data: PickDetail }; etag?: string }>,
  ) => {
    if (busy || detail === null) return;
    setBusy(true);
    setNotice("");
    try {
      const result = await run(crypto.randomUUID());
      applyDetail(result.body.data, result.etag);
    } catch (error) {
      showError(error);
    } finally {
      setBusy(false);
    }
  };

  /**
   * The states where a line's controls lead somewhere: being picked, and paused with a problem. A packed pick is not
   * one of them, even though the server still accepts both writes there, because neither can be undone from a packed
   * pick - the contract finding is in the PR body.
   */
  const onBench =
    detail?.row.status === "picking" || detail?.row.status === "exception";

  const canException = access.write_operations.includes("F05-API-004");
  const canReverse = access.write_operations.includes("F05-API-005");
  const canAllocate = access.write_operations.includes("F05-API-006");
  const canPack = access.write_operations.includes("F05-API-007");
  const canValidate = access.write_operations.includes("F05-API-008");

  const submitReason = () => {
    if (detail === null || form === null || form.kind === "allocation") return;
    const trimmed = reason.trim();
    if (trimmed === "" || trimmed.length > 500) return;
    const tag = detail.etag;
    if (form.kind === "exception") {
      const line = form.line;
      void command((key) =>
        pickingApi.exception(
          detail.row.id,
          { reservation_id: line.reservation_id, reason: trimmed },
          tag,
          key,
        ),
      );
    } else {
      const line = form.line;
      void command((key) =>
        pickingApi.reverse(
          detail.row.id,
          { pick_pack_line_id: line.pick_pack_line_id, reason: trimmed },
          tag,
          key,
        ),
      );
    }
  };

  const submitAllocation = () => {
    if (detail === null) return;
    const count = Number(quantity);
    if (!/^[1-9][0-9]{0,5}$/.test(quantity) || !Number.isInteger(count)) return;
    if (!/^[1-9][0-9]{0,19}$/.test(reservationId)) return;
    const tag = detail.etag;
    void command((key) =>
      pickingApi.allocate(
        detail.row.id,
        { items: [{ reservation_id: reservationId, quantity: count }] },
        tag,
        key,
      ),
    );
  };

  const submitPack = () => {
    if (detail === null) return;
    const tag = detail.etag;
    void command((key) => pickingApi.pack(detail.row.id, tag, key));
  };

  const submitValidation = () => {
    if (detail === null) return;
    const trimmed = validationReason.trim();
    if (trimmed === "" || trimmed.length > 500) return;
    // The id is typed by hand, so an id the server could not parse is stopped here with a sentence rather than sent to
    // be refused: the button stays live so the refusal can be said out loud.
    if (evidenceId !== "" && !/^[1-9][0-9]{0,19}$/.test(evidenceId)) {
      setNotice(
        t(
          "That is not an id the server would take. An evidence id is a number.",
          "هذا ليس معرّفًا يقبله الخادم. معرّف الدليل رقم.",
        ),
      );
      return;
    }
    const tag = detail.etag;
    void command((key) =>
      pickingApi.validate(
        detail.row.id,
        evidenceId === ""
          ? { reason: trimmed }
          : { reason: trimmed, evidence_id: evidenceId },
        tag,
        key,
      ),
    );
  };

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
                className="admin-table-action"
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

          {detail.row.status === "exception" && (
            <p role="status" className="admin-hint">
              {t(
                "This pick is paused: something came off the shelf wrong. It goes back to being picked when the problem is given up or the line is allocated again, so that every line is allocated.",
                "التجهيز متوقف: ظهرت مشكلة في وحدة من الرف. يعود التجهيز إلى العمل عندما يُتخلى عن المشكلة أو يُخصَّص السطر من جديد، بحيث يصبح كل سطر مخصصًا.",
              )}
            </p>
          )}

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
                {/*
                  A line's two controls are offered while the pick is on the bench - being picked, or paused with a
                  problem - and not on a packed one. The server accepts both on a packed pick (writeException refuses
                  only `validated`, writeReversal only a line that is not allocated), and neither leads anywhere there:
                  a problem recorded on a packed pick strands it, because packing needs `picking` on the pick and on the
                  order and nothing moves the order back, and a line given up there leaves a packed pick that validation
                  still accepts. The contract finding is in the PR.

                  A line that already carries a problem is not offered a second one either: the server refuses it by
                  operation key F05-004:<line id>. The match is the line, not the reservation, because re-allocating
                  reverses the line and inserts a new one for the same reservation.
                */}
                {line.status === "allocated" && onBench && (
                  <>
                    {canException &&
                      !detail.row.exceptions.some(
                        (entry) =>
                          entry.pick_pack_line_id === line.pick_pack_line_id,
                      ) && (
                        <button
                          type="button"
                          className="admin-button-secondary"
                          disabled={busy}
                          onClick={() => {
                            setForm({ kind: "exception", line });
                            setReason("");
                          }}
                        >
                          {t("Record a problem", "سجّل مشكلة")}
                        </button>
                      )}
                    {canReverse && (
                      <button
                        type="button"
                        className="admin-button-secondary"
                        disabled={busy}
                        onClick={() => {
                          setForm({ kind: "reversal", line });
                          setReason("");
                        }}
                      >
                        {t("Give this line up", "تخلَّ عن هذا السطر")}
                      </button>
                    )}
                  </>
                )}
              </li>
            ))}
          </ul>

          {form !== null && form.kind !== "allocation" && (
            <div className="admin-field">
              <label htmlFor="picking-reason">
                {form.kind === "exception"
                  ? t("What went wrong", "ما الذي حدث")
                  : t("Why give it up", "لماذا تتخلى عنه")}
              </label>
              <input
                id="picking-reason"
                value={reason}
                maxLength={500}
                onChange={(event) => setReason(event.target.value)}
              />
              <div className="admin-row">
                <button
                  type="button"
                  className="admin-button"
                  disabled={busy || reason.trim() === ""}
                  onClick={() => submitReason()}
                >
                  {form.kind === "exception"
                    ? t("Pause the pick", "أوقف التجهيز")
                    : t("Reverse the line", "اعكس السطر")}
                </button>
                <button
                  type="button"
                  className="admin-button-secondary"
                  onClick={() => setForm(null)}
                >
                  {t("Cancel", "إلغاء")}
                </button>
              </div>
            </div>
          )}

          {canAllocate && onBench && (
            <div className="admin-field">
              <span>
                {t("Allocate a hold to this pick", "خصّص حجزًا لهذا التجهيز")}
              </span>
              <p className="admin-hint">
                {t(
                  "The quantity is yours to choose: a pick of part of a hold is a real pick. The server refuses more than the hold still has.",
                  "الكمية تختارها أنت: تجهيز جزء من الحجز تجهيز حقيقي. يرفض الخادم أكثر مما بقي في الحجز.",
                )}
              </p>
              <label htmlFor="picking-reservation">{t("Hold", "الحجز")}</label>
              <input
                id="picking-reservation"
                value={reservationId}
                inputMode="numeric"
                onChange={(event) => setReservationId(event.target.value)}
              />
              <label htmlFor="picking-quantity">
                {t("Quantity", "الكمية")}
              </label>
              <input
                id="picking-quantity"
                value={quantity}
                inputMode="numeric"
                onChange={(event) => setQuantity(event.target.value)}
              />
              <button
                type="button"
                className="admin-button-secondary"
                disabled={busy || quantity === "" || reservationId === ""}
                onClick={() => submitAllocation()}
              >
                {t("Allocate", "خصّص")}
              </button>
            </div>
          )}

          {canPack && detail.row.status === "picking" && (
            <div className="admin-field">
              <p className="admin-hint">
                {t(
                  "Packing takes the whole order. Every hold has to be allocated in full, and a line with a problem on it has to be given up first. The server refuses anything else.",
                  "التغليف يشمل الطلب كله. كل حجز يجب أن يكون مخصصًا بالكامل، وأي سطر عليه مشكلة يجب التخلي عنه أولًا. يرفض الخادم غير ذلك.",
                )}
              </p>
              <button
                type="button"
                className="admin-button"
                disabled={busy}
                onClick={() => submitPack()}
              >
                {t("Pack the pick", "غلّف التجهيز")}
              </button>
            </div>
          )}

          {canValidate && detail.row.status === "packed" && (
            <div className="admin-field">
              <p className="admin-hint">
                {t(
                  "Validation is a decision, so it is recorded with a reason. The order stays packed after it. The handover is not on this screen.",
                  "التحقق قرار يُسجَّل بسببه. بعد التحقق يبقى الطلب مُغلَّفًا. التسليم ليس على هذه الشاشة.",
                )}
              </p>
              <label htmlFor="picking-validation-reason">
                {t("Why it is validated", "لماذا تم التحقق")}
              </label>
              <input
                id="picking-validation-reason"
                value={validationReason}
                maxLength={500}
                onChange={(event) => setValidationReason(event.target.value)}
              />
              <label htmlFor="picking-evidence">
                {t("Evidence id (optional)", "معرّف الدليل (اختياري)")}
              </label>
              <input
                id="picking-evidence"
                value={evidenceId}
                inputMode="numeric"
                onChange={(event) => setEvidenceId(event.target.value)}
              />
              <button
                type="button"
                className="admin-button"
                disabled={busy || validationReason.trim() === ""}
                onClick={() => submitValidation()}
              >
                {t("Validate the pick", "تحقّق من التجهيز")}
              </button>
            </div>
          )}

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
