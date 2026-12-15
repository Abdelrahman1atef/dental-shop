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
  ifMatch: string | null;
  uncertain: boolean;
};

const pendingUploads = new Map<string, PendingUpload>();
type PendingAction = {
  principal: string;
  skuId: string;
  operation: "attach" | "unlink";
  key: string;
  ifMatch: string;
  documentId?: string;
  mediaId?: string;
  uncertain: boolean;
};
const pendingActions = new Map<string, PendingAction>();
const uploadKey = (
  principal: string,
  skuId: string,
  kind: PendingUpload["kind"],
) => `${principal}:${skuId}:${kind}`;

export function clearCatalogEvidenceIntents(principal: string): void {
  for (const [key, intent] of pendingUploads) {
    if (intent.principal === principal) pendingUploads.delete(key);
  }
  for (const [key, intent] of pendingActions) {
    if (intent.principal === principal) pendingActions.delete(key);
  }
}

/**
 * One image's own picture, fetched under the same grant that allows the preview.
 *
 * The list is the only place in the admin where the picture is the content, so a row without one asks the reader to
 * trust a filename. A failed fetch leaves the placeholder rather than an empty frame.
 */
function ImageThumb({
  skuId,
  mediaId,
  onDenied,
}: {
  skuId: string;
  mediaId: string;
  onDenied?: (error: unknown) => void;
}) {
  const [url, setUrl] = useState<string>();
  const deniedRef = useRef(onDenied);
  useEffect(() => {
    deniedRef.current = onDenied;
  }, [onDenied]);
  useEffect(() => {
    let objectUrl: string | undefined;
    let cancelled = false;
    catalogApi
      .previewMedia(skuId, mediaId)
      .then((result) => {
        if (cancelled) return;
        objectUrl = URL.createObjectURL(result.body);
        setUrl(objectUrl);
      })
      .catch((error: unknown) => {
        // The row's picture is the same protected read as the Preview button's, so a denial reaches the same fence
        // rather than leaving the row blank with no word to the reader.
        void deniedRef.current?.(error);
      });
    return () => {
      cancelled = true;
      if (objectUrl) URL.revokeObjectURL(objectUrl);
    };
  }, [skuId, mediaId]);
  // Bounded but uncached: each row fetches its own preview on mount, and the Preview button fetches the same bytes
  // again. A shared cache is its own slice; this note is so the duplication is a decision, not a surprise.
  return url ? (
    <img className="admin-image-thumb" src={url} alt="" />
  ) : (
    <span
      className="admin-image-thumb admin-image-thumb-empty"
      aria-hidden="true"
    />
  );
}

export function CatalogEvidencePanel({
  sku,
  etag,
  access,
  scope,
  onUpdated,
  onAuthorizationFailure,
  onProofStale,
  freshProof = true,
}: {
  sku: Sku;
  etag: string;
  access: Access;
  scope: string;
  onUpdated: () => Promise<void>;
  // Fences: blocks the projection, clears it, then revalidates the session.
  onAuthorizationFailure?: (error: ApiError) => Promise<boolean>;
  // Refreshes the session only, with no fence: the panel stays readable and the flag turns off.
  onProofStale?: () => Promise<boolean>;
  freshProof?: boolean;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const tr = (en: string, arabic: string) => (ar ? arabic : en);
  const principal = scope.split(":", 1)[0];
  const pendingForSku = ["evidence", "media"] as const;
  const priorIntent = pendingForSku
    .map((kind) => pendingUploads.get(uploadKey(principal, sku.id, kind)))
    .find(Boolean);
  const pendingAction = (["attach", "unlink"] as const)
    .map((operation) =>
      pendingActions.get(`${principal}:${sku.id}:${operation}`),
    )
    .find(Boolean);
  const readEvidence = access.read_operations.includes("F14-API-023");
  const downloadEvidence = access.read_operations.includes("F14-API-024");
  const previewMedia = access.read_operations.includes("F02-API-026");
  const writeEvidence = access.write_operations.includes("F14-API-022");
  const attachEvidence = access.write_operations.includes("F02-API-018");
  const writeMedia = access.write_operations.includes("F02-API-020");
  const unlinkMedia = access.write_operations.includes("F02-API-021");
  // A stale fresh proof is not a missing grant: the server still returns the write operations, and this panel
  // says so by disabling the controls instead of removing them.
  const canWrite = sku.publication_status === "draft" && freshProof;
  const [evidenceFile, setEvidenceFile] = useState<File>();
  const [mediaFile, setMediaFile] = useState<File>();
  const [sourceLabel, setSourceLabel] = useState("");
  const [documentId, setDocumentId] = useState("");
  const [altAr, setAltAr] = useState("");
  // Remove is the only way to change an image's order (delete and upload again), so it asks before it costs that.
  const [confirmUnlink, setConfirmUnlink] = useState<string>();
  // Where focus goes when the control it was on unmounts.
  const imagesListRef = useRef<HTMLUListElement>(null);
  const confirmButtonRef = useRef<HTMLButtonElement>(null);
  const retryButtonRef = useRef<HTMLButtonElement>(null);
  const removeButtons = useRef(new Map<string, HTMLButtonElement>());
  const refocusImage = useRef<string | null>(null);
  const [altEn, setAltEn] = useState("");
  const [pending, setPending] = useState<PendingUpload | undefined>(
    priorIntent,
  );
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [authBlocked, setAuthBlocked] = useState(false);
  // A revalidation that throws leaves the panel blocked with nothing running, so it has its own state and a way back.
  const [revalidationFailed, setRevalidationFailed] = useState(false);
  const lastDenial = useRef<ApiError | null>(null);
  const [previewUrl, setPreviewUrl] = useState<string>();
  const evidenceInput = useRef<HTMLInputElement>(null);
  const mediaInput = useRef<HTMLInputElement>(null);
  const epoch = useRef(0);
  const previewUrlRef = useRef<string | undefined>(undefined);
  const previewController = useRef<AbortController | undefined>(undefined);
  const busyRef = useRef<object | null>(null);
  const previewGeneration = useRef(0);
  const fenceRef = useRef(false);
  const context = `${scope}|${sku.id}|${access.read_operations.slice().sort()}|${access.write_operations.slice().sort()}`;
  const current = useRef(context);
  current.current = context;
  const latest = useRef({ scope, sku, access, authBlocked });
  latest.current = { scope, sku, access, authBlocked };

  useEffect(
    () => () => {
      epoch.current++;
      previewController.current?.abort();
      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
    },
    [],
  );

  useEffect(() => {
    // The failed state is the only thing on the screen, and it holds one control: it takes focus rather than
    // leaving the reader on the body.
    if (revalidationFailed) retryButtonRef.current?.focus();
  }, [revalidationFailed]);

  useEffect(() => {
    if (confirmUnlink) {
      // The question is the only thing to answer, so focus goes to the answer that removes.
      confirmButtonRef.current?.focus();
      return;
    }
    const back = refocusImage.current;
    if (!back) return;
    refocusImage.current = null;
    // "Keep it" puts the reader back on the control they answered, not at the top of the card.
    removeButtons.current.get(back)?.focus();
  }, [confirmUnlink]);

  const authorized = (captured: string, generation: number) =>
    current.current === captured && epoch.current === generation;
  const mayRunUpload = (intent: PendingUpload) => {
    const value = latest.current;
    return (
      !value.authBlocked &&
      value.sku.publication_status === "draft" &&
      value.sku.id === intent.skuId &&
      value.scope.split(":", 1)[0] === intent.principal &&
      value.scope === scope &&
      (intent.kind === "evidence"
        ? value.access.write_operations.includes("F14-API-022")
        : value.access.write_operations.includes("F02-API-020"))
    );
  };
  const mayRunAction = (intent: PendingAction) => {
    const value = latest.current;
    return (
      !value.authBlocked &&
      value.sku.publication_status === "draft" &&
      value.sku.id === intent.skuId &&
      value.scope.split(":", 1)[0] === intent.principal &&
      value.scope === scope &&
      value.access.write_operations.includes(
        intent.operation === "attach" ? "F02-API-018" : "F02-API-021",
      )
    );
  };
  // "fence" blocks and revalidates the projection; "stale" asks the shell for a session read and leaves the
  // panel readable. They are different causes with different effects, so they get different answers: a caller
  // that only sees "denied" writes the wrong sentence over the right one.
  const denied = async (error: unknown): Promise<"fence" | "stale" | null> => {
    if (error instanceof ApiError && error.code === "MFA_REQUIRED") {
      // The proof went stale while the panel was open. That is not a lost grant and not a fence: the panel stays
      // readable, and the shell re-reads the session, which turns the flag off, disables the controls and shows
      // the banner. Without that read the flag stayed stale-positive and the control stayed enabled.
      lastDenial.current = error;
      setMessage(
        tr(
          "Verification expired. Verify again to continue.",
          "انتهت صلاحية التحقق. تحقق مرة أخرى للمتابعة.",
        ),
      );
      void onProofStale?.();
      return "stale";
    }
    if (
      error instanceof ApiError &&
      (error.status === 401 || error.status === 403)
    ) {
      // Every denied read shares one revalidation: three rows denying at once ask the reader once, not three times.
      if (fenceRef.current) return "fence";
      fenceRef.current = true;
      lastDenial.current =
        error instanceof ApiError
          ? error
          : new ApiError("contract", "GET", 403);
      setRevalidationFailed(false);
      setMessage(
        tr("Access needs to be revalidated.", "يلزم إعادة التحقق من الصلاحية."),
      );
      const fence = ++epoch.current;
      previewGeneration.current++;
      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
      previewUrlRef.current = undefined;
      setPreviewUrl(undefined);
      setBusy(false);
      busyRef.current = null;
      setAuthBlocked(true);
      previewController.current?.abort();
      try {
        const valid = await onAuthorizationFailure?.(
          error instanceof ApiError
            ? error
            : new ApiError("contract", "GET", 403),
        );
        if (valid && current.current === context && epoch.current === fence) {
          // The blocked view hid this notice; the panel is back, so it goes with it.
          setMessage("");
          setAuthBlocked(false);
        } else if (
          onAuthorizationFailure &&
          current.current === context &&
          epoch.current === fence
        ) {
          // It answered, and the answer was that access is still not there: that is a failure to report, not a
          // revalidation to keep waiting on.
          setRevalidationFailed(true);
        }
      } catch {
        // A revalidation that throws leaves the panel blocked, but the fence still releases, so a later denial can
        // ask again rather than the panel sitting on this notice for the rest of its life.
        setRevalidationFailed(true);
      } finally {
        fenceRef.current = false;
      }
      return "fence";
    }
    return null;
  };
  const retryRevalidation = async () => {
    if (fenceRef.current || !onAuthorizationFailure) return;
    fenceRef.current = true;
    setRevalidationFailed(false);
    try {
      const valid = await onAuthorizationFailure(
        lastDenial.current ?? new ApiError("contract", "GET", 403),
      );
      if (valid && current.current === context) {
        setMessage("");
        setAuthBlocked(false);
      } else setRevalidationFailed(true);
    } catch {
      setRevalidationFailed(true);
    } finally {
      fenceRef.current = false;
    }
  };
  const refresh = async (captured: string, generation: number) => {
    try {
      await onUpdated();
    } catch (error) {
      if (await denied(error)) return;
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
    if (busyRef.current || !mayRunUpload(intent)) return;
    const operationToken = {};
    busyRef.current = operationToken;
    const captured = current.current;
    const generation = epoch.current;
    setBusy(true);
    setMessage("");
    try {
      if (!mayRunUpload(intent)) return;
      if (intent.kind === "evidence") {
        const result = await catalogApi.uploadEvidence(
          intent.file,
          intent.sourceLabel,
          intent.key,
        );
        const intentMapKey = uploadKey(
          intent.principal,
          intent.skuId,
          intent.kind,
        );
        if (pendingUploads.get(intentMapKey) === intent)
          pendingUploads.delete(intentMapKey);
        if (!authorized(captured, generation)) return;
        setDocumentId(result.body.data.id);
        setEvidenceFile(undefined);
        if (evidenceInput.current) evidenceInput.current.value = "";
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
          intent.ifMatch ?? "",
          intent.key,
        );
        if (!result.etag) throw new ApiError("contract", "POST", result.status);
        const intentMapKey = uploadKey(
          intent.principal,
          intent.skuId,
          intent.kind,
        );
        if (pendingUploads.get(intentMapKey) === intent)
          pendingUploads.delete(intentMapKey);
        if (!authorized(captured, generation)) return;
        setMediaFile(undefined);
        if (mediaInput.current) mediaInput.current.value = "";
      }
      if (!authorized(captured, generation)) return;
      setPending(undefined);
      if (intent.kind === "media") await refresh(captured, generation);
    } catch (error) {
      if (!authorized(captured, generation)) return;
      const denial = await denied(error);
      if (!authorized(captured, generation)) return;
      if (denial === "stale") {
        if (intent.uncertain)
          setMessage(
            tr(
              "Verification expired; the earlier upload outcome remains unknown. Verify again before retrying this exact upload.",
              "انتهت صلاحية التحقق؛ وما زالت نتيجة الرفع السابق غير مؤكدة. تحقق مرة أخرى قبل إعادة الطلب نفسه.",
            ),
          );
        return;
      }
      if (denial === "fence") {
        if (intent.uncertain)
          setMessage(
            tr(
              "Access was denied; the earlier upload outcome remains unknown. Revalidate access before retrying this exact upload.",
              "رُفض الوصول؛ وما زالت نتيجة الرفع السابق غير مؤكدة. أعد التحقق من الصلاحية قبل إعادة الطلب نفسه.",
            ),
          );
        return;
      }
      if (error instanceof ApiError && error.status === 412) {
        // Not the reader's mistake: the product moved. Reloading gives a fresh ETag, and a second attempt on it is
        // the only way out of a tag that will 412 for ever.
        pendingUploads.delete(uploadKey(principal, sku.id, intent.kind));
        // onUpdated directly, not refresh: refresh ends by saying "Saved.", which would overwrite the only sentence
        // that tells the reader nothing was saved and the product moved.
        // A failed reload must not claim the latest version arrived: the reader would be looking at a stale row and
        // told it was fresh.
        let reloaded = true;
        try {
          await onUpdated();
        } catch {
          reloaded = false;
        }
        if (authorized(captured, generation))
          setMessage(
            reloaded
              ? tr(
                  "The product changed while you were working. The latest version is loaded; try again on it.",
                  "تغيّر الصنف أثناء عملك. تم تحميل أحدث نسخة؛ أعد المحاولة عليها.",
                )
              : tr(
                  "The product changed while you were working and the latest version could not be loaded. What you see may be stale; reload the product.",
                  "تغيّر الصنف أثناء عملك وتعذر تحميل أحدث نسخة. قد تكون البيانات المعروضة قديمة؛ أعد تحميل الصنف.",
                ),
          );
        return;
      }
      const ambiguous =
        !(error instanceof ApiError) ||
        error.kind === "network" ||
        error.kind === "timeout" ||
        error.kind === "contract" ||
        (error.status ?? 0) >= 500 ||
        error.code === "REQUEST_IN_PROGRESS";
      if (ambiguous) intent.uncertain = true;
      if (!ambiguous && !intent.uncertain) {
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
        ambiguous || intent.uncertain
          ? tr(
              "Outcome unknown. Retry the exact saved upload.",
              "نتيجة الرفع غير مؤكدة. أعد الطلب المحفوظ نفسه.",
            )
          : tr(
              "Upload was rejected. Correct the input and start a new upload.",
              "رُفض الرفع. صحح المدخلات وابدأ رفعاً جديداً.",
            ),
      );
    } finally {
      if (busyRef.current === operationToken) {
        busyRef.current = null;
        setBusy(false);
      }
    }
  };
  const start = (
    intent: Omit<
      PendingUpload,
      "key" | "principal" | "skuId" | "ifMatch" | "uncertain"
    >,
  ) => {
    if (
      busyRef.current ||
      pending ||
      authBlocked ||
      !canWrite ||
      (intent.kind === "evidence" ? !writeEvidence : !writeMedia)
    )
      return;
    const frozen: PendingUpload = {
      ...intent,
      key: crypto.randomUUID(),
      principal,
      skuId: sku.id,
      ifMatch: intent.kind === "media" ? etag : null,
      uncertain: false,
    };
    pendingUploads.set(uploadKey(principal, sku.id, frozen.kind), frozen);
    setPending(frozen);
    void executeUpload(frozen);
  };
  const executeAction = async (intent: PendingAction) => {
    if (busyRef.current || !mayRunAction(intent)) return;
    const operationToken = {};
    busyRef.current = operationToken;
    const captured = current.current;
    const generation = epoch.current;
    setBusy(true);
    try {
      if (!mayRunAction(intent)) return;
      if (intent.operation === "attach") {
        const result = await catalogApi.attachEvidence(
          intent.skuId,
          intent.documentId!,
          intent.ifMatch,
          intent.key,
        );
        if (!result.etag) throw new ApiError("contract", "POST", result.status);
        const mapKey = `${intent.principal}:${intent.skuId}:${intent.operation}`;
        if (pendingActions.get(mapKey) === intent)
          pendingActions.delete(mapKey);
      } else {
        const result = await catalogApi.unlinkMedia(
          intent.skuId,
          intent.mediaId!,
          intent.ifMatch,
          intent.key,
        );
        if (!result.etag)
          throw new ApiError("contract", "DELETE", result.status);
        const mapKey = `${intent.principal}:${intent.skuId}:${intent.operation}`;
        if (pendingActions.get(mapKey) === intent)
          pendingActions.delete(mapKey);
      }
      if (!authorized(captured, generation)) return;
      if (intent.operation === "unlink") {
        if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
        previewUrlRef.current = undefined;
        previewGeneration.current++;
        setPreviewUrl(undefined);
      }
      await refresh(captured, generation);
    } catch (error) {
      if (!authorized(captured, generation)) return;
      const denial = await denied(error);
      if (!authorized(captured, generation)) return;
      if (denial === "stale") {
        if (intent.uncertain)
          setMessage(
            tr(
              "Verification expired; the earlier request outcome remains unknown. Verify again before retrying this exact request.",
              "انتهت صلاحية التحقق؛ وما زالت نتيجة الطلب السابق غير مؤكدة. تحقق مرة أخرى قبل إعادة الطلب نفسه.",
            ),
          );
        return;
      }
      if (denial === "fence") {
        if (intent.uncertain)
          setMessage(
            tr(
              "Access was denied; the earlier request outcome remains unknown. Revalidate access before retrying this exact request.",
              "رُفض الوصول؛ وما زالت نتيجة الطلب السابق غير مؤكدة. أعد التحقق من الصلاحية قبل إعادة الطلب نفسه.",
            ),
          );
        return;
      }
      const ambiguous =
        !(error instanceof ApiError) ||
        error.kind === "network" ||
        error.kind === "timeout" ||
        error.kind === "contract" ||
        (error.status ?? 0) >= 500 ||
        error.code === "REQUEST_IN_PROGRESS";
      if (error instanceof ApiError && error.status === 412) {
        // A remove that answers 412 has not happened: the product moved under the reader. Reloading gives a fresh
        // ETag, and a second attempt on it is the only way out of a tag that would 412 for ever.
        const mapKey = `${principal}:${sku.id}:${intent.operation}`;
        if (pendingActions.get(mapKey) === intent)
          pendingActions.delete(mapKey);
        // Nothing was removed, and the screen has to say so after the reload rather than "Saved." over the top of it.
        let reloaded = true;
        try {
          await onUpdated();
        } catch {
          reloaded = false;
        }
        if (authorized(captured, generation))
          setMessage(
            reloaded
              ? tr(
                  "The product changed while you were working. The latest version is loaded; try again on it.",
                  "تغيّر الصنف أثناء عملك. تم تحميل أحدث نسخة؛ أعد المحاولة عليها.",
                )
              : tr(
                  "The product changed while you were working and the latest version could not be loaded. What you see may be stale; reload the product.",
                  "تغيّر الصنف أثناء عملك وتعذر تحميل أحدث نسخة. قد تكون البيانات المعروضة قديمة؛ أعد تحميل الصنف.",
                ),
          );
        return;
      }
      if (ambiguous) intent.uncertain = true;
      if (!ambiguous && !intent.uncertain) {
        const mapKey = `${principal}:${sku.id}:${intent.operation}`;
        if (pendingActions.get(mapKey) === intent)
          pendingActions.delete(mapKey);
      }
      setMessage(
        ambiguous || intent.uncertain
          ? tr(
              "Outcome unknown. Retry the exact saved request.",
              "نتيجة الطلب غير مؤكدة. أعد الطلب المحفوظ نفسه.",
            )
          : tr(
              "Request rejected. Correct it and start a new intent.",
              "رُفض الطلب. صحح البيانات وابدأ طلباً جديداً.",
            ),
      );
    } finally {
      if (busyRef.current === operationToken) {
        busyRef.current = null;
        setBusy(false);
      }
    }
  };
  const startAction = (
    operation: PendingAction["operation"],
    value: string,
  ) => {
    if (
      busyRef.current ||
      (operation === "attach" ? !attachEvidence : !unlinkMedia) ||
      !canWrite ||
      authBlocked
    )
      return;
    const mapKey = `${principal}:${sku.id}:${operation}`;
    const existing = pendingActions.get(mapKey);
    if (existing) {
      setMessage(
        tr(
          "Resolve the saved request with its retry action first.",
          "أعد الطلب المحفوظ من زر الاستعادة أولاً.",
        ),
      );
      return;
    }
    const intent: PendingAction = {
      principal,
      skuId: sku.id,
      operation,
      key: crypto.randomUUID(),
      ifMatch: etag,
      ...(operation === "attach" ? { documentId: value } : { mediaId: value }),
      uncertain: false,
    };
    pendingActions.set(mapKey, intent);
    void executeAction(intent);
  };
  const download = async (documentIdValue: string) => {
    const captured = current.current;
    const generation = epoch.current;
    try {
      const result = await catalogApi.downloadEvidence(documentIdValue);
      if (
        !authorized(captured, generation) ||
        !access.read_operations.includes("F14-API-024")
      )
        return;
      const url = URL.createObjectURL(result.body);
      const anchor = window.document.createElement("a");
      anchor.href = url;
      anchor.download = `evidence-${documentIdValue}`;
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (error) {
      if (authorized(captured, generation) && !(await denied(error)))
        setMessage(tr("Download unavailable.", "التنزيل غير متاح."));
    }
  };
  const showPreview = async (mediaId: string) => {
    const captured = current.current;
    const generation = epoch.current;
    const previewId = ++previewGeneration.current;
    previewController.current?.abort();
    const controller = new AbortController();
    previewController.current = controller;
    if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
    previewUrlRef.current = undefined;
    setPreviewUrl(undefined);
    try {
      const result = await catalogApi.previewMedia(
        sku.id,
        mediaId,
        controller.signal,
      );
      if (
        !authorized(captured, generation) ||
        previewGeneration.current !== previewId
      )
        return;
      if (previewUrlRef.current) URL.revokeObjectURL(previewUrlRef.current);
      const url = URL.createObjectURL(result.body);
      previewUrlRef.current = url;
      setPreviewUrl(url);
    } catch (error) {
      if (
        authorized(captured, generation) &&
        previewGeneration.current === previewId
      ) {
        if (!(await denied(error)))
          setMessage(tr("Preview unavailable.", "المعاينة غير متاحة."));
      }
    }
  };

  if (authBlocked)
    return revalidationFailed ? (
      // The sentence is the live region and the control sits outside it: a live region that contains a button is
      // announced as one thing, and the button is the thing the reader has to reach.
      <section>
        <p role="status">
          {tr("Revalidating access failed.", "تعذر إعادة التحقق من الصلاحية.")}
        </p>
        {onAuthorizationFailure && (
          <button
            type="button"
            ref={retryButtonRef}
            className="admin-button-secondary"
            onClick={() => void retryRevalidation()}
          >
            {tr("Try again", "أعد المحاولة")}
          </button>
        )}
      </section>
    ) : (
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
      className="admin-card mt-4"
    >
      <h4 className="admin-section-title">
        {tr("Product evidence and media", "مستندات وصور المنتج")}
      </h4>
      {message && (
        <p role="status" className="mt-2 text-sm">
          {message}
        </p>
      )}
      {pendingAction && mayRunAction(pendingAction) && (
        <div className="mt-2 flex items-center gap-2" role="status">
          <span>
            {tr(
              "A saved request has an unresolved outcome.",
              "نتيجة طلب محفوظ غير محسومة.",
            )}
          </span>
          <button
            type="button"
            disabled={busy}
            className="admin-button-secondary underline"
            onClick={() => void executeAction(pendingAction)}
          >
            {tr("Retry exact request", "إعادة الطلب المحفوظ نفسه")}
          </button>
        </div>
      )}
      {readEvidence && sku.documents.length > 0 && (
        <ul aria-label={tr("Evidence", "المستندات")} className="mt-2 space-y-1">
          {sku.documents.map((doc) => (
            <li key={doc.id} className="flex items-center gap-2">
              <span>
                {tr("Evidence", "مستند")} {doc.document_id}
              </span>
              <span className={`admin-badge admin-badge-${doc.approval_state}`}>
                {/* The schema allows exactly pending, approved and rejected, so this has no fallback to guess at. */}
                {doc.approval_state === "pending"
                  ? tr("Pending review", "قيد المراجعة")
                  : doc.approval_state === "approved"
                    ? tr("Approved", "معتمد")
                    : tr("Rejected", "مرفوض")}
              </span>
              {downloadEvidence && (
                <button
                  type="button"
                  className="admin-table-action underline"
                  onClick={() => void download(doc.document_id)}
                >
                  {tr("Download", "تنزيل")}
                </button>
              )}
            </li>
          ))}
        </ul>
      )}
      {!freshProof &&
        (attachEvidence || writeEvidence || writeMedia || unlinkMedia) && (
          // The controls below are disabled by the stale proof, so the reason sits with them rather than only
          // in the banner above the catalogue.
          <p role="status">
            {tr(
              "Verification expired, so evidence and images cannot be changed. Verify again to change them.",
              "انتهت صلاحية التحقق، فلا يمكن تغيير المستندات والصور. تحقق مرة أخرى لتغييرها.",
            )}
          </p>
        )}
      {attachEvidence && (
        <form
          className="admin-actions"
          onSubmit={(event) => {
            event.preventDefault();
            startAction("attach", documentId);
          }}
        >
          <label>
            {tr("Evidence ID", "معرّف المستند")}
            <input
              aria-label={tr("Evidence ID", "معرّف المستند")}
              value={documentId}
              onChange={(event) => setDocumentId(event.target.value)}
              inputMode="numeric"
              className="mx-2 rounded border border-slate-300 bg-white px-3 py-2"
            />
          </label>
          <button
            disabled={busy || !canWrite || !/^\d{1,20}$/.test(documentId)}
            className="admin-button"
          >
            {tr("Attach pending evidence", "إرفاق كمستند معلّق")}
          </button>
        </form>
      )}
      {writeEvidence && (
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
          <label className="admin-file">
            <span className="admin-file-label">
              {tr("Private evidence PDF or image", "مستند خاص PDF أو صورة")}
            </span>
            <span className="admin-file-control">
              <span className="admin-file-button">
                {tr("Choose a file", "اختر ملفًا")}
              </span>
              <span className="admin-file-name">
                {evidenceFile?.name ?? tr("No file chosen", "لم يُختر ملف")}
              </span>
            </span>
            <input
              aria-label={tr("Evidence file", "ملف المستند")}
              ref={evidenceInput}
              type="file"
              className="admin-file-input"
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
              className="mx-2 rounded border border-slate-300 bg-white px-3 py-2"
            />
          </label>
          <button
            disabled={busy || !canWrite || !evidenceFile || !!pending}
            className="admin-button-secondary"
          >
            {tr("Upload private evidence", "رفع مستند خاص")}
          </button>
        </form>
      )}
      {pending && mayRunUpload(pending) && (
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
            className="admin-button-secondary underline"
          >
            {tr("Retry exact upload", "إعادة الرفع المحفوظ نفسه")}
          </button>
        </div>
      )}
      {writeMedia && (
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
          <label className="admin-file">
            <span className="admin-file-label">
              {tr("Catalog image JPEG or PNG", "صورة كتالوج JPEG أو PNG")}
            </span>
            <span className="admin-file-control">
              <span className="admin-file-button">
                {tr("Choose a file", "اختر ملفًا")}
              </span>
              <span className="admin-file-name">
                {mediaFile?.name ?? tr("No file chosen", "لم يُختر ملف")}
              </span>
            </span>
            <input
              aria-label={tr("Image file", "ملف الصورة")}
              ref={mediaInput}
              type="file"
              className="admin-file-input"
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
              className="mx-2 rounded border border-slate-300 bg-white px-3 py-2"
            />
          </label>
          <label>
            {tr("English alternative text", "النص البديل بالإنجليزية")}
            <input
              value={altEn}
              maxLength={255}
              onChange={(event) => setAltEn(event.target.value)}
              className="mx-2 rounded border border-slate-300 bg-white px-3 py-2"
            />
          </label>
          <button
            disabled={busy || !canWrite || !mediaFile || !etag}
            className="admin-button-secondary"
          >
            {tr("Upload image", "رفع الصورة")}
          </button>
        </form>
      )}
      {sku.images.length > 0 ? (
        <ul
          aria-label={tr("Catalog images", "صور الكتالوج")}
          className="mt-3 space-y-2"
          tabIndex={-1}
          ref={imagesListRef}
        >
          {sku.images.map((image) => (
            <li key={image.id} className="admin-image-row">
              {previewMedia && (
                <ImageThumb
                  skuId={sku.id}
                  mediaId={image.id}
                  onDenied={denied}
                />
              )}
              <span className="admin-image-order">
                {tr(
                  `Image ${image.sort_order + 1}`,
                  `الصورة ${image.sort_order + 1}`,
                )}
              </span>
              <span className="admin-image-alt">
                {/* An empty string is as absent as a null here: a row with no alt text still has to read as one. */}
                {(ar ? image.alt_ar : image.alt_en)?.trim() ||
                  tr("No alternative text", "بلا نص بديل")}
              </span>
              {confirmUnlink === image.id ? (
                // The question takes the whole row: a long alt text must not squeeze the sentence into a column, and
                // the pair that answers it sits on the same edge as the row's normal controls.
                <span className="admin-image-confirm">
                  <span className="admin-image-confirm-text">
                    {tr(
                      "This image goes, and the only way back is uploading it again.",
                      "تُحذف هذه الصورة، والطريقة الوحيدة لإرجاعها هي رفعها من جديد.",
                    )}
                  </span>
                  <span className="admin-image-actions">
                    <button
                      type="button"
                      ref={confirmButtonRef}
                      disabled={busy}
                      className="admin-table-action"
                      onClick={() => {
                        setConfirmUnlink(undefined);
                        void startAction("unlink", image.id);
                        imagesListRef.current?.focus();
                      }}
                    >
                      {tr("Remove it", "احذفها")}
                    </button>
                    <button
                      type="button"
                      className="admin-table-action"
                      onClick={() => {
                        refocusImage.current = image.id;
                        setConfirmUnlink(undefined);
                      }}
                    >
                      {tr("Keep it", "أبقها")}
                    </button>
                  </span>
                </span>
              ) : (
                <span className="admin-image-actions">
                  {previewMedia && (
                    <button
                      type="button"
                      className="admin-table-action"
                      onClick={() => void showPreview(image.id)}
                    >
                      {tr("Preview", "معاينة")}
                    </button>
                  )}
                  {unlinkMedia && (
                    <button
                      type="button"
                      ref={(node) => {
                        if (node) removeButtons.current.set(image.id, node);
                        else removeButtons.current.delete(image.id);
                      }}
                      disabled={busy || !canWrite}
                      className="admin-table-action"
                      onClick={() => setConfirmUnlink(image.id)}
                    >
                      {tr("Remove", "حذف")}
                    </button>
                  )}
                </span>
              )}
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-3">
          {tr(
            "No images yet. Upload a JPEG or PNG, and the order is the order you upload them in.",
            "لا توجد صور بعد. ارفع صورة JPEG أو PNG، والترتيب هو ترتيب الرفع.",
          )}
        </p>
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
