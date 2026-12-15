import { useEffect, useMemo, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { knownEvidenceTypes } from "@/core/api/evidenceTypes";
import {
  purchaseOrderApi,
  type PurchaseOrder,
  type PurchaseOrderListItem,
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
  distributor_quote_id: "",
  source_document_id: "",
  sourceFile: undefined as File | undefined,
};
type POAction = "submit" | "approve" | "reject" | "commit";
type POEvidenceType = "po_line_source" | "po_owner_decision" | "po_commitment";
type PendingPOAction = {
  scope: string;
  orderId: string;
  action: POAction;
  etag: string;
  key: string;
  body: unknown;
  grant: string;
  evidenceType?: POEvidenceType;
};
type PendingCreate = {
  scope: string;
  key: string;
  usesSourceProof: boolean;
  body: {
    distributor_id: string;
    items: Array<{
      sku_id: string;
      ordered_qty: number;
      unit_cost: string;
      distributor_quote_id?: string;
      source_document_id?: string;
    }>;
  };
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
  // A type this build cannot name is filtered here rather than allowed to cost the session at decode time.
  const proofTypes = knownEvidenceTypes(
    access.procurement_evidence_types?.["F14-API-034"] ?? [],
  );
  const canSourceProof = proofTypes.includes("po_line_source");
  const canOwnerProof = proofTypes.includes("po_owner_decision");
  const canCommitProof = proofTypes.includes("po_commitment");
  const proofReadTypes = knownEvidenceTypes(
    access.procurement_evidence_types?.["F14-API-036"] ?? [],
  );
  const canSourceProofRead =
    access.read_operations.includes("F14-API-036") &&
    proofReadTypes.includes("po_line_source");
  const canCommitProofRead =
    access.read_operations.includes("F14-API-036") &&
    proofReadTypes.includes("po_commitment");
  const canOwnerProofRead =
    access.read_operations.includes("F14-API-036") &&
    proofReadTypes.includes("po_owner_decision");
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
  const [rows, setRows] = useState<PurchaseOrderListItem[]>([]);
  const [selected, setSelected] = useState<PurchaseOrder>();
  const [approvals, setApprovals] = useState<PurchaseOrderApproval[]>([]);
  const [etag, setEtag] = useState("");
  const [feedback, setFeedback] = useState("");
  const [busy, setBusy] = useState(false);
  const [actionPending, setActionPending] = useState(false);
  const [patchBlocked, setPatchBlocked] = useState(false);
  const [patchNeedsReview, setPatchNeedsReview] = useState(false);
  const [orderId, setOrderId] = useState("");
  const [distributorId, setDistributorId] = useState("");
  const [lines, setLines] = useState([emptyLine]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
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
  const [decisionReason, setDecisionReason] = useState("");
  const scopeRef = useRef(scope);
  const generation = useRef(0);
  const abort = useRef<AbortController | undefined>(undefined);
  const actionToken = useRef(0);
  const stageKeys = useRef(new WeakMap<File, Map<string, string>>());
  const stagedIds = useRef(new WeakMap<File, Map<string, string>>());
  const actionKeys = useRef(new Map<string, string>());
  const pendingAction = useRef<PendingPOAction | undefined>(undefined);
  const pendingCreate = useRef<PendingCreate | undefined>(undefined);
  const sourceFileInputs = useRef<Array<HTMLInputElement | null>>([]);
  const decisionFileInput = useRef<HTMLInputElement>(null);
  const commitFileInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    scopeRef.current = scope;
    const generationRef = generation;
    const actionKeysRef = actionKeys;
    return () => {
      scopeRef.current = "__unmounted__";
      abort.current?.abort();
      generationRef.current++;
      stageKeys.current = new WeakMap();
      stagedIds.current = new WeakMap();
      actionKeysRef.current.clear();
      pendingAction.current = undefined;
      pendingCreate.current = undefined;
    };
    // The scope changes are handled by the dedicated capability/session effect below.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  useEffect(() => {
    const changed = scopeRef.current !== scope;
    scopeRef.current = scope;
    generation.current++;
    abort.current?.abort();
    if (changed) {
      actionToken.current++;
      stageKeys.current = new WeakMap();
      stagedIds.current = new WeakMap();
      actionKeys.current.clear();
      pendingAction.current = undefined;
      pendingCreate.current = undefined;
      setActionPending(false);
      setRows([]);
      setSelected(undefined);
      setApprovals([]);
      setEtag("");
      setLines([emptyLine]);
      setEditItems([]);
      setEditMode(false);
      setDecisionFile(undefined);
      setCommitFile(undefined);
      setFeedback("");
      setDecisionReason("");
      setCommittedAt("");
      setPatchBlocked(false);
      setPatchNeedsReview(false);
      sourceFileInputs.current.forEach((input) => {
        if (input) input.value = "";
      });
      if (decisionFileInput.current) decisionFileInput.current.value = "";
      if (commitFileInput.current) commitFileInput.current.value = "";
    }
    if (!canDetail) {
      setSelected(undefined);
      setEtag("");
      setApprovals([]);
      setEditMode(false);
    }
    if (!canEdit) setEditMode(false);
    if (!canCreate) {
      setDistributorId("");
      setLines([emptyLine]);
    }
    if (!canOwnerProof) setDecisionFile(undefined);
    if (!canCommitProof) setCommitFile(undefined);
    if (!canSourceProof) {
      setLines((current) =>
        current.map((line) => ({ ...line, sourceFile: undefined })),
      );
      sourceFileInputs.current.forEach((input) => {
        if (input) input.value = "";
      });
    }
    if (!canApprovalList) setApprovals([]);
    if (changed) setBusy(false);
    if (canList) void load(1);
    else setRows([]);
    // capability set changes refresh scope-protected data; no permission is inferred from role labels.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [scope, accessKey]);

  async function load(next = page) {
    if (!accessRef.current.read_operations.includes("F07-API-010")) return;
    const current = ++generation.current;
    abort.current?.abort();
    const controller = new AbortController();
    abort.current = controller;
    try {
      const result = await purchaseOrderApi.list(
        { page: next, per_page: 20, sort_by: "id", sort_direction: "desc" },
        controller.signal,
      );
      if (
        current !== generation.current ||
        scopeRef.current !== scope ||
        !accessRef.current.read_operations.includes("F07-API-010")
      )
        return;
      setRows(result.body.data);
      setPage(result.body.pagination.current_page);
      setLastPage(result.body.pagination.last_page);
      setFeedback("");
    } catch (error) {
      if (
        current === generation.current &&
        !controller.signal.aborted &&
        accessRef.current.read_operations.includes("F07-API-010")
      ) {
        if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
          await onAuthorizationFailure?.();
        setFeedback(
          failureSentence(
            error,
            t,
            "Could not load purchase orders.",
            "تعذر تحميل أوامر الشراء.",
          ),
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
        setFeedback(
          failureSentence(
            error,
            t,
            "Could not read this order.",
            "تعذر عرض هذا الأمر.",
          ),
        );
      }
    }
  }
  async function stage(
    file: File,
    type: "po_line_source" | "po_owner_decision" | "po_commitment",
  ) {
    const existingStageId = stagedIds.current.get(file)?.get(type);
    if (existingStageId) return existingStageId;
    const intents = stageKeys.current.get(file) ?? new Map<string, string>();
    stageKeys.current.set(file, intents);
    const requestKey = intents.get(type) ?? key();
    intents.set(type, requestKey);
    try {
      const result = await purchaseOrderApi.stage(file, type, requestKey);
      const requiredWrite =
        type === "po_line_source"
          ? ["F07-API-012", "F07-API-013"]
          : type === "po_owner_decision"
            ? ["F07-API-015", "F07-API-016"]
            : ["F07-API-017"];
      if (
        scopeRef.current !== scope ||
        !requiredWrite.some((op) =>
          accessRef.current.write_operations.includes(op),
        ) ||
        !(
          accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
        ).includes(type)
      )
        return undefined;
      if (
        "staging_handle" in result.body.data &&
        result.body.data.staging_handle
      ) {
        const results =
          stagedIds.current.get(file) ?? new Map<string, string>();
        results.set(type, result.body.data.id);
        stagedIds.current.set(file, results);
        return result.body.data.id;
      }
      if ("state" in result.body.data && result.body.data.state === "staged") {
        const results =
          stagedIds.current.get(file) ?? new Map<string, string>();
        results.set(type, result.body.data.id);
        stagedIds.current.set(file, results);
        return result.body.data.id;
      }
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
    if (!canCreate || busy || (actionPending && !pendingCreate.current)) return;
    const owner = ++actionToken.current;
    const startScope = scope;
    let createKeyScope = "";
    setBusy(true);
    try {
      let intent = pendingCreate.current;
      let body = intent?.body;
      if (!body) {
        const items = [] as NonNullable<PendingCreate["body"]>["items"];
        for (const draft of lines) {
          let sourceId = draft.source_document_id || undefined;
          if (draft.sourceFile) {
            const currentlyAllowed =
              accessRef.current.write_operations.includes("F07-API-012") &&
              (
                accessRef.current.procurement_evidence_types?.["F14-API-034"] ??
                []
              ).includes("po_line_source");
            if (!currentlyAllowed) {
              setFeedback(
                t(
                  "Source evidence upload is not currently authorized; no PO request was sent.",
                  "رفع إثبات المصدر غير مصرح به حالياً؛ لم يُرسل طلب أمر شراء.",
                ),
              );
              return;
            }
            sourceId = await stage(draft.sourceFile, "po_line_source");
          }
          if (draft.sourceFile && !sourceId) return;
          items.push({
            sku_id: draft.sku_id,
            ordered_qty: Number(draft.ordered_qty),
            unit_cost: draft.unit_cost,
            ...(draft.distributor_quote_id
              ? { distributor_quote_id: draft.distributor_quote_id }
              : {}),
            ...(sourceId ? { source_document_id: sourceId } : {}),
          });
        }
        body = { distributor_id: distributorId, items };
      }
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-012")
      )
        return;
      const usesSourceProof = body.items.some(
        (item) => item.source_document_id !== undefined,
      );
      if (
        usesSourceProof &&
        !(
          accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
        ).includes("po_line_source")
      ) {
        setFeedback(
          t(
            "Source evidence is no longer authorized; the PO request was not sent.",
            "لم يعد إثبات المصدر مصرحاً به؛ لم يُرسل طلب أمر الشراء.",
          ),
        );
        return;
      }
      createKeyScope = `create:${scope}:${JSON.stringify(body)}`;
      const requestKey =
        intent?.key ?? actionKeys.current.get(createKeyScope) ?? key();
      actionKeys.current.set(createKeyScope, requestKey);
      if (!intent) {
        intent = { scope, body, key: requestKey, usesSourceProof };
        pendingCreate.current = intent;
        setActionPending(true);
      }
      const result = await purchaseOrderApi.create(body, requestKey);
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes("F07-API-012")
      )
        return;
      actionKeys.current.delete(createKeyScope);
      pendingCreate.current = undefined;
      setActionPending(false);
      if (accessRef.current.read_operations.includes("F07-API-011")) {
        setSelected(result.body.data);
        setOrderId(result.body.data.id);
      } else {
        setSelected(undefined);
        setEtag("");
        setOrderId("");
      }
      setFeedback(
        t("Draft purchase order created.", "تم إنشاء مسودة أمر الشراء."),
      );
      setDistributorId("");
      lines.forEach((draft) => {
        if (draft.sourceFile) {
          stageKeys.current.delete(draft.sourceFile);
          stagedIds.current.delete(draft.sourceFile);
        }
      });
      setLines([emptyLine]);
      sourceFileInputs.current.forEach((input) => {
        if (input) input.value = "";
      });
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
      const uncertain =
        !(error instanceof ApiError) ||
        error.kind !== "http" ||
        (error.status ?? 0) >= 500 ||
        error.code === "REQUEST_IN_PROGRESS";
      if (!uncertain) {
        pendingCreate.current = undefined;
        setActionPending(false);
        if (createKeyScope) actionKeys.current.delete(createKeyScope);
      }
      setFeedback(
        uncertain
          ? t(
              "The result is uncertain. Retry Create draft with the unchanged request to resolve it.",
              "نتيجة الإنشاء غير محسومة. أعد إنشاء المسودة بالطلب نفسه لحسمها.",
            )
          : t(
              "The draft was not accepted. Correct the fields and try again.",
              "لم تُقبل المسودة. صحح الحقول وحاول مجدداً.",
            ),
      );
    } finally {
      if (actionToken.current === owner && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function command(action: POAction) {
    if (!selected || !etag || busy) return;
    const existingIntent = pendingAction.current;
    if (
      existingIntent &&
      (existingIntent.scope !== scope ||
        existingIntent.orderId !== selected.id ||
        existingIntent.action !== action)
    )
      return;
    const owner = ++actionToken.current;
    const startScope = scope;
    let commandKeyScope = "";
    setBusy(true);
    try {
      let body: unknown = existingIntent?.body ?? {};
      let evidenceType: POEvidenceType | undefined =
        existingIntent?.evidenceType;
      if (!existingIntent && (action === "approve" || action === "reject")) {
        let evidence_id: string | undefined;
        if (decisionFile && canOwnerProof) {
          evidence_id = await stage(decisionFile, "po_owner_decision");
          evidenceType = "po_owner_decision";
        }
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
        body = {
          reason: decisionReason,
          ...(evidence_id ? { evidence_id } : {}),
        };
      }
      if (!existingIntent && action === "commit") {
        let evidence_id: string | undefined;
        if (commitFile && canCommitProof) {
          evidence_id = await stage(commitFile, "po_commitment");
          evidenceType = "po_commitment";
        }
        if (scopeRef.current !== scope) return;
        if (
          !evidence_id ||
          !committedAt ||
          !(
            accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
          ).includes("po_commitment")
        )
          return;
        body = { evidence_id, committed_at: committedAt };
      }
      const grant = `F07-API-${action === "submit" ? "014" : action === "approve" ? "015" : action === "reject" ? "016" : "017"}`;
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes(grant)
      )
        return;
      if (
        evidenceType &&
        !(
          accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
        ).includes(evidenceType)
      ) {
        setFeedback(
          t(
            "The evidence action is not currently authorized. The original request is held for safe resolution.",
            "إجراء الدليل غير مصرح به حالياً. احتُفظ بالطلب الأصلي لحسمه بأمان.",
          ),
        );
        return;
      }
      commandKeyScope = `${scope}:${selected.id}:${action}:${etag}:${JSON.stringify(body)}`;
      const requestKey =
        existingIntent?.key ?? actionKeys.current.get(commandKeyScope) ?? key();
      actionKeys.current.set(commandKeyScope, requestKey);
      if (!existingIntent) {
        pendingAction.current = {
          scope,
          orderId: selected.id,
          action,
          etag,
          key: requestKey,
          body,
          grant,
          evidenceType,
        };
        setActionPending(true);
      }
      const result = await purchaseOrderApi.command(
        selected.id,
        action,
        existingIntent?.etag ?? etag,
        requestKey,
        body,
      );
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes(grant)
      )
        return;
      actionKeys.current.delete(commandKeyScope);
      pendingAction.current = undefined;
      setActionPending(false);
      if (accessRef.current.read_operations.includes("F07-API-011")) {
        setSelected(result.body.data);
        setEtag(result.etag ?? "");
      } else {
        setSelected(undefined);
        setEtag("");
      }
      setDecisionFile(undefined);
      setCommitFile(undefined);
      setDecisionReason("");
      setCommittedAt("");
      if (decisionFile) stageKeys.current.delete(decisionFile);
      if (decisionFile) stagedIds.current.delete(decisionFile);
      if (commitFile) stageKeys.current.delete(commitFile);
      if (commitFile) stagedIds.current.delete(commitFile);
      if (decisionFileInput.current) decisionFileInput.current.value = "";
      if (commitFileInput.current) commitFileInput.current.value = "";
      setFeedback(t("Purchase order updated.", "تم تحديث أمر الشراء."));
      if (accessRef.current.read_operations.includes("F07-API-010"))
        await load(page);
    } catch (error) {
      if (
        scopeRef.current !== startScope ||
        !accessRef.current.write_operations.includes(
          pendingAction.current?.grant ?? "",
        )
      )
        return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      const uncertain =
        !(error instanceof ApiError) ||
        error.kind !== "http" ||
        (error.status ?? 0) >= 500 ||
        error.code === "REQUEST_IN_PROGRESS";
      if (uncertain) {
        setFeedback(
          t(
            "The result is uncertain. Retry this same action to resolve its original request.",
            "نتيجة العملية غير محسومة. أعد الإجراء نفسه لحسم الطلب الأصلي.",
          ),
        );
      } else {
        pendingAction.current = undefined;
        setActionPending(false);
        if (commandKeyScope) actionKeys.current.delete(commandKeyScope);
        setFeedback(
          t(
            "The action was not accepted. Review the current order before trying again.",
            "لم يُقبل الإجراء. راجع الأمر الحالي قبل المحاولة مجدداً.",
          ),
        );
        if (accessRef.current.read_operations.includes("F07-API-011"))
          await readDetail(selected.id);
      }
    } finally {
      if (actionToken.current === owner && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function saveDraft() {
    if (!selected || !etag || !canEdit || busy || actionPending) return;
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
      setPatchBlocked(false);
      setPatchNeedsReview(false);
      setFeedback(t("Draft changes saved.", "تم حفظ تغييرات المسودة."));
    } catch (error) {
      if (scopeRef.current !== startScope) return;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      const needsReconcile =
        !(error instanceof ApiError) ||
        error.kind !== "http" ||
        (error.status ?? 0) >= 500 ||
        error.status === 412;
      if (needsReconcile) setPatchBlocked(true);
      setFeedback(
        needsReconcile
          ? t(
              "The update may have reached the server. Saving is paused until the current order is re-read and reviewed.",
              "قد يكون التحديث وصل إلى الخادم. أوقف الحفظ حتى إعادة قراءة الأمر الحالي ومراجعته.",
            )
          : t(
              "The update was not accepted. Your draft remains available for correction.",
              "لم يُقبل التحديث. ما زالت مسودتك متاحة للتصحيح.",
            ),
      );
      if (
        needsReconcile &&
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
            setPatchNeedsReview(true);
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
  async function reconcileDraft() {
    if (!selected || !accessRef.current.read_operations.includes("F07-API-011"))
      return;
    const expectedScope = scopeRef.current;
    try {
      const current = await purchaseOrderApi.detail(selected.id);
      if (
        scopeRef.current !== expectedScope ||
        !accessRef.current.read_operations.includes("F07-API-011")
      )
        return;
      setSelected(current.body.data);
      setEtag(current.etag ?? "");
      setEditMode(true);
      setPatchNeedsReview(true);
      setFeedback(
        t(
          "Current server state loaded. Review it before resuming the saved draft.",
          "تم تحميل الحالة الحالية. راجعها قبل استئناف المسودة المحفوظة.",
        ),
      );
    } catch (error) {
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0))
        await onAuthorizationFailure?.();
      if (scopeRef.current === expectedScope)
        setFeedback(
          failureSentence(
            error,
            t,
            "Could not re-read the order; saving remains paused.",
            "تعذرت إعادة قراءة الأمر؛ ما زال الحفظ متوقفاً.",
          ),
        );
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
          <fieldset disabled={busy || actionPending} className="contents">
            <label className="admin-field">
              {t("Distributor ID", "معرّف الموزع")}
              <input
                inputMode="numeric"
                value={distributorId}
                onChange={(e) => setDistributorId(e.target.value)}
                required
              />
            </label>
            {lines.map((draft, index) => (
              <fieldset
                key={index}
                className="admin-card grid gap-3 md:col-span-2 md:grid-cols-2"
              >
                <legend className="px-2 font-medium">
                  {t("Line", "البند")} {index + 1}
                </legend>
                <label className="admin-field">
                  {t("Public SKU ID", "معرّف الصنف العام")}
                  <input
                    value={draft.sku_id}
                    onChange={(e) =>
                      setLines(
                        lines.map((v, i) =>
                          i === index ? { ...v, sku_id: e.target.value } : v,
                        ),
                      )
                    }
                    required
                  />
                </label>
                <label className="admin-field">
                  {t("Quantity", "الكمية")}
                  <input
                    type="number"
                    min="1"
                    value={draft.ordered_qty}
                    onChange={(e) =>
                      setLines(
                        lines.map((v, i) =>
                          i === index
                            ? { ...v, ordered_qty: e.target.value }
                            : v,
                        ),
                      )
                    }
                    required
                  />
                </label>
                <label className="admin-field">
                  {t("Unit cost (EGP)", "تكلفة الوحدة (جنيه)")}
                  <input
                    inputMode="decimal"
                    value={draft.unit_cost}
                    onChange={(e) =>
                      setLines(
                        lines.map((v, i) =>
                          i === index ? { ...v, unit_cost: e.target.value } : v,
                        ),
                      )
                    }
                    pattern="(0|[1-9][0-9]{0,11})\.[0-9]{6}"
                    required
                  />
                </label>
                <label className="admin-field">
                  {t("Quote ID (optional)", "معرّف العرض اختياري")}
                  <input
                    inputMode="numeric"
                    value={draft.distributor_quote_id}
                    onChange={(e) =>
                      setLines(
                        lines.map((v, i) =>
                          i === index
                            ? { ...v, distributor_quote_id: e.target.value }
                            : v,
                        ),
                      )
                    }
                  />
                </label>
                {canSourceProof && (
                  <label className="admin-field">
                    {t(
                      "Direct source proof (optional)",
                      "إثبات المصدر المباشر (اختياري)",
                    )}
                    <input
                      ref={(node) => {
                        sourceFileInputs.current[index] = node;
                      }}
                      type="file"
                      accept="application/pdf,image/jpeg,image/png"
                      onChange={(e) =>
                        setLines(
                          lines.map((v, i) =>
                            i === index
                              ? { ...v, sourceFile: e.target.files?.[0] }
                              : v,
                          ),
                        )
                      }
                    />
                  </label>
                )}
                {lines.length > 1 && (
                  <button
                    type="button"
                    className="admin-button-secondary"
                    onClick={() =>
                      setLines(lines.filter((_, i) => i !== index))
                    }
                  >
                    {t("Remove line", "حذف البند")}
                  </button>
                )}
              </fieldset>
            ))}
            <button
              type="button"
              className="admin-button-secondary"
              disabled={busy || lines.length >= 100}
              onClick={() => setLines([...lines, { ...emptyLine }])}
            >
              {t("Add line", "إضافة بند")}
            </button>
          </fieldset>
          <button className="admin-button" disabled={busy}>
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
            disabled={busy || actionPending || !orderId}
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
                    disabled={busy || actionPending}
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
              disabled={busy || actionPending || page <= 1}
              onClick={() => void load(page - 1)}
            >
              {t("Previous", "السابق")}
            </button>
            <span>
              {page} / {lastPage}
            </span>
            <button
              className="admin-button-secondary"
              disabled={busy || actionPending || page >= lastPage}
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
              disabled={busy || actionPending}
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
                className="admin-button"
                disabled={
                  busy ||
                  actionPending ||
                  patchBlocked ||
                  patchNeedsReview ||
                  editItems.length === 0
                }
                onClick={() => void saveDraft()}
              >
                {t("Save draft", "حفظ المسودة")}
              </button>
              <button
                className="admin-button-secondary"
                disabled={busy || actionPending}
                onClick={() => setEditMode(false)}
              >
                {t("Cancel", "إلغاء")}
              </button>
            </div>
          )}
          {canSubmit && selected.status === "draft" && (
            <button
              className="admin-button-secondary"
              disabled={
                busy ||
                (actionPending && pendingAction.current?.action !== "submit")
              }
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
                    disabled={busy || actionPending}
                    onChange={(e) => setDecisionFile(e.target.files?.[0])}
                  />
                </label>
              )}
              {canApprove && (
                <label className="admin-field">
                  {t("Decision reason", "سبب القرار")}
                  <textarea
                    value={decisionReason}
                    maxLength={500}
                    required
                    disabled={busy || actionPending}
                    onChange={(e) => setDecisionReason(e.target.value)}
                  />
                </label>
              )}
              {canReject && !canApprove && (
                <label className="admin-field">
                  {t("Decision reason", "سبب القرار")}
                  <textarea
                    value={decisionReason}
                    maxLength={500}
                    required
                    disabled={busy || actionPending}
                    onChange={(e) => setDecisionReason(e.target.value)}
                  />
                </label>
              )}
              {canApprove && (
                <button
                  className="admin-button-secondary"
                  disabled={
                    busy ||
                    (actionPending &&
                      pendingAction.current?.action !== "approve")
                  }
                  onClick={() => void command("approve")}
                >
                  {t("Approve", "موافقة")}
                </button>
              )}
              {canReject && (
                <button
                  className="admin-button-secondary"
                  disabled={
                    busy ||
                    (actionPending &&
                      pendingAction.current?.action !== "reject")
                  }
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
                  type="text"
                  inputMode="text"
                  placeholder="2026-12-09T10:20:30.123456Z"
                  value={committedAt}
                  disabled={busy || actionPending}
                  onChange={(e) => setCommittedAt(e.target.value)}
                  pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(\.[0-9]{1,6})?Z"
                  required
                />
                <span className="text-sm">
                  {t(
                    "Enter a UTC timestamp ending in Z.",
                    "أدخل وقتاً بالتوقيت العالمي وينتهي بالحرف Z.",
                  )}
                </span>
              </label>
              <label className="admin-field">
                {t("Commitment evidence", "دليل الالتزام")}
                <input
                  ref={commitFileInput}
                  type="file"
                  accept="application/pdf,image/jpeg,image/png"
                  disabled={busy || actionPending}
                  onChange={(e) => setCommitFile(e.target.files?.[0])}
                />
              </label>
              <button
                className="admin-button-secondary"
                disabled={
                  busy ||
                  !commitFile ||
                  !committedAt ||
                  (actionPending && pendingAction.current?.action !== "commit")
                }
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
          {patchBlocked && (
            <div className="mt-3" role="status">
              <p>
                {t(
                  "Draft save is paused until the server state is reconciled.",
                  "حُفظت المسودة مؤقتاً حتى مطابقة الحالة مع الخادم.",
                )}
              </p>
              {!patchNeedsReview ? (
                <button
                  type="button"
                  className="admin-button-secondary"
                  disabled={busy}
                  onClick={() => void reconcileDraft()}
                >
                  {t("Reload current order", "إعادة تحميل الأمر الحالي")}
                </button>
              ) : (
                <button
                  type="button"
                  className="admin-button-secondary"
                  onClick={() => {
                    setPatchNeedsReview(false);
                    setPatchBlocked(false);
                  }}
                >
                  {t(
                    "I reviewed the current order; resume saved draft",
                    "راجعت الأمر الحالي؛ استئناف المسودة المحفوظة",
                  )}
                </button>
              )}
            </div>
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
              disabled={busy || actionPending}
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
                  disabled={busy || actionPending}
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
                    {formatMoment(approval.decided_at, ar)}
                    {approval.reason ? ` · ${approval.reason}` : ""}
                    {canApprovalDetail && canOwnerProofRead && (
                      <button
                        className="admin-button-secondary ms-2"
                        disabled={busy || actionPending}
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
