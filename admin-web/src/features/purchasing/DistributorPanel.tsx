import { useLayoutEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import type { FormEvent } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { procurementApi } from "./procurementApi";
import { distributorApi, type Distributor } from "./distributorApi";

type Access = { read_operations: string[]; write_operations: string[] };
type Draft = { legal_name: string; contact_details: string | null };
type DistributorInput = Draft & { terms_document_id?: string };
type Selected = { value: Distributor; etag: string };
type CreateIntent = { key: string; body: DistributorInput; scope: string };
type TermsUploadIntent = { key: string; file: File; uncertain: boolean };
type PatchReconciliation = "none" | "needed" | "failed" | "review";
type Filters = {
  search: string;
  status: "" | Distributor["status"];
  sort_by: "id" | "legal_name";
  sort_direction: "asc" | "desc";
};

const PAGE_SIZE = 20;
const TERMS_TYPE = "distributor_terms" as const;
const emptyFilters: Filters = {
  search: "",
  status: "",
  sort_by: "id",
  sort_direction: "desc",
};

function statusLabel(
  status: Distributor["status"],
  t: (en: string, ar: string) => string,
) {
  return {
    pending: t("Pending", "قيد المراجعة"),
    approved: t("Approved", "معتمد"),
    disabled: t("Disabled", "معطّل"),
  }[status];
}

function uncertainMutation(error: unknown): boolean {
  if (!(error instanceof ApiError)) return false;
  if (["network", "timeout", "cancelled"].includes(error.kind)) return true;
  if (error.code === "REQUEST_IN_PROGRESS" || (error.status ?? 0) >= 500)
    return true;
  return (
    error.kind === "contract" &&
    (error.status ?? 0) >= 200 &&
    (error.status ?? 0) < 300
  );
}

export function DistributorPanel({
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
  const canList = access.read_operations.includes("F07-API-001");
  const canDetail = access.read_operations.includes("F07-API-002");
  const canCreate = access.write_operations.includes("F07-API-003");
  const canEdit = access.write_operations.includes("F07-API-004");
  const canUpload = access.write_operations.includes("F14-API-034");
  const canReadEvidence =
    canDetail && access.read_operations.includes("F14-API-036");
  const visibleJourney = canList || canCreate;
  const accessKey = [
    ...access.read_operations,
    "|",
    ...access.write_operations,
  ].join(",");
  const contextKey = `${scope}|${accessKey}`;
  const [rows, setRows] = useState<Distributor[]>([]);
  const [selected, setSelected] = useState<Selected>();
  const [mode, setMode] = useState<"view" | "edit" | "create">("view");
  const [draft, setDraft] = useState<Draft>();
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const [listError, setListError] = useState(false);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [filters, setFilters] = useState<Filters>(emptyFilters);
  const createIntent = useRef<CreateIntent | undefined>(undefined);
  const termsUploadIntent = useRef<TermsUploadIntent | undefined>(undefined);
  const termsUploadAction = useRef(0);
  const termsUploadRunning = useRef(false);
  const termsInput = useRef<HTMLInputElement | null>(null);
  const intentScope = useRef(scope);
  const [intentPending, setIntentPending] = useState(false);
  const [createReceipt, setCreateReceipt] = useState<string>();
  const [patchReconciliation, setPatchReconciliation] =
    useState<PatchReconciliation>("none");
  const generation = useRef(0);
  const current = useRef<AbortController | null>(null);
  const downloadAbort = useRef<AbortController | null>(null);
  const termsUploadAbort = useRef<AbortController | null>(null);
  const context = useRef(contextKey);
  const accessRef = useRef(access);
  const scopeRef = useRef(scope);
  context.current = contextKey;
  accessRef.current = access;
  scopeRef.current = scope;
  const [termsFile, setTermsFile] = useState<File>();
  const [termsEvidenceId, setTermsEvidenceId] = useState("");
  const [termsUploadStatus, setTermsUploadStatus] = useState<
    "idle" | "pending" | "done"
  >("idle");
  const [termsDownloadBusy, setTermsDownloadBusy] = useState(false);

  function isCurrent(expected: number, expectedContext: string) {
    return (
      generation.current === expected && context.current === expectedContext
    );
  }

  async function load(
    nextPage = page,
    nextFilters = filters,
    expectedContext = context.current,
  ) {
    if (!accessRef.current.read_operations.includes("F07-API-001")) return;
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++generation.current;
    setBusy(true);
    setFeedback("");
    try {
      const result = await distributorApi.list(
        {
          page: nextPage,
          per_page: PAGE_SIZE,
          sort_by: nextFilters.sort_by,
          sort_direction: nextFilters.sort_direction,
          ...(nextFilters.search ? { search: nextFilters.search } : {}),
          ...(nextFilters.status ? { status: nextFilters.status } : {}),
        },
        call.signal,
      );
      if (!isCurrent(expected, expectedContext)) return;
      setRows(result.body.data);
      setPage(result.body.pagination.current_page);
      setLastPage(result.body.pagination.last_page);
      setTotal(result.body.pagination.total);
      setListError(false);
    } catch (error) {
      if (!isCurrent(expected, expectedContext)) return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!isCurrent(expected, expectedContext)) return;
      }
      setListError(true);
      setFeedback(
        failureSentence(
          error,
          t,
          "Could not load distributor records.",
          "تعذر تحميل سجلات الموزعين.",
        ),
      );
    } finally {
      if (isCurrent(expected, expectedContext)) setBusy(false);
    }
  }

  useLayoutEffect(() => {
    context.current = contextKey;
    const sameScope = intentScope.current === scope;
    if (!sameScope) {
      createIntent.current = undefined;
      intentScope.current = scope;
    }
    const preservedIntent = createIntent.current;
    const preserveTermsUpload =
      sameScope && canUpload && (canCreate || canEdit);
    if (!preserveTermsUpload) {
      termsUploadAction.current += 1;
      termsUploadRunning.current = false;
      termsUploadAbort.current?.abort();
      termsUploadAbort.current = null;
      termsUploadIntent.current = undefined;
      setTermsFile(undefined);
      setTermsEvidenceId("");
      setTermsUploadStatus("idle");
      if (termsInput.current) termsInput.current.value = "";
    }
    generation.current += 1;
    current.current?.abort();
    downloadAbort.current?.abort();
    current.current = null;
    setRows([]);
    setSelected(undefined);
    const restoreCreateIntent =
      sameScope && canCreate && preservedIntent?.scope === scope;
    setMode(restoreCreateIntent ? "create" : "view");
    setDraft(restoreCreateIntent ? preservedIntent.body : undefined);
    setFeedback("");
    setBusy(termsUploadRunning.current);
    setListError(false);
    setPage(1);
    setLastPage(1);
    setTotal(0);
    setCreateReceipt(undefined);
    setPatchReconciliation("none");
    setIntentPending(Boolean(sameScope && preservedIntent?.scope === scope));
    if (visibleJourney && canList) void load(1, filters, contextKey);
    return () => {
      generation.current += 1;
      current.current?.abort();
      current.current = null;
    };
    // Scope and exact capability changes define the protected data lifetime.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contextKey, canUpload, canCreate, canEdit, scope]);

  useLayoutEffect(
    () => () => {
      termsUploadAction.current += 1;
      current.current?.abort();
      downloadAbort.current?.abort();
      termsUploadAbort.current?.abort();
    },
    [],
  );

  async function detail(
    id: string,
    targetMode: "view" | "edit" = "view",
  ): Promise<boolean> {
    if (!accessRef.current.read_operations.includes("F07-API-002"))
      return false;
    current.current?.abort();
    const call = new AbortController();
    current.current = call;
    const expected = ++generation.current;
    const expectedContext = context.current;
    setBusy(true);
    setFeedback("");
    try {
      const result = await distributorApi.detail(id, call.signal);
      if (!isCurrent(expected, expectedContext)) return false;
      if (!result.etag) throw new Error("Missing ETag");
      setSelected({ value: result.body.data, etag: result.etag });
      setCreateReceipt(undefined);
      setPatchReconciliation("none");
      setDraft(undefined);
      setMode(
        targetMode === "edit" &&
          accessRef.current.write_operations.includes("F07-API-004")
          ? "edit"
          : "view",
      );
      if (
        targetMode === "edit" &&
        accessRef.current.write_operations.includes("F07-API-004")
      ) {
        setDraft({
          legal_name: result.body.data.legal_name,
          contact_details: result.body.data.contact_details,
        });
      }
    } catch (error) {
      if (!isCurrent(expected, expectedContext)) return false;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!isCurrent(expected, expectedContext)) return false;
      }
      setFeedback(
        failureSentence(
          error,
          t,
          "Could not open this record.",
          "تعذر فتح هذا السجل.",
        ),
      );
      return false;
    } finally {
      if (isCurrent(expected, expectedContext)) setBusy(false);
    }
    return isCurrent(expected, expectedContext);
  }

  function clearTermsUpload() {
    termsUploadIntent.current = undefined;
    setTermsFile(undefined);
    setTermsEvidenceId("");
    setTermsUploadStatus("idle");
    if (termsInput.current) termsInput.current.value = "";
  }

  function selectTermsFile(file?: File) {
    if (
      busy ||
      termsUploadStatus === "pending" ||
      termsUploadIntent.current?.uncertain
    )
      return;
    termsUploadIntent.current = undefined;
    setTermsFile(file);
    setTermsEvidenceId("");
    setTermsUploadStatus("idle");
  }

  function canStageTermsNow() {
    const write = accessRef.current.write_operations;
    return (
      write.includes("F14-API-034") &&
      ((mode === "create" && write.includes("F07-API-003")) ||
        (mode === "edit" &&
          write.includes("F07-API-004") &&
          !selected?.value.terms_document_id))
    );
  }

  async function uploadTerms() {
    if (
      !termsFile ||
      !canStageTermsNow() ||
      busy ||
      termsUploadStatus === "done"
    )
      return;
    const expectedScope = scopeRef.current;
    const action = ++termsUploadAction.current;
    const controller = new AbortController();
    termsUploadAbort.current?.abort();
    termsUploadAbort.current = controller;
    const intent = termsUploadIntent.current ?? {
      file: termsFile,
      key: crypto.randomUUID(),
      uncertain: false,
    };
    termsUploadIntent.current = intent;
    const ownsIntent = () =>
      action === termsUploadAction.current &&
      expectedScope === scopeRef.current &&
      termsUploadIntent.current === intent;
    termsUploadRunning.current = true;
    setBusy(true);
    setTermsUploadStatus("pending");
    setFeedback("");
    try {
      const result = await procurementApi.stage(
        intent.file,
        TERMS_TYPE,
        intent.key,
        controller.signal,
      );
      if (!ownsIntent() || !canStageTermsNow()) return;
      const receipt = result.body.data;
      if ("state" in receipt && receipt.state !== "staged") {
        clearTermsUpload();
        setFeedback(
          t(
            "This upload is no longer available for binding. Select the file again to start a new upload.",
            "لم يعد هذا الرفع متاحًا للربط. اختر الملف مجددًا لبدء رفع جديد.",
          ),
        );
        return;
      }
      setTermsEvidenceId(receipt.id);
      setTermsUploadStatus("done");
      termsUploadIntent.current = undefined;
      setFeedback(
        t("Terms document is ready to attach.", "مستند الشروط جاهز للإرفاق."),
      );
    } catch (error) {
      if (!ownsIntent()) return;
      const uncertain = uncertainMutation(error);
      intent.uncertain = uncertain;
      const scopeStillCurrent = expectedScope === scopeRef.current;
      if (!uncertain) termsUploadIntent.current = undefined;
      setTermsUploadStatus(uncertain ? "pending" : "idle");
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!scopeStillCurrent || action !== termsUploadAction.current) return;
      }
      if (scopeStillCurrent && action === termsUploadAction.current) {
        setFeedback(
          uncertain
            ? t(
                "Upload result is unknown. Retry the same file to resolve its original receipt.",
                "نتيجة الرفع غير مؤكدة. أعد رفع الملف نفسه للتحقق من الإيصال الأصلي.",
              )
            : t(
                "The file could not be staged. Your selected file is available for a new attempt.",
                "تعذر تجهيز الملف. ما زال الملف المحدد متاحًا لمحاولة جديدة.",
              ),
        );
      }
    } finally {
      if (
        action === termsUploadAction.current &&
        expectedScope === scopeRef.current
      ) {
        if (termsUploadAbort.current === controller)
          termsUploadAbort.current = null;
        termsUploadRunning.current = false;
        setBusy(false);
      }
    }
  }

  async function downloadTerms(id: string) {
    const authorized = () =>
      accessRef.current.read_operations.includes("F07-API-002") &&
      accessRef.current.read_operations.includes("F14-API-036");
    if (!authorized()) return;
    const expectedScope = scopeRef.current;
    const expectedContext = context.current;
    const controller = new AbortController();
    downloadAbort.current?.abort();
    downloadAbort.current = controller;
    setTermsDownloadBusy(true);
    try {
      const result = await procurementApi.download(id, controller.signal);
      if (
        expectedScope !== scopeRef.current ||
        expectedContext !== context.current ||
        !authorized()
      )
        return;
      const url = URL.createObjectURL(result.body);
      const anchor = document.createElement("a");
      anchor.href = url;
      anchor.download = "evidence";
      anchor.click();
      URL.revokeObjectURL(url);
    } catch (error) {
      if (
        expectedScope !== scopeRef.current ||
        expectedContext !== context.current ||
        !authorized()
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (expectedScope !== scopeRef.current || !authorized()) return;
      }
      setFeedback(
        t(
          "Terms document could not be downloaded.",
          "تعذر تنزيل مستند الشروط.",
        ),
      );
    } finally {
      if (expectedScope === scopeRef.current) setTermsDownloadBusy(false);
    }
  }

  function beginCreate() {
    if (!canCreate || intentPending) return;
    clearTermsUpload();
    setSelected(undefined);
    setCreateReceipt(undefined);
    setDraft({ legal_name: "", contact_details: null });
    setMode("create");
    setPatchReconciliation("none");
    setFeedback("");
  }

  function beginEdit() {
    if (!canEdit || !selected?.etag) return;
    clearTermsUpload();
    setDraft({
      legal_name: selected.value.legal_name,
      contact_details: selected.value.contact_details,
    });
    setMode("edit");
    setPatchReconciliation("none");
    setFeedback("");
  }

  function backToList() {
    clearTermsUpload();
    setSelected(undefined);
    setCreateReceipt(undefined);
    setDraft(undefined);
    setMode("view");
    setPatchReconciliation("none");
    setFeedback("");
  }

  async function reconcilePatch(
    expected: number,
    expectedContext: string,
    values: DistributorInput,
  ): Promise<{ ok: true } | { ok: false; error?: unknown }> {
    if (!accessRef.current.read_operations.includes("F07-API-002")) {
      setPatchReconciliation("failed");
      return { ok: false };
    }
    const id = selected?.value.id;
    if (!id) {
      setPatchReconciliation("failed");
      return { ok: false };
    }
    setSelected((currentSelected) =>
      currentSelected ? { ...currentSelected, etag: "" } : currentSelected,
    );
    setPatchReconciliation("needed");
    try {
      const refreshed = await distributorApi.detail(id);
      if (!isCurrent(expected, expectedContext)) return { ok: false };
      if (!refreshed.etag) {
        setPatchReconciliation("failed");
        return { ok: false };
      }
      setSelected({ value: refreshed.body.data, etag: refreshed.etag });
      setDraft({
        legal_name: values.legal_name,
        contact_details: values.contact_details,
      });
      if (
        values.terms_document_id &&
        refreshed.body.data.terms_document_id === values.terms_document_id
      ) {
        clearTermsUpload();
      }
      setMode("edit");
      setPatchReconciliation("review");
      return { ok: true };
    } catch (error) {
      if (!isCurrent(expected, expectedContext)) return { ok: false };
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!isCurrent(expected, expectedContext)) return { ok: false };
      }
      setDraft(values);
      setMode("edit");
      setPatchReconciliation("failed");
      return { ok: false, error };
    }
  }

  async function retryPatchReconciliation() {
    if (!selected || !draft || patchReconciliation !== "failed") return;
    const expectedContext = context.current;
    const expected = ++generation.current;
    setBusy(true);
    setFeedback("");
    const reconciled = await reconcilePatch(expected, expectedContext, {
      ...draft,
      ...(termsEvidenceId ? { terms_document_id: termsEvidenceId } : {}),
    });
    if (!isCurrent(expected, expectedContext)) return;
    setFeedback(
      reconciled.ok
        ? t(
            "Current server values were refreshed. Review them and your draft before saving.",
            "تم تحديث القيم الحالية. راجعها مع المسودة قبل الحفظ.",
          )
        : failureSentence(
            reconciled.error,
            t,
            "Could not verify the current record. Saving remains disabled; retry the status check.",
            "تعذر التحقق من السجل الحالي. سيظل الحفظ معطّلًا؛ أعد فحص الحالة.",
          ),
    );
    setBusy(false);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !draft) return;
    if (termsFile && !termsEvidenceId) {
      setFeedback(
        t(
          "Upload the selected terms document before saving, or remove the file.",
          "ارفع مستند الشروط المحدد قبل الحفظ أو أزل الملف.",
        ),
      );
      return;
    }
    const form = event.currentTarget;
    const values = new FormData(form);
    const facts: Draft = {
      legal_name: String(values.get("legal_name") ?? ""),
      contact_details: String(values.get("contact_details") ?? "") || null,
    };
    const body: DistributorInput = {
      ...facts,
      ...(!selected?.value.terms_document_id && termsEvidenceId
        ? { terms_document_id: termsEvidenceId }
        : {}),
    };
    const expectedContext = context.current;
    const expected = ++generation.current;
    const isCreate = mode === "create";
    if (isCreate && !accessRef.current.write_operations.includes("F07-API-003"))
      return;
    if (
      mode === "edit" &&
      !accessRef.current.write_operations.includes("F07-API-004")
    )
      return;
    if (mode === "edit" && (!selected?.etag || patchReconciliation !== "none"))
      return;
    if (
      isCreate &&
      createIntent.current &&
      (createIntent.current.scope !== scope ||
        JSON.stringify(createIntent.current.body) !== JSON.stringify(body))
    ) {
      setFeedback(
        t(
          "Retry the pending request unchanged first.",
          "أعد الطلب المعلّق كما هو أولًا.",
        ),
      );
      return;
    }
    setBusy(true);
    setFeedback("");
    try {
      if (isCreate) {
        const intent = createIntent.current ?? {
          key: crypto.randomUUID(),
          body,
          scope,
        };
        createIntent.current = intent;
        const result = await distributorApi.create(intent.body, intent.key);
        if (
          !isCurrent(expected, expectedContext) ||
          !accessRef.current.write_operations.includes("F07-API-003")
        )
          return;
        if (!result.etag) throw new ApiError("contract", "POST", result.status);
        createIntent.current = undefined;
        setIntentPending(false);
        setDraft(undefined);
        setMode("view");
        clearTermsUpload();
        if (result.etag.endsWith('-receipt"')) {
          const id = result.body.data.id;
          setSelected(undefined);
          setCreateReceipt(id);
          setFeedback("");
          if (accessRef.current.read_operations.includes("F07-API-002")) {
            const opened = await detail(id);
            if (context.current !== expectedContext) return;
            if (opened) {
              setFeedback(
                t(
                  "The original creation was acknowledged; current record details are shown.",
                  "تم تأكيد إنشاء السجل سابقًا؛ التفاصيل الحالية معروضة.",
                ),
              );
            }
          }
        } else {
          setSelected({ value: result.body.data, etag: result.etag });
          setCreateReceipt(undefined);
          setFeedback(t("Distributor record created.", "تم إنشاء سجل الموزع."));
        }
        if (accessRef.current.read_operations.includes("F07-API-001"))
          await load(page, filters, expectedContext);
      } else if (selected) {
        if (!accessRef.current.write_operations.includes("F07-API-004")) return;
        try {
          const result = await distributorApi.update(
            selected.value.id,
            selected.etag,
            body,
          );
          if (
            !isCurrent(expected, expectedContext) ||
            !accessRef.current.write_operations.includes("F07-API-004")
          )
            return;
          if (!result.etag)
            throw new ApiError("contract", "PATCH", result.status);
          setSelected({ value: result.body.data, etag: result.etag });
          setDraft(undefined);
          setMode("view");
          clearTermsUpload();
          setFeedback(
            t("Distributor facts updated.", "تم تحديث بيانات الموزع."),
          );
          if (accessRef.current.read_operations.includes("F07-API-001"))
            await load(page, filters, expectedContext);
        } catch (error) {
          if (!isCurrent(expected, expectedContext)) return;
          const uncertain =
            uncertainMutation(error) ||
            (error instanceof ApiError && error.status === 412);
          setDraft(body);
          if (
            error instanceof ApiError &&
            [401, 403].includes(error.status ?? 0)
          ) {
            await onAuthorizationFailure?.();
            if (!isCurrent(expected, expectedContext)) return;
            setFeedback(
              t(
                "Authorization changed. Your draft is preserved; confirm access before saving again.",
                "تغيّرت الصلاحية. احتُفظ بالمسودة؛ تحقق من الوصول قبل الحفظ مجددًا.",
              ),
            );
            return;
          }
          if (uncertain) {
            const reconciled = await reconcilePatch(
              expected,
              expectedContext,
              body,
            );
            if (!isCurrent(expected, expectedContext)) return;
            setFeedback(
              reconciled.ok
                ? t(
                    "Current server values were refreshed. Review them and your draft before saving.",
                    "تم تحديث القيم الحالية. راجعها مع المسودة قبل الحفظ.",
                  )
                : failureSentence(
                    reconciled.error,
                    t,
                    "Could not verify the current record. Saving remains disabled; retry the status check.",
                    "تعذر التحقق من السجل الحالي. سيظل الحفظ معطّلًا؛ أعد فحص الحالة.",
                  ),
            );
          } else {
            setFeedback(
              t(
                "The request did not complete. Your draft is preserved.",
                "لم يكتمل الطلب. احتُفظ بالمسودة.",
              ),
            );
          }
        }
      }
    } catch (error) {
      if (!isCurrent(expected, expectedContext)) return;
      if (isCreate) {
        const pending = uncertainMutation(error);
        if (pending) setIntentPending(true);
        else {
          createIntent.current = undefined;
          setIntentPending(false);
        }
        if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
          await onAuthorizationFailure?.();
        if (!isCurrent(expected, expectedContext)) return;
        setFeedback(
          pending
            ? t(
                "The result is unknown. Retry the unchanged request to resolve its original receipt.",
                "النتيجة غير مؤكدة. أعد الطلب نفسه للتحقق من الإيصال الأصلي.",
              )
            : t(
                "The request did not complete. Your entered values are preserved.",
                "لم يكتمل الطلب. بقيت القيم المدخلة محفوظة.",
              ),
        );
      }
    } finally {
      if (isCurrent(expected, expectedContext)) setBusy(false);
    }
  }

  function changeFilters(next: Partial<Filters>) {
    const merged = { ...filters, ...next };
    setFilters(merged);
    setPage(1);
    void load(1, merged);
  }

  if (!visibleJourney) return null;
  const showForm =
    (mode === "create" && canCreate) ||
    (mode === "edit" && canEdit && selected);
  const canAttachTerms =
    canUpload &&
    ((mode === "create" && canCreate) ||
      (mode === "edit" &&
        canEdit &&
        selected &&
        !selected.value.terms_document_id));
  return (
    <section
      id="distributors"
      className="admin-card mt-6"
      aria-labelledby="distributors-title"
      dir={ar ? "rtl" : "ltr"}
    >
      <h2 id="distributors-title" className="text-xl font-semibold">
        {t("Distributor records", "سجلات الموزعين")}
      </h2>
      <nav aria-label={t("Purchasing navigation", "تنقل المشتريات")}>
        <a href="#distributors">{t("Distributor records", "سجلات الموزعين")}</a>
      </nav>
      {feedback && (
        <p role="status" className="admin-notice">
          {feedback}
        </p>
      )}
      {createReceipt && (
        <section aria-label={t("Creation receipt", "إيصال الإنشاء")}>
          <p role="status" className="admin-notice">
            {t(
              "Creation was acknowledged. Record reference:",
              "تم تأكيد الإنشاء. مرجع السجل:",
            )}{" "}
            {createReceipt}
          </p>
          {canDetail && (
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => void detail(createReceipt)}
            >
              {t("View current record", "عرض السجل الحالي")}
            </button>
          )}
          {canCreate && !canList && mode !== "create" && (
            <button
              type="button"
              className="admin-button"
              disabled={busy || intentPending}
              onClick={beginCreate}
            >
              {t("New distributor", "موزع جديد")}
            </button>
          )}
        </section>
      )}
      {canCreate && !canList && mode !== "create" && !createReceipt && (
        <button
          type="button"
          className="admin-button mt-4"
          disabled={busy || intentPending}
          onClick={beginCreate}
        >
          {t("New distributor", "موزع جديد")}
        </button>
      )}
      {canList && mode === "view" && !selected && (
        <>
          <div className="mt-4 flex flex-wrap items-end gap-3">
            <label className="admin-field">
              {t("Search name", "ابحث بالاسم")}
              <input
                aria-label={t("Search name", "ابحث بالاسم")}
                value={filters.search}
                maxLength={100}
                onChange={(event) =>
                  changeFilters({ search: event.target.value })
                }
              />
            </label>
            <label className="admin-field">
              {t("Status", "الحالة")}
              <select
                aria-label={t("Status", "الحالة")}
                value={filters.status}
                onChange={(event) =>
                  changeFilters({
                    status: event.target.value as Filters["status"],
                  })
                }
              >
                <option value="">{t("All statuses", "كل الحالات")}</option>
                <option value="pending">{statusLabel("pending", t)}</option>
                <option value="approved">{statusLabel("approved", t)}</option>
                <option value="disabled">{statusLabel("disabled", t)}</option>
              </select>
            </label>
            <label className="admin-field">
              {t("Sort by", "ترتيب حسب")}
              <select
                aria-label={t("Sort by", "ترتيب حسب")}
                value={filters.sort_by}
                onChange={(event) =>
                  changeFilters({
                    sort_by: event.target.value as Filters["sort_by"],
                  })
                }
              >
                <option value="id">{t("Newest", "الأحدث")}</option>
                <option value="legal_name">
                  {t("Legal name", "الاسم القانوني")}
                </option>
              </select>
            </label>
            <label className="admin-field">
              {t("Sort direction", "اتجاه الترتيب")}
              <select
                aria-label={t("Sort direction", "اتجاه الترتيب")}
                value={filters.sort_direction}
                onChange={(event) =>
                  changeFilters({
                    sort_direction: event.target
                      .value as Filters["sort_direction"],
                  })
                }
              >
                <option value="desc">{t("Descending", "تنازلي")}</option>
                <option value="asc">{t("Ascending", "تصاعدي")}</option>
              </select>
            </label>
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => void load()}
            >
              {t("Refresh list", "تحديث القائمة")}
            </button>
            {canCreate && (
              <button
                type="button"
                className="admin-button"
                disabled={busy || intentPending}
                onClick={beginCreate}
              >
                {t("New distributor", "موزع جديد")}
              </button>
            )}
          </div>
          {busy && <p role="status">{t("Loading…", "جارٍ التحميل…")}</p>}
          {!busy && !listError && rows.length === 0 && (
            <p>{t("No distributor records match.", "لا توجد سجلات مطابقة.")}</p>
          )}
          {!listError && rows.length > 0 && (
            <>
              <ul
                aria-label={t("Distributors", "الموزعون")}
                className="mt-4 space-y-2"
              >
                {rows.map((row) => (
                  <li
                    key={row.id}
                    className="flex flex-wrap items-center gap-3"
                  >
                    <span>
                      {row.legal_name} — {statusLabel(row.status, t)}
                    </span>
                    {canDetail && (
                      <button
                        type="button"
                        className="admin-button-secondary"
                        disabled={busy}
                        onClick={() => void detail(row.id)}
                      >
                        {t("View details", "عرض التفاصيل")}
                      </button>
                    )}
                    {canDetail && canEdit && (
                      <button
                        type="button"
                        className="admin-button-secondary"
                        disabled={busy}
                        onClick={() => void detail(row.id, "edit")}
                      >
                        {t("Edit facts", "تعديل البيانات")}
                      </button>
                    )}
                  </li>
                ))}
              </ul>
              <div
                className="mt-4 flex items-center gap-3"
                aria-label={t("Distributor pagination", "صفحات الموزعين")}
              >
                <button
                  type="button"
                  className="admin-button-secondary"
                  disabled={busy || page <= 1}
                  onClick={() => void load(page - 1)}
                >
                  {t("Previous", "السابق")}
                </button>
                <span>
                  {t(
                    `Page ${page} of ${lastPage} · ${total} records`,
                    `الصفحة ${page} من ${lastPage} · ${total} سجل`,
                  )}
                </span>
                <button
                  type="button"
                  className="admin-button-secondary"
                  disabled={busy || page >= lastPage}
                  onClick={() => void load(page + 1)}
                >
                  {t("Next", "التالي")}
                </button>
              </div>
            </>
          )}
          {listError && (
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => void load()}
            >
              {t("Retry list", "إعادة تحميل القائمة")}
            </button>
          )}
        </>
      )}
      {selected && mode !== "create" && (
        <section
          aria-label={t("Distributor details", "تفاصيل الموزع")}
          className="mt-4 space-y-3"
        >
          <button
            type="button"
            className="admin-button-secondary"
            disabled={busy || termsUploadStatus === "pending"}
            onClick={backToList}
          >
            {canList ? t("Back to list", "العودة للقائمة") : t("Back", "رجوع")}
          </button>
          {mode === "view" ? (
            <dl>
              <dt>{t("Legal name", "الاسم القانوني")}</dt>
              <dd>{selected.value.legal_name}</dd>
              <dt>{t("Contact details", "بيانات التواصل")}</dt>
              <dd>
                {selected.value.contact_details ??
                  t("Not provided", "غير متوفر")}
              </dd>
              <dt>{t("Terms evidence", "مستند الشروط")}</dt>
              <dd>
                {selected.value.terms_document_id ??
                  t("No attached evidence", "لا يوجد مستند مرفق")}
              </dd>
              {selected.value.terms_document_id && canReadEvidence && (
                <dd>
                  <button
                    type="button"
                    className="admin-button-secondary"
                    disabled={termsDownloadBusy}
                    onClick={() =>
                      void downloadTerms(selected.value.terms_document_id!)
                    }
                  >
                    {termsDownloadBusy
                      ? t("Downloading…", "جارٍ التنزيل…")
                      : t("Download terms document", "تنزيل مستند الشروط")}
                  </button>
                </dd>
              )}
              <dt>{t("Status", "الحالة")}</dt>
              <dd>{statusLabel(selected.value.status, t)}</dd>
            </dl>
          ) : null}
          {mode === "view" && canEdit && selected.etag && (
            <button type="button" className="admin-button" onClick={beginEdit}>
              {t("Edit facts", "تعديل البيانات")}
            </button>
          )}
          {mode === "view" && canDetail && !selected.etag && (
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => void detail(selected.value.id)}
            >
              {t("Refresh current record", "تحديث السجل الحالي")}
            </button>
          )}
        </section>
      )}
      {mode === "edit" && selected && patchReconciliation !== "none" && (
        <section
          className="admin-notice mt-4"
          aria-label={t("Update reconciliation", "مراجعة نتيجة التحديث")}
          aria-live="polite"
        >
          {patchReconciliation === "review" ? (
            <>
              <p>{t("Current server record:", "السجل الحالي على الخادم:")}</p>
              <dl>
                <dt>{t("Legal name", "الاسم القانوني")}</dt>
                <dd>{selected.value.legal_name}</dd>
                <dt>{t("Contact details", "بيانات التواصل")}</dt>
                <dd>
                  {selected.value.contact_details ??
                    t("Not provided", "غير متوفر")}
                </dd>
              </dl>
              <p>
                {t(
                  "The form below retains your proposed draft. Review both before continuing.",
                  "تحتفظ الاستمارة أدناه بمسودتك. راجع القيمتين قبل المتابعة.",
                )}
              </p>
              <button
                type="button"
                className="admin-button"
                onClick={() => setPatchReconciliation("none")}
              >
                {t(
                  "I reviewed the current record and draft",
                  "راجعت السجل الحالي والمسودة",
                )}
              </button>
            </>
          ) : (
            <>
              <p>
                {patchReconciliation === "needed"
                  ? t(
                      "Checking the current record before enabling another update…",
                      "جارٍ التحقق من السجل الحالي قبل السماح بتحديث آخر…",
                    )
                  : t(
                      "The current record could not be verified. Saving is disabled.",
                      "تعذر التحقق من السجل الحالي. الحفظ معطّل.",
                    )}
              </p>
              {patchReconciliation === "failed" && canDetail && (
                <button
                  type="button"
                  className="admin-button-secondary"
                  disabled={busy}
                  onClick={() => void retryPatchReconciliation()}
                >
                  {t("Retry status check", "إعادة فحص الحالة")}
                </button>
              )}
            </>
          )}
        </section>
      )}
      {showForm && draft && (
        <form
          className="mt-4 grid gap-4"
          onSubmit={(event) => void submit(event)}
        >
          {mode === "create" && (
            <button
              type="button"
              className="admin-button-secondary"
              onClick={backToList}
              disabled={
                intentPending || busy || termsUploadStatus === "pending"
              }
            >
              {t("Cancel", "إلغاء")}
            </button>
          )}
          {mode === "edit" && selected && (
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy || termsUploadStatus === "pending"}
              onClick={() => {
                setDraft(undefined);
                setMode("view");
              }}
            >
              {t("Cancel edit", "إلغاء التعديل")}
            </button>
          )}
          <label className="admin-field">
            {t("Legal name", "الاسم القانوني")}
            <input
              name="legal_name"
              required
              maxLength={255}
              readOnly={mode === "create" && intentPending}
              value={draft.legal_name}
              onChange={(event) =>
                setDraft({ ...draft, legal_name: event.target.value })
              }
              className="mt-1 block w-full rounded border border-slate-400 bg-white px-3 py-2"
            />
          </label>
          <label className="admin-field">
            {t("Contact details", "بيانات التواصل")}
            <textarea
              name="contact_details"
              maxLength={255}
              readOnly={mode === "create" && intentPending}
              value={draft.contact_details ?? ""}
              onChange={(event) =>
                setDraft({
                  ...draft,
                  contact_details: event.target.value || null,
                })
              }
              className="mt-1 block w-full rounded border border-slate-400 bg-white px-3 py-2"
            />
          </label>
          {canAttachTerms && (
            <div className="grid gap-2">
              <label className="admin-field">
                {t("Terms document (optional)", "مستند الشروط (اختياري)")}
                <input
                  ref={termsInput}
                  aria-label={t(
                    "Terms document (optional)",
                    "مستند الشروط (اختياري)",
                  )}
                  type="file"
                  accept="application/pdf,image/jpeg,image/png"
                  disabled={busy || termsUploadStatus === "pending"}
                  onChange={(event) =>
                    selectTermsFile(event.currentTarget.files?.[0])
                  }
                />
              </label>
              <button
                type="button"
                className="admin-button-secondary"
                disabled={
                  !termsFile ||
                  busy ||
                  termsUploadStatus === "done" ||
                  (termsUploadStatus === "pending" &&
                    !termsUploadIntent.current?.uncertain)
                }
                onClick={() => void uploadTerms()}
              >
                {termsUploadStatus === "pending"
                  ? t("Retry original upload", "إعادة الرفع الأصلي")
                  : termsUploadStatus === "done"
                    ? t("Terms document ready", "مستند الشروط جاهز")
                    : t("Upload terms document", "رفع مستند الشروط")}
              </button>
              {termsEvidenceId && (
                <p role="status">
                  {t(
                    "Terms document ready to attach.",
                    "مستند الشروط جاهز للإرفاق.",
                  )}
                </p>
              )}
              {termsFile &&
                !termsEvidenceId &&
                termsUploadStatus !== "pending" && (
                  <p role="status">
                    {t(
                      "Upload the selected file before saving.",
                      "ارفع الملف المحدد قبل الحفظ.",
                    )}
                  </p>
                )}
            </div>
          )}
          <button
            className="admin-button"
            disabled={
              busy ||
              (termsFile !== undefined && termsEvidenceId === "") ||
              termsUploadStatus === "pending" ||
              (mode === "edit" && patchReconciliation !== "none")
            }
          >
            {intentPending
              ? t("Retry original request", "إعادة الطلب الأصلي")
              : mode === "edit"
                ? t("Save facts", "حفظ البيانات")
                : t("Create pending record", "إنشاء سجل قيد المراجعة")}
          </button>
        </form>
      )}
    </section>
  );
}
