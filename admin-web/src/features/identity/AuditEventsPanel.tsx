import { useCallback, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { refusalFor } from "@/core/api/readRefusal";
import { identityApi, type AuditEvent } from "./identityApi";

/**
 * The identity audit: the list, and one event opened.
 *
 * The list and the detail are scoped by the same server check — the owner
 * requirement and the `identity.%` event-type filter live in the controller, on
 * both reads — so this panel asks for one event and shows what comes back. It
 * adds no filter of its own that could widen what a session may read, and a
 * 404 is shown as the event not being there rather than as an empty detail.
 */
export function AuditEventsPanel({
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

  const [events, setEvents] = useState<AuditEvent[] | null>(null);
  const [shown, setShown] = useState({ page: 0, total: 0, more: false });
  const [detail, setDetail] = useState<AuditEvent | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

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
      setError(t(message[0], message[1]));
    },
    [onAuthorizationFailure, t],
  );

  /**
   * The audit is paged by the server. The panel shows how many of the events this
   * session may read are on screen and offers the rest, rather than showing one
   * page and letting the owner believe that is the whole audit.
   */
  async function load(page = 1) {
    setBusy(true);
    setError(null);
    try {
      const { body } = await identityApi.audit(page);
      setEvents((current) => {
        if (page === 1 || current === null) return body.data;
        // Paged by offset, so an event written between two reads shifts the
        // window and repeats a row; the id is the one thing that cannot repeat.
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
        "The audit could not be loaded.",
        "تعذر تحميل سجل التدقيق.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  async function open(id: string) {
    setBusy(true);
    setError(null);
    setDetail(null);
    try {
      const { body } = await identityApi.auditEvent(id);
      setDetail(body.data);
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 404) {
        setError(
          t(
            "That event is not in the audit you can see.",
            "هذا الحدث ليس في سجل التدقيق المتاح لك.",
          ),
        );
        return;
      }
      await failure(cause, [
        "The event could not be opened.",
        "تعذر فتح الحدث.",
      ]);
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-label={t("Identity audit", "سجل تدقيق الهوية")}>
      <button
        className="admin-button-secondary"
        type="button"
        disabled={busy}
        onClick={() => void load()}
      >
        {t("View identity audit", "عرض سجل تدقيق الهوية")}
      </button>

      {events !== null && (
        <p>
          {t(
            `Showing ${events.length} of ${shown.total} events`,
            `يظهر ${events.length} من ${shown.total} حدثًا`,
          )}
        </p>
      )}

      {events !== null && (
        <ul>
          {events.map((event) => (
            <li key={event.id}>
              {formatMoment(event.occurred_at, ar)} {event.event_type}{" "}
              {event.outcome}
              <button
                className="admin-table-action"
                type="button"
                disabled={busy}
                onClick={() => void open(event.id)}
              >
                {t("Open event", "فتح الحدث")}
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

      {detail !== null && (
        <div
          className="admin-card"
          role="region"
          aria-label={t("Audit event", "حدث التدقيق")}
        >
          <h3 className="admin-section-title">
            {t("Audit event", "حدث التدقيق")} <span dir="ltr">{detail.id}</span>
          </h3>
          <dl className="grid gap-1">
            <dt>{t("Type", "النوع")}</dt>
            <dd dir="ltr">{detail.event_type}</dd>
            <dt>{t("Outcome", "النتيجة")}</dt>
            <dd>{detail.outcome}</dd>
            <dt>{t("When", "الوقت")}</dt>
            <dd dir="ltr">{formatMoment(detail.occurred_at, ar)}</dd>
            <dt>{t("Actor", "المنفذ")}</dt>
            <dd dir="ltr">{detail.actor_admin_id ?? "—"}</dd>
            <dt>{t("Subject", "الموضوع")}</dt>
            <dd dir="ltr">{detail.subject_id ?? "—"}</dd>
            <dt>{t("Reason code", "رمز السبب")}</dt>
            <dd dir="ltr">{detail.reason_code ?? "—"}</dd>
            <dt>{t("Correlation", "الارتباط")}</dt>
            <dd dir="ltr">{detail.correlation_id ?? "—"}</dd>
          </dl>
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
