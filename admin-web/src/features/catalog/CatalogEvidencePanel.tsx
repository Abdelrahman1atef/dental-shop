import { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Sku } from "./catalogApi";

type Access = { read_operations: string[]; write_operations: string[] };
type PendingUpload = {
  principal: string;
  skuId: string;
  key: string;
  file: File;
  kind: "evidence" | "media";
  sourceLabel: string | null;
  altAr: string | null;
  altEn: string | null;
  sortOrder: number;
};

const pendingUploads = new Map<string, PendingUpload>();
const uploadKey = (
  principal: string,
  skuId: string,
  kind: PendingUpload["kind"],
) => `${principal}:${skuId}:${kind}`;

export function clearCatalogEvidenceIntents(principal: string): void {
  for (const [key, intent] of pendingUploads) {
    if (intent.principal === principal) pendingUploads.delete(key);
  }
}

export function CatalogEvidencePanel({
  sku,
  etag,
  access,
  scope,
  onUpdated,
  onAuthorizationFailure,
}: {
  sku: Sku;
  etag: string;
  access: Access;
  scope: string;
  onUpdated: () => Promise<void>;
  onAuthorizationFailure?: () => Promise<boolean>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const tr = (en: string, arabic: string) => (ar ? arabic : en);
  const principal = scope.split(":", 1)[0];
  const pendingForSku = ["evidence", "media"] as const;
  const priorIntent = pendingForSku
    .map((kind) => pendingUploads.get(uploadKey(principal, sku.id, kind)))
    .find(Boolean);
  const readEvidence = access.read_operations.includes("F14-API-023");
  const downloadEvidence = access.read_operations.includes("F14-API-024");
  const previewMedia = access.read_operations.includes("F02-API-026");
  const writeEvidence = access.write_operations.includes("F14-API-022");
  const attachEvidence = access.write_operations.includes("F02-API-018");
  const writeMedia = access.write_operations.includes("F02-API-020");
  const unlinkMedia = access.write_operations.includes("F02-API-021");
  const canWrite = sku.publication_status === "draft";
  const [evidenceFile, setEvidenceFile] = useState<File>();
  const [mediaFile, setMediaFile] = useState<File>();
  const [sourceLabel, setSourceLabel] = useState("");
  const [documentId, setDocumentId] = useState("");
  const [altAr, setAltAr] = useState("");
  const [altEn, setAltEn] = useState("");
  const [pending, setPending] = useState<PendingUpload | undefined>(
    priorIntent,
  );
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [authBlocked, setAuthBlocked] = useState(false);
  const [previewUrl, setPreviewUrl] = useState<string>();
  const epoch = useRef(0);
  const previewUrlRef = useRef<string | undefined>(undefined);
  const context = `${scope}|${sku.id}|${sku.version}|${access.read_operations.slice().sort()}|${access.write_operations.slice().sort()}`;
  const current = useRef(context);
  current.current = context;

  useEffect(
    () => () => {
      epoch.current++;
      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
    },
    [],
  );

  const authorized = (captured: string, generation: number) =>
    current.current === captured && epoch.current === generation;
  const denied = async (error: unknown) => {
    if (
      error instanceof ApiError &&
      (error.status === 401 ||
        error.status === 403 ||
        error.code === "MFA_REQUIRED")
    ) {
      setMessage(
        tr("Access needs to be revalidated.", "يلزم إعادة التحقق من الصلاحية."),
      );
      setBusy(false);
      setAuthBlocked(true);
      const valid = await onAuthorizationFailure?.();
      if (valid && current.current === context) setAuthBlocked(false);
      return true;
    }
    return false;
  };
  const refresh = async (captured: string, generation: number) => {
    try {
      await onUpdated();
    } catch {
      if (authorized(captured, generation)) {
        setMessage(
          tr(
            "Saved, but the catalog view could not refresh. Retry the read.",
            "تم الحفظ، لكن تعذر تحديث عرض الكتالوج. أعد تحميل القراءة.",
          ),
        );
      }
      return;
    }
    if (!authorized(captured, generation)) return;
    setMessage(tr("Saved.", "تم الحفظ."));
  };
  const executeUpload = async (intent: PendingUpload) => {
    const captured = current.current;
    const generation = epoch.current;
    setBusy(true);
    setMessage("");
    try {
      if (intent.kind === "evidence") {
        const result = await catalogApi.uploadEvidence(
          intent.file,
          intent.sourceLabel,
          intent.key,
        );
        if (!authorized(captured, generation)) return;
        setDocumentId(result.body.data.id);
        setMessage(
          tr(
            "Evidence uploaded privately. Attach it to this SKU when ready.",
            "تم رفع المستند بشكل خاص. يمكنك إرفاقه بهذا الصنف عند الجاهزية.",
          ),
        );
      } else {
        const result = await catalogApi.uploadMedia(
          sku.id,
          intent.file,
          {
            alt_ar: intent.altAr,
            alt_en: intent.altEn,
            sort_order: intent.sortOrder,
          },
          etag,
          intent.key,
        );
        if (!authorized(captured, generation)) return;
        if (!result.etag) throw new ApiError("contract", "POST", result.status);
        await refresh(captured, generation);
      }
      if (!authorized(captured, generation)) return;
      const intentMapKey = uploadKey(
        intent.principal,
        intent.skuId,
        intent.kind,
      );
      if (pendingUploads.get(intentMapKey) === intent)
        pendingUploads.delete(intentMapKey);
      setPending(undefined);
      setBusy(false);
    } catch (error) {
      if (!authorized(captured, generation)) return;
      if (await denied(error)) return;
      const ambiguous =
        !(error instanceof ApiError) ||
        error.kind === "network" ||
        error.kind === "timeout" ||
        error.kind === "contract" ||
        (error.status ?? 0) >= 500 ||
        error.code === "REQUEST_IN_PROGRESS";
      if (!ambiguous) {
        const intentMapKey = uploadKey(
          intent.principal,
          intent.skuId,
          intent.kind,
        );
        if (pendingUploads.get(intentMapKey) === intent)
          pendingUploads.delete(intentMapKey);
        setPending(undefined);
      }
      setMessage(
        ambiguous
          ? tr(
              "Outcome unknown. Retry the exact saved upload.",
              "نتيجة الرفع غير مؤكدة. أعد الطلب المحفوظ نفسه.",
            )
          : tr(
              "Upload was rejected. Correct the input and start a new upload.",
              "رُفض الرفع. صحح المدخلات وابدأ رفعاً جديداً.",
            ),
      );
      setBusy(false);
    }
  };
  const start = (
    intent: Omit<PendingUpload, "key" | "principal" | "skuId">,
  ) => {
    if (busy || pending) return;
    const frozen: PendingUpload = {
      ...intent,
      key: crypto.randomUUID(),
      principal,
      skuId: sku.id,
    };
    pendingUploads.set(uploadKey(principal, sku.id, frozen.kind), frozen);
    setPending(frozen);
    void executeUpload(frozen);
  };
  const runSimple = async (
    operation: () => Promise<unknown>,
    needsRefresh: boolean,
  ) => {
    if (busy) return;
    const captured = current.current;
    const generation = epoch.current;
    setBusy(true);
    setMessage("");
    try {
      await operation();
      if (!authorized(captured, generation)) return;
      if (needsRefresh) await refresh(captured, generation);
      setBusy(false);
    } catch (error) {
      if (!authorized(captured, generation)) return;
      if (await denied(error)) return;
      setMessage(
        tr(
          "The request failed. Review the current version and retry explicitly.",
          "فشل الطلب. راجع النسخة الحالية ثم أعد المحاولة صراحة.",
        ),
      );
      setBusy(false);
    }
  };
  const showPreview = async (mediaId: string) => {
    const captured = current.current;
    const generation = epoch.current;
    try {
      const result = await catalogApi.previewMedia(sku.id, mediaId);
      if (!authorized(captured, generation)) return;
      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
      const url = URL.createObjectURL(result.body);
      previewUrlRef.current = url;
      setPreviewUrl(url);
    } catch (error) {
      if (authorized(captured, generation)) {
        if (!(await denied(error)))
          setMessage(tr("Preview unavailable.", "المعاينة غير متاحة."));
      }
    }
  };

  if (authBlocked)
    return (
      <section role="status">
        {tr(
          "Catalog access is being revalidated.",
          "جارٍ إعادة التحقق من صلاحية الكتالوج.",
        )}
      </section>
    );
  if (!(
    readEvidence ||
    downloadEvidence ||
    previewMedia ||
    (canWrite && (writeEvidence || attachEvidence || writeMedia || unlinkMedia))
  ))
    return null;
  return (
    <section
      aria-label={tr("Product evidence and media", "مستندات وصور المنتج")}
      className="mt-4 rounded-lg border border-slate-200 bg-white p-4"
    >
      <h4 className="font-semibold text-slate-900">
        {tr("Product evidence and media", "مستندات وصور المنتج")}
      </h4>
      {message && (
        <p role="status" className="mt-2 text-sm">
          {message}
        </p>
      )}
      {readEvidence && sku.documents.length > 0 && (
        <ul aria-label={tr("Evidence", "المستندات")} className="mt-2 space-y-1">
          {sku.documents.map((doc) => (
            <li key={doc.id} className="flex items-center gap-2">
              <span>
                {tr("Evidence", "مستند")} {doc.document_id} ·{" "}
                {doc.approval_state}
              </span>
              {downloadEvidence && (
                <button
                  type="button"
                  className="underline"
                  onClick={() =>
                    void runSimple(async () => {
                      const result = await catalogApi.downloadEvidence(
                        doc.document_id,
                      );
                      const url = URL.createObjectURL(result.body);
                      const anchor = window.document.createElement("a");
                      anchor.href = url;
                      anchor.download = `evidence-${doc.document_id}`;
                      anchor.click();
                      URL.revokeObjectURL(url);
                    }, false)
                  }
                >
                  {tr("Download", "تنزيل")}
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
      {attachEvidence && canWrite && (
        <form
          className="mt-3 flex flex-wrap gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            void runSimple(
              () =>
                catalogApi.attachEvidence(
                  sku.id,
                  documentId,
                  etag,
                  crypto.randomUUID(),
                ),
              true,
            );
          }}
        >
          <label>
            {tr("Evidence ID", "معرّف المستند")}
            <input
              aria-label={tr("Evidence ID", "معرّف المستند")}
              value={documentId}
              onChange={(event) => setDocumentId(event.target.value)}
              inputMode="numeric"
              className="mx-2 rounded border p-2"
            />
          </label>
          <button
            disabled={busy || !/^\d{1,20}$/.test(documentId)}
            className="rounded bg-teal-700 px-3 py-2 text-white"
          >
            {tr("Attach pending evidence", "إرفاق كمستند معلّق")}
          </button>
        </form>
      )}
      {writeEvidence && canWrite && (
        <form
          className="mt-3 grid gap-2 md:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            if (evidenceFile)
              start({
                kind: "evidence",
                file: evidenceFile,
                sourceLabel: sourceLabel || null,
                altAr: null,
                altEn: null,
                sortOrder: 0,
              });
          }}
        >
          <label>
            {tr("Private evidence PDF or image", "مستند خاص PDF أو صورة")}
            <input
              aria-label={tr("Evidence file", "ملف المستند")}
              type="file"
              accept="application/pdf,image/jpeg,image/png"
              onChange={(event) => setEvidenceFile(event.target.files?.[0])}
            />
          </label>
          <label>
            {tr("Source label", "وصف المصدر")}
            <input
              value={sourceLabel}
              maxLength={180}
              onChange={(event) => setSourceLabel(event.target.value)}
              className="mx-2 rounded border p-2"
            />
          </label>
          <button
            disabled={busy || !evidenceFile || !!pending}
            className="rounded border px-3 py-2"
          >
            {tr("Upload private evidence", "رفع مستند خاص")}
          </button>
        </form>
      )}
      {pending && (
        <div className="mt-2 flex gap-2">
          <span>
            {tr(
              "Upload outcome may be unknown.",
              "قد تكون نتيجة الرفع غير مؤكدة.",
            )}
          </span>
          <button
            type="button"
            disabled={busy}
            onClick={() => void executeUpload(pending)}
            className="underline"
          >
            {tr("Retry exact upload", "إعادة الرفع المحفوظ نفسه")}
          </button>
        </div>
      )}
      {writeMedia && canWrite && (
        <form
          className="mt-3 grid gap-2 md:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            if (mediaFile)
              start({
                kind: "media",
                file: mediaFile,
                sourceLabel: null,
                altAr: altAr || null,
                altEn: altEn || null,
                sortOrder: sku.images.length,
              });
          }}
        >
          <label>
            {tr("Catalog image JPEG or PNG", "صورة كتالوج JPEG أو PNG")}
            <input
              aria-label={tr("Image file", "ملف الصورة")}
              type="file"
              accept="image/jpeg,image/png"
              onChange={(event) => setMediaFile(event.target.files?.[0])}
            />
          </label>
          <label>
            {tr("Arabic alternative text", "النص البديل بالعربية")}
            <input
              value={altAr}
              maxLength={255}
              onChange={(event) => setAltAr(event.target.value)}
              className="mx-2 rounded border p-2"
            />
          </label>
          <label>
            {tr("English alternative text", "النص البديل بالإنجليزية")}
            <input
              value={altEn}
              maxLength={255}
              onChange={(event) => setAltEn(event.target.value)}
              className="mx-2 rounded border p-2"
            />
          </label>
          <button
            disabled={busy || !mediaFile || !etag}
            className="rounded border px-3 py-2"
          >
            {tr("Upload image", "رفع الصورة")}
          </button>
        </form>
      )}
      {sku.images.length > 0 && (
        <ul
          aria-label={tr("Catalog images", "صور الكتالوج")}
          className="mt-3 space-y-2"
        >
          {sku.images.map((image) => (
            <li key={image.id} className="flex items-center gap-2">
              <span>
                {ar
                  ? (image.alt_ar ?? tr("Catalog image", "صورة كتالوج"))
                  : (image.alt_en ?? tr("Catalog image", "صورة كتالوج"))}
              </span>
              {previewMedia && (
                <button
                  type="button"
                  className="underline"
                  onClick={() => void showPreview(image.id)}
                >
                  {tr("Preview", "معاينة")}
                </button>
              )}
              {unlinkMedia && canWrite && (
                <button
                  type="button"
                  disabled={busy}
                  className="underline"
                  onClick={() =>
                    void runSimple(
                      () =>
                        catalogApi.unlinkMedia(
                          sku.id,
                          image.id,
                          etag,
                          crypto.randomUUID(),
                        ),
                      true,
                    )
                  }
                >
                  {tr("Unlink", "إلغاء الربط")}
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
      {previewUrl && (
        <img
          src={previewUrl}
          alt={tr(
            "Private catalog image preview",
            "معاينة خاصة لصورة الكتالوج",
          )}
          className="mt-3 max-h-64 rounded border object-contain"
        />
      )}
      {!sku.images.length && !sku.documents.length && (
        <p className="mt-2 text-sm text-slate-600">
          {tr(
            "No linked evidence or images.",
            "لا توجد مستندات أو صور مرتبطة.",
          )}
        </p>
      )}
    </section>
  );
}
