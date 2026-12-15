import { useCallback, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { pickingApi } from "./pickingApi";

type Access = { read_operations: string[]; write_operations: string[] };

/**
 * The shape this seam needs from an order, declared here rather than imported from the orders feature: ARCH-WEB-003
 * keeps features from importing each other, and the seam reads only these fields of the order it is handed.
 */
export type SeamHold = {
  id: string;
  quantity: number;
  lot_id: string | null;
  status: "held" | "committed" | "consumed" | "released" | "exception";
};

export type SeamOrder = {
  id: string;
  order_state: string;
  reservations?: SeamHold[];
};

const refusals: Record<string, [string, string]> = {
  ALLOCATION_EXCEEDED: [
    "One of these holds has less left than the pick asked for. Reopen the order and try again.",
    "أحد الحجوزات لم يبقَ منه ما يكفي لهذا التجهيز. أعد فتح الطلب وحاول مرة أخرى.",
  ],
  INVALID_STATE_TRANSITION: [
    "This order is not in a state where a pick can start - it may already have one, or it may no longer be confirmed.",
    "هذا الطلب ليس في حالة تسمح ببدء التجهيز، فقد يكون له تجهيز بالفعل أو لم يعد مؤكدًا.",
  ],
  HOLD_EXPIRED: [
    "The shop has already released this order's stock, so there is nothing left to pick.",
    "المنشأة أطلقت مخزون هذا الطلب بالفعل، فلا يوجد ما يُجهَّز.",
  ],
  VALIDATION_ERROR: [
    "The server refused the request's shape. Reload the order and try again.",
    "رفض الخادم شكل الطلب. أعد تحميل الطلب وحاول مرة أخرى.",
  ],
  // 412 is the case that actually fires: this client always sends If-Match, so the server never answers 428, and a
  // stale tag - the sweep released a hold since the read - comes back as VERSION_CONFLICT.
  VERSION_CONFLICT: [
    "The order changed since you opened it. Reload it before starting a pick.",
    "تغيّر الطلب منذ أن فتحته. أعد تحميله قبل بدء التجهيز.",
  ],
  NOT_FOUND: [
    "One of these holds is no longer on this order. Reload it.",
    "أحد هذه الحجوزات لم يعد على هذا الطلب. أعد تحميله.",
  ],
};

/**
 * The seam between an order and its pick (F05-API-003).
 *
 * It lives on the order because the order is what carries the holds: F04-API-011 now returns them
 * (DR-F04-ORDER-RESERVATIONS-001), and F05-API-003's body names one reservation per line. The order's own ETag is the
 * precondition, because a pick created against a stale read could allocate holds the buyer has since cancelled.
 *
 * Every state says something. A confirmed order with no holds, an order already being picked, and a caller without the
 * write grant each get a sentence rather than a button that does nothing.
 */
export function PickingSeam({
  order,
  etag,
  access,
  onStarted,
  onAuthorizationFailure,
}: {
  order: SeamOrder;
  etag: string;
  access: Access;
  onStarted: () => void | Promise<void>;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const key = useRef<{ order: string; tag: string; key: string } | null>(null);

  // The wire schema requires the field, so an undefined here is a broken read rather than an empty order; the
  // reader still shows its other sections instead of taking the whole panel down with it.
  const holds = (order.reservations ?? []).filter(
    (hold: SeamHold) => hold.status === "held",
  );
  const canStart = access.write_operations.includes("F05-API-003");

  const start = async () => {
    if (busy) return;
    if (key.current === null || key.current.tag !== etag) {
      key.current = { order: order.id, tag: etag, key: crypto.randomUUID() };
    }
    setBusy(true);
    setNotice("");
    try {
      await pickingApi.create(
        {
          order_id: order.id,
          items: holds.map((hold) => ({
            reservation_id: hold.id,
            quantity: hold.quantity,
          })),
        },
        etag,
        key.current.key,
      );
      key.current = null;
      await onStarted();
    } catch (error) {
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
    } finally {
      setBusy(false);
    }
  };

  const heading = (
    <h4 className="admin-section-title">{t("Picking", "التجهيز")}</h4>
  );

  if (order.order_state === "picking" || order.order_state === "packed") {
    return (
      <div className="admin-picking-seam">
        {heading}
        <p className="admin-hint">
          {order.order_state === "picking"
            ? t(
                "This order is being picked. Its units are on the picking screen until they are packed.",
                "هذا الطلب قيد التجهيز. وحداته على شاشة التجهيز حتى يتم تغليفها.",
              )
            : t(
                "This order is packed and waiting for the next step.",
                "هذا الطلب مغلَّف وينتظر الخطوة التالية.",
              )}
        </p>
      </div>
    );
  }

  if (order.order_state !== "confirmed") {
    return (
      <div className="admin-picking-seam">
        {heading}
        <p className="admin-hint">
          {t(
            "Picking starts once the order is confirmed.",
            "يبدأ التجهيز بعد تأكيد الطلب.",
          )}
        </p>
      </div>
    );
  }

  if (holds.length === 0) {
    return (
      <div className="admin-picking-seam">
        {heading}
        <p className="admin-hint">
          {t(
            "This order is confirmed and holds no stock, so there is nothing to pick. A hold is written when the order is placed, and the sweep releases one that lapses unpaid.",
            "الطلب مؤكد ولا يحجز أي مخزون، فلا يوجد ما يُجهَّز. يُكتب الحجز عند إنشاء الطلب، ويُطلق التطهير الحجز الذي ينتهي دون سداد.",
          )}
        </p>
      </div>
    );
  }

  return (
    <div className="admin-picking-seam">
      {heading}
      <p className="admin-hint">
        {t(
          "Nothing has been picked for this order yet. Starting a pick takes these holds and turns them into units to take off the shelf.",
          "لم يُجهَّز أي شيء لهذا الطلب بعد. بدء التجهيز يحوّل هذه الحجوزات إلى وحدات تُؤخذ من الرف.",
        )}
      </p>
      <ul className="admin-list">
        {holds.map((hold) => (
          <li key={hold.id} className="admin-row">
            <span className="admin-token">#{hold.id}</span>{" "}
            <span>{hold.quantity}</span>{" "}
            <span>
              {hold.lot_id === null
                ? t("no lot", "بدون تشغيلة")
                : `${t("lot", "تشغيلة")} ${hold.lot_id}`}
            </span>
          </li>
        ))}
      </ul>
      {canStart ? (
        <button
          className="admin-button-secondary"
          type="button"
          disabled={busy}
          onClick={() => void start()}
        >
          {t(
            `Start a pick with these ${holds.length} holds`,
            `ابدأ التجهيز بهذه الحجوزات (${holds.length})`,
          )}
        </button>
      ) : (
        <p className="admin-hint">
          {t(
            "Your grant does not include starting a pick, so this order stays unpicked until someone who holds it opens it.",
            "صلاحيتك لا تشمل بدء التجهيز، لذلك يبقى هذا الطلب دون تجهيز حتى يفتحه من يملك الصلاحية.",
          )}
        </p>
      )}
      {notice !== "" && (
        <p role="alert" className="admin-hint">
          {notice}
        </p>
      )}
    </div>
  );
}
