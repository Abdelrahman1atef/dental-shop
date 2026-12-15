import { useCallback, useRef, useState } from "react";
import type { FormEvent } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { refusalFor } from "@/core/api/readRefusal";
import {
  identityApi,
  type AuditEvent,
  type SecurityReview,
} from "./identityApi";

/**
 * The daily security review: record today's, read back what was recorded, and close one.
 *
 * DEP-038 makes the owner the reviewer and the only escalation recipient, so this panel offers exactly what
 * the server grants him: the list, one review, the record and the completion. A review that carries a
 * suspicious event is escalated rather than completed, and an escalation is only ever recorded: F13 has no
 * notification transport, so the delivery state is shown as queued, in words, rather than left to read as
 * "somebody was told".
 */
export function SecurityReviewPanel({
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

  // The status is an enum on the wire and words on the screen: "escalated" alone reads as a fact
  // about the alert, not as "this one is waiting for you".
  const statusWord = useCallback(
    (status: string) =>
      status === "open"
        ? t("Open", "مفتوحة")
        : status === "completed"
          ? t("Completed", "مكتملة")
          : t("Escalated", "مصعّدة"),
    [t],
  );

  // Times are written the way a person writes them. An ISO string with fractional seconds on a
  // card about a security alert is the leak this screen exists to remove, not a detail.
  const stamp = useCallback(
    (value: string, dateOnly = false) => {
      const date = new Date(value.length === 10 ? `${value}T00:00:00` : value);
      if (Number.isNaN(date.getTime())) return value;
      return new Intl.DateTimeFormat(ar ? "ar-EG" : "en-GB", {
        dateStyle: "medium",
        ...(dateOnly ? {} : { timeStyle: "short" as const }),
      }).format(date);
    },
    [ar],
  );

  const [reviews, setReviews] = useState<SecurityReview[] | null>(null);
  // The entries he is reviewing, so the suspicious event is chosen from what happened rather than
  // typed in as a number. Only the events this session may read come back, which is the server's call.
  const [events, setEvents] = useState<AuditEvent[] | null>(null);
  const [shown, setShown] = useState({ page: 0, total: 0, more: false });
  const [status, setStatus] = useState("all");
  const [detail, setDetail] = useState<{
    review: SecurityReview;
    etag?: string;
  } | null>(null);
  const [date, setDate] = useState(today());
  const [notes, setNotes] = useState("");
  const [eventId, setEventId] = useState("");
  const [completion, setCompletion] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  /**
   * The key for the body about to be sent, kept across a failed attempt.
   *
   * An attempt that timed out may still have been recorded, so the same body has to go out under the same
   * key: a retry then replays the recorded result instead of writing a second review. A different body gets
   * a new key, because reusing it would be a conflict by definition.
   */
  const pending = useRef<{ key: string; body: string } | null>(null);
  const keyFor = useCallback((body: unknown) => {
    const encoded = JSON.stringify(body);
    if (pending.current?.body !== encoded) {
      pending.current = { key: crypto.randomUUID(), body: encoded };
    }
    return pending.current.key;
  }, []);

  const failure = useCallback(
    async (cause: unknown, message: [string, string]) => {
      if (cause instanceof ApiError && cause.status === 403) {
        const refusal = refusalFor(cause, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      if (cause instanceof ApiError && cause.status === 409) {
        // The review flow's own conflicts, named rather than described: the same key with a different
        // body, the same review moving while it was open, or the first attempt still in progress.
        const named: Record<string, [string, string]> = {
          IDEMPOTENCY_CONFLICT: [
            "That key was already used for a different request. Load the reviews and try again.",
            "هذا المفتاح استُخدم لطلب مختلف. حمّل المراجعات وحاول مرة أخرى.",
          ],
          INVALID_STATE_TRANSITION: [
            "This review is no longer in the state this attempt expected. Load it again.",
            "هذه المراجعة لم تعد في الحالة التي توقعها هذا الطلب. حمّلها مرة أخرى.",
          ],
          REQUEST_IN_PROGRESS: [
            "The earlier attempt with this key is still being processed. Try again in a moment.",
            "الطلب السابق بهذا المفتاح لا يزال قيد التنفيذ. حاول بعد لحظات.",
          ],
        };
        setError(t(...(named[cause.code ?? ""] ?? message)));
        return;
      }
      if (
        cause instanceof ApiError &&
        (cause.kind === "network" || cause.kind === "timeout")
      ) {
        setError(
          t(
            "The result of that attempt is unknown. Sending it again with the same key is safe: it will not record a second review.",
            "نتيجة هذا الطلب غير معروفة. إعادة الإرسال بنفس المفتاح آمنة: لن تُسجّل مراجعة ثانية.",
          ),
        );
        return;
      }
      setError(t(message[0], message[1]));
    },
    [onAuthorizationFailure, t],
  );

  async function load(page = 1) {
    setBusy(true);
    setError(null);
    try {
      const { body } = await identityApi.securityReviews(
        page,
        status === "all" ? undefined : status,
      );
      setReviews((current) => {
        if (page === 1 || current === null) return body.data;
        // Paged by offset, so a review written between two reads repeats a row; the id cannot repeat.
        const seen = new Set(current.map((row) => row.id));
        return [...current, ...body.data.filter((row) => !seen.has(row.id))];
      });
      setShown({
        page: body.pagination.current_page,
        total: body.pagination.total,
        more: body.pagination.has_more,
      });
    } catch (cause) {
      await failure(cause, [
        "The reviews could not be loaded.",
        "تعذر تحميل المراجعات.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  async function loadEvents() {
    setBusy(true);
    setError(null);
    try {
      const { body } = await identityApi.audit(1);
      setEvents(body.data);
    } catch (cause) {
      await failure(cause, [
        "The audit entries could not be loaded.",
        "تعذر تحميل سجلات التدقيق.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  async function open(id: string, options: { keepCompletion?: boolean } = {}) {
    setBusy(true);
    setError(null);
    try {
      const { body, etag } = await identityApi.securityReview(id);
      setDetail({ review: body.data, etag });
      // A reopen after a conflict must not replace what he has typed: the box would go back to the stored
      // notes and his own sentence would disappear without a word. His text stays, and the message says so.
      if (options.keepCompletion !== true) setCompletion(body.data.notes ?? "");
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 404) {
        setError(
          t(
            "That review is not in the reviews you can see.",
            "هذه المراجعة ليست ضمن المراجعات المتاحة لك.",
          ),
        );
        return;
      }
      await failure(cause, [
        "The review could not be opened.",
        "تعذر فتح المراجعة.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  async function record(submit: FormEvent) {
    submit.preventDefault();
    setBusy(true);
    setError(null);
    const body = {
      review_date: date,
      ...(notes.trim() === "" ? {} : { notes: notes.trim() }),
      ...(eventId.trim() === "" ? {} : { suspicious_event_id: eventId.trim() }),
    };
    try {
      const { body: saved } = await identityApi.recordSecurityReview(
        body,
        keyFor(body),
      );
      pending.current = null;
      await load();
      await open(saved.data.id);
    } catch (cause) {
      // A 422 here is a refused field, not a general failure: the server refuses a date it cannot read and an
      // event id that is not in the audit log, and the second of those arrives as a bare 422 with no field
      // map. Naming the two fields this form sends is what makes the refusal something he can act on, and it
      // is the same convention the storefront content form follows.
      if (cause instanceof ApiError && cause.status === 422) {
        setError(
          t(
            "The server refused this review. Check the review date and the suspicious event id, then try again.",
            "رفض الخادم هذه المراجعة. راجع تاريخ المراجعة ومعرّف الحدث المشتبه ثم حاول مرة أخرى.",
          ),
        );
        return;
      }
      await failure(cause, [
        "The review could not be recorded.",
        "تعذر تسجيل المراجعة.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  async function complete() {
    if (detail === null) return;
    if (detail.etag === undefined) {
      setError(
        t(
          "This review came back without a version, so it cannot be completed from here. Reopen it.",
          "لم تُرجع هذه المراجعة رقم إصدار، لذا لا يمكن إكمالها من هنا. أعد فتحها.",
        ),
      );
      return;
    }
    setBusy(true);
    setError(null);
    const body = completion.trim() === "" ? {} : { notes: completion.trim() };
    try {
      const { body: saved } = await identityApi.completeSecurityReview(
        detail.review.id,
        body.notes,
        detail.etag,
        keyFor({ id: detail.review.id, ...body }),
      );
      pending.current = null;
      await load();
      await open(saved.data.id);
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 412) {
        // The review moved under this screen. Reopen it with what is stored now, so the next attempt carries
        // the current tag rather than the one this attempt already lost, and say so after the reopen: the
        // reopen clears the message it would otherwise wipe.
        await open(detail.review.id, { keepCompletion: true });
        setError(
          t(
            "This review changed while you were looking at it. It has been reopened with what is stored now, and the closing notes you typed are still in the box; check it and try again.",
            "تغيّرت هذه المراجعة أثناء عرضك لها. أُعيد فتحها بالبيانات المحفوظة الآن، وملاحظات الإغلاق التي كتبتها لا تزال في الحقل؛ راجعها وحاول مرة أخرى.",
          ),
        );
        return;
      }
      await failure(cause, [
        "The review could not be completed.",
        "تعذر إكمال المراجعة.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section
      aria-label={t("Daily security review", "المراجعة الأمنية اليومية")}
    >
      <h3 className="admin-section-title">
        {t("Daily security review", "المراجعة الأمنية اليومية")}
      </h3>
      <p>
        {t(
          "Record the day's review, and close it once you have read the entries. A review that carries a suspicious event is escalated to you instead of completed.",
          "سجّل مراجعة اليوم، وأغلقها بعد قراءة السجلات. المراجعة التي تحمل حدثًا مشتبهًا تُصعّد إليك بدلًا من إغلاقها.",
        )}
      </p>

      <label className="admin-field">
        {t("Status", "الحالة")}
        <select
          value={status}
          disabled={busy}
          onChange={(change) => {
            setStatus(change.target.value);
            setReviews(null);
          }}
        >
          <option value="all">{t("All", "الكل")}</option>
          <option value="open">{t("Open", "مفتوحة")}</option>
          <option value="completed">{t("Completed", "مكتملة")}</option>
          <option value="escalated">{t("Escalated", "مصعّدة")}</option>
        </select>
      </label>
      <button
        className="admin-button-secondary"
        type="button"
        disabled={busy}
        onClick={() => void load()}
      >
        {t("Load the reviews", "حمّل المراجعات")}
      </button>

      {reviews !== null && (
        <p>
          {t(
            `Showing ${reviews.length} of ${shown.total} reviews`,
            `يظهر ${reviews.length} من ${shown.total} مراجعة`,
          )}
        </p>
      )}

      {reviews !== null && (
        <ul>
          {reviews.map((review) => (
            <li key={review.id}>
              <span>{stamp(review.review_date, true)}</span>{" "}
              {statusWord(review.status)}
              <button
                className="admin-table-action"
                type="button"
                disabled={busy}
                onClick={() => void open(review.id)}
              >
                {t("Open review", "فتح المراجعة")}
              </button>
            </li>
          ))}
        </ul>
      )}

      {shown.more && (
        <button
          className="admin-table-action"
          type="button"
          disabled={busy}
          onClick={() => void load(shown.page + 1)}
        >
          {t("Show the rest", "اعرض الباقي")}
        </button>
      )}

      <form onSubmit={(submit) => void record(submit)} className="grid gap-2">
        <label className="admin-field">
          {t("Review date", "تاريخ المراجعة")}
          <input
            type="date"
            value={date}
            required
            disabled={busy}
            onChange={(change) => setDate(change.target.value)}
          />
        </label>
        <label className="admin-field">
          {t("Notes", "ملاحظات")}
          <textarea
            value={notes}
            maxLength={5000}
            disabled={busy}
            onChange={(change) => setNotes(change.target.value)}
          />
        </label>
        <button
          className="admin-table-action"
          type="button"
          disabled={busy}
          onClick={() => void loadEvents()}
        >
          {t("Show the recent entries", "اعرض السجلات الأخيرة")}
        </button>
        {events !== null && (
          <fieldset>
            <legend>
              {t(
                "Pick the suspicious event (optional)",
                "اختر الحدث المشتبه (اختياري)",
              )}
            </legend>
            {events.length === 0 && (
              <p>
                {t(
                  "No entries are readable from this session.",
                  "لا توجد سجلات يمكن قراءتها من هذه الجلسة.",
                )}
              </p>
            )}
            <ul>
              {events.map((event) => (
                <li key={event.id}>
                  <label className="admin-choice">
                    <input
                      type="radio"
                      name="suspicious-event"
                      value={event.id}
                      checked={eventId === event.id}
                      disabled={busy}
                      onChange={() => setEventId(event.id)}
                    />
                    <span dir="ltr">{event.event_type}</span>{" "}
                    <span dir="ltr">{stamp(event.occurred_at)}</span>
                  </label>
                </li>
              ))}
            </ul>
          </fieldset>
        )}
        <label className="admin-field">
          {t("Suspicious event id (optional)", "معرّف الحدث المشتبه (اختياري)")}
          <input
            value={eventId}
            inputMode="numeric"
            disabled={busy}
            onChange={(change) => setEventId(change.target.value)}
          />
        </label>
        <button className="admin-button" type="submit" disabled={busy}>
          {t("Record the review", "سجّل المراجعة")}
        </button>
      </form>

      {detail !== null && (
        <div
          className="admin-card"
          role="region"
          aria-label={t("Security review", "المراجعة الأمنية")}
        >
          <h3 className="admin-section-title">
            {t("Security review", "المراجعة الأمنية")}{" "}
            <span>{stamp(detail.review.review_date, true)}</span>
          </h3>
          <dl className="grid gap-1">
            <dt>{t("Status", "الحالة")}</dt>
            <dd>{statusWord(detail.review.status)}</dd>
            <dt>{t("Notes", "ملاحظات")}</dt>
            <dd>{detail.review.notes ?? "—"}</dd>
            <dt>{t("Suspicious event", "الحدث المشتبه")}</dt>
            <dd>
              {detail.review.suspicious_event === null ? (
                "—"
              ) : (
                // One box per field, each its own line. Siblings in a shared line break at their
                // own hyphens, which is what put the type inside the timestamp.
                <span className="admin-stack">
                  <span className="admin-token">
                    {detail.review.suspicious_event.event_type}
                  </span>
                  <span className="admin-token" dir="ltr">
                    {stamp(detail.review.suspicious_event.occurred_at)}
                  </span>
                  <span className="admin-token" dir="ltr">
                    {`#${detail.review.suspicious_event.id}`}
                  </span>
                </span>
              )}
            </dd>
            <dt>{t("Completed", "أُكملت")}</dt>
            <dd>
              {detail.review.completed_at === null
                ? "—"
                : stamp(detail.review.completed_at)}
            </dd>
          </dl>

          {detail.review.escalation !== null && (
            <div role="status">
              <p>
                {detail.review.escalation.delivery_state === "queued"
                  ? t(
                      "Escalated to you, and not sent: delivery is recorded and waiting, because there is no notification transport yet. This screen is the record, and you are its only recipient.",
                      "صُعّدت إليك ولم تُرسل: الإرسال مسجّل وبانتظار، فلا توجد وسيلة إشعار بعد. هذه الشاشة هي السجل، وأنت مستقبلها الوحيد.",
                    )
                  : detail.review.escalation.delivery_state === "delivered"
                    ? t("Escalated to you, and sent.", "صُعّدت إليك وأُرسلت.")
                    : t(
                        "Escalated to you. This screen does not show the delivery state for this escalation.",
                        "صُعّدت إليك. هذه الشاشة لا تعرض حالة الإرسال لهذا التصعيد.",
                      )}
              </p>
            </div>
          )}

          {detail.review.status === "open" && (
            <form
              onSubmit={(submit) => {
                submit.preventDefault();
                void complete();
              }}
              className="grid gap-2"
            >
              <label className="admin-field">
                {t("Closing notes", "ملاحظات الإغلاق")}
                <textarea
                  value={completion}
                  maxLength={5000}
                  disabled={busy}
                  onChange={(change) => setCompletion(change.target.value)}
                />
              </label>
              <button className="admin-button" type="submit" disabled={busy}>
                {t("Mark the review complete", "أكمل المراجعة")}
              </button>
            </form>
          )}
        </div>
      )}

      {error !== null && (
        <p role="alert" className="admin-panel-error">
          {error}
        </p>
      )}
    </section>
  );
}

/** Today in the reviewer's own day rather than UTC: the review is of his day, not the server's. */
function today(): string {
  const now = new Date();
  const month = String(now.getMonth() + 1).padStart(2, "0");
  const day = String(now.getDate()).padStart(2, "0");
  return `${now.getFullYear()}-${month}-${day}`;
}
