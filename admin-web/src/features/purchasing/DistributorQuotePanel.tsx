import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import type { FormEvent } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import {
  procurementApi,
  type Quote,
  type QuoteComparison,
  type QuoteQuery,
} from "./procurementApi";

type Access = { read_operations: string[]; write_operations: string[] };
type QuoteIntent = { body: Record<string, unknown>; key: string };
type UploadIntent = { file: File; key: string; uncertain: boolean };
type ActionKind = "upload" | "quote";
const PAGE_SIZE = 20;
const makeKey = () => crypto.randomUUID();

function uncertainMutation(error: unknown): boolean {
  if (!(error instanceof ApiError)) return false;
  if (["network", "timeout", "cancelled"].includes(error.kind)) return true;
  if (error.code === "REQUEST_IN_PROGRESS") return true;
  if ((error.status ?? 0) >= 500) return true;
  return (
    error.kind === "contract" &&
    (error.status ?? 0) >= 200 &&
    (error.status ?? 0) < 300
  );
}

export function DistributorQuotePanel({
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
  const canList = access.read_operations.includes("F07-API-006");
  const canDetail = access.read_operations.includes("F07-API-007");
  const canCompare = access.read_operations.includes("F07-API-009");
  const canCreate = access.write_operations.includes("F07-API-008");
  const canUpload = access.write_operations.includes("F14-API-034");
  const canDownload =
    access.read_operations.includes("F14-API-036") && canDetail;
  const context = `${scope}|${[...access.read_operations, "|", ...access.write_operations].join(",")}`;
  const contextRef = useRef(context);
  const scopeRef = useRef(scope);
  const accessRef = useRef(access);
  accessRef.current = access;
  const generation = useRef(0);
  const actionLock = useRef(false);
  const actionToken = useRef(0);
  const actionKind = useRef<ActionKind | undefined>(undefined);
  const quoteIntent = useRef<QuoteIntent | undefined>(undefined);
  const uploadIntents = useRef<
    Partial<Record<"quote_terms" | "quote_quality", UploadIntent>>
  >({});
  const readAbort = useRef<AbortController | undefined>(undefined);
  const downloadAbort = useRef<AbortController | undefined>(undefined);
  const uploadAbort = useRef<AbortController | undefined>(undefined);
  const fileInputRefs = useRef<
    Partial<Record<"quote_terms" | "quote_quality", HTMLInputElement | null>>
  >({});
  const [rows, setRows] = useState<Quote[]>([]);
  const [comparisons, setComparisons] = useState<QuoteComparison[]>([]);
  const [busy, setBusy] = useState(false);
  const [feedback, setFeedback] = useState("");
  // A read that failed is not an empty list: "No quotations found." for a refused read would be a false statement
  // about the shop's own records. The flag is separate from `feedback`, which also carries what an action said.
  const [loadFailed, setLoadFailed] = useState(false);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [mode, setMode] = useState<"list" | "compare">("list");
  const [skuFilter, setSkuFilter] = useState("");
  const [detailId, setDetailId] = useState("");
  const [detail, setDetail] = useState<Quote>();
  const [draft, setDraft] = useState({
    distributor_id: "",
    sku_id: "",
    unit_cost: "",
    quote_date: "",
    valid_until: "",
    pack_basis: "",
  });
  const [termsId, setTermsId] = useState("");
  const [qualityId, setQualityId] = useState("");
  const [files, setFiles] = useState<
    Partial<Record<"quote_terms" | "quote_quality", File>>
  >({});
  const [uploadStatus, setUploadStatus] = useState<
    Partial<
      Record<"quote_terms" | "quote_quality", "idle" | "pending" | "done">
    >
  >({});
  const [uncertainQuote, setUncertainQuote] = useState(false);
  const uncertainQuoteRef = useRef(uncertainQuote);
  uncertainQuoteRef.current = uncertainQuote;

  useLayoutEffect(() => {
    contextRef.current = context;
    const samePrincipalSession = scopeRef.current === scope;
    const pendingQuote = quoteIntent.current;
    const quoteHasEvidence = Boolean(
      pendingQuote?.body.terms_document_id ||
      pendingQuote?.body.quality_document_id,
    );
    const invalidAction =
      !samePrincipalSession ||
      (actionKind.current === "quote" &&
        (!canCreate || (quoteHasEvidence && !canUpload))) ||
      (actionKind.current === "upload" && (!canCreate || !canUpload));
    if (invalidAction) {
      actionToken.current += 1;
      actionKind.current = undefined;
      actionLock.current = false;
    }
    scopeRef.current = scope;
    if (!samePrincipalSession) generation.current += 1;
    readAbort.current?.abort();
    downloadAbort.current?.abort();
    const preserveQuote = samePrincipalSession && canCreate;
    const preserveUpload = samePrincipalSession && canCreate && canUpload;
    if (!preserveQuote) {
      if (!samePrincipalSession) quoteIntent.current = undefined;
      setDraft({
        distributor_id: "",
        sku_id: "",
        unit_cost: "",
        quote_date: "",
        valid_until: "",
        pack_basis: "",
      });
      setUncertainQuote(
        samePrincipalSession && quoteIntent.current !== undefined,
      );
    } else if (
      samePrincipalSession &&
      pendingQuote &&
      uncertainQuoteRef.current
    ) {
      setDraft({
        distributor_id: String(pendingQuote.body.distributor_id ?? ""),
        sku_id: String(pendingQuote.body.sku_id ?? ""),
        unit_cost: String(pendingQuote.body.unit_cost ?? ""),
        quote_date: String(pendingQuote.body.quote_date ?? ""),
        valid_until: String(pendingQuote.body.valid_until ?? ""),
        pack_basis: String(pendingQuote.body.pack_basis ?? ""),
      });
    }
    if (!preserveUpload) {
      uploadAbort.current?.abort();
      uploadAbort.current = undefined;
      uploadIntents.current = {};
      setFiles({});
      setTermsId("");
      setQualityId("");
      setUploadStatus({});
      for (const input of Object.values(fileInputRefs.current)) {
        if (input) input.value = "";
      }
    }
    setRows([]);
    setComparisons([]);
    setDetail(undefined);
    setFeedback("");
    setBusy(actionLock.current);
    // Scope and exact grants define the lifetime of sensitive data in this panel.
    return () => {
      generation.current += 1;
      readAbort.current?.abort();
      readAbort.current = undefined;
    };
  }, [context, scope, canCreate, canUpload]);

  useEffect(
    () => () => {
      actionToken.current += 1;
      actionKind.current = undefined;
      actionLock.current = false;
      readAbort.current?.abort();
      downloadAbort.current?.abort();
      uploadAbort.current?.abort();
    },
    [],
  );

  async function load(nextPage = page, nextMode = mode) {
    if (
      (nextMode === "list" &&
        !accessRef.current.read_operations.includes("F07-API-006")) ||
      (nextMode === "compare" &&
        !accessRef.current.read_operations.includes("F07-API-009"))
    )
      return;
    const expectedContext = contextRef.current;
    const expected = ++generation.current;
    readAbort.current?.abort();
    const controller = new AbortController();
    readAbort.current = controller;
    setBusy(true);
    setFeedback("");
    setLoadFailed(false);
    const query: QuoteQuery = {
      page: nextPage,
      per_page: PAGE_SIZE,
      sort_by: "id",
      sort_direction: "desc",
      ...(skuFilter ? { sku_id: skuFilter } : {}),
    };
    try {
      const result =
        nextMode === "compare"
          ? await procurementApi.compare(
              { ...query, sku_id: skuFilter },
              controller.signal,
            )
          : await procurementApi.list(query, controller.signal);
      if (
        expected !== generation.current ||
        expectedContext !== contextRef.current
      )
        return;
      if (nextMode === "compare")
        setComparisons(result.body.data as QuoteComparison[]);
      else setRows(result.body.data as Quote[]);
      setLastPage(result.body.pagination.last_page);
      setTotal(result.body.pagination.total);
      setPage(nextPage);
      setMode(nextMode);
    } catch (error) {
      if (
        expected !== generation.current ||
        expectedContext !== contextRef.current
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
      }
      if (
        expected === generation.current &&
        expectedContext === contextRef.current
      ) {
        setFeedback(
          failureSentence(
            error,
            t,
            "Could not load quotations.",
            "تعذر تحميل عروض الأسعار.",
          ),
        );
        setLoadFailed(true);
      }
    } finally {
      if (
        expected === generation.current &&
        expectedContext === contextRef.current
      )
        setBusy(false);
    }
  }

  useEffect(() => {
    if (canList) void load(1, "list");
    else if (canCompare) setMode("compare");
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [context]);

  async function lookupDetail() {
    if (!accessRef.current.read_operations.includes("F07-API-007") || !detailId)
      return;
    const expected = ++generation.current;
    const expectedContext = contextRef.current;
    setBusy(true);
    try {
      const result = await procurementApi.detail(detailId);
      if (
        expected === generation.current &&
        expectedContext === contextRef.current
      )
        setDetail(result.body.data);
    } catch (error) {
      if (
        expected !== generation.current ||
        expectedContext !== contextRef.current
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      if (
        expected === generation.current &&
        expectedContext === contextRef.current
      ) {
        setDetail(undefined);
        setFeedback(
          t(
            "Quotation could not be found or read.",
            "تعذر العثور على العرض أو قراءته.",
          ),
        );
      }
    } finally {
      if (
        expected === generation.current &&
        expectedContext === contextRef.current
      )
        setBusy(false);
    }
  }

  async function upload(type: "quote_terms" | "quote_quality") {
    if (
      !accessRef.current.write_operations.includes("F14-API-034") ||
      !accessRef.current.write_operations.includes("F07-API-008") ||
      !files[type] ||
      busy ||
      actionLock.current ||
      uploadStatus[type] === "done"
    )
      return;
    const owner = ++actionToken.current;
    actionKind.current = "upload";
    actionLock.current = true;
    const intent = uploadIntents.current[type] ?? {
      file: files[type]!,
      key: makeKey(),
      uncertain: false,
    };
    uploadIntents.current[type] = intent;
    const expectedContext = scopeRef.current;
    const stillOwnsAction = () =>
      actionToken.current === owner && expectedContext === scopeRef.current;
    const controller = new AbortController();
    uploadAbort.current?.abort();
    uploadAbort.current = controller;
    setUploadStatus((current) => ({ ...current, [type]: "pending" }));
    setFeedback("");
    try {
      const result = await procurementApi.stage(
        intent.file,
        type,
        intent.key,
        controller.signal,
      );
      if (!stillOwnsAction() || uploadIntents.current[type] !== intent) return;
      const receipt = result.body.data;
      if ("state" in receipt && receipt.state !== "staged") {
        setFeedback(
          t(
            "This upload receipt is no longer bindable. Select and upload the file again.",
            "إيصال الرفع لم يعد صالحًا للربط. اختر الملف وارفعه من جديد.",
          ),
        );
        uploadIntents.current[type] = undefined;
        setFiles((current) => ({ ...current, [type]: undefined }));
        setUploadStatus((current) => ({ ...current, [type]: "idle" }));
        const input = fileInputRefs.current[type];
        if (input) input.value = "";
        return;
      }
      if (type === "quote_terms") setTermsId(receipt.id);
      else setQualityId(receipt.id);
      setUploadStatus((current) => ({ ...current, [type]: "done" }));
      uploadIntents.current[type] = undefined;
    } catch (error) {
      if (!stillOwnsAction() || uploadIntents.current[type] !== intent) return;
      const uncertain = uncertainMutation(error);
      intent.uncertain = uncertain;
      setUploadStatus((current) => ({
        ...current,
        [type]: uncertain ? "pending" : "idle",
      }));
      if (!uncertain) uploadIntents.current[type] = undefined;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!stillOwnsAction()) return;
      }
      if (stillOwnsAction())
        setFeedback(
          uncertain
            ? t(
                "Upload result is unknown. Retry the same file to resolve its original receipt.",
                "نتيجة الرفع غير مؤكدة. أعد رفع الملف نفسه للتحقق من الإيصال الأصلي.",
              )
            : t("The file could not be staged.", "تعذر تجهيز الملف."),
        );
    } finally {
      if (actionToken.current === owner) {
        if (uploadAbort.current === controller) uploadAbort.current = undefined;
        actionKind.current = undefined;
        actionLock.current = false;
        setBusy(false);
      }
    }
  }

  function selectFile(type: "quote_terms" | "quote_quality", file?: File) {
    if (
      uploadStatus[type] === "pending" ||
      uploadIntents.current[type]?.uncertain ||
      busy
    )
      return;
    uploadIntents.current[type] = undefined;
    setFiles((current) => ({ ...current, [type]: file }));
    setUploadStatus((current) => ({ ...current, [type]: "idle" }));
    if (type === "quote_terms") setTermsId("");
    else setQualityId("");
  }

  async function download(id: string) {
    const hasDownloadGrant = () =>
      accessRef.current.read_operations.includes("F14-API-036") &&
      accessRef.current.read_operations.includes("F07-API-007");
    if (!hasDownloadGrant()) return;
    const expectedContext = contextRef.current;
    const expectedGeneration = generation.current;
    const controller = new AbortController();
    downloadAbort.current?.abort();
    downloadAbort.current = controller;
    try {
      const result = await procurementApi.download(id, controller.signal);
      if (
        expectedGeneration !== generation.current ||
        expectedContext !== contextRef.current ||
        !hasDownloadGrant()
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
        expectedGeneration !== generation.current ||
        expectedContext !== contextRef.current ||
        !hasDownloadGrant()
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (expectedContext !== contextRef.current || !hasDownloadGrant())
          return;
      }
      if (
        expectedGeneration === generation.current &&
        expectedContext === contextRef.current
      )
        setFeedback(
          t("Evidence could not be downloaded.", "تعذر تنزيل المستند."),
        );
    }
  }

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (
      !canCreate ||
      busy ||
      actionLock.current ||
      (uncertainQuote &&
        Boolean(
          quoteIntent.current?.body.terms_document_id ||
          quoteIntent.current?.body.quality_document_id,
        ) &&
        !accessRef.current.write_operations.includes("F14-API-034")) ||
      (files.quote_terms && !termsId) ||
      (files.quote_quality && !qualityId) ||
      uploadStatus.quote_terms === "pending" ||
      uploadStatus.quote_quality === "pending"
    )
      return;
    const owner = ++actionToken.current;
    actionKind.current = "quote";
    actionLock.current = true;
    const body = quoteIntent.current?.body ?? {
      distributor_id: draft.distributor_id,
      sku_id: draft.sku_id,
      unit_cost: draft.unit_cost,
      quote_date: draft.quote_date,
      ...(draft.valid_until ? { valid_until: draft.valid_until } : {}),
      ...(termsId ? { terms_document_id: termsId } : {}),
      ...(qualityId ? { quality_document_id: qualityId } : {}),
      pack_basis: draft.pack_basis,
    };
    const intent = quoteIntent.current ?? { body, key: makeKey() };
    quoteIntent.current = intent;
    const expectedContext = scopeRef.current;
    const stillOwnsAction = () =>
      actionToken.current === owner && expectedContext === scopeRef.current;
    setBusy(true);
    setFeedback("");
    try {
      await procurementApi.create(intent.body, intent.key);
      if (!stillOwnsAction() || quoteIntent.current !== intent) return;
      quoteIntent.current = undefined;
      setUncertainQuote(false);
      setDraft({
        distributor_id: "",
        sku_id: "",
        unit_cost: "",
        quote_date: "",
        valid_until: "",
        pack_basis: "",
      });
      setTermsId("");
      setQualityId("");
      setFiles({});
      setUploadStatus({});
      for (const input of Object.values(fileInputRefs.current)) {
        if (input) input.value = "";
      }
      setFeedback(t("Quotation recorded.", "تم تسجيل عرض السعر."));
      if (accessRef.current.read_operations.includes("F07-API-006"))
        await load(1, "list");
    } catch (error) {
      if (!stillOwnsAction() || quoteIntent.current !== intent) return;
      const uncertain = uncertainMutation(error);
      setUncertainQuote(uncertain);
      if (!uncertain) quoteIntent.current = undefined;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        quoteIntent.current = undefined;
        uploadIntents.current = {};
        setTermsId("");
        setQualityId("");
        setFiles({});
        setUploadStatus({});
        for (const input of Object.values(fileInputRefs.current)) {
          if (input) input.value = "";
        }
        setDraft({
          distributor_id: "",
          sku_id: "",
          unit_cost: "",
          quote_date: "",
          valid_until: "",
          pack_basis: "",
        });
        await onAuthorizationFailure?.();
      }
      if (stillOwnsAction())
        setFeedback(
          uncertain
            ? t(
                "The result is unknown. Retry the unchanged quotation to resolve its receipt.",
                "النتيجة غير مؤكدة. أعد الطلب نفسه للتحقق من الإيصال.",
              )
            : t(
                "Quotation was not recorded. Your draft remains available.",
                "لم يتم تسجيل العرض. بقيت المسودة متاحة.",
              ),
        );
    } finally {
      if (actionToken.current === owner) {
        actionKind.current = undefined;
        actionLock.current = false;
        setBusy(false);
      }
    }
  }

  if (!canList && !canDetail && !canCompare && !canCreate) return null;
  const visibleRows = mode === "compare" ? comparisons : rows;
  return (
    <section
      className="admin-card mt-6"
      aria-labelledby="quotes-title"
      dir={ar ? "rtl" : "ltr"}
    >
      <h2 id="quotes-title" className="text-xl font-semibold">
        {t("Distributor quotations", "عروض أسعار الموزعين")}
      </h2>
      <nav
        aria-label={t("Quotation navigation", "تنقل عروض الأسعار")}
        className="mt-3 flex gap-3"
      >
        {canList && (
          <button
            type="button"
            className="admin-button-secondary"
            onClick={() => void load(1, "list")}
          >
            {t("Quotation list", "قائمة العروض")}
          </button>
        )}
        {canCompare && (
          <button
            type="button"
            className="admin-button-secondary"
            disabled={!skuFilter}
            onClick={() => void load(1, "compare")}
          >
            {t("Compare facts", "مقارنة البيانات")}
          </button>
        )}
      </nav>
      {feedback && (
        <p role="status" className="admin-notice mt-3">
          {feedback}
        </p>
      )}
      {(canList || canCompare || canDetail) && (
        <div className="mt-4 flex flex-wrap items-end gap-3">
          {(canList || canCompare) && (
            <label className="admin-field">
              {t("Public SKU ID", "معرّف الصنف العام")}
              <input
                value={skuFilter}
                maxLength={26}
                onChange={(event) => setSkuFilter(event.target.value)}
              />
            </label>
          )}
          {canList && (
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => void load(1, "list")}
            >
              {t("Filter", "تصفية")}
            </button>
          )}
          {canDetail && (
            <>
              <label className="admin-field">
                {t("Quotation ID", "معرّف عرض السعر")}
                <input
                  inputMode="numeric"
                  value={detailId}
                  onChange={(event) => setDetailId(event.target.value)}
                />
              </label>
              <button
                type="button"
                className="admin-button-secondary"
                disabled={busy || !detailId}
                onClick={() => void lookupDetail()}
              >
                {t("Read detail", "عرض التفاصيل")}
              </button>
            </>
          )}
        </div>
      )}
      {busy && (
        <p role="status" className="mt-3">
          {t("Loading…", "جارٍ التحميل…")}
        </p>
      )}
      {visibleRows.length === 0 &&
        !busy &&
        !loadFailed &&
        (canList || canCompare) && (
          <p className="mt-3">
            {t("No quotations found.", "لا توجد عروض أسعار.")}
          </p>
        )}
      {visibleRows.length > 0 && (
        <div className="mt-4 overflow-x-auto">
          <table className="min-w-full text-start">
            <caption className="sr-only">
              {mode === "compare"
                ? t("Quotation comparison facts", "حقائق مقارنة عروض الأسعار")
                : t("Quotation list", "قائمة عروض الأسعار")}
            </caption>
            <thead>
              <tr>
                <th>{t("ID", "المعرّف")}</th>
                <th>{t("Distributor", "الموزع")}</th>
                <th>{t("SKU", "الصنف")}</th>
                <th>{t("Unit cost (EGP)", "تكلفة الوحدة (جنيه)")}</th>
                <th>{t("Quote date", "تاريخ العرض")}</th>
                <th>{t("Pack basis", "أساس العبوة")}</th>
                {mode === "compare" && (
                  <th>{t("Comparison status", "حالة المقارنة")}</th>
                )}
                {canDownload && <th>{t("Evidence", "المستندات")}</th>}
              </tr>
            </thead>
            <tbody>
              {visibleRows.map((row) => (
                <tr key={row.id}>
                  <td>{row.id}</td>
                  <td>{row.distributor_id}</td>
                  <td>{row.sku_id}</td>
                  <td>{row.unit_cost}</td>
                  <td>
                    {formatMoment(row.quote_date, ar, { dateOnly: true })}
                  </td>
                  <td>{row.pack_basis}</td>
                  {mode === "compare" && (
                    <td>
                      {(row as QuoteComparison).comparison_status === "unknown"
                        ? t(
                            "Unknown — criteria not approved",
                            "غير معروف — معايير المقارنة غير معتمدة",
                          )
                        : t("Review required", "يتطلب المراجعة")}
                    </td>
                  )}
                  {canDownload && (
                    <td>
                      <div className="flex flex-wrap gap-2">
                        {row.terms_document_id && (
                          <button
                            className="admin-button-secondary"
                            type="button"
                            disabled={busy}
                            onClick={() =>
                              void download(row.terms_document_id!)
                            }
                          >
                            {t("Download terms", "تنزيل الشروط")}
                          </button>
                        )}
                        {row.quality_document_id && (
                          <button
                            className="admin-button-secondary"
                            type="button"
                            disabled={busy}
                            onClick={() =>
                              void download(row.quality_document_id!)
                            }
                          >
                            {t(
                              "Download quality evidence",
                              "تنزيل دليل الجودة",
                            )}
                          </button>
                        )}
                      </div>
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
          <div
            className="mt-3 flex items-center gap-3"
            aria-label={t("Quotation pagination", "صفحات عروض الأسعار")}
          >
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || page <= 1}
              onClick={() => void load(page - 1)}
            >
              {t("Previous", "السابق")}
            </button>
            <span>
              {t(
                `Page ${page} of ${lastPage} · ${total} quotations`,
                `الصفحة ${page} من ${lastPage} · ${total} عرض`,
              )}
            </span>
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || page >= lastPage}
              onClick={() => void load(page + 1)}
            >
              {t("Next", "التالي")}
            </button>
          </div>
        </div>
      )}
      {detail && canDetail && (
        <dl className="mt-4">
          <dt>{t("Quotation detail", "تفاصيل العرض")}</dt>
          <dd>
            {t("Distributor", "الموزع")}: {detail.distributor_id} ·{" "}
            {t("SKU", "الصنف")}: {detail.sku_id}
            <br />
            {t("Unit cost", "تكلفة الوحدة")}: {detail.unit_cost} EGP ·{" "}
            {t("Quote date", "تاريخ العرض")}:{" "}
            {formatMoment(detail.quote_date, ar, { dateOnly: true })}
            <br />
            {t("Valid until", "صالح حتى")}:{" "}
            {formatMoment(detail.valid_until, ar, { dateOnly: true }) ??
              t("Unknown", "غير معروف")}{" "}
            · {t("Pack basis", "أساس العبوة")}: {detail.pack_basis}
          </dd>
          {canDownload && detail.terms_document_id && (
            <dd>
              <button
                type="button"
                className="admin-button-secondary"
                disabled={busy}
                onClick={() => void download(detail.terms_document_id!)}
              >
                {t("Download terms", "تنزيل الشروط")}
              </button>
            </dd>
          )}
          {canDownload && detail.quality_document_id && (
            <dd>
              <button
                type="button"
                className="admin-button-secondary"
                disabled={busy}
                onClick={() => void download(detail.quality_document_id!)}
              >
                {t("Download quality evidence", "تنزيل دليل الجودة")}
              </button>
            </dd>
          )}
        </dl>
      )}
      {canCreate && (
        <form
          className="mt-6 grid gap-3"
          onSubmit={(event) => void submit(event)}
        >
          <h3 className="text-lg font-semibold">
            {t(
              "Record supplied quotation facts",
              "تسجيل بيانات عرض السعر المقدمة",
            )}
          </h3>
          <label className="admin-field">
            {t("Distributor ID", "معرّف الموزع")}
            <input
              required
              inputMode="numeric"
              readOnly={uncertainQuote}
              value={draft.distributor_id}
              onChange={(event) =>
                setDraft({ ...draft, distributor_id: event.target.value })
              }
            />
          </label>
          <label className="admin-field">
            {t("Public SKU ID", "معرّف الصنف العام")}
            <input
              required
              maxLength={26}
              readOnly={uncertainQuote}
              value={draft.sku_id}
              onChange={(event) =>
                setDraft({ ...draft, sku_id: event.target.value })
              }
            />
          </label>
          <label className="admin-field">
            {t(
              "Unit cost in EGP (six decimals)",
              "تكلفة الوحدة بالجنيه (ست منازل عشرية)",
            )}
            <input
              required
              inputMode="decimal"
              readOnly={uncertainQuote}
              pattern="(?:0|[1-9][0-9]{0,11})\.[0-9]{6}"
              value={draft.unit_cost}
              onChange={(event) =>
                setDraft({ ...draft, unit_cost: event.target.value })
              }
            />
          </label>
          <label className="admin-field">
            {t("Quote date", "تاريخ العرض")}
            <input
              required
              type="date"
              readOnly={uncertainQuote}
              value={draft.quote_date}
              onChange={(event) =>
                setDraft({ ...draft, quote_date: event.target.value })
              }
            />
          </label>
          <label className="admin-field">
            {t(
              "Validity end date (optional)",
              "تاريخ انتهاء الصلاحية (اختياري)",
            )}
            <input
              type="date"
              readOnly={uncertainQuote}
              value={draft.valid_until}
              onChange={(event) =>
                setDraft({ ...draft, valid_until: event.target.value })
              }
            />
          </label>
          <label className="admin-field">
            {t("Supplied pack basis", "أساس العبوة المقدم")}
            <input
              required
              maxLength={180}
              readOnly={uncertainQuote}
              value={draft.pack_basis}
              onChange={(event) =>
                setDraft({ ...draft, pack_basis: event.target.value })
              }
            />
          </label>
          {canUpload &&
            (["quote_terms", "quote_quality"] as const).map((type) => (
              <div key={type} className="grid gap-2">
                <label className="admin-field">
                  {type === "quote_terms"
                    ? t("Quote terms document", "مستند شروط العرض")
                    : t("Quote quality evidence", "دليل جودة العرض")}
                  <input
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    disabled={
                      uploadStatus[type] === "pending" ||
                      Boolean(uploadIntents.current[type]?.uncertain) ||
                      uncertainQuote
                    }
                    ref={(element) => {
                      fileInputRefs.current[type] = element;
                    }}
                    onChange={(event) =>
                      selectFile(type, event.currentTarget.files?.[0])
                    }
                  />
                </label>
                <button
                  className="admin-button-secondary"
                  type="button"
                  disabled={
                    !files[type] ||
                    uploadStatus[type] === "done" ||
                    (uploadStatus[type] === "pending" &&
                      !uploadIntents.current[type]?.uncertain) ||
                    uncertainQuote
                  }
                  onClick={() => void upload(type)}
                >
                  {uploadStatus[type] === "pending"
                    ? t("Resolve original upload", "التحقق من الرفع الأصلي")
                    : uploadStatus[type] === "done"
                      ? t("Evidence staged", "تم تجهيز المستند")
                      : t("Upload typed evidence", "رفع مستند مصنف")}
                </button>
                {(type === "quote_terms" ? termsId : qualityId) && (
                  <p role="status">
                    {t("Staged evidence reference", "مرجع المستند المجهز")}:{" "}
                    {type === "quote_terms" ? termsId : qualityId}
                  </p>
                )}
              </div>
            ))}
          <button
            className="admin-button"
            disabled={
              busy ||
              actionLock.current ||
              (uncertainQuote &&
                Boolean(
                  quoteIntent.current?.body.terms_document_id ||
                  quoteIntent.current?.body.quality_document_id,
                ) &&
                !canUpload) ||
              Boolean(files.quote_terms && !termsId) ||
              Boolean(files.quote_quality && !qualityId) ||
              uploadStatus.quote_terms === "pending" ||
              uploadStatus.quote_quality === "pending"
            }
          >
            {uncertainQuote
              ? t("Retry original quotation", "إعادة الطلب الأصلي")
              : t("Record quotation", "تسجيل العرض")}
          </button>
        </form>
      )}
    </section>
  );
}
