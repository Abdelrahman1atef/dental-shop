import { useEffect, useMemo, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import {
  purchaseOrderApi,
  type PurchaseOrder,
  type PurchaseOrderApproval,
} from "./purchaseOrderApi";

type Access = {
  read_operations: string[];
  write_operations: string[];
  procurement_evidence_types?: Record<string, string[]>;
};
const key = () => crypto.randomUUID();
const emptyLine = {
  sku_id: "",
  ordered_qty: "1",
  unit_cost: "0.000000",
  source_document_id: "",
};

export function PurchaseOrderPanel({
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
  const canList = access.read_operations.includes("F07-API-010");
  const canDetail = access.read_operations.includes("F07-API-011");
  const canCreate = access.write_operations.includes("F07-API-012");
  const canEdit = access.write_operations.includes("F07-API-013");
  const canSubmit = access.write_operations.includes("F07-API-014");
  const canApprove = access.write_operations.includes("F07-API-015");
  const canReject = access.write_operations.includes("F07-API-016");
  const canCommit = access.write_operations.includes("F07-API-017");
  const canApprovalList = access.read_operations.includes("F14-API-016");
  const canApprovalDetail = access.read_operations.includes("F14-API-017");
  const canSourceProof = (
    access.procurement_evidence_types?.["F14-API-034"] ?? []
  ).includes("po_line_source");
  const canOwnerProof = (
    access.procurement_evidence_types?.["F14-API-034"] ?? []
  ).includes("po_owner_decision");
  const canCommitProof = (
    access.procurement_evidence_types?.["F14-API-034"] ?? []
  ).includes("po_commitment");
  const canSourceProofRead =
    access.read_operations.includes("F14-API-036") &&
    (access.procurement_evidence_types?.["F14-API-036"] ?? []).includes(
      "po_line_source",
    );
  const canCommitProofRead =
    access.read_operations.includes("F14-API-036") &&
    (access.procurement_evidence_types?.["F14-API-036"] ?? []).includes(
      "po_commitment",
    );
  const canOwnerProofRead =
    access.read_operations.includes("F14-API-036") &&
    (access.procurement_evidence_types?.["F14-API-036"] ?? []).includes(
      "po_owner_decision",
    );
  const accessRef = useRef(access);
  accessRef.current = access;
  const accessKey = useMemo(
    () =>
      JSON.stringify({
        read: access.read_operations,
        write: access.write_operations,
        evidence: access.procurement_evidence_types ?? {},
      }),
    [access],
  );
  const [rows, setRows] = useState<PurchaseOrder[]>([]);
  const [selected, setSelected] = useState<PurchaseOrder>();
  const [approvals, setApprovals] = useState<PurchaseOrderApproval[]>([]);
  const [etag, setEtag] = useState("");
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const [orderId, setOrderId] = useState("");
  const [distributorId, setDistributorId] = useState("");
  const [line, setLine] = useState(emptyLine);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [sourceFile, setSourceFile] = useState<File>();
  const [decisionFile, setDecisionFile] = useState<File>();
  const [commitFile, setCommitFile] = useState<File>();
  const [editMode, setEditMode] = useState(false);
  const [editDistributor, setEditDistributor] = useState("");
  const [editItems, setEditItems] = useState<
    Array<{
      sku_id: string;
      ordered_qty: string;
      unit_cost: string;
      distributor_quote_id: string;
      source_document_id: string;
    }>
  >([]);
  const [committedAt, setCommittedAt] = useState("");
  const scopeRef = useRef(scope);
  const generation = useRef(0);
  const abort = useRef<AbortController | undefined>(undefined);
  const actionToken = useRef(0);
  const stageKeys = useRef(new WeakMap<File, Map<string, string>>());
  const actionKeys = useRef(new Map<string, string>());
  const sourceFileInput = useRef<HTMLInputElement>(null);
  const decisionFileInput = useRef<HTMLInputElement>(null);
  const commitFileInput = useRef<HTMLInputElement>(null);

  useEffect(
    () => () => {
      abort.current?.abort();
      generation.current++;
      stageKeys.current = new WeakMap();
      actionKeys.current.clear();
    },
    [],
  );
  useEffect(() => {
    const changed = scopeRef.current !== scope;
    scopeRef.current = scope;
    generation.current++;
    actionToken.current++;
    abort.current?.abort();
    if (changed) {
      setRows([]);
      setSelected(undefined);
      setApprovals([]);
      setEtag("");
      setLine(emptyLine);
      setEditItems([]);
      setEditMode(false);
      setSourceFile(undefined);
      setDecisionFile(undefined);
      setCommitFile(undefined);
      setFeedback("");
      if (sourceFileInput.current) sourceFileInput.current.value = "";
      if (decisionFileInput.current) decisionFileInput.current.value = "";
      if (commitFileInput.current) commitFileInput.current.value = "";
    }
    if (!canDetail) {
      setSelected(undefined);
      setEtag("");
      setEditMode(false);
    }
    if (!canEdit) setEditMode(false);
    if (!canCreate) {
      setDistributorId("");
      setLine(emptyLine);
      setSourceFile(undefined);
    }
    if (!canOwnerProof) setDecisionFile(undefined);
    if (!canCommitProof) setCommitFile(undefined);
    if (!canApprovalList) setApprovals([]);
    setBusy(false);
    if (canList) void load(1);
    else setRows([]);
    // capability set changes refresh scope-protected data; no permission is inferred from role labels.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [scope, accessKey]);

  async function load(next = page) {
    if (!canList) return;
    const current = ++generation.current;
    abort.current?.abort();
    const controller = new AbortController();
    abort.current = controller;
    try {
      const result = await purchaseOrderApi.list(
        { page: next, per_page: 20, sort_by: "id" },
        controller.signal,
      );
      if (current !== generation.current || scopeRef.current !== scope) return;
      setRows(result.body.data);
      setPage(result.body.pagination.current_page);
      setLastPage(result.body.pagination.last_page);
      setFeedback("");
    } catch (error) {
      if (current === generation.current && !controller.signal.aborted) {
        if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
          await onAuthorizationFailure?.();
        setFeedback(
          t("Could not load purchase orders.", "تعذر تحميل أوامر الشراء."),
        );
      }
    }
  }
  async function readDetail(id = orderId) {
    if (!canDetail || !id) return;
    const current = ++generation.current;
    try {
      const result = await purchaseOrderApi.detail(id);
      if (
        current !== generation.current ||
        scopeRef.current !== scope ||
        !accessRef.current.read_operations.includes("F07-API-011")
      )
        return;
      setSelected(result.body.data);
      setEtag(result.etag ?? "");
      setEditDistributor(result.body.data.distributor_id);
      setEditItems(
        result.body.data.items.map((item) => ({
          sku_id: item.sku_id,
          ordered_qty: String(item.ordered_qty),
          unit_cost: item.unit_cost,
          distributor_quote_id: item.distributor_quote_id ?? "",
          source_document_id: item.source_document_id ?? "",
        })),
      );
      setEditMode(false);
      setFeedback("");
      if (accessRef.current.read_operations.includes("F14-API-016")) {
        const history = await purchaseOrderApi.approvals(id);
        if (
          current === generation.current &&
          scopeRef.current === scope &&
          accessRef.current.read_operations.includes("F14-API-016")
        )
          setApprovals(history.body.data);
      } else setApprovals([]);
    } catch (error) {
      if (current === generation.current) {
        if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
          await onAuthorizationFailure?.();
        setFeedback(t("Could not read this order.", "تعذر عرض هذا الأمر."));
      }
    }
  }
  async function stage(
    file: File,
    type: "po_line_source" | "po_owner_decision" | "po_commitment",
  ) {
    const intents = stageKeys.current.get(file) ?? new Map<string, string>();
    stageKeys.current.set(file, intents);
    const requestKey = intents.get(type) ?? key();
    intents.set(type, requestKey);
    try {
      const result = await purchaseOrderApi.stage(file, type, requestKey);
      if (scopeRef.current !== scope) return undefined;
      if (
        "staging_handle" in result.body.data &&
        result.body.data.staging_handle
      )
        return result.body.data.id;
      if ("state" in result.body.data && result.body.data.state === "staged")
        return result.body.data.id;
      setFeedback(
        t(
          "The evidence receipt is already consumed or expired. Select a new file for a new operation.",
          "إيصال الدليل مستهلك أو منتهي. اختر ملفاً جديداً لعملية جديدة.",
        ),
      );
      return undefined;
    } catch (error) {
      if (scopeRef.current !== scope) return undefined;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      setFeedback(
        t(
          "Evidence could not be staged. Keep this file selected to retry the same request.",
          "تعذر تجهيز الدليل. أبقِ الملف نفسه لإعادة الطلب.",
        ),
      );
      return undefined;
    }
  }
  async function create() {
    if (!canCreate || busy) return;
    const owner = ++actionToken.current;
    const startScope = scope;
    setBusy(true);
    try {
      let sourceId = line.source_document_id || undefined;
      if (sourceFile && canSourceProof)
        sourceId = await stage(sourceFile, "po_line_source");
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-012")
      )
        return;
      if (
        sourceFile &&
        !(
          accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
        ).includes("po_line_source")
      )
        return;
      if (sourceFile && !sourceId) return;
      const body = {
        distributor_id: distributorId,
        items: [
          {
            sku_id: line.sku_id,
            ordered_qty: Number(line.ordered_qty),
            unit_cost: line.unit_cost,
            ...(sourceId ? { source_document_id: sourceId } : {}),
          },
        ],
      };
      const keyScope = `create:${scope}:${JSON.stringify(body)}`;
      const requestKey = actionKeys.current.get(keyScope) ?? key();
      actionKeys.current.set(keyScope, requestKey);
      const result = await purchaseOrderApi.create(body, requestKey);
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-012")
      )
        return;
      actionKeys.current.delete(keyScope);
      setSelected(result.body.data);
      setOrderId(result.body.data.id);
      setFeedback(
        t("Draft purchase order created.", "تم إنشاء مسودة أمر الشراء."),
      );
      setDistributorId("");
      setLine(emptyLine);
      if (sourceFile) stageKeys.current.delete(sourceFile);
      setSourceFile(undefined);
      if (sourceFileInput.current) sourceFileInput.current.value = "";
      if (accessRef.current.read_operations.includes("F07-API-010"))
        await load(1);
    } catch (error) {
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-012")
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      setFeedback(
        t(
          "The draft was not confirmed. Keep the request unchanged if its outcome is uncertain.",
          "لم يتأكد إنشاء المسودة. أبقِ الطلب كما هو إذا كانت نتيجته غير محسومة.",
        ),
      );
    } finally {
      if (actionToken.current === owner && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function command(action: "submit" | "approve" | "reject" | "commit") {
    if (!selected || !etag || busy) return;
    const owner = ++actionToken.current;
    const startScope = scope;
    setBusy(true);
    try {
      let body: unknown = {};
      if (action === "approve" || action === "reject") {
        let evidence_id: string | undefined;
        if (decisionFile && canOwnerProof)
          evidence_id = await stage(decisionFile, "po_owner_decision");
        if (scopeRef.current !== scope) return;
        if (
          decisionFile &&
          (!evidence_id ||
            !(
              accessRef.current.procurement_evidence_types?.["F14-API-034"] ??
              []
            ).includes("po_owner_decision"))
        )
          return;
        body = evidence_id ? { evidence_id } : {};
      }
      if (action === "commit") {
        let evidence_id: string | undefined;
        if (commitFile && canCommitProof)
          evidence_id = await stage(commitFile, "po_commitment");
        if (scopeRef.current !== scope) return;
        if (
          !evidence_id ||
          !committedAt ||
          !(
            accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
          ).includes("po_commitment")
        )
          return;
        body = { evidence_id, committed_at: `${committedAt}:00Z` };
      }
      const keyScope = `${scope}:${selected.id}:${action}:${etag}:${JSON.stringify(body)}`;
      const requestKey = actionKeys.current.get(keyScope) ?? key();
      actionKeys.current.set(keyScope, requestKey);
      const grant = `F07-API-${action === "submit" ? "014" : action === "approve" ? "015" : action === "reject" ? "016" : "017"}`;
      const result = await purchaseOrderApi.command(
        selected.id,
        action,
        etag,
        requestKey,
        body,
      );
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes(grant)
      )
        return;
      actionKeys.current.delete(keyScope);
      setSelected(result.body.data);
      setEtag(result.etag ?? "");
      setDecisionFile(undefined);
      setCommitFile(undefined);
      if (decisionFile) stageKeys.current.delete(decisionFile);
      if (commitFile) stageKeys.current.delete(commitFile);
      if (decisionFileInput.current) decisionFileInput.current.value = "";
      if (commitFileInput.current) commitFileInput.current.value = "";
      setFeedback(t("Purchase order updated.", "تم تحديث أمر الشراء."));
      if (accessRef.current.read_operations.includes("F07-API-010"))
        await load(page);
    } catch (error) {
      if (scopeRef.current !== startScope) return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      setFeedback(
        t(
          "The action did not complete. Refresh the current order before retrying.",
          "لم تكتمل العملية. حدّث الأمر قبل إعادة المحاولة.",
        ),
      );
      if (accessRef.current.read_operations.includes("F07-API-011"))
        await readDetail(selected.id);
    } finally {
      if (actionToken.current === owner && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function saveDraft() {
    if (!selected || !etag || !canEdit || busy) return;
    const owner = ++actionToken.current;
    const startScope = scope;
    setBusy(true);
    try {
      const result = await purchaseOrderApi.patch(selected.id, etag, {
        distributor_id: editDistributor,
        items: editItems.map((item) => ({
          sku_id: item.sku_id,
          ordered_qty: Number(item.ordered_qty),
          unit_cost: item.unit_cost,
          distributor_quote_id: item.distributor_quote_id || null,
          source_document_id: item.source_document_id || null,
        })),
      });
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-013")
      )
        return;
      setSelected(result.body.data);
      setEtag(result.etag ?? "");
      setEditMode(false);
      setFeedback(t("Draft changes saved.", "تم حفظ تغييرات المسودة."));
    } catch (error) {
      if (scopeRef.current !== startScope) return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      setFeedback(
        t(
          "The update may have reached the server. Current data was refreshed; review your preserved draft before saving again.",
          "قد يكون التحديث وصل إلى الخادم. حُدثت البيانات الحالية؛ راجع مسودتك المحفوظة قبل الحفظ مرة أخرى.",
        ),
      );
      if (
        scopeRef.current === startScope &&
        accessRef.current.read_operations.includes("F07-API-011")
      ) {
        try {
          const current = await purchaseOrderApi.detail(selected.id);
          if (
            scopeRef.current === startScope &&
            accessRef.current.read_operations.includes("F07-API-011")
          ) {
            setSelected(current.body.data);
            setEtag(current.etag ?? "");
            setEditMode(true);
          }
        } catch (refreshError) {
          if (
            refreshError instanceof ApiError &&
            [401, 403].includes(refreshError.status ?? 0)
          )
            await onAuthorizationFailure?.();
        }
      }
    } finally {
      if (actionToken.current === owner && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function downloadEvidence(
    evidenceId: string,
    type: "po_line_source" | "po_owner_decision" | "po_commitment",
  ) {
    const allowed = () =>
      accessRef.current.read_operations.includes("F07-API-011") &&
      accessRef.current.read_operations.includes("F14-API-036") &&
      (
        accessRef.current.procurement_evidence_types?.["F14-API-036"] ?? []
      ).includes(type);
    if (!allowed()) return;
    const expectedScope = scopeRef.current;
    const expectedGeneration = generation.current;
    try {
      const result = await purchaseOrderApi.download(evidenceId);
      if (
        expectedScope !== scopeRef.current ||
        expectedGeneration !== generation.current ||
        !allowed()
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
        expectedGeneration !== generation.current ||
        !allowed()
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      if (expectedScope === scopeRef.current && allowed())
        setFeedback(
          t("Evidence could not be downloaded.", "تعذر تنزيل الدليل."),
        );
    }
  }
  async function readApprovalEvidence(approvalId: string) {
    if (
      !canApprovalDetail ||
      !canDetail ||
      !accessRef.current.read_operations.includes("F14-API-017") ||
      !accessRef.current.read_operations.includes("F07-API-011")
    )
      return;
    const expectedScope = scopeRef.current;
    const expectedGeneration = generation.current;
    try {
      const result = await purchaseOrderApi.approvalDetail(approvalId);
      if (
        expectedScope !== scopeRef.current ||
        expectedGeneration !== generation.current ||
        !accessRef.current.read_operations.includes("F14-API-017") ||
        !accessRef.current.read_operations.includes("F07-API-011")
      )
        return;
      const evidenceId = result.body.data.evidence_id;
      if (evidenceId && canOwnerProofRead)
        await downloadEvidence(evidenceId, "po_owner_decision");
    } catch (error) {
      if (
        expectedScope !== scopeRef.current ||
        expectedGeneration !== generation.current
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      if (expectedScope === scopeRef.current)
        setFeedback(
          t(
            "Approval detail could not be read.",
            "تعذرت قراءة تفاصيل الموافقة.",
          ),
        );
    }
  }
  if (!canList && !canDetail && !canCreate) return null;
  return (
    <section
      className="admin-card mt-6"
      aria-labelledby="purchase-orders-title"
      dir={ar ? "rtl" : "ltr"}
    >
      <h2 id="purchase-orders-title" className="text-xl font-semibold">
        {t("Purchase orders", "أوامر الشراء")}
      </h2>
      {feedback && (
        <p role="status" className="admin-notice mt-3">
          {feedback}
        </p>
      )}
      {canCreate && (
        <form
          className="mt-4 grid gap-3 md:grid-cols-2"
          onSubmit={(event) => {
            event.preventDefault();
            void create();
          }}
        >
          <label className="admin-field">
            {t("Distributor ID", "معرّف الموزع")}
            <input
              inputMode="numeric"
              value={distributorId}
              onChange={(e) => setDistributorId(e.target.value)}
              required
            />
          </label>
          <label className="admin-field">
            {t("Public SKU ID", "معرّف الصنف العام")}
            <input
              value={line.sku_id}
              onChange={(e) => setLine({ ...line, sku_id: e.target.value })}
              required
            />
          </label>
          <label className="admin-field">
            {t("Quantity", "الكمية")}
            <input
              type="number"
              min="1"
              value={line.ordered_qty}
              onChange={(e) =>
                setLine({ ...line, ordered_qty: e.target.value })
              }
              required
            />
          </label>
          <label className="admin-field">
            {t("Unit cost (EGP)", "تكلفة الوحدة (جنيه)")}
            <input
              inputMode="decimal"
              value={line.unit_cost}
              onChange={(e) => setLine({ ...line, unit_cost: e.target.value })}
              pattern="(0|[1-9][0-9]{0,11})\.[0-9]{6}"
              required
            />
          </label>
          {canSourceProof && (
            <label className="admin-field">
              {t(
                "Direct source proof (optional)",
                "إثبات المصدر المباشر (اختياري)",
              )}
              <input
                ref={sourceFileInput}
                type="file"
                accept="application/pdf,image/jpeg,image/png"
                onChange={(e) => setSourceFile(e.target.files?.[0])}
              />
            </label>
          )}
          <button className="admin-button-primary" disabled={busy}>
            {t("Create draft", "إنشاء مسودة")}
          </button>
        </form>
      )}
      {canDetail && (
        <div className="mt-4 flex flex-wrap items-end gap-3">
          <label className="admin-field">
            {t("PO ID", "معرّف أمر الشراء")}
            <input
              inputMode="numeric"
              value={orderId}
              onChange={(e) => setOrderId(e.target.value)}
            />
          </label>
          <button
            className="admin-button-secondary"
            disabled={busy || !orderId}
            onClick={() => void readDetail()}
          >
            {t("Open", "فتح")}
          </button>
        </div>
      )}
      {canList && (
        <>
          <ul className="mt-4 space-y-2">
            {rows.map((row) => (
              <li key={row.id}>
                {canDetail ? (
                  <button
                    className="admin-button-secondary"
                    onClick={() => void readDetail(row.id)}
                  >
                    {row.po_number} — {t(row.status, row.status)}
                  </button>
                ) : (
                  <span>
                    {row.po_number} — {t(row.status, row.status)}
                  </span>
                )}
              </li>
            ))}
          </ul>
          <div className="mt-3 flex gap-2">
            <button
              className="admin-button-secondary"
              disabled={busy || page <= 1}
              onClick={() => void load(page - 1)}
            >
              {t("Previous", "السابق")}
            </button>
            <span>
              {page} / {lastPage}
            </span>
            <button
              className="admin-button-secondary"
              disabled={busy || page >= lastPage}
              onClick={() => void load(page + 1)}
            >
              {t("Next", "التالي")}
            </button>
          </div>
        </>
      )}
      {selected && (
        <section
          className="mt-5 border-t pt-4"
          aria-label={t("Purchase order detail", "تفاصيل أمر الشراء")}
        >
          <h3 className="font-semibold">
            {selected.po_number} — {t(selected.status, selected.status)}
          </h3>
          <ul>
            {selected.items.map((item) => (
              <li key={item.id}>
                {item.sku_id} · {item.ordered_qty} · {item.unit_cost} EGP
              </li>
            ))}
          </ul>
          {canEdit && selected.status === "draft" && !editMode && (
            <button
              className="admin-button-secondary"
              disabled={busy}
              onClick={() => setEditMode(true)}
            >
              {t("Edit draft", "تحرير المسودة")}
            </button>
          )}
          {canEdit && editMode && selected.status === "draft" && (
            <div className="mt-3 grid gap-3">
              {editItems.map((item, index) => (
                <fieldset
                  className="grid gap-2 md:grid-cols-3"
                  key={`${selected.id}-${item.sku_id}`}
                >
                  <label className="admin-field">
                    {t("Public SKU ID", "معرّف الصنف العام")}
                    <input
                      value={item.sku_id}
                      onChange={(e) =>
                        setEditItems(
                          editItems.map((x, i) =>
                            i === index ? { ...x, sku_id: e.target.value } : x,
                          ),
                        )
                      }
                    />
                  </label>
                  <label className="admin-field">
                    {t("Quantity", "الكمية")}
                    <input
                      type="number"
                      min="1"
                      value={item.ordered_qty}
                      onChange={(e) =>
                        setEditItems(
                          editItems.map((x, i) =>
                            i === index
                              ? { ...x, ordered_qty: e.target.value }
                              : x,
                          ),
                        )
                      }
                    />
                  </label>
                  <label className="admin-field">
                    {t("Unit cost EGP", "تكلفة الوحدة جنيه")}
                    <input
                      value={item.unit_cost}
                      onChange={(e) =>
                        setEditItems(
                          editItems.map((x, i) =>
                            i === index
                              ? { ...x, unit_cost: e.target.value }
                              : x,
                          ),
                        )
                      }
                    />
                  </label>
                  <label className="admin-field">
                    {t("Quote ID (optional)", "معرّف العرض اختياري")}
                    <input
                      value={item.distributor_quote_id}
                      onChange={(e) =>
                        setEditItems(
                          editItems.map((x, i) =>
                            i === index
                              ? { ...x, distributor_quote_id: e.target.value }
                              : x,
                          ),
                        )
                      }
                    />
                  </label>
                  <label className="admin-field">
                    {t(
                      "Source evidence ID (optional)",
                      "معرّف دليل المصدر اختياري",
                    )}
                    <input
                      value={item.source_document_id}
                      onChange={(e) =>
                        setEditItems(
                          editItems.map((x, i) =>
                            i === index
                              ? { ...x, source_document_id: e.target.value }
                              : x,
                          ),
                        )
                      }
                    />
                  </label>
                </fieldset>
              ))}
              <label className="admin-field">
                {t("Distributor ID", "معرّف الموزع")}
                <input
                  value={editDistributor}
                  onChange={(e) => setEditDistributor(e.target.value)}
                />
              </label>
              <button
                className="admin-button-primary"
                disabled={busy || editItems.length === 0}
                onClick={() => void saveDraft()}
              >
                {t("Save draft", "حفظ المسودة")}
              </button>
              <button
                className="admin-button-secondary"
                disabled={busy}
                onClick={() => setEditMode(false)}
              >
                {t("Cancel", "إلغاء")}
              </button>
            </div>
          )}
          {canSubmit && selected.status === "draft" && (
            <button
              className="admin-button-primary"
              disabled={busy}
              onClick={() => void command("submit")}
            >
              {t("Submit for owner decision", "إرسال لقرار المالك")}
            </button>
          )}
          {(canApprove || canReject) && selected.status === "submitted" && (
            <>
              {canOwnerProof && (
                <label className="admin-field">
                  {t(
                    "Owner decision evidence (optional)",
                    "دليل قرار المالك (اختياري)",
                  )}
                  <input
                    ref={decisionFileInput}
                    type="file"
                    accept="application/pdf,image/jpeg,image/png"
                    onChange={(e) => setDecisionFile(e.target.files?.[0])}
                  />
                </label>
              )}
              {canApprove && (
                <button
                  className="admin-button-primary"
                  disabled={busy}
                  onClick={() => void command("approve")}
                >
                  {t("Approve", "موافقة")}
                </button>
              )}
              {canReject && (
                <button
                  className="admin-button-secondary"
                  disabled={busy}
                  onClick={() => void command("reject")}
                >
                  {t("Reject to draft", "رفض وإعادة للمسودة")}
                </button>
              )}
            </>
          )}
          {canCommit && selected.status === "approved" && canCommitProof && (
            <>
              <label className="admin-field">
                {t("Commitment time (UTC)", "وقت الالتزام (UTC)")}
                <input
                  type="datetime-local"
                  value={committedAt}
                  onChange={(e) => setCommittedAt(e.target.value)}
                />
              </label>
              <label className="admin-field">
                {t("Commitment evidence", "دليل الالتزام")}
                <input
                  ref={commitFileInput}
                  type="file"
                  accept="application/pdf,image/jpeg,image/png"
                  onChange={(e) => setCommitFile(e.target.files?.[0])}
                />
              </label>
              <button
                className="admin-button-primary"
                disabled={busy || !commitFile || !committedAt}
                onClick={() => void command("commit")}
              >
                {t(
                  "Record off-platform commitment",
                  "تسجيل الالتزام خارج المنصة",
                )}
              </button>
            </>
          )}
          {!canEdit && selected.status === "draft" && (
            <p>
              {t(
                "Draft is read-only for this session.",
                "المسودة للعرض فقط في هذه الجلسة.",
              )}
            </p>
          )}
          {selected.owner_approval_id && (
            <p>
              {t("Owner approval reference", "مرجع موافقة المالك")}:{" "}
              {selected.owner_approval_id}
            </p>
          )}
          {selected.commitment_evidence_id && canCommitProofRead && (
            <button
              className="admin-button-secondary"
              disabled={busy}
              onClick={() =>
                void downloadEvidence(
                  selected.commitment_evidence_id!,
                  "po_commitment",
                )
              }
            >
              {t("Download commitment evidence", "تنزيل دليل الالتزام")}
            </button>
          )}
          {canSourceProofRead &&
            selected.items
              .filter((item) => item.source_document_id)
              .map((item) => (
                <button
                  key={item.id}
                  className="admin-button-secondary"
                  disabled={busy}
                  onClick={() =>
                    void downloadEvidence(
                      item.source_document_id!,
                      "po_line_source",
                    )
                  }
                >
                  {t("Download source evidence", "تنزيل دليل المصدر")}
                </button>
              ))}
          {canApprovalList && approvals.length > 0 && (
            <section aria-label={t("Approval history", "سجل الموافقات")}>
              <h4>{t("Approval history", "سجل الموافقات")}</h4>
              <ul>
                {approvals.map((approval) => (
                  <li key={approval.id}>
                    {t(approval.decision, approval.decision)} ·{" "}
                    {approval.decided_at}
                    {approval.reason ? ` · ${approval.reason}` : ""}
                    {canApprovalDetail && canOwnerProofRead && (
                      <button
                        className="admin-button-secondary ms-2"
                        disabled={busy}
                        onClick={() => void readApprovalEvidence(approval.id)}
                      >
                        {t("Read decision evidence", "قراءة دليل القرار")}
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            </section>
          )}
        </section>
      )}
    </section>
  );
}
