import { useCallback, useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { ReceiptPricingCostPanel } from "./ReceiptPricingCostPanel";
import { ApiError } from "@/core/api/client";
import { formatMoment } from "@/core/format/moment";
import { knownEvidenceTypes } from "@/core/api/evidenceTypes";
import {
  receivingApi,
  type EvidenceType,
  type Lot,
  type Movement,
  type QCInput,
  type Receipt,
  type ReceiptInput,
} from "./receivingApi";

type Access = {
  read_operations: string[];
  write_operations: string[];
  can_release?: boolean;
  procurement_evidence_types?: Record<string, string[]>;
};
type ReceiveDraftLine = {
  selected: boolean;
  quantity: string;
  manufacturerLot: string;
  expiryDate: string;
  manufacturedDate: string;
};
type Pending =
  | {
      kind: "receive";
      body: ReceiptInput;
      etag: string;
      key: string;
      scope: string;
      accessKey: string;
    }
  | {
      kind: "qc";
      id: string;
      body: QCInput;
      etag: string;
      key: string;
      scope: string;
      accessKey: string;
    }
  | {
      kind: "hold";
      id: string;
      body: {
        source_qc_record_id: string;
        reason: string;
        evidence_id?: string;
      };
      etag: string;
      key: string;
      scope: string;
      accessKey: string;
    };
const intentKey = (scope: string) => `dental.admin.receiving.pending.${scope}`;
const newKey = () => crypto.randomUUID();

export function ReceivingPanel({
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
  const canLots = access.read_operations.includes("F06-API-001");
  const canReceipts = access.read_operations.includes("F06-API-004");
  const canReceiptDetail = access.read_operations.includes("F06-API-005");
  const canLotDetail = access.read_operations.includes("F06-API-002");
  const canPO = access.read_operations.includes("F06-API-023");
  const canLedger = access.read_operations.includes("F06-API-003");
  const canUnblock = access.write_operations.includes("F06-API-009");
  const accessKey = JSON.stringify({
    read: [...access.read_operations].sort(),
    write: [...access.write_operations].sort(),
    release: access.can_release === true,
    evidence: Object.fromEntries(
      Object.entries(access.procurement_evidence_types ?? {})
        .map(([key, value]) => [key, [...value].sort()])
        .sort(),
    ),
  });
  const canReceive =
    access.write_operations.includes("F06-API-006") &&
    (access.procurement_evidence_types?.["F14-API-034"] ?? []).includes(
      "receipt_source_document",
    );
  const canQC = access.write_operations.includes("F06-API-007");
  const canStageQC = (
    access.procurement_evidence_types?.["F14-API-034"] ?? []
  ).includes("qc_inspection_record");
  const canRelease = canQC && canStageQC && access.can_release === true;
  // F06-008 is held fail-closed pending owner disposition of its source semantics.
  const canHold = false;
  // The session may carry an evidence type this panel cannot name; it is filtered here rather than
  // allowed to cost the session at decode time.
  const stageTypes = knownEvidenceTypes(
    access.procurement_evidence_types?.["F14-API-034"] ?? [],
  ).filter(
    (type): type is EvidenceType =>
      type === "receipt_source_document" || type === "qc_inspection_record",
  );
  const [lots, setLots] = useState<Lot[] | null>(null);
  const [receipts, setReceipts] = useState<Receipt[] | null>(null);
  /**
   * Whether each list's last read failed, one flag per list.
   *
   * A failed read is not an empty shop: the sentence for "nothing yet" must not render when the answer never arrived.
   * The flags are separate because the two reads are separate - one failing must not blank the other's answer.
   */
  const [lotsFailed, setLotsFailed] = useState(false);
  const [receiptsFailed, setReceiptsFailed] = useState(false);
  /**
   * The confirmation a hold-lift needs before it happens.
   *
   * The count is the point: a consignment hold covers every lot of its receipt, so one press can move a shelf.
   * It is read from the receipt the hold names, because the lot read says a consignment hold exists but not how
   * many lots it covers, and the number has to be on screen before he confirms rather than in the answer after.
   */
  const [release, setRelease] = useState<{
    lotId: string;
    etag: string;
    scope: string;
    lotCount: number;
    reason: string;
    busy: boolean;
    error: string | null;
  } | null>(null);
  const [released, setReleased] = useState<{
    lotCount: number;
    scope: string;
  } | null>(null);
  const [ledger, setLedger] = useState<Movement[]>([]);
  const [ledgerLot, setLedgerLot] = useState("");
  const [ledgerFrom, setLedgerFrom] = useState("");
  const [ledgerTo, setLedgerTo] = useState("");
  const [ledgerShown, setLedgerShown] = useState({
    page: 0,
    total: 0,
    more: false,
  });
  const [poId, setPoId] = useState("");
  const [po, setPO] = useState<Awaited<
    ReturnType<typeof receivingApi.purchaseOrder>
  > | null>(null);
  const [receiveDrafts, setReceiveDrafts] = useState<
    Record<string, ReceiveDraftLine>
  >({});
  const [receivedAt, setReceivedAt] = useState(() =>
    new Date(Date.now() - 1000).toISOString().slice(0, 16),
  );
  const [receiptId, setReceiptId] = useState("");
  const [receipt, setReceipt] = useState<Awaited<
    ReturnType<typeof receivingApi.receipt>
  > | null>(null);
  const [lotId, setLotId] = useState("");
  const [lot, setLot] = useState<Awaited<
    ReturnType<typeof receivingApi.lot>
  > | null>(null);
  const [stagedEvidence, setStagedEvidence] = useState<
    Partial<Record<EvidenceType, string>>
  >({});
  const [stageType, setStageType] = useState<EvidenceType>(
    ((access.procurement_evidence_types?.["F14-API-034"] ?? [])[0] as
      EvidenceType | undefined) ?? "receipt_source_document",
  );
  const [file, setFile] = useState<File | null>(null);
  const [lineId, setLineId] = useState("");
  const [qcId, setQcId] = useState("");
  const [quantity, setQuantity] = useState("1");
  const [reason, setReason] = useState("");
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const scopeRef = useRef(scope);
  const accessRef = useRef(access);
  const accessKeyRef = useRef(accessKey);
  const generation = useRef(0);
  const previousScope = useRef(scope);
  const previousAccessKey = useRef(accessKey);
  const stageKeys = useRef(new WeakMap<File, Map<EvidenceType, string>>());
  scopeRef.current = scope;
  accessRef.current = access;
  accessKeyRef.current = accessKey;
  const [pending, setPending] = useState<Pending | null>(() => {
    try {
      const saved = JSON.parse(
        sessionStorage.getItem(intentKey(scope)) ?? "null",
      ) as Pending | null;
      return saved?.scope === scope && saved.accessKey === accessKey
        ? saved
        : null;
    } catch {
      return null;
    }
  });
  useEffect(() => {
    const changed =
      previousScope.current !== scope ||
      previousAccessKey.current !== accessKey;
    if (changed) {
      generation.current++;
      setLots(null);
      setReceipts(null);
      setLotsFailed(false);
      setReceiptsFailed(false);
      setPO(null);
      setReceipt(null);
      setLot(null);
      setStagedEvidence({});
      setFile(null);
      const currentStageTypes =
        accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? [];
      setStageType((current) =>
        currentStageTypes.includes(current)
          ? current
          : ((currentStageTypes[0] as EvidenceType | undefined) ??
            "receipt_source_document"),
      );
      setNotice("");
      setPending(null);
      stageKeys.current = new WeakMap();
      sessionStorage.removeItem(intentKey(previousScope.current));
      if (previousScope.current !== scope)
        sessionStorage.removeItem(intentKey(scope));
    }
    previousScope.current = scope;
    previousAccessKey.current = accessKey;
  }, [scope, accessKey]);
  useEffect(() => {
    if (pending && pending.scope === scope && pending.accessKey === accessKey)
      sessionStorage.setItem(intentKey(scope), JSON.stringify(pending));
    else if (pending === null) sessionStorage.removeItem(intentKey(scope));
  }, [pending, scope, accessKey]);

  const showError = useCallback(
    (error: unknown) => {
      if (error instanceof ApiError && error.status === 403)
        void onAuthorizationFailure?.();
      setNotice(
        error instanceof ApiError
          ? (error.code ?? error.kind)
          : ar
            ? "تعذر تنفيذ الطلب."
            : "The request failed.",
      );
    },
    [onAuthorizationFailure, ar],
  );
  const refreshLists = useCallback(async () => {
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    setLotsFailed(false);
    try {
      if (canLots) {
        const result = await receivingApi.lots({
          page: 1,
          per_page: 30,
          sort_by: "id",
          sort_direction: "desc",
        });
        if (
          owner === generation.current &&
          scopeRef.current === startScope &&
          accessKeyRef.current === startAccessKey &&
          accessRef.current.read_operations.includes("F06-API-001")
        )
          setLots(result.body.data);
      } else setLots(null);
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      ) {
        setLotsFailed(true);
        showError(error);
      }
    }
    setReceiptsFailed(false);
    try {
      if (canReceipts) {
        const result = await receivingApi.receipts({
          page: 1,
          per_page: 30,
          sort_by: "id",
          sort_direction: "desc",
        });
        if (
          owner === generation.current &&
          scopeRef.current === startScope &&
          accessKeyRef.current === startAccessKey &&
          accessRef.current.read_operations.includes("F06-API-004")
        )
          setReceipts(result.body.data);
      } else setReceipts(null);
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      ) {
        setReceiptsFailed(true);
        showError(error);
      }
    }
  }, [canLots, canReceipts, showError, scope, accessKey]);
  useEffect(() => {
    void refreshLists();
  }, [refreshLists]);
  async function run(intent: Pending) {
    const currentAccess = accessRef.current;
    const allowed =
      intent.kind === "receive"
        ? currentAccess.write_operations.includes("F06-API-006") &&
          (
            currentAccess.procurement_evidence_types?.["F14-API-034"] ?? []
          ).includes("receipt_source_document")
        : intent.kind === "qc"
          ? currentAccess.write_operations.includes("F06-API-007") &&
            (!intent.body.items.some((item) => item.evidence_id) ||
              (
                currentAccess.procurement_evidence_types?.["F14-API-034"] ?? []
              ).includes("qc_inspection_record"))
          : false;
    if (
      !allowed ||
      intent.scope !== scopeRef.current ||
      intent.accessKey !== accessKeyRef.current
    ) {
      setPending(null);
      return;
    }
    const owner = generation.current;
    const startScope = intent.scope;
    const startAccessKey = intent.accessKey;
    setBusy(true);
    setNotice(t("Saving…", "جارٍ الحفظ…"));
    let createdReceiptId: string | undefined;
    try {
      if (intent.kind === "receive") {
        const result = await receivingApi.receive(
          intent.body,
          intent.etag,
          intent.key,
        );
        createdReceiptId = result.body.data.id;
      } else if (intent.kind === "qc")
        await receivingApi.inspect(
          intent.id,
          intent.body,
          intent.etag,
          intent.key,
        );
      else
        await receivingApi.blockLot(
          intent.id,
          intent.body,
          intent.etag,
          intent.key,
        );
      if (
        owner !== generation.current ||
        scopeRef.current !== startScope ||
        accessKeyRef.current !== startAccessKey
      )
        return;
      setPending(null);
      setNotice(t("Saved.", "تم الحفظ."));
      if (intent.kind === "receive") {
        setStagedEvidence((current) => ({
          ...current,
          receipt_source_document: undefined,
        }));
        setReceiveDrafts((current) =>
          Object.fromEntries(
            Object.entries(current).map(([id, draft]) => [
              id,
              { ...draft, selected: false },
            ]),
          ),
        );
        if (accessRef.current.read_operations.includes("F06-API-023"))
          await lookupPOById(intent.body.purchase_order_id);
        if (
          createdReceiptId &&
          accessRef.current.read_operations.includes("F06-API-005")
        )
          await loadReceipt(createdReceiptId);
      }
      if (
        intent.kind === "qc" &&
        intent.body.items.some((item) => item.evidence_id)
      )
        setStagedEvidence((current) => ({
          ...current,
          qc_inspection_record: undefined,
        }));
      await refreshLists();
      if (intent.kind === "qc") await loadReceipt(intent.id);
      if (intent.kind === "hold") await loadLot(intent.id);
    } catch (error) {
      if (
        owner !== generation.current ||
        scopeRef.current !== startScope ||
        accessKeyRef.current !== startAccessKey
      )
        return;
      showError(error);
      if (
        !(error instanceof ApiError) ||
        error.kind === "network" ||
        error.kind === "timeout" ||
        error.status === 503 ||
        (error.status === 409 && error.code === "REQUEST_IN_PROGRESS")
      )
        setNotice(
          t(
            "Response uncertain. Retry the saved request with the same key.",
            "نتيجة الطلب غير مؤكدة. أعد المحاولة بنفس المفتاح.",
          ),
        );
      else {
        setPending(null);
        if (error instanceof ApiError && error.status === 412) {
          setNotice(
            t(
              "The saved version is stale. Reload the authorized detail and review the action before submitting again.",
              "الإصدار المحفوظ قديم. أعد تحميل التفاصيل المصرح بها وراجع الإجراء قبل إرساله مجدداً.",
            ),
          );
          if (
            intent.kind === "qc" &&
            accessRef.current.read_operations.includes("F06-API-005")
          )
            await loadReceipt(intent.id);
          if (
            intent.kind === "receive" &&
            accessRef.current.read_operations.includes("F06-API-023")
          )
            await lookupPOById(intent.body.purchase_order_id);
        }
      }
    } finally {
      if (owner === generation.current && scopeRef.current === startScope)
        setBusy(false);
    }
  }
  async function loadReceipt(id: string) {
    if (!accessRef.current.read_operations.includes("F06-API-005")) {
      setReceipt(null);
      return;
    }
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    try {
      const result = await receivingApi.receipt(id);
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey &&
        accessRef.current.read_operations.includes("F06-API-005")
      ) {
        setReceiptId(id);
        setReceipt(result);
      }
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      )
        showError(error);
    }
  }
  /**
   * Prepare a hold-lift: read the group size first, and offer nothing when it cannot be known.
   *
   * The number the warning needs is on the hold itself: the lot read reports how many lots each hold covers, from
   * the same rule the unblock lifts by. Nothing here counts a receipt, so a role that may lift a hold but not read
   * the receipt still gets the right number.
   */
  async function beginRelease(lotId: string, etag: string) {
    setReleased(null);
    setRelease(null);
    const detail = await receivingApi.lot(lotId);
    const holds = detail.body.data.active_holds ?? [];
    const hold = holds[0];
    if (hold === undefined) {
      // showError reads only an ApiError code, so a plain Error would reach the screen as the generic failure
      // sentence. The reason the button was withheld is the whole message here, so it is set directly.
      setNotice(t("This lot is not held.", "هذه الدفعة غير محجوزة."));
      return;
    }
    const lotCount = hold.lot_count;
    setRelease({
      lotId,
      etag: detail.etag ?? etag,
      scope: hold.scope,
      lotCount,
      reason: "",
      busy: false,
      error: null,
    });
  }

  async function confirmRelease() {
    if (release === null || release.reason.trim() === "") return;
    setRelease({ ...release, busy: true, error: null });
    try {
      const { body } = await receivingApi.unblock(
        release.lotId,
        { reason: release.reason.trim() },
        release.etag,
        newKey(),
      );
      const group = (
        body.data as { hold_group?: { scope: string; lot_count: number } }
      ).hold_group;
      setReleased(
        group === undefined
          ? { lotCount: release.lotCount, scope: release.scope }
          : { lotCount: group.lot_count, scope: group.scope },
      );
      setRelease(null);
      await refreshLists();
      await loadLot(release.lotId);
    } catch (error) {
      if (error instanceof ApiError && error.status === 412) {
        setRelease({
          ...release,
          busy: false,
          error: t(
            "This lot changed while you were looking at it. Open it again and check the hold before releasing.",
            "تغيّرت هذه الدفعة أثناء عرضك لها. افتحها مرة أخرى وتحقق من الحجز قبل الإفراج.",
          ),
        });
        return;
      }
      if (error instanceof ApiError && error.status === 409) {
        setRelease({
          ...release,
          busy: false,
          error:
            error.code === "QUALITY_HOLD"
              ? t(
                  "This lot is past its shelf-life eligibility, so the hold cannot be lifted.",
                  "هذه الدفعة تجاوزت أهليتها الصلاحية، لذا لا يمكن رفع الحجز.",
                )
              : t(
                  "This lot is no longer held, or something else changed. Open it again.",
                  "هذه الدفعة لم تعد محجوزة، أو تغيّر شيء آخر. افتحها مرة أخرى.",
                ),
        });
        return;
      }
      setRelease({
        ...release,
        busy: false,
        error: t("The hold could not be lifted.", "تعذر رفع الحجز."),
      });
    }
  }

  /**
   * The movement ledger, newest first.
   *
   * A balance says how much is there; the ledger says why it changed, and it is what a dispute is settled
   * with. It reads only, so a late response is dropped the same way the lot read drops one.
   */
  async function loadLedger(page = 1, lotId?: string) {
    if (!accessRef.current.read_operations.includes("F06-API-003")) {
      setLedger([]);
      return;
    }
    const lot = lotId ?? ledgerLot.trim();
    if (lotId !== undefined) setLedgerLot(lotId);
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    try {
      const result = await receivingApi.movements({
        page,
        per_page: 20,
        ...(lot === "" ? {} : { lot_id: lot }),
        ...(ledgerFrom === "" ? {} : { from: ledgerFrom }),
        ...(ledgerTo === "" ? {} : { to: ledgerTo }),
      });
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey &&
        accessRef.current.read_operations.includes("F06-API-003")
      ) {
        setLedger((current) =>
          page === 1
            ? result.body.data
            : // Paged by offset, so a movement written between two reads repeats a row; the id cannot.
              [
                ...current,
                ...result.body.data.filter(
                  (row) => !current.some((seen) => seen.id === row.id),
                ),
              ],
        );
        setLedgerShown({
          page: result.body.pagination.current_page,
          total: result.body.pagination.total,
          more: result.body.pagination.has_more,
        });
      }
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      )
        showError(error);
    }
  }

  async function loadLot(id: string) {
    if (!accessRef.current.read_operations.includes("F06-API-002")) {
      setLot(null);
      return;
    }
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    try {
      const result = await receivingApi.lot(id);
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey &&
        accessRef.current.read_operations.includes("F06-API-002")
      ) {
        setLotId(id);
        setLot(result);
      }
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      )
        showError(error);
    }
  }
  async function lookupPO(event: React.FormEvent) {
    event.preventDefault();
    try {
      await lookupPOById(poId);
    } catch (error) {
      showError(error);
    }
  }
  async function lookupPOById(id: string) {
    if (!accessRef.current.read_operations.includes("F06-API-023")) {
      setPO(null);
      return;
    }
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    const result = await receivingApi.purchaseOrder(id);
    if (
      owner === generation.current &&
      scopeRef.current === startScope &&
      accessKeyRef.current === startAccessKey &&
      accessRef.current.read_operations.includes("F06-API-023")
    ) {
      setPO(result);
      setPoId(id);
      setReceiveDrafts(
        Object.fromEntries(
          result.body.data.lines.map((line) => [
            line.id,
            {
              selected: false,
              quantity: String(Math.min(1, line.remaining_qty)),
              manufacturerLot: "",
              expiryDate: "",
              manufacturedDate: "",
            },
          ]),
        ),
      );
    }
  }
  async function stageEvidence(event: React.FormEvent) {
    event.preventDefault();
    if (!file) return;
    const allowedTypes =
      accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? [];
    if (!allowedTypes.includes(stageType)) return;
    const owner = generation.current;
    const startScope = scope;
    const startAccessKey = accessKey;
    const keys = stageKeys.current.get(file) ?? new Map<EvidenceType, string>();
    if (!keys.has(stageType)) keys.set(stageType, newKey());
    stageKeys.current.set(file, keys);
    try {
      const result = await receivingApi.stage(
        file,
        stageType,
        keys.get(stageType)!,
      );
      if (
        owner !== generation.current ||
        scopeRef.current !== startScope ||
        accessKeyRef.current !== startAccessKey ||
        !(
          accessRef.current.procurement_evidence_types?.["F14-API-034"] ?? []
        ).includes(stageType)
      )
        return;
      const item = result.body.data;
      if (
        item.staging_handle &&
        item.state !== "consumed" &&
        item.state !== "expired"
      ) {
        setStagedEvidence((current) => ({ ...current, [stageType]: item.id }));
        setFile(null);
        setNotice(
          t(
            "Evidence staged for this session.",
            "تم تجهيز الدليل لهذه الجلسة.",
          ),
        );
      } else
        setNotice(
          t(
            "The upload was already used or expired. Choose the file again.",
            "سبق استخدام الملف أو انتهت صلاحيته. اختر الملف مجدداً.",
          ),
        );
    } catch (error) {
      if (
        owner === generation.current &&
        scopeRef.current === startScope &&
        accessKeyRef.current === startAccessKey
      )
        showError(error);
    }
  }
  function submitReceipt(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const evidenceId = stagedEvidence.receipt_source_document;
    if (
      !po ||
      !evidenceId ||
      pending ||
      !accessRef.current.write_operations.includes("F06-API-006")
    )
      return;
    const items = po.body.data.lines.flatMap((line) => {
      const draft = receiveDrafts[line.id];
      if (!draft?.selected) return [];
      const quantity = Number(draft.quantity);
      if (
        !Number.isInteger(quantity) ||
        quantity < 1 ||
        quantity > line.remaining_qty
      )
        return [];
      return [
        {
          po_line_id: line.id,
          received_qty: quantity,
          ...(draft.manufacturerLot.trim()
            ? { manufacturer_lot: draft.manufacturerLot.trim() }
            : {}),
          ...(draft.expiryDate ? { expiry_date: draft.expiryDate } : {}),
          ...(draft.manufacturedDate
            ? { manufactured_date: draft.manufacturedDate }
            : {}),
        },
      ];
    });
    if (items.length === 0) return;
    const localDate = new Date(receivedAt);
    if (!Number.isFinite(localDate.getTime())) return;
    const body: ReceiptInput = {
      purchase_order_id: po.body.data.id,
      source_document_id: evidenceId,
      received_at: localDate.toISOString(),
      items,
    };
    const intent: Pending = {
      kind: "receive",
      body,
      etag: po.etag ?? "",
      key: newKey(),
      scope,
      accessKey,
    };
    setPending(intent);
    void run(intent);
  }
  function submitQC(result: "release" | "reject" | "block") {
    if (!receipt?.etag || !lineId || pending || !canQC || !reason.trim())
      return;
    if (
      result === "release" &&
      (!canRelease || !stagedEvidence.qc_inspection_record)
    )
      return;
    const selectedLine = receipt.body.data.items.find(
      (item) => item.id === lineId,
    );
    const uninspected = selectedLine?.qc_summary?.uninspected_qty ?? 0;
    if (!selectedLine || Number(quantity) > uninspected) return;
    const body: QCInput = {
      items: [
        {
          line_id: lineId,
          quantity: Number(quantity),
          result,
          reason: reason.trim(),
          ...(canStageQC && stagedEvidence.qc_inspection_record
            ? { evidence_id: stagedEvidence.qc_inspection_record }
            : {}),
        },
      ],
    };
    const intent: Pending = {
      kind: "qc",
      id: receiptId,
      body,
      etag: receipt.etag,
      key: newKey(),
      scope,
      accessKey,
    };
    setPending(intent);
    void run(intent);
  }
  function submitHold(event: React.FormEvent) {
    event.preventDefault();
    if (!lot?.etag || !lineId) return;
    const qcRecord = receipt?.body.data.items
      .flatMap((item) => item.qc_records ?? [])
      .find((record) => record.id === qcId && record.result === "block");
    if (!qcRecord) {
      setNotice(
        t(
          "Select a blocking QC record from the receipt detail.",
          "اختر سجل حظر QC من تفاصيل الإيصال.",
        ),
      );
      return;
    }
    const body = {
      source_qc_record_id: qcRecord.id,
      reason,
      ...(stagedEvidence.lot_hold_reason
        ? { evidence_id: stagedEvidence.lot_hold_reason }
        : {}),
    };
    const intent: Pending = {
      kind: "hold",
      id: lotId,
      body,
      etag: lot.etag,
      key: newKey(),
      scope,
      accessKey,
    };
    setPending(intent);
    void run(intent);
  }

  return (
    <section className="admin-card" aria-labelledby="receiving-title">
      <header>
        <h2 id="receiving-title">
          {t("Receiving, QC & lots", "الاستلام وفحص الجودة والدفعات")}
        </h2>
        <p>
          {t(
            "Incoming stock stays in quarantine until an authorized inspection releases it.",
            "تظل الكميات الواردة في الحجر حتى يتم تسجيل فحص معتمد وإتاحتها للبيع.",
          )}
        </p>
      </header>
      {notice && <p role="status">{notice}</p>}
      {pending && (
        <button
          className="admin-button-secondary"
          type="button"
          disabled={
            busy || pending.scope !== scope || pending.accessKey !== accessKey
          }
          onClick={() => void run(pending)}
        >
          {t("Retry saved request", "إعادة الطلب المحفوظ")}
        </button>
      )}
      {(canLots || canReceipts) && (
        <div className="receiving-columns">
          {canLots && (
            <section>
              <h3>{t("Inventory lots", "دفعات المخزون")}</h3>
              <button
                className="admin-button-secondary"
                type="button"
                onClick={() => void refreshLists()}
              >
                {t("Refresh", "تحديث")}
              </button>
              {lotsFailed ? (
                <p className="admin-hint">
                  {t(
                    "This list could not be read. The notice above says why.",
                    "تعذرت قراءة هذه القائمة. الإشعار أعلاه يوضح السبب.",
                  )}
                </p>
              ) : lots === null ? (
                <p className="admin-hint">{t("Loading…", "جارٍ التحميل…")}</p>
              ) : lots.length === 0 ? (
                <p className="admin-hint">
                  {t(
                    "Nothing has been received yet. A lot appears here when a purchase-order line is received against it, so the order comes first.",
                    "لم يُستلم شيء بعد. تظهر الدفعة هنا عندما يُستلم بند من أمر شراء مقابلها، فيأتي أمر الشراء أولاً.",
                  )}
                </p>
              ) : (
                <ul>
                  {lots.map((item) => (
                    <li key={item.id}>
                      {canLotDetail ? (
                        <button
                          className="admin-table-action"
                          type="button"
                          onClick={() => void loadLot(item.id)}
                        >
                          {item.internal_code} · {item.sku_id}
                        </button>
                      ) : (
                        <span>
                          {item.internal_code} · {item.sku_id}
                        </span>
                      )}{" "}
                      — {t("Released physical", "مفرج عنه فعلياً")}:{" "}
                      {item.stock.released_qty}, {t("Available", "متاح")}:{" "}
                      {item.stock.available_qty}, {t("Quarantine", "حجر")}:{" "}
                      {item.stock.quarantine_qty}, {t("Blocked", "محظور")}:{" "}
                      {item.stock.blocked_qty}
                      {item.blocked
                        ? ` · ${item.block_reason ?? t("Protected", "محمي")}`
                        : ""}
                      {canLedger && (
                        <>
                          {" "}
                          <button
                            className="admin-table-action"
                            type="button"
                            onClick={() => void loadLedger(1, item.id)}
                          >
                            {t("Ledger", "السجل")}
                          </button>
                        </>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          )}
          {canReceipts && (
            <section>
              <h3>{t("Receipts", "الإيصالات")}</h3>
              <button
                className="admin-button-secondary"
                type="button"
                onClick={() => void refreshLists()}
              >
                {t("Refresh", "تحديث")}
              </button>
              {receiptsFailed ? (
                <p className="admin-hint">
                  {t(
                    "This list could not be read. The notice above says why.",
                    "تعذرت قراءة هذه القائمة. الإشعار أعلاه يوضح السبب.",
                  )}
                </p>
              ) : receipts === null ? (
                <p className="admin-hint">{t("Loading…", "جارٍ التحميل…")}</p>
              ) : receipts.length === 0 ? (
                <p className="admin-hint">
                  {t(
                    "No receipt has been recorded yet. A receipt appears here once a delivery is received, and it is what the QC release and the ledger refer to.",
                    "لم يُسجّل أي إيصال بعد. يظهر الإيصال هنا عندما تُستلم شحنة، وهو ما يشير إليه الإفراج عن فحص الجودة والسجل.",
                  )}
                </p>
              ) : (
                <ul>
                  {receipts.map((item) => (
                    <li key={item.id}>
                      {canReceiptDetail ? (
                        <button
                          className="admin-table-action"
                          type="button"
                          onClick={() => void loadReceipt(item.id)}
                        >
                          {item.receipt_number} · {item.status}
                        </button>
                      ) : (
                        <span>
                          {item.receipt_number} · {item.status}
                        </span>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          )}
        </div>
      )}
      {canLedger && (
        <section aria-label={t("Movement ledger", "سجل الحركة")}>
          <h3>{t("Movement ledger", "سجل الحركة")}</h3>
          <p>
            {t(
              "Every change to a balance, with what caused it. A balance says how much is there; this says why it changed.",
              "كل تغيير في الرصيد ومسببه. الرصيد يقول كم الموجود، وهذا يقول لماذا تغيّر.",
            )}
          </p>
          <form
            onSubmit={(event) => {
              event.preventDefault();
              void loadLedger();
            }}
          >
            <label>
              {t("Lot ID", "معرّف الدفعة")}
              <input
                inputMode="numeric"
                value={ledgerLot}
                onChange={(event) => setLedgerLot(event.target.value)}
              />
            </label>
            <label>
              {t("From", "من")}
              <input
                type="date"
                value={ledgerFrom}
                onChange={(event) => setLedgerFrom(event.target.value)}
              />
            </label>
            <label>
              {t("To", "إلى")}
              <input
                type="date"
                value={ledgerTo}
                onChange={(event) => setLedgerTo(event.target.value)}
              />
            </label>
            <button className="admin-button-secondary" type="submit">
              {t("Load the ledger", "حمّل السجل")}
            </button>
          </form>
          {ledger.length > 0 && (
            <p>
              {t(
                `Showing ${ledger.length} of ${ledgerShown.total} movements`,
                `يظهر ${ledger.length} من ${ledgerShown.total} حركة`,
              )}
            </p>
          )}
          <ul>
            {ledger.map((row) => (
              <li key={row.id}>
                <span dir="ltr">{formatMoment(row.occurred_at, ar)}</span> ·{" "}
                {row.movement_type}
                {" · "}
                <span dir="ltr">{deltas(row)}</span>
                {" · "}
                {row.source_type} <span dir="ltr">{row.source_id}</span>
                {row.reason === null ? "" : ` · ${row.reason}`}
              </li>
            ))}
          </ul>
          {ledgerShown.more && (
            <button
              className="admin-table-action"
              type="button"
              onClick={() => void loadLedger(ledgerShown.page + 1)}
            >
              {t("Show the rest", "اعرض الباقي")}
            </button>
          )}
        </section>
      )}
      {canPO && (
        <section>
          <h3>{t("Committed purchase order", "أمر شراء معتمد")}</h3>
          <form onSubmit={lookupPO}>
            <label>
              {t("Purchase order ID", "معرّف أمر الشراء")}
              <input
                inputMode="numeric"
                value={poId}
                onChange={(event) => setPoId(event.target.value)}
                required
              />
            </label>
            <button className="admin-button-secondary">
              {t("Load", "تحميل")}
            </button>
          </form>
          {canPO && po && (
            <div>
              <p>
                {po.body.data.id} · {po.body.data.status}
              </p>
              <ul>
                {po.body.data.lines.map((line) => (
                  <li key={line.id}>
                    {line.sku_id}: {line.remaining_qty} / {line.ordered_qty}
                  </li>
                ))}
              </ul>
            </div>
          )}
        </section>
      )}
      {stageTypes.length > 0 && (
        <form onSubmit={stageEvidence} className="receiving-stage">
          <h3>{t("Stage typed evidence", "تجهيز دليل محدد النوع")}</h3>
          <label>
            {t("Evidence type", "نوع الدليل")}
            <select
              value={stageType}
              onChange={(event) => {
                setStageType(event.target.value as EvidenceType);
                setFile(null);
              }}
            >
              {stageTypes.includes("receipt_source_document") && (
                <option value="receipt_source_document">
                  {t("Receipt source document", "مستند مصدر الإيصال")}
                </option>
              )}
              {stageTypes.includes("qc_inspection_record") && (
                <option value="qc_inspection_record">
                  {t("QC inspection record", "سجل فحص الجودة")}
                </option>
              )}
            </select>
          </label>
          <label>
            {t("Evidence file", "ملف الدليل")}
            <input
              type="file"
              accept="application/pdf,image/jpeg,image/png"
              onChange={(event) => {
                setFile(event.target.files?.[0] ?? null);
                setStagedEvidence((current) => ({
                  ...current,
                  [stageType]: undefined,
                }));
              }}
              required
            />
          </label>
          <button className="admin-button-secondary" disabled={!file || busy}>
            {t("Stage file", "تجهيز الملف")}
          </button>
          {stagedEvidence[stageType] && (
            <p>
              {t("Authorized evidence ID", "معرّف الدليل المصرح")}:{" "}
              {stagedEvidence[stageType]}
            </p>
          )}
        </form>
      )}
      {canReceive && canPO && po && (
        <form onSubmit={submitReceipt}>
          <h3>
            {t("Record partial or full receipt", "تسجيل استلام جزئي أو كامل")}
          </h3>
          {po.body.data.lines.map((line) => {
            const draft = receiveDrafts[line.id] ?? {
              selected: false,
              quantity: "1",
              manufacturerLot: "",
              expiryDate: "",
              manufacturedDate: "",
            };
            return (
              <fieldset
                key={line.id}
                disabled={line.remaining_qty === 0 || busy || Boolean(pending)}
              >
                <legend>
                  {line.sku_id} · {line.remaining_qty}{" "}
                  {t("remaining", "متبقية")}
                </legend>
                <label>
                  <input
                    type="checkbox"
                    checked={draft.selected}
                    onChange={(event) =>
                      setReceiveDrafts((current) => ({
                        ...current,
                        [line.id]: { ...draft, selected: event.target.checked },
                      }))
                    }
                  />{" "}
                  {t("Receive this line", "استلام هذا السطر")}
                </label>
                <label>
                  {t("Quantity", "الكمية")}
                  <input
                    type="number"
                    min="1"
                    max={line.remaining_qty}
                    value={draft.quantity}
                    onChange={(event) =>
                      setReceiveDrafts((current) => ({
                        ...current,
                        [line.id]: { ...draft, quantity: event.target.value },
                      }))
                    }
                  />
                </label>
                <label>
                  {t("Manufacturer lot", "دفعة الشركة المصنعة")}
                  <input
                    maxLength={100}
                    value={draft.manufacturerLot}
                    onChange={(event) =>
                      setReceiveDrafts((current) => ({
                        ...current,
                        [line.id]: {
                          ...draft,
                          manufacturerLot: event.target.value,
                        },
                      }))
                    }
                  />
                </label>
                <label>
                  {t("Expiry date", "تاريخ الانتهاء")}
                  <input
                    type="date"
                    value={draft.expiryDate}
                    onChange={(event) =>
                      setReceiveDrafts((current) => ({
                        ...current,
                        [line.id]: { ...draft, expiryDate: event.target.value },
                      }))
                    }
                  />
                </label>
                <label>
                  {t("Manufactured date", "تاريخ التصنيع")}
                  <input
                    type="date"
                    value={draft.manufacturedDate}
                    onChange={(event) =>
                      setReceiveDrafts((current) => ({
                        ...current,
                        [line.id]: {
                          ...draft,
                          manufacturedDate: event.target.value,
                        },
                      }))
                    }
                  />
                </label>
              </fieldset>
            );
          })}
          <label>
            {t("Actual receipt date and time", "تاريخ ووقت الاستلام الفعلي")}
            <input
              type="datetime-local"
              value={receivedAt}
              onChange={(event) => setReceivedAt(event.target.value)}
              required
            />
          </label>
          <button
            className="admin-button"
            disabled={
              busy ||
              Boolean(pending) ||
              !stagedEvidence.receipt_source_document ||
              !po.etag
            }
          >
            {t("Receive into quarantine", "استلام إلى الحجر")}
          </button>
        </form>
      )}
      {canReceiptDetail && receipt && (
        <section>
          <h3>
            {receipt.body.data.receipt_number} · {receipt.body.data.status}
          </h3>
          <p>
            {t("Source document", "مستند المصدر")}:{" "}
            {receipt.body.data.source_document_id}
          </p>
          <label>
            {t("Receipt line", "سطر الإيصال")}
            <select
              value={lineId}
              onChange={(event) => setLineId(event.target.value)}
            >
              <option value="">—</option>
              {receipt.body.data.items
                .filter((item) => (item.qc_summary?.uninspected_qty ?? 0) > 0)
                .map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.id} · {item.qc_summary?.uninspected_qty}{" "}
                    {t("uninspected", "غير مفحوصة")}
                  </option>
                ))}
            </select>
          </label>
          {receipt.body.data.items.map((item) => (
            <div key={item.id}>
              <p>
                {item.lot_id}:{" "}
                {item.qc_summary
                  ? `${t("unresolved", "غير محسوم")} ${item.qc_summary.unresolved_qty}`
                  : t("QC pending", "فحص الجودة معلق")}
              </p>
              {item.pricing_cost &&
                access.procurement_evidence_types?.["F14-API-034"]?.includes(
                  "receipt_pricing_cost",
                ) && (
                  <ReceiptPricingCostPanel
                    key={`${scope}:${accessKey}:${item.id}`}
                    initial={item.pricing_cost}
                    onAuthorizationFailure={onAuthorizationFailure}
                  />
                )}
              {(item.qc_records ?? []).map((record) => (
                <p key={record.id}>
                  {record.result} · {record.quantity} · {record.id}
                </p>
              ))}
            </div>
          ))}
          {canQC && (
            <div>
              <label>
                {t("QC quantity", "كمية الفحص")}
                <input
                  type="number"
                  min="1"
                  max={
                    receipt.body.data.items.find((item) => item.id === lineId)
                      ?.qc_summary?.uninspected_qty ?? 0
                  }
                  value={quantity}
                  onChange={(event) => setQuantity(event.target.value)}
                  required
                />
              </label>
              <label>
                {t("Reason", "السبب")}
                <input
                  value={reason}
                  maxLength={500}
                  onChange={(event) => setReason(event.target.value)}
                  required
                />
              </label>
              <div className="admin-actions">
                <button
                  className="admin-button-secondary"
                  type="button"
                  disabled={
                    busy ||
                    Boolean(pending) ||
                    !receipt.etag ||
                    !reason.trim() ||
                    Number(quantity) >
                      (receipt.body.data.items.find(
                        (item) => item.id === lineId,
                      )?.qc_summary?.uninspected_qty ?? 0)
                  }
                  onClick={() => submitQC("reject")}
                >
                  {t("Reject quantity", "رفض الكمية")}
                </button>
                <button
                  className="admin-button-secondary"
                  type="button"
                  disabled={
                    busy ||
                    Boolean(pending) ||
                    !receipt.etag ||
                    !reason.trim() ||
                    Number(quantity) >
                      (receipt.body.data.items.find(
                        (item) => item.id === lineId,
                      )?.qc_summary?.uninspected_qty ?? 0)
                  }
                  onClick={() => submitQC("block")}
                >
                  {t("Block pending QC quantity", "حظر كمية فحص معلقة")}
                </button>
                {canRelease ? (
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={
                      busy ||
                      Boolean(pending) ||
                      !receipt.etag ||
                      !lineId ||
                      !reason.trim() ||
                      !stagedEvidence.qc_inspection_record ||
                      !Number.isInteger(Number(quantity)) ||
                      Number(quantity) < 1 ||
                      Number(quantity) >
                        (receipt.body.data.items.find(
                          (item) => item.id === lineId,
                        )?.qc_summary?.uninspected_qty ?? 0)
                    }
                    onClick={() => submitQC("release")}
                  >
                    {t(
                      "Record inspection pass and release quantity",
                      "تسجيل نجاح الفحص وإتاحة الكمية للبيع",
                    )}
                  </button>
                ) : (
                  <p>
                    {t(
                      "Release is unavailable under the current approval.",
                      "الإفراج غير متاح وفق الاعتماد الحالي.",
                    )}
                  </p>
                )}
              </div>
            </div>
          )}
        </section>
      )}
      {canLotDetail && lot && (
        <section>
          <h3>
            {lot.body.data.internal_code} · {lot.body.data.sku_id}
          </h3>
          <p>
            {t("Physical", "فعلي")}: {lot.body.data.stock.physical_qty};{" "}
            {t("Available", "متاح")}: {lot.body.data.stock.available_qty}
          </p>
          <ul>
            {(lot.body.data.active_holds ?? []).map(
              (hold: {
                hold_event_id: string;
                reason: string;
                scope: string;
              }) => (
                <li key={hold.hold_event_id}>
                  {hold.scope}: {hold.reason}
                </li>
              ),
            )}
          </ul>
          {canUnblock && lot.body.data.blocked && release === null && (
            <button
              className="admin-button-secondary"
              type="button"
              disabled={busy || !lot.etag}
              onClick={() =>
                void beginRelease(lot.body.data.id, lot.etag ?? "")
              }
            >
              {t("Release the hold", "ارفع الحجز")}
            </button>
          )}
          {release !== null && (
            <form
              aria-label={t("Release the hold", "ارفع الحجز")}
              onSubmit={(event) => {
                event.preventDefault();
                void confirmRelease();
              }}
            >
              <p role="alert">
                {release.lotCount === 1
                  ? t(
                      "This lifts the hold on one lot. It moves to quarantine, and it cannot be sold until it is inspected again.",
                      "هذا يرفع الحجز عن دفعة واحدة. تنتقل إلى الحجر، ولا يمكن بيعها حتى تُفحص من جديد.",
                    )
                  : t(
                      `This lifts a consignment hold covering ${release.lotCount} lots. All ${release.lotCount} move to quarantine, and none of them can be sold until it is inspected again.`,
                      `هذا يرفع حجزًا يشمل ${release.lotCount} دفعة. تنتقل الدفعات كلها إلى الحجر، ولا يمكن بيع أي منها حتى تُفحص من جديد.`,
                    )}
              </p>
              <label>
                {t("Why the hold is being lifted", "سبب رفع الحجز")}
                <input
                  value={release.reason}
                  maxLength={500}
                  required
                  disabled={release.busy}
                  onChange={(event) =>
                    setRelease({ ...release, reason: event.target.value })
                  }
                />
              </label>
              <button
                className="admin-button-secondary"
                type="submit"
                disabled={release.busy}
              >
                {t("Confirm the release", "أكّد رفع الحجز")}
              </button>
              <button
                className="admin-button-secondary"
                type="button"
                disabled={release.busy}
                onClick={() => setRelease(null)}
              >
                {t("Cancel", "إلغاء")}
              </button>
              {release.error !== null && <p role="alert">{release.error}</p>}
            </form>
          )}
          {released !== null && (
            <p role="status">
              {t(
                `Hold lifted. ${released.lotCount} lot(s) are in quarantine, and none of them is sellable until it is inspected again.`,
                `رُفع الحجز. ${released.lotCount} دفعة في الحجر، ولا يمكن بيع أي منها حتى تُفحص من جديد.`,
              )}
            </p>
          )}
          {canHold && (
            <form onSubmit={submitHold}>
              <label>
                {t("Blocking QC record ID", "معرّف سجل QC الحاظر")}
                <input
                  value={qcId}
                  onChange={(event) => setQcId(event.target.value)}
                  required
                />
              </label>
              <label>
                {t("Protective reason", "سبب الحماية")}
                <input
                  value={reason}
                  maxLength={500}
                  onChange={(event) => setReason(event.target.value)}
                  required
                />
              </label>
              <button
                className="admin-button-secondary"
                disabled={busy || !lot.etag}
              >
                {t("Protect this lot", "حماية هذه الدفعة")}
              </button>
            </form>
          )}
        </section>
      )}
    </section>
  );
}

/**
 * The buckets a movement touched, as the signed strings the server sends.
 *
 * Zero buckets are left out: a receipt moves quarantine only, and printing two zeros beside it would bury the
 * one number that changed.
 */
function deltas(row: Movement): string {
  const named: Array<[string, string]> = [
    ["released", row.released_delta],
    ["quarantine", row.quarantine_delta],
    ["blocked", row.blocked_delta],
  ];

  return named
    .filter(([, value]) => value !== "0")
    .map(
      ([bucket, value]) =>
        `${bucket} ${value.startsWith("-") ? value : `+${value}`}`,
    )
    .join(", ");
}
