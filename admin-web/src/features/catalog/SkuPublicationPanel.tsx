import { useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Sku } from "./catalogApi";

type Access = { read_operations: string[]; write_operations: string[] };

/**
 * The two steps that put a product in front of a buyer: F02-API-015 (draft to review) and F02-API-016 (review to
 * published). The server owns every condition - an approved price, an image, the owner's own grant and a fresh
 * proof - and this panel repeats none of them as a rule of its own; it sends the step and says what came back.
 *
 * F02-API-017 (taking a product off sale) has no route in the backend, so a published product is shown as published
 * and nothing here offers to disable it. A button in front of a route that does not exist is worse than the gap.
 */
export function SkuPublicationPanel({
  sku,
  etag,
  access,
  freshProof = true,
  onPublished,
  onAuthorizationFailure,
}: {
  sku: Sku;
  etag: string;
  access: Access;
  /** Whether the session still holds a fresh proof, which both steps need before the server will take them. */
  freshProof?: boolean;
  onPublished: (next: Sku, tag: string) => void | Promise<void>;
  onAuthorizationFailure?: (error: ApiError) => Promise<boolean>;
}) {
  const { i18n } = useTranslation();
  const tr = (en: string, arabic: string) =>
    i18n.resolvedLanguage === "en" ? en : arabic;
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const keyRef = useRef<{ edit: string; key: string } | null>(null);

  const keyFor = (edit: string) => {
    if (keyRef.current === null || keyRef.current.edit !== edit) {
      keyRef.current = { edit, key: crypto.randomUUID() };
    }
    return keyRef.current.key;
  };

  const canSubmit = access.write_operations.includes("F02-API-015");
  const canPublish = access.write_operations.includes("F02-API-016");
  const status = sku.publication_status;
  const ready = reason.trim().length > 0 && reason.trim().length <= 500;

  const run = async (step: "review" | "publish") => {
    if (busy) return;
    if (step === "review" && !canSubmit) return;
    if (step === "publish" && (!canPublish || !ready)) return;
    if (!freshProof) return;
    setBusy(true);
    setMessage("");
    const edit =
      step === "review"
        ? JSON.stringify([sku.id, etag, "review"])
        : JSON.stringify([sku.id, etag, "publish", reason.trim()]);
    try {
      const result =
        step === "review"
          ? await catalogApi.submitReview(sku.id, etag, keyFor(edit))
          : await catalogApi.publishSku(
              sku.id,
              { reason: reason.trim() },
              etag,
              keyFor(edit),
            );
      keyRef.current = null;
      setReason("");
      const tag = result.etag ?? etag;
      try {
        await onPublished(result.body.data, tag);
      } catch {
        // The step went through and the view did not: say that, rather than claiming the screen is up to date.
        setMessage(
          tr(
            "Done, but the product could not be reloaded. Reload it.",
            "تمت الخطوة، لكن تعذر تحديث الصنف. أعد تحميله.",
          ),
        );
        return;
      }
      setMessage(
        step === "review"
          ? tr("Sent for review.", "أُرسل إلى المراجعة.")
          : tr("Published.", "تم النشر."),
      );
    } catch (cause) {
      // The key is deliberately kept: a retry of the same step carries the same key, so the server can tell a repeat
      // from a second attempt. A 412 changes the tag, which changes the edit string, so that retry gets a new key.
      const code = cause instanceof ApiError ? cause.code : undefined;
      if (cause instanceof ApiError && cause.status === 412) {
        setMessage(
          tr(
            "This product changed. Reload it before trying again.",
            "تغير هذا الصنف. أعد تحميله قبل المحاولة مرة أخرى.",
          ),
        );
      } else if (code === "PRICE_NOT_APPROVED") {
        setMessage(
          tr(
            "A product needs an approved price before this step.",
            "يحتاج الصنف إلى سعر معتمد قبل هذه الخطوة.",
          ),
        );
      } else if (code === "IMAGE_REQUIRED") {
        setMessage(
          tr(
            "Publishing needs at least one image.",
            "النشر يحتاج إلى صورة واحدة على الأقل.",
          ),
        );
      } else if (code === "INVALID_STATE_TRANSITION") {
        setMessage(
          tr(
            "This product is not in the state this step needs. Reload it.",
            "الصنف ليس في الحالة التي تحتاجها هذه الخطوة. أعد تحميله.",
          ),
        );
      } else if (code === "MFA_REQUIRED") {
        // A verification the reader can perform, not a grant to re-read, so it does not go through the fence.
        setMessage(tr("Verify again to continue.", "أعد التحقق للمتابعة."));
      } else if (cause instanceof ApiError && cause.status === 403) {
        setMessage(
          tr(
            "This account cannot do this step.",
            "هذا الحساب لا يستطيع هذه الخطوة.",
          ),
        );
        // The grant may have been revoked mid-session: let the shell re-read it, the way the evidence card does.
        if (cause instanceof ApiError) void onAuthorizationFailure?.(cause);
      } else {
        setMessage(tr("The step did not complete.", "لم تكتمل الخطوة."));
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <section aria-label={tr("Publication", "النشر")} className="admin-card">
      <h3 className="admin-section-title">{tr("Publication", "النشر")}</h3>
      {status === "draft" &&
        (!freshProof ? (
          <p>
            {tr(
              "Verify again to send it for review.",
              "أعد التحقق لإرساله إلى المراجعة.",
            )}
          </p>
        ) : canSubmit ? (
          <p>
            {tr(
              "A draft is not for sale. Sending it for review is the first of the two steps that put it in front of a buyer.",
              "المسودة ليست للبيع. إرسالها إلى المراجعة هو أول خطوتين لتظهر للمشتري.",
            )}
          </p>
        ) : (
          <p>
            {tr(
              "This account cannot move a product to review.",
              "هذا الحساب لا يستطيع نقل الصنف إلى المراجعة.",
            )}
          </p>
        ))}
      {status === "review" &&
        (!freshProof ? (
          <p>{tr("Verify again to publish.", "أعد التحقق للنشر.")}</p>
        ) : canPublish ? (
          <label className="block">
            {tr("Why it is ready to publish", "لماذا هو جاهز للنشر")}
            <textarea
              value={reason}
              maxLength={500}
              rows={3}
              onChange={(event) => setReason(event.target.value)}
              className="mt-1 w-full rounded border border-slate-300 bg-white px-3 py-2"
            />
          </label>
        ) : (
          <p>
            {tr(
              "This account cannot publish a product.",
              "هذا الحساب لا يستطيع نشر صنف.",
            )}
          </p>
        ))}
      {status === "published" && (
        <>
          <p>{tr("Published.", "منشور.")}</p>
          <p>
            {tr(
              "Taking a product off sale is not available yet.",
              "إخراج الصنف من البيع غير متاح بعد.",
            )}
          </p>
        </>
      )}
      {status === "disabled" && <p>{tr("Disabled.", "معطل.")}</p>}
      {status === "draft" && (canSubmit || !freshProof) && (
        <button
          type="button"
          className="admin-button"
          disabled={busy || !freshProof}
          onClick={() => void run("review")}
        >
          {tr("Send for review", "أرسل للمراجعة")}
        </button>
      )}
      {status === "review" && (canPublish || !freshProof) && (
        <button
          type="button"
          className="admin-button"
          disabled={busy || !freshProof || !canPublish || !ready}
          onClick={() => void run("publish")}
        >
          {tr("Publish", "أنشر")}
        </button>
      )}
      {message && (
        <p role="status" className="mt-2 text-sm">
          {message}
        </p>
      )}
    </section>
  );
}
