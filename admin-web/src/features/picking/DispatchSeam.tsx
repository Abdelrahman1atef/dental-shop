import { useCallback, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError, serverClock } from "@/core/api/client";
import { stageEvidence } from "@/core/api/evidenceStaging";
import { pickingApi } from "./pickingApi";

type Access = {
  read_operations: string[];
  write_operations: string[];
  procurement_evidence_types?: Record<string, string[]>;
};

/**
 * The shape this seam needs from an order, declared here rather than imported from the orders feature: ARCH-WEB-003
 * keeps features from importing each other, and the seam reads only these fields of the order it is handed.
 */
export type SeamDispatchOrder = {
  id: string;
  order_state: string;
  pick?: { id: string; status: string } | null;
};

const pickWords: Record<string, [string, string]> = {
  picking: ["still being picked", "قيد التجهيز"],
  exception: ["paused by a problem", "متوقف بسبب مشكلة"],
  packed: ["packed but not validated", "مغلَّف لكن لم يُتحقق منه"],
  validated: ["validated", "تم التحقق منه"],
};

const refusals: Record<string, [string, string]> = {
  INVALID_STATE_TRANSITION: [
    "The order is no longer packed, or its pick is no longer validated. Reload the order before handing it over.",
    "الطلب لم يعد مغلَّفًا، أو لم يعد تجهيزه متحققًا منه. أعد تحميل الطلب قبل تسليمه.",
  ],
  HOLD_EXPIRED: [
    "The shop has already released this order's stock, so there is nothing left to hand over.",
    "المنشأة أطلقت مخزون هذا الطلب بالفعل، فلا يوجد ما يُسلَّم.",
  ],
  // The case that actually fires: the screen always sends If-Match, so a stale tag - a second handover, or a
  // cancellation - comes back as VERSION_CONFLICT rather than as the missing-precondition 428.
  VERSION_CONFLICT: [
    "The order changed since you opened it. Reload it before handing it over.",
    "تغيّر الطلب منذ أن فتحته. أعد تحميله قبل تسليمه.",
  ],
  VALIDATION_ERROR: [
    "The server refused the handover as sent: a carrier field, or the document behind it, is not what it accepts. Check the fields, and stage the document again if it was not staged in this session.",
    "رفض الخادم التسليم كما أُرسل: أحد حقلي الناقل أو المستند الذي يسنده ليس ما يقبله. تحقق من الحقول وجهّز المستند مرة أخرى إن لم يُجهَّز في هذه الجلسة.",
  ],
};

/**
 * A moment as the wall clock the person reads, in their own zone: the value a `datetime-local` field carries.
 *
 * The field is deliberately not a raw ISO string. A dispatcher checking a handover time should not have to convert
 * UTC in their head, and a screen that shows `2026-12-15T07:55:12Z` is asking them to.
 */
function localMoment(moment: Date) {
  return new Date(moment.getTime() - moment.getTimezoneOffset() * 60_000)
    .toISOString()
    .slice(0, 16);
}

/** The instant a `datetime-local` value names, or null when the value is not a moment. */
function instant(value: string) {
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/** The moment in the shape the endpoint reads: UTC, seconds, `Z`. */
function isoMoment(moment: Date) {
  return new Date(Math.floor(moment.getTime() / 1000) * 1000)
    .toISOString()
    .replace(/\.000Z$/, "Z");
}

/**
 * The handover, on the order that is waiting for one (F05-API-009).
 *
 * Every gate here is the server's, not this screen's guess: the order is `packed`, the *pick* is `validated` (the
 * order reaches `packed` before validation, so the order's own state cannot say it), the caller holds the dispatch
 * grant, and the caller's grant can stage the handover document the command requires. A form that could only produce
 * a refusal is not shown; a sentence that says why is.
 *
 * The handover moment defaults to the server's clock rather than the browser's. A laptop ten minutes fast would
 * otherwise prefill a moment the server refuses as being in the future, and the person would be told their own form was
 * wrong before they touched it.
 */
export function DispatchSeam({
  order,
  etag,
  access,
  onDispatched,
  onAuthorizationFailure,
}: {
  order: SeamDispatchOrder;
  etag: string;
  access: Access;
  onDispatched: () => void | Promise<void>;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );

  const [carrierCode, setCarrierCode] = useState("");
  const [carrierReference, setCarrierReference] = useState("");
  const [handoverAt, setHandoverAt] = useState(() =>
    localMoment(serverClock.now()),
  );
  const [file, setFile] = useState<File | null>(null);
  // The staged document, kept with its name: once the upload has succeeded the person should see which document is
  // behind the handover, not a file control that looks untouched.
  const [staged, setStaged] = useState<{ id: string; name: string } | null>(
    null,
  );
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);

  // One key per upload and one per handover, held until each succeeds: a retry after a timeout has to be the same
  // request rather than a second document or a second shipment.
  const stageKey = useRef<{ file: File; key: string } | null>(null);
  const dispatchKey = useRef<{
    order: string;
    tag: string;
    key: string;
  } | null>(null);

  // The zone the person reads the moment in. Named in the label, because a time without a zone is a time somebody
  // has to guess at.
  const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  const canDispatch = access.write_operations.includes("F05-API-009");
  const canStage = (
    access.procurement_evidence_types?.["F14-API-034"] ?? []
  ).includes("dispatch_handover");

  const stage = async (event: React.FormEvent) => {
    event.preventDefault();
    if (busy || file === null) return;
    if (stageKey.current === null || stageKey.current.file !== file) {
      stageKey.current = { file, key: crypto.randomUUID() };
    }
    setBusy(true);
    setNotice("");
    try {
      const result = await stageEvidence(
        file,
        "dispatch_handover",
        stageKey.current.key,
      );
      const item = result.body.data;
      if (
        item.staging_handle !== null &&
        item.state !== "consumed" &&
        item.state !== "expired"
      ) {
        setStaged({ id: item.id, name: file.name });
        setFile(null);
        setNotice(
          t(
            "The handover document is staged for this session.",
            "تم تجهيز مستند التسليم لهذه الجلسة.",
          ),
        );
      } else
        setNotice(
          t(
            "That upload was already used or has expired. Choose the file again.",
            "سبق استخدام هذا الملف أو انتهت صلاحيته. اختر الملف مجددًا.",
          ),
        );
    } catch (error) {
      if (error instanceof ApiError && error.status === 403)
        void onAuthorizationFailure?.();
      setNotice(
        error instanceof ApiError && error.status === 403
          ? t(
              "Your grant cannot stage a handover document. Reload the console; if it still refuses, someone who holds it has to record this handover.",
              "صلاحيتك لا تسمح بتجهيز مستند تسليم. أعد تحميل الواجهة، وإن استمر الرفض فعلى من يملك الصلاحية تسجيل هذا التسليم.",
            )
          : error instanceof ApiError
            ? (error.code ?? error.kind)
            : t("The upload failed.", "تعذر رفع الملف."),
      );
    } finally {
      setBusy(false);
    }
  };

  const handOver = async (event: React.FormEvent) => {
    event.preventDefault();
    // The form is only rendered once a document is staged; this is the same fact stated for the type.
    if (busy || staged === null) return;
    const when = instant(handoverAt);
    if (when === null) {
      setNotice(
        t(
          "The handover moment has to be a date and a time.",
          "يجب أن تكون لحظة التسليم تاريخًا ووقتًا.",
        ),
      );
      return;
    }
    // The server accepts a minute of clock drift and refuses anything later; the same minute is allowed here so this
    // check never refuses something the server would have taken.
    if (when.getTime() > serverClock.now().getTime() + 60_000) {
      setNotice(
        t(
          "A handover cannot be recorded in the future. The record says when the box left the shop, and nothing has left yet.",
          "لا يمكن تسجيل تسليم في المستقبل. السجل يقول متى خرج الصندوق من المنشأة، ولم يخرج شيء بعد.",
        ),
      );
      return;
    }
    if (
      dispatchKey.current === null ||
      dispatchKey.current.tag !== etag ||
      dispatchKey.current.order !== order.id
    ) {
      dispatchKey.current = {
        order: order.id,
        tag: etag,
        key: crypto.randomUUID(),
      };
    }
    setBusy(true);
    setNotice("");
    try {
      await pickingApi.dispatch(
        order.id,
        {
          carrier_code: carrierCode,
          carrier_reference: carrierReference,
          handover_at: isoMoment(when),
          evidence_id: staged.id,
        },
        etag,
        dispatchKey.current.key,
      );
      dispatchKey.current = null;
      await onDispatched();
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

  // The moment in words, in the console's language: the same instant the field names, said the way a person reads it.
  const moment = instant(handoverAt);
  const readableMoment =
    moment === null
      ? t("not a moment yet", "ليس وقتًا بعد")
      : new Intl.DateTimeFormat(ar ? "ar-EG" : "en-GB", {
          // `timeZoneName` cannot be combined with `timeStyle`, and the label already names the zone.
          dateStyle: "medium",
          timeStyle: "short",
        }).format(moment);

  const heading = (
    <h4 className="admin-section-title">
      {t("Handover to a carrier", "التسليم إلى الناقل")}
    </h4>
  );

  const said = (en: string, arabic: string) => (
    <div className="admin-dispatch-seam">
      {heading}
      <p className="admin-hint">{t(en, arabic)}</p>
    </div>
  );

  if (order.order_state !== "packed") {
    return ["handed_to_carrier", "delivered", "closed"].includes(
      order.order_state,
    )
      ? said(
          "This order has already left the shop, so there is nothing left to hand over.",
          "هذا الطلب غادر المنشأة بالفعل، فلا يوجد ما يُسلَّم.",
        )
      : said(
          "The handover starts when the order is packed. Until then the box is not ready to leave.",
          "يبدأ التسليم بعد تغليف الطلب. حتى ذلك الحين لا يكون الصندوق جاهزًا للخروج.",
        );
  }

  if (order.pick === null || order.pick === undefined) {
    return said(
      "This order is packed and carries no pick, so there is nothing the handover could be checked against. Reload the order.",
      "هذا الطلب مغلَّف ولا يحمل تجهيزًا، فلا يوجد ما يُتحقق منه عند التسليم. أعد تحميل الطلب.",
    );
  }

  if (order.pick.status !== "validated") {
    const words = pickWords[order.pick.status];
    return said(
      `The pick for this order is ${words?.[0] ?? order.pick.status}, not validated. Packing says the box is right; validation is the record that somebody checked it, and the handover waits for that record.`,
      `تجهيز هذا الطلب ${words?.[1] ?? order.pick.status}، وليس متحققًا منه. التغليف يقول إن الصندوق سليم، والتحقق هو السجل بأن أحدًا فحصه، والتسليم ينتظر ذلك السجل.`,
    );
  }

  if (!canDispatch) {
    return said(
      "Your grant does not include handing an order over, so this order stays with the shop until someone who holds it records the handover.",
      "صلاحيتك لا تشمل تسليم الطلب، لذلك يبقى هذا الطلب في المنشأة حتى يسجّل التسليم من يملك الصلاحية.",
    );
  }

  if (!canStage) {
    return said(
      "Your grant can hand an order over but cannot stage the document the handover needs, and the server refuses a handover with nothing behind it.",
      "صلاحيتك تسمح بتسليم الطلب لكنها لا تسمح بتجهيز المستند الذي يتطلبه التسليم، والخادم يرفض تسليمًا بلا مستند يسنده.",
    );
  }

  return (
    <div className="admin-dispatch-seam">
      {heading}
      <p className="admin-hint">
        {t(
          "The order is packed and its pick is validated. Handing it over takes the units off the shelf and records who carried the box.",
          "الطلب مغلَّف وتجهيزه متحقق منه. التسليم يخرج الوحدات من الرف ويسجّل من حمل الصندوق.",
        )}
      </p>
      {staged === null ? (
        <form onSubmit={stage} className="admin-dispatch-stage">
          <label>
            {t("Handover document", "مستند التسليم")}
            <input
              type="file"
              accept="application/pdf,image/jpeg,image/png"
              onChange={(event) => setFile(event.target.files?.[0] ?? null)}
            />
          </label>
          <button
            type="submit"
            className="admin-button-secondary"
            disabled={file === null || busy}
          >
            {t("Stage the document", "جهّز المستند")}
          </button>
        </form>
      ) : (
        <div className="admin-dispatch-staged">
          <p className="admin-hint">
            {t(
              `Handover document staged: ${staged.name}`,
              `مستند التسليم مُجهَّز: ${staged.name}`,
            )}
          </p>
          <button
            type="button"
            className="admin-button-secondary"
            disabled={busy}
            onClick={() => setStaged(null)}
          >
            {t("Choose a different document", "اختر مستندًا آخر")}
          </button>
        </div>
      )}
      {staged === null ? (
        <p className="admin-hint">
          {t(
            "Stage the handover document first. The server refuses a handover with nothing behind it, so the form appears once the document is staged.",
            "جهّز مستند التسليم أولًا. الخادم يرفض تسليمًا بلا مستند يسنده، لذلك يظهر النموذج بعد تجهيز المستند.",
          )}
        </p>
      ) : (
        <form onSubmit={handOver} className="admin-dispatch-form">
          <fieldset disabled={busy}>
            <legend>{t("Record the handover", "سجّل التسليم")}</legend>
            <label>
              {t("Carrier code", "رمز الناقل")}
              <input
                value={carrierCode}
                maxLength={60}
                onChange={(event) => setCarrierCode(event.target.value)}
                required
              />
            </label>
            <label>
              {t("Carrier reference", "مرجع الناقل")}
              <input
                value={carrierReference}
                maxLength={150}
                onChange={(event) => setCarrierReference(event.target.value)}
                required
              />
            </label>
            <label>
              {t(`Handover moment (${zone})`, `لحظة التسليم (${zone})`)}
              <input
                type="datetime-local"
                // The control follows the browser's locale, and an Arabic console reading 12/15/2026 leaves the
                // person guessing which number is the month. `lang` asks the browser to format it in the console's
                // language, but Chromium does not apply it to a date input's sub-fields: the shipped frame reads
                // 12/15/2026 with the attribute present. The line below is what disambiguates, and it is the only
                // thing that does.
                lang={ar ? "ar-EG" : "en-GB"}
                value={handoverAt}
                onChange={(event) => setHandoverAt(event.target.value)}
                required
              />
            </label>
            <p className="admin-hint" data-testid="handover-readable">
              {t("That is", "أي")} {readableMoment}.
            </p>
            <p className="admin-hint">
              {t(
                `Read in your own zone (${zone}) and recorded in UTC. Prefilled with the server's clock, because a laptop that is fast would prefill a moment the server refuses, and it cannot be later than now.`,
                `تُقرأ بتوقيتك (${zone}) وتُسجَّل بتوقيت UTC. معبأة مسبقًا من ساعة الخادم، لأن ساعة حاسوب متقدمة تعبّئ وقتًا يرفضه الخادم، ولا يمكن أن تكون بعد الآن.`,
              )}
            </p>
            <button type="submit" className="admin-button" disabled={busy}>
              {t("Hand the order over", "سلّم الطلب")}
            </button>
          </fieldset>
        </form>
      )}
      {notice !== "" && (
        <p role="alert" className="admin-hint">
          {notice}
        </p>
      )}
    </div>
  );
}
