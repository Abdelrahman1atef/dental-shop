import { SupplierPanel } from "./SupplierPanel";
import type { Submission } from "./supplierApi";
import { useCallback, useEffect, useId, useRef, useState } from "react";
import type { ReactNode } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { ZodError } from "zod";
import {
  catalogApi,
  prepareCategoryInput,
  prepareSkuInput,
  type Category,
  type Sku,
} from "./catalogApi";
import { CatalogEvidencePanel } from "./CatalogEvidencePanel";
import { CatalogPricePanel } from "./CatalogPricePanel";
import { SkuAxesPanel } from "./SkuAxesPanel";
import { SkuPublicationPanel } from "./SkuPublicationPanel";
import { SkuGroupSiblingsPanel } from "./SkuGroupSiblingsPanel";

/**
 * A table wide enough to scroll on a phone, with the edge saying there is more.
 *
 * The catalogue rows carry six columns; on a 390px screen the last ones sat past the frame with nothing to say so, and
 * a table that ends exactly at the screen edge reads as the whole table. The first column is pinned, so the code stays
 * with its row while the rest moves.
 */
function ScrollTable({
  direction,
  children,
}: {
  direction: "rtl" | "ltr";
  children: ReactNode;
}) {
  const scroller = useRef<HTMLDivElement>(null);
  const [edgeHint, setEdgeHint] = useState(false);
  const measureEdge = useCallback(() => {
    const element = scroller.current;
    if (!element) return;
    const hidden = element.scrollWidth - element.clientWidth;
    setEdgeHint(hidden > 1 && Math.abs(element.scrollLeft) < hidden - 1);
  }, []);
  useEffect(() => {
    measureEdge();
    window.addEventListener("resize", measureEdge);
    return () => window.removeEventListener("resize", measureEdge);
  }, [measureEdge, children]);
  return (
    <div className="admin-table-scroll">
      <div
        className="admin-table-wrap"
        role="region"
        aria-label={direction === "rtl" ? "الأصناف المسودة" : "Draft items"}
        tabIndex={0}
        ref={scroller}
        onScroll={measureEdge}
      >
        {children}
      </div>
      {edgeHint ? (
        <div
          aria-hidden="true"
          className={`admin-table-fade admin-table-fade-${
            direction === "rtl" ? "left" : "right"
          }`}
        />
      ) : null}
    </div>
  );
}

type Access = { read_operations: string[]; write_operations: string[] };
type Intent = {
  key: string;
  body: string;
  principal: string;
  kind: "category" | "sku";
  attempts: number;
};
const intents = new Map<string, Intent>();
const intentListeners = new Set<(key: string) => void>();
const notifyIntent = (key: string) =>
  intentListeners.forEach((listener) => listener(key));

export function clearDraftCatalogIntents(principal: string) {
  for (const key of intents.keys())
    if (key.startsWith(`${principal}:`)) {
      intents.delete(key);
      notifyIntent(key);
    }
}

export function DraftCatalog({
  id,
  access,
  scope = "unknown",
  stockRead = false,
  loadAvailability,
  freshProof = true,
  onAuthorizationFailure,
}: {
  id?: string;
  access: Access;
  scope?: string;
  /**
   * Whether the session still holds a fresh proof. Both publishing steps need one, and the shell owns the clock, so
   * it is passed in rather than read here.
   */
  freshProof?: boolean;
  /** Whether the session also holds the per-SKU stock read (F06-API-025), which is where the quantity comes from. */
  stockRead?: boolean;
  /**
   * Reads every SKU's available quantity. Passed in by the shell rather than imported, because a catalogue screen
   * must not depend on the stock feature's module to show a number the stock feature owns.
   */
  loadAvailability?: (signal?: AbortSignal) => Promise<Map<string, number>>;
  onAuthorizationFailure?: () => Promise<boolean>;
}) {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const ar = i18n.resolvedLanguage !== "en";
  const tr = (en: string, arabic: string) => (ar ? arabic : en);
  const statusText = (status: Sku["publication_status"]) =>
    status === "draft"
      ? tr("Draft", "مسودة")
      : status === "review"
        ? tr("In review", "قيد المراجعة")
        : status === "published"
          ? tr("Published", "منشور")
          : tr("Disabled", "معطل");
  const [showSuppliers, setShowSuppliers] = useState(false);
  const [source, setSource] = useState<Submission>();
  const [categoryPage, setCategoryPage] = useState(1);
  const [skuPage, setSkuPage] = useState(1);
  const [categorySearch, setCategorySearch] = useState("");
  const [skuSearch, setSkuSearch] = useState("");
  const [categorySort, setCategorySort] = useState("id");
  const [skuSort, setSkuSort] = useState("id");
  const [categoryParentId, setCategoryParentId] = useState("");
  const [categoryActive, setCategoryActive] = useState("");
  const [skuCategoryId, setSkuCategoryId] = useState("");
  const [skuPublicationStatus, setSkuPublicationStatus] = useState("");
  const [sortDirection, setSortDirection] = useState<"asc" | "desc">("desc");
  const [pageSize, setPageSize] = useState(20);
  // The create form opens on request: it used to be open on every visit, which put ten fields between the reader and
  // the list they came for.
  const [creating, setCreating] = useState<{ category: boolean; sku: boolean }>(
    {
      category: false,
      sku: false,
    },
  );
  const [categoryOptionSearch, setCategoryOptionSearch] = useState("");
  const [parentSelection, setParentSelection] = useState("");
  const [skuCategorySelection, setSkuCategorySelection] = useState("");
  const skuCategorySelectionRef = useRef(skuCategorySelection);
  const setSkuCategorySelectionCurrent = (value: string) => {
    skuCategorySelectionRef.current = value;
    setSkuCategorySelection(value);
  };
  const [message, setMessage] = useState("");
  const [, setIntentRevision] = useState(0);
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const pendingOperation = useRef<object | null>(null);
  const permissionScope =
    [...access.read_operations].sort().join(",") +
    "|" +
    [...access.write_operations].sort().join(",");
  const authStamp = `${scope}|${permissionScope}`;
  const currentAuthStamp = useRef(authStamp);
  currentAuthStamp.current = authStamp;
  const priorAuthStamp = useRef(authStamp);
  const [selectedCategory, setSelectedCategory] = useState<{
    row: Category;
    etag: string;
  }>();
  const [selectedSku, setSelectedSku] = useState<{ row: Sku; etag: string }>();
  const selectedSkuRef = useRef(selectedSku);
  selectedSkuRef.current = selectedSku;
  const skuRefresh = useRef<
    { controller: AbortController; generation: number } | undefined
  >(undefined);
  const [rebasedDraft, setRebasedDraft] = useState<{
    kind: "category" | "sku";
    id: string;
    values: Record<string, unknown>;
  }>();
  const [conflicted, setConflicted] = useState<"category" | "sku" | undefined>(
    undefined,
  );
  const detailRequest = useRef<
    { generation: number; controller: AbortController } | undefined
  >(undefined);
  const authorizationEpoch = useRef(0);
  const [readBlockedStamp, setReadBlockedStamp] = useState<string | undefined>(
    undefined,
  );
  const blockedStampRef = useRef<string | undefined>(undefined);
  const revalidationAttemptStamp = useRef<string | undefined>(undefined);
  const revalidationPromise = useRef<Promise<boolean> | undefined>(undefined);
  const categoryForm = useRef<HTMLFormElement>(null);
  const skuForm = useRef<HTMLFormElement>(null);
  // The bar stands outside the form so it can outlive the form's box; it names the form it submits.
  const skuFormId = useId();
  // The bar exists only while the pair at the end of the form is off-screen: two identical save pairs on one
  // screen is the ambiguity the bar was meant to remove.
  const [barVisible, setBarVisible] = useState(false);
  // The bar says whether this form holds edits the bar would save. It compares the form to the row it was loaded
  // from, so "no changes" is a fact about the fields rather than a guess from the last keystroke.
  const [skuDirty, setSkuDirty] = useState(false);
  const checkSkuDirty = useCallback(() => {
    const form = skuForm.current;
    if (!form) return;
    const row = selectedSku?.row as unknown as
      Record<string, unknown> | undefined;
    let dirty = false;
    new FormData(form).forEach((value, key) => {
      if (dirty) return;
      const before = row?.[key];
      const loaded =
        before === null || before === undefined ? "" : String(before);
      if (String(value) !== loaded) dirty = true;
    });
    setSkuDirty(dirty);
  }, [selectedSku]);
  // A callback ref, not an effect: the form is committed in a later render than the state change that opens it, so an
  // effect keyed on that state can run before the pair exists and never run again.
  const detachInlineSave = useRef<(() => void) | undefined>(undefined);
  const attachInlineSave = useCallback((node: HTMLDivElement | null) => {
    detachInlineSave.current?.();
    detachInlineSave.current = undefined;
    if (!node) return;
    // Only once the reader has scrolled past the pair: a bar for an action that is still below them is a second save
    // on the same screen, which is the ambiguity this bar exists to remove.
    const update = (bottom: number) => setBarVisible(bottom <= 0);
    const measure = () => update(node.getBoundingClientRect().bottom);
    const observer =
      typeof IntersectionObserver === "undefined"
        ? undefined
        : new IntersectionObserver(
            ([entry]) => update(entry.boundingClientRect.bottom),
            { rootMargin: "0px" },
          );
    // The observer delivers its first entry on observe, so nothing here measures eagerly: in jsdom every rect is
    // zero, and an eager measure would mount the bar in a test that is asserting it stays away.
    observer?.observe(node);
    // The observer is not the load-bearing path here, and this says so rather than pretending otherwise. Measured in
    // Chromium: it attaches twice (React StrictMode) and delivers exactly one callback, the initial entry taken while
    // the pair was still below the viewport, then nothing when the pair crossed above it (takeRecords stayed empty).
    // With the observer alone the bar never appears. The listener below measures the same element and writes the same
    // boolean, so the two cannot disagree about the value; it is what makes the bar appear at all. The observer is
    // therefore redundant rather than wrong: it differs from the listener in latency, not in answer.
    window.addEventListener("scroll", measure, { passive: true });
    window.addEventListener("resize", measure);
    detachInlineSave.current = () => {
      observer?.disconnect();
      window.removeEventListener("scroll", measure);
      window.removeEventListener("resize", measure);
      // The pair is gone, so nothing is known about where it was: leaving the bar up over a form that is no longer
      // there offered a Save for nothing. An observer entry for a node with no layout reports bottom 0, and 0 <= 0
      // reads as "scrolled past", which is the same trap from the other side.
      setBarVisible(false);
    };
  }, []);
  const canReadCategories = access.read_operations.includes("F02-API-007");
  const canReadCategoryDetail = access.read_operations.includes("F02-API-008");
  const canReadSkus = access.read_operations.includes("F02-API-011");
  const canReadSkuDetail = access.read_operations.includes("F02-API-012");
  const accessBlocked = readBlockedStamp === authStamp;
  const canCreateCategory =
    !accessBlocked && access.write_operations.includes("F02-API-009");
  const canEditCategory =
    !accessBlocked && access.write_operations.includes("F02-API-010");
  const canCreateSku =
    !accessBlocked && access.write_operations.includes("F02-API-013");
  const canEditSku =
    !accessBlocked && access.write_operations.includes("F02-API-014");
  function guardedCatalogRead<T>(read: () => Promise<T>): Promise<T> {
    return read().catch((error: unknown) => {
      if (
        error instanceof ApiError &&
        (error.status === 401 ||
          error.status === 403 ||
          error.code === "MFA_REQUIRED")
      )
        blockAndRevalidate(error);
      throw error;
    });
  }
  // The three numbers he needs before choosing what to work on: one read per state, counting only.
  const countsQuery = useQuery({
    queryKey: ["catalog", scope, "counts", permissionScope],
    enabled: canReadSkus && !accessBlocked,
    queryFn: async ({ signal }: { signal: AbortSignal }) => {
      const [draft, review, published] = await Promise.all(
        (["draft", "review", "published"] as const).map((status) =>
          catalogApi.skus(
            { publication_status: status, page: 1, per_page: 1 },
            signal,
          ),
        ),
      );
      return {
        draft: draft.body.pagination.total,
        review: review.body.pagination.total,
        published: published.body.pagination.total,
      };
    },
    retry: false,
  });

  // The quantity in each row is the server's, from the same read the stock screen shows. Without that grant the
  // column says nothing rather than zero.
  const stockQuery = useQuery({
    queryKey: ["catalog", scope, "stock", permissionScope],
    enabled:
      canReadSkus &&
      stockRead &&
      !accessBlocked &&
      loadAvailability !== undefined,
    queryFn: ({ signal }: { signal: AbortSignal }) => loadAvailability!(signal),
    retry: false,
  });

  const availableFor = (skuId: string) => stockQuery.data?.get(skuId);

  const categoriesQuery = useQuery({
    queryKey: [
      "catalog",
      scope,
      permissionScope,
      "categories",
      categoryPage,
      pageSize,
      categorySearch,
      categoryParentId,
      categoryActive,
      categorySort,
      sortDirection,
      i18n.resolvedLanguage,
    ],
    enabled: canReadCategories && readBlockedStamp !== authStamp,
    queryFn: ({ signal }) =>
      guardedCatalogRead(() =>
        catalogApi.categories(
          {
            page: categoryPage,
            per_page: pageSize,
            ...(categorySearch.trim() ? { search: categorySearch.trim() } : {}),
            ...(categoryParentId ? { parent_id: categoryParentId } : {}),
            ...(categoryActive ? { active: categoryActive } : {}),
            sort_by: categorySort,
            sort_direction: sortDirection,
          },
          signal,
        ),
      ),
    retry: false,
  });
  const skusQuery = useQuery({
    queryKey: [
      "catalog",
      scope,
      permissionScope,
      "skus",
      skuPage,
      pageSize,
      skuSearch,
      skuCategoryId,
      skuPublicationStatus,
      skuSort,
      sortDirection,
      i18n.resolvedLanguage,
    ],
    enabled: canReadSkus && readBlockedStamp !== authStamp,
    queryFn: ({ signal }) =>
      guardedCatalogRead(() =>
        catalogApi.skus(
          {
            page: skuPage,
            per_page: pageSize,
            ...(skuSearch.trim() ? { search: skuSearch.trim() } : {}),
            ...(skuCategoryId ? { category_id: skuCategoryId } : {}),
            ...(skuPublicationStatus
              ? { publication_status: skuPublicationStatus }
              : {}),
            sort_by: skuSort,
            sort_direction: sortDirection,
          },
          signal,
        ),
      ),
    retry: false,
  });
  const parentsQuery = useQuery({
    queryKey: [
      "catalog",
      scope,
      access.read_operations,
      "category-options",
      categoryOptionSearch,
      i18n.resolvedLanguage,
    ],
    enabled:
      canReadCategories &&
      readBlockedStamp !== authStamp &&
      (canCreateCategory || canEditCategory || canCreateSku || canEditSku),
    queryFn: ({ signal }) =>
      guardedCatalogRead(() =>
        catalogApi.categories(
          {
            page: 1,
            per_page: 100,
            ...(categoryOptionSearch.trim()
              ? { search: categoryOptionSearch.trim() }
              : {}),
            sort_by: "name_en",
            sort_direction: "asc",
          },
          signal,
        ),
      ),
    retry: false,
  });
  const selectedParentQuery = useQuery({
    queryKey: [
      "catalog",
      scope,
      permissionScope,
      "selected-parent",
      parentSelection,
      i18n.resolvedLanguage,
    ],
    enabled:
      canReadCategoryDetail &&
      !!parentSelection &&
      readBlockedStamp !== authStamp,
    queryFn: ({ signal }) =>
      guardedCatalogRead(() => catalogApi.category(parentSelection, signal)),
    retry: false,
  });
  const selectedSkuCategoryQuery = useQuery({
    queryKey: [
      "catalog",
      scope,
      permissionScope,
      "selected-sku-category",
      selectedSku?.row.category_id,
      i18n.resolvedLanguage,
    ],
    enabled:
      canReadCategoryDetail &&
      !!selectedSku?.row.category_id &&
      readBlockedStamp !== authStamp,
    queryFn: ({ signal }) =>
      guardedCatalogRead(() =>
        catalogApi.category(selectedSku!.row.category_id, signal),
      ),
    retry: false,
  });
  useEffect(() => {
    return () => {
      skuRefresh.current?.controller.abort();
      skuRefresh.current = undefined;
    };
  }, [scope, permissionScope, selectedSku?.row.id]);
  useEffect(() => {
    if (priorAuthStamp.current !== authStamp) {
      blockedStampRef.current = undefined;
      revalidationAttemptStamp.current = undefined;
      revalidationPromise.current = undefined;
      authorizationEpoch.current++;
      setSource(undefined);
      setShowSuppliers(false);
      setCreating((current) => ({ ...current, sku: false }));
      detailRequest.current?.controller.abort();
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
      setParentSelection("");
      setSkuCategorySelectionCurrent("");
      setConflicted(undefined);
      categoryForm.current?.reset();
      skuForm.current?.reset();
      setMessage("");
      busyRef.current = false;
      pendingOperation.current = null;
      setBusy(false);
      priorAuthStamp.current = authStamp;
      setReadBlockedStamp(undefined);
    }
    if (!canReadCategories && !canReadSkus) {
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
      setParentSelection("");
      setSkuCategorySelectionCurrent("");
    }
  }, [authStamp, canReadCategories, canReadSkus, queryClient, scope]);
  useEffect(() => {
    if (
      readBlockedStamp === undefined &&
      revalidationAttemptStamp.current === authStamp
    ) {
      void queryClient.invalidateQueries({ queryKey: ["catalog", scope] });
    }
  }, [authStamp, queryClient, readBlockedStamp, scope]);
  useEffect(() => {
    const principal = scope.split(":", 1)[0];
    const listener = (key: string) => {
      if (key.startsWith(`${principal}:`))
        setIntentRevision((revision) => revision + 1);
    };
    intentListeners.add(listener);
    return () => {
      intentListeners.delete(listener);
    };
  }, [scope]);
  useEffect(() => {
    const clear = () => {
      authorizationEpoch.current++;
      setSource(undefined);
      setShowSuppliers(false);
      setCreating((current) => ({ ...current, sku: false }));
      detailRequest.current?.controller.abort();
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
      setParentSelection("");
      setSkuCategorySelectionCurrent("");
      setConflicted(undefined);
      categoryForm.current?.reset();
      skuForm.current?.reset();
      setMessage("");
      busyRef.current = false;
      pendingOperation.current = null;
      setBusy(false);
    };
    const visibility = () => {
      if (document.visibilityState === "hidden") clear();
    };
    window.addEventListener("pagehide", clear);
    document.addEventListener("visibilitychange", visibility);
    return () => {
      window.removeEventListener("pagehide", clear);
      document.removeEventListener("visibilitychange", visibility);
      clear();
    };
  }, [queryClient, scope]);
  const categories = categoriesQuery.data?.body.data ?? [];
  const skus = skusQuery.data?.body.data ?? [];
  const loadedParentOptions = parentsQuery.data?.body.data ?? [];
  const parentOptions =
    parentSelection &&
    !loadedParentOptions.some((row) => row.id === parentSelection)
      ? [
          ...loadedParentOptions,
          ...(selectedParentQuery.data
            ? [selectedParentQuery.data.body.data]
            : []),
        ]
      : loadedParentOptions;
  const loadedSelectedSkuCategory = selectedSkuCategoryQuery.data?.body.data;
  const skuCategoryOptions =
    selectedSku?.row.category_id &&
    !loadedParentOptions.some((row) => row.id === selectedSku.row.category_id)
      ? [
          ...loadedParentOptions,
          ...(loadedSelectedSkuCategory ? [loadedSelectedSkuCategory] : []),
        ]
      : loadedParentOptions;
  const descendants = new Set<string>();
  if (selectedCategory) {
    const pending = [selectedCategory.row.id];
    while (pending.length) {
      const ancestor = pending.pop()!;
      for (const child of loadedParentOptions)
        if (child.parent_id === ancestor && !descendants.has(child.id)) {
          descendants.add(child.id);
          pending.push(child.id);
        }
    }
  }
  const errorText = useCallback(
    (error: unknown) => {
      const localTr = (en: string, arabic: string) => (ar ? arabic : en);
      return error instanceof ApiError && error.code === "MFA_REQUIRED"
        ? localTr(
            "Verify MFA to read this data.",
            "تحقق من MFA لقراءة هذه البيانات.",
          )
        : error instanceof ApiError && error.code === "DUPLICATE_REFERENCE"
          ? localTr(
              "That SKU code is already in use.",
              "رمز الصنف مستخدم بالفعل.",
            )
          : error instanceof ApiError && error.status === 401
            ? localTr(
                "Your session is no longer valid. Sign in again.",
                "انتهت صلاحية الجلسة. سجّل الدخول مجددًا.",
              )
            : error instanceof ApiError && error.status === 403
              ? localTr(
                  "This action is not permitted for your current access.",
                  "هذا الإجراء غير مسموح به ضمن صلاحياتك الحالية.",
                )
              : localTr(
                  "The request failed. Check access or retry.",
                  "فشل الطلب. تحقق من الصلاحية أو أعد المحاولة.",
                );
    },
    [ar],
  );
  const validationText = (error: ZodError) =>
    error.issues
      .map((issue) => {
        const field = issue.path.join(".") || tr("request", "الطلب");
        return `${field}: ${tr("Check this value.", "تحقق من هذه القيمة.")}`;
      })
      .join(" · ");
  const clearProtectedProjection = useCallback(() => {
    authorizationEpoch.current++;
    setSource(undefined);
    setShowSuppliers(false);
    setCreating({ category: false, sku: false });
    skuRefresh.current?.controller.abort();
    skuRefresh.current = undefined;
    if (detailRequest.current) {
      detailRequest.current.generation++;
      detailRequest.current.controller.abort();
    }
    void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
    queryClient.removeQueries({ queryKey: ["catalog", scope] });
    setSelectedCategory(undefined);
    setSelectedSku(undefined);
    setParentSelection("");
    setSkuCategorySelectionCurrent("");
    setConflicted(undefined);
    categoryForm.current?.reset();
    skuForm.current?.reset();
    pendingOperation.current = null;
    busyRef.current = false;
    setBusy(false);
    setMessage("");
  }, [queryClient, scope]);
  const blockAndRevalidate = useCallback(
    (error: ApiError): Promise<boolean> => {
      const stamp = currentAuthStamp.current;
      if (blockedStampRef.current === stamp)
        return revalidationPromise.current ?? Promise.resolve(false);
      blockedStampRef.current = stamp;
      setReadBlockedStamp(stamp);
      clearProtectedProjection();
      setMessage(errorText(error));
      if (revalidationAttemptStamp.current === stamp)
        return revalidationPromise.current ?? Promise.resolve(false);
      revalidationAttemptStamp.current = stamp;
      const pending = (onAuthorizationFailure?.() ?? Promise.resolve(false))
        .then((verified) => {
          if (
            verified &&
            currentAuthStamp.current === stamp &&
            blockedStampRef.current === stamp
          ) {
            blockedStampRef.current = undefined;
            setReadBlockedStamp((current) =>
              current === stamp ? undefined : current,
            );
          }
          return !!verified && currentAuthStamp.current === stamp;
        })
        .catch(() => false)
        .finally(() => {
          if (revalidationPromise.current === pending)
            revalidationPromise.current = undefined;
        });
      revalidationPromise.current = pending;
      return pending;
    },
    [clearProtectedProjection, errorText, onAuthorizationFailure],
  );
  useEffect(() => {
    const errors = [
      categoriesQuery.error,
      skusQuery.error,
      parentsQuery.error,
      selectedParentQuery.error,
      selectedSkuCategoryQuery.error,
    ];
    const denied = errors.find(
      (error) =>
        error instanceof ApiError &&
        (error.status === 401 ||
          error.status === 403 ||
          error.code === "MFA_REQUIRED"),
    );
    if (denied instanceof ApiError && readBlockedStamp !== authStamp)
      blockAndRevalidate(denied);
  }, [
    categoriesQuery.error,
    skusQuery.error,
    parentsQuery.error,
    selectedParentQuery.error,
    selectedSkuCategoryQuery.error,
    blockAndRevalidate,
    readBlockedStamp,
    authStamp,
    ar,
  ]);
  if (!canReadCategories && !canReadSkus) return null;
  const reloadConflict = async () => {
    const categoryId = selectedCategory?.row.id;
    const skuId = selectedSku?.row.id;
    if (!categoryId && !skuId) return;
    const kind = categoryId ? "category" : "sku";
    const form = kind === "category" ? categoryForm.current : skuForm.current;
    const oldRow =
      kind === "category" ? selectedCategory?.row : selectedSku?.row;
    if (!form || !oldRow) return;
    const before = normalizedFormBody(kind, form);
    const dirty = Object.fromEntries(
      Object.entries(before).filter(
        ([key, value]) =>
          value !== (oldRow as unknown as Record<string, unknown>)[key],
      ),
    );
    const stamp = authStamp;
    detailRequest.current?.controller.abort();
    const controller = new AbortController();
    const generation = (detailRequest.current?.generation ?? 0) + 1;
    detailRequest.current = { generation, controller };
    try {
      if (categoryId) {
        const result = await catalogApi.category(categoryId, controller.signal);
        if (
          controller.signal.aborted ||
          currentAuthStamp.current !== stamp ||
          detailRequest.current?.generation !== generation ||
          selectedCategory?.row.id !== categoryId ||
          !result.etag
        )
          return;
        setRebasedDraft({
          kind,
          id: categoryId,
          values: mergeServerAndDirty(kind, result.body.data, dirty),
        });
        setParentSelection(
          Object.hasOwn(dirty, "parent_id")
            ? String(dirty.parent_id ?? "")
            : (result.body.data.parent_id ?? ""),
        );
        setSelectedCategory({ row: result.body.data, etag: result.etag });
      } else if (skuId) {
        const result = await catalogApi.sku(skuId, controller.signal);
        if (
          controller.signal.aborted ||
          currentAuthStamp.current !== stamp ||
          detailRequest.current?.generation !== generation ||
          selectedSku?.row.id !== skuId ||
          !result.etag
        )
          return;
        if (result.body.data.publication_status !== "draft") {
          setSelectedSku({ row: result.body.data, etag: result.etag });
          setConflicted(undefined);
          setMessage(
            tr(
              "This SKU is no longer a draft and cannot be edited.",
              "لم يعد هذا الصنف مسودة ولا يمكن تعديله.",
            ),
          );
          return;
        }
        setRebasedDraft({
          kind,
          id: skuId,
          values: mergeServerAndDirty(kind, result.body.data, dirty),
        });
        setSkuCategorySelectionCurrent(
          Object.hasOwn(dirty, "category_id")
            ? String(dirty.category_id)
            : result.body.data.category_id,
        );
        setSelectedSku({ row: result.body.data, etag: result.etag });
      }
      setConflicted(undefined);
      setMessage(
        tr(
          "Latest version loaded. Your edits remain; save to reapply them.",
          "تم تحميل أحدث نسخة. تعديلاتك ما زالت محفوظة؛ احفظ لإعادة تطبيقها.",
        ),
      );
    } catch (error) {
      if (
        !controller.signal.aborted &&
        currentAuthStamp.current === stamp &&
        detailRequest.current?.generation === generation
      ) {
        setMessage(errorText(error));
        if (
          error instanceof ApiError &&
          (error.status === 401 ||
            error.status === 403 ||
            error.code === "MFA_REQUIRED")
        ) {
          blockAndRevalidate(error);
        }
      }
    }
  };
  const readDetail = async (kind: "category" | "sku", id: string) => {
    if (busyRef.current) return;
    setRebasedDraft(undefined);
    setMessage("");
    detailRequest.current?.controller.abort();
    const controller = new AbortController();
    const generation = (detailRequest.current?.generation ?? 0) + 1;
    const stamp = authStamp;
    detailRequest.current = { generation, controller };
    setConflicted(undefined);
    try {
      if (kind === "category") {
        const result = await catalogApi.category(id, controller.signal);
        if (
          currentAuthStamp.current !== stamp ||
          detailRequest.current?.generation !== generation
        )
          return;
        if (!result.etag) throw new Error("Missing ETag");
        setSelectedSku(undefined);
        setSkuCategorySelectionCurrent("");
        setParentSelection(result.body.data.parent_id ?? "");
        setSelectedCategory({ row: result.body.data, etag: result.etag });
      } else {
        const result = await catalogApi.sku(id, controller.signal);
        if (
          currentAuthStamp.current !== stamp ||
          detailRequest.current?.generation !== generation
        )
          return;
        if (!result.etag) throw new Error("Missing ETag");
        setSelectedCategory(undefined);
        setParentSelection("");
        setSkuCategorySelectionCurrent(result.body.data.category_id);
        setSelectedSku({ row: result.body.data, etag: result.etag });
      }
    } catch (error) {
      if (
        controller.signal.aborted ||
        currentAuthStamp.current !== stamp ||
        detailRequest.current?.generation !== generation
      )
        return;
      if (
        error instanceof ApiError &&
        (error.status === 401 ||
          error.status === 403 ||
          error.code === "MFA_REQUIRED")
      ) {
        blockAndRevalidate(error);
      } else setMessage(errorText(error));
    }
  };
  const pageControl = (
    page: number,
    last: number,
    set: (page: number) => void,
  ) =>
    last === 1 && page === 1 ? null : (
      <div className="admin-actions">
        <button
          className="admin-button-secondary"
          type="button"
          disabled={page <= 1}
          onClick={() => set(page - 1)}
        >
          {tr("Previous", "السابق")}
        </button>
        <span>
          {page} / {last}
        </span>
        <button
          className="admin-button-secondary"
          type="button"
          disabled={page >= last}
          onClick={() => set(page + 1)}
        >
          {tr("Next", "التالي")}
        </button>
      </div>
    );
  const textField = (
    name: string,
    label: string,
    value?: unknown,
    required = false,
  ) => (
    <label className="block">
      {label}
      <input
        className="mt-1 block w-full rounded border border-slate-300 bg-white px-3 py-2"
        name={name}
        defaultValue={value == null ? "" : String(value)}
        required={required}
      />
    </label>
  );
  const editValue = (
    kind: "category" | "sku",
    id: string | undefined,
    name: string,
    fallback: unknown,
  ) =>
    rebasedDraft?.kind === kind && rebasedDraft.id === id
      ? rebasedDraft.values[name]
      : fallback;
  const normalizedFormBody = (
    kind: "category" | "sku",
    form: HTMLFormElement,
    rowOverride?: Category | Sku,
    skuCategoryOverride?: string,
  ): Record<string, unknown> => {
    const data = new FormData(form);
    const current =
      rowOverride ??
      (kind === "category" ? selectedCategory?.row : selectedSku?.row);
    const optionalText = (name: string, value: string | null | undefined) => {
      const input = String(data.get(name) ?? "");
      return input !== "" ? input : value === "" ? "" : null;
    };
    if (kind === "category") {
      const body: Record<string, unknown> = {
        name_ar: String(data.get("name_ar") ?? "").trim(),
        name_en: String(data.get("name_en") ?? "").trim(),
        regulatory_class: optionalText(
          "regulatory_class",
          (current as Category | undefined)?.regulatory_class,
        ),
        parent_id: parentSelection || null,
      };
      if (current) body.active = data.get("active") === "on";
      return body;
    }
    const number = (name: string) =>
      String(data.get(name) ?? "") === "" ? null : Number(data.get(name));
    return {
      ...(!current && source ? { supplier_submission_id: source.id } : {}),
      sku_code: String(data.get("sku_code") ?? "").trim(),
      category_id: skuCategoryOverride ?? skuCategorySelection,
      name_ar: String(data.get("name_ar") ?? "").trim(),
      name_en: String(data.get("name_en") ?? "").trim(),
      description_ar: optionalText(
        "description_ar",
        (current as Sku | undefined)?.description_ar,
      ),
      description_en: optionalText(
        "description_en",
        (current as Sku | undefined)?.description_en,
      ),
      brand: optionalText("brand", (current as Sku | undefined)?.brand),
      shade: optionalText("shade", (current as Sku | undefined)?.shade),
      // A group is an id or nothing: an empty box means "not in a group", which is a value the contract takes,
      // not a field left out.
      product_group_id:
        String(data.get("product_group_id") ?? "").trim() || null,
      pack_variant: String(data.get("pack_variant") ?? "").trim(),
      pack_units: number("pack_units"),
      tracking_mode:
        data.get("tracking_mode") === "untracked" ? "untracked" : "batch",
      expiry_required: data.get("expiry_required") === "on",
      min_remaining_days: number("min_remaining_days"),
      low_stock_threshold: number("low_stock_threshold"),
      near_expiry_days: number("near_expiry_days"),
    };
  };
  const mergeServerAndDirty = (
    kind: "category" | "sku",
    latest: Category | Sku,
    dirty: Record<string, unknown>,
  ) => {
    const values: Record<string, unknown> =
      kind === "category"
        ? {
            name_ar: (latest as Category).name_ar,
            name_en: (latest as Category).name_en,
            regulatory_class: (latest as Category).regulatory_class ?? "",
            parent_id: (latest as Category).parent_id ?? "",
            active: (latest as Category).active,
          }
        : {
            sku_code: (latest as Sku).sku_code,
            category_id: (latest as Sku).category_id,
            name_ar: (latest as Sku).name_ar,
            name_en: (latest as Sku).name_en,
            description_ar: (latest as Sku).description_ar ?? "",
            description_en: (latest as Sku).description_en ?? "",
            brand: (latest as Sku).brand ?? "",
            shade: (latest as Sku).shade ?? "",
            product_group_id: (latest as Sku).product_group_id ?? "",
            pack_variant: (latest as Sku).pack_variant,
            pack_units: (latest as Sku).pack_units?.toString() ?? "",
            tracking_mode: (latest as Sku).tracking_mode,
            expiry_required: (latest as Sku).expiry_required,
            min_remaining_days:
              (latest as Sku).min_remaining_days?.toString() ?? "",
            low_stock_threshold:
              (latest as Sku).low_stock_threshold?.toString() ?? "",
            near_expiry_days:
              (latest as Sku).near_expiry_days?.toString() ?? "",
          };
    for (const [key, value] of Object.entries(dirty)) {
      values[key] = value === null ? "" : value;
    }
    return values;
  };
  const intentStoreKey = (kind: "category" | "sku") =>
    `${scope.split(":", 1)[0]}:${kind}`;
  const pendingIntent = (kind: "category" | "sku") =>
    intents.get(intentStoreKey(kind));
  const definitiveNoEffect = (error: unknown, attempts: number) =>
    attempts === 1 &&
    error instanceof ApiError &&
    error.kind === "http" &&
    error.status !== undefined &&
    (error.status === 422 ||
      (error.status === 409 &&
        (error.code === "DUPLICATE_REFERENCE" ||
          error.code === "SUBMISSION_REVIEWED")) ||
      [400, 401, 403, 404, 405, 413, 415, 419, 428].includes(error.status));
  const dispatchIntent = async (intent: Intent) => {
    const key = `${intent.principal}:${intent.kind}`;
    intent.attempts++;
    try {
      if (intent.kind === "category")
        await catalogApi.createCategory(
          prepareCategoryInput(JSON.parse(intent.body)),
          intent.key,
        );
      else
        await catalogApi.createSku(
          prepareSkuInput(JSON.parse(intent.body)),
          intent.key,
        );
      if (intents.get(key) === intent) {
        intents.delete(key);
        notifyIntent(key);
      }
    } catch (error) {
      if (
        definitiveNoEffect(error, intent.attempts) &&
        intents.get(key) === intent
      ) {
        intents.delete(key);
        notifyIntent(key);
      }
      throw error;
    }
  };
  const retryCreate = async (kind: "category" | "sku") => {
    if (
      busyRef.current ||
      (kind === "category" ? !canCreateCategory : !canCreateSku)
    )
      return;
    const intent = pendingIntent(kind);
    if (!intent || intent.principal !== scope.split(":", 1)[0]) return;
    const stamp = authStamp;
    const epoch = authorizationEpoch.current;
    const operation = {};
    pendingOperation.current = operation;
    busyRef.current = true;
    setBusy(true);
    setMessage("");
    try {
      await dispatchIntent(intent);
      if (
        currentAuthStamp.current !== stamp ||
        authorizationEpoch.current !== epoch
      )
        return;
      (kind === "category" ? categoryForm : skuForm).current?.reset();
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
      setParentSelection("");
      setSkuCategorySelectionCurrent("");
      setSource(undefined);
      setCreating({ category: false, sku: false });
      setMessage(
        tr(
          "Create confirmed. Refreshing the list…",
          "تم تأكيد الإنشاء. جارٍ تحديث القائمة…",
        ),
      );
      try {
        await queryClient.invalidateQueries(
          { queryKey: ["catalog", scope] },
          { throwOnError: true },
        );
        if (
          currentAuthStamp.current === stamp &&
          authorizationEpoch.current === epoch
        )
          setMessage(tr("Created.", "تم الإنشاء."));
      } catch {
        if (
          currentAuthStamp.current === stamp &&
          authorizationEpoch.current === epoch
        )
          setMessage(
            tr(
              "Created, but the list could not refresh. Retry the read only.",
              "تم الإنشاء، لكن تعذر تحديث القائمة. أعد محاولة القراءة فقط.",
            ),
          );
      }
    } catch (error) {
      if (
        currentAuthStamp.current !== stamp ||
        authorizationEpoch.current !== epoch
      )
        return;
      if (intents.has(intentStoreKey(kind)))
        setMessage(
          tr(
            "Create outcome is still unknown. Retry the exact saved request; recovery exists in this tab's memory only and is lost on a full reload.",
            "نتيجة الإنشاء ما زالت غير محسومة. أعد المحاولة بالطلب المحفوظ نفسه؛ بيانات الاسترداد موجودة في ذاكرة هذا التبويب فقط وتفقد عند إعادة تحميل الصفحة بالكامل.",
          ),
        );
      else if (error instanceof ZodError) setMessage(validationText(error));
      else if (error instanceof ApiError && error.fieldErrors)
        setMessage(
          Object.entries(error.fieldErrors)
            .map(([field, errors]) => `${field}: ${errors.join(", ")}`)
            .join(" · "),
        );
      else setMessage(errorText(error));
      if (
        error instanceof ApiError &&
        (error.status === 401 ||
          error.status === 403 ||
          error.code === "MFA_REQUIRED")
      )
        blockAndRevalidate(error);
    } finally {
      if (pendingOperation.current === operation) {
        pendingOperation.current = null;
        busyRef.current = false;
        setBusy(false);
      }
    }
  };
  // The sticky bar and the pair at the end of the form are the same two actions, so they read the same two values
  // rather than two copies that agree today.
  const skuSaveDisabled =
    busy ||
    // A stale proof cannot save a draft, so the control says so instead of accepting the click and failing.
    !freshProof ||
    parentsQuery.isLoading ||
    (selectedSku !== undefined && selectedSkuCategoryQuery.isLoading) ||
    (!selectedSku && !!pendingIntent("sku"));
  function beginDraft(row?: Submission) {
    if (busyRef.current || !canCreateSku) return;
    detailRequest.current?.controller.abort();
    detailRequest.current = undefined;
    setRebasedDraft(undefined);
    setSkuCategorySelectionCurrent("");
    setCategoryOptionSearch("");
    setSource(row);
    setCreating((current) => ({ ...current, sku: true }));
    setMessage("");
    requestAnimationFrame(() =>
      skuForm.current?.querySelector("input")?.focus(),
    );
  }
  const cancelSkuDraft = () => {
    setSource(undefined);
    setSelectedSku(undefined);
    setSkuCategorySelectionCurrent("");
    setRebasedDraft(undefined);
    setCreating((current) => ({ ...current, sku: false }));
  };

  const save = async (
    event: React.FormEvent<HTMLFormElement>,
    kind: "category" | "sku",
  ) => {
    event.preventDefault();
    if (busyRef.current) return;
    const form = event.currentTarget;
    const mutationStamp = authStamp;
    const mutationEpoch = authorizationEpoch.current;
    const stillAuthorized = () =>
      currentAuthStamp.current === mutationStamp &&
      authorizationEpoch.current === mutationEpoch;
    if (!stillAuthorized()) return;
    const operation = {};
    pendingOperation.current = operation;
    busyRef.current = true;
    setBusy(true);
    setMessage("");
    const row = kind === "category" ? selectedCategory : selectedSku;
    let committed = false;
    try {
      const normalized = normalizedFormBody(kind, form);
      if (kind === "category") {
        const body = row
          ? Object.fromEntries(
              Object.entries(normalized).filter(
                ([key, value]) =>
                  value !==
                  (row.row as unknown as Record<string, unknown>)[key],
              ),
            )
          : normalized;
        if (row && Object.keys(body).length === 0) {
          setMessage(tr("No changes to save.", "لا توجد تغييرات للحفظ."));
          return;
        }
        if (row) await catalogApi.updateCategory(row.row.id, body, row.etag);
        else await sendCreate("category", body);
      } else {
        const body = normalized as Parameters<typeof catalogApi.createSku>[0];
        if (row) {
          const dirty = Object.fromEntries(
            Object.entries(body).filter(
              ([key, value]) =>
                value !== (row.row as unknown as Record<string, unknown>)[key],
            ),
          );
          if (Object.keys(dirty).length === 0) {
            setMessage(tr("No changes to save.", "لا توجد تغييرات للحفظ."));
            return;
          }
          await catalogApi.updateSku(row.row.id, dirty, row.etag);
        } else await sendCreate("sku", body);
      }
      committed = true;
      if (!stillAuthorized()) return;
      form.reset();
      if (kind === "sku" && source) {
        setSource(undefined);
        setCreating((current) => ({ ...current, sku: false }));
      }
      setRebasedDraft(undefined);
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
      setParentSelection("");
      setSkuCategorySelectionCurrent("");
      setMessage(
        tr("Saved. Refreshing the list…", "تم الحفظ. جارٍ تحديث القائمة…"),
      );
      await queryClient.invalidateQueries(
        { queryKey: ["catalog", scope] },
        { throwOnError: true },
      );
      if (!stillAuthorized()) return;
      setMessage(tr("Saved.", "تم الحفظ."));
    } catch (error) {
      if (!stillAuthorized()) return;
      if (committed)
        setMessage(
          tr(
            "Saved, but the list could not refresh. Use Retry on the list.",
            "تم الحفظ، لكن تعذر تحديث القائمة. استخدم إعادة المحاولة.",
          ),
        );
      else if (error instanceof ApiError && error.code === "VERSION_CONFLICT") {
        setConflicted(kind);
        setMessage(
          tr(
            "The record changed. Your edits remain; reload the latest version, then reapply them.",
            "تغير السجل. احتفظنا بتعديلاتك؛ حمّل أحدث نسخة ثم أعد تطبيقها.",
          ),
        );
      } else if (
        error instanceof ApiError &&
        error.code === "INVALID_STATE_TRANSITION"
      )
        setMessage(
          tr(
            "Only draft SKUs can be edited.",
            "يمكن تعديل الأصناف المسودة فقط.",
          ),
        );
      else if (error instanceof ZodError) setMessage(validationText(error));
      else if (
        error instanceof ApiError &&
        error.code === "SUBMISSION_REVIEWED" &&
        source &&
        !pendingIntent(kind)
      ) {
        cancelSkuDraft();
        setMessage(
          tr(
            "This submission has already been reviewed. The draft was not created.",
            "تمت مراجعة الطلب بالفعل. لم تُنشأ مسودة.",
          ),
        );
      } else if (error instanceof ApiError && error.fieldErrors)
        setMessage(
          Object.entries(error.fieldErrors)
            .map(([field, errors]) => `${field}: ${errors.join(", ")}`)
            .join(" · "),
        );
      else if (pendingIntent(kind))
        setMessage(
          tr(
            "Create outcome is unknown. Retry the exact saved request; recovery is kept in this tab's memory only and a full reload loses it.",
            "نتيجة الإنشاء مجهولة. أعد المحاولة بالطلب المحفوظ نفسه؛ الاسترداد محفوظ في ذاكرة هذا التبويب فقط وتفقده إعادة التحميل بالكامل.",
          ),
        );
      else setMessage(errorText(error));
      if (
        error instanceof ApiError &&
        (error.status === 401 ||
          error.status === 403 ||
          error.code === "MFA_REQUIRED")
      )
        blockAndRevalidate(error);
    } finally {
      if (pendingOperation.current === operation) {
        pendingOperation.current = null;
        busyRef.current = false;
        setBusy(false);
      }
    }
  };
  async function sendCreate(kind: "category" | "sku", body: object) {
    const principal = scope.split(":", 1)[0];
    const normalized =
      kind === "category" ? prepareCategoryInput(body) : prepareSkuInput(body);
    const encoded = JSON.stringify(normalized);
    const id = `${principal}:${kind}`;
    let intent = intents.get(id);
    if (intent)
      throw new Error(
        "An unresolved create needs the explicit same-request recovery action.",
      );
    intent = {
      key: crypto.randomUUID(),
      body: encoded,
      principal,
      kind,
      attempts: 0,
    };
    intents.set(id, intent);
    notifyIntent(id);
    await dispatchIntent(intent);
  }
  return (
    <section
      id={id}
      className="space-y-6"
      aria-label={tr("Draft catalog", "مسودات الكتالوج")}
    >
      <h2 className="admin-page-title">
        {tr("Draft catalog", "مسودات الكتالوج")}
      </h2>
      {message && (
        <p role="status" className="admin-notice">
          {message}
        </p>
      )}
      {canReadSkus &&
        canCreateSku &&
        !creating.sku &&
        !selectedSku &&
        !selectedCategory &&
        !creating.category && (
          <>
            <div className="admin-actions">
              <button
                type="button"
                className="admin-button"
                onClick={() => beginDraft()}
              >
                {tr("New draft SKU", "مسودة صنف جديدة")}
              </button>
              <button
                type="button"
                aria-expanded={showSuppliers}
                className="admin-button-secondary"
                onClick={() => setShowSuppliers(!showSuppliers)}
              >
                {tr("Suppliers", "الموردون")}
              </button>
            </div>
            {showSuppliers && (
              <SupplierPanel
                key={authStamp + String(freshProof)}
                scope={scope}
                ar={ar}
                fresh={freshProof}
                review={beginDraft}
                denied={blockAndRevalidate}
              />
            )}
          </>
        )}
      {canReadSkus && (
        <div className="admin-card space-y-2">
          <h3 className="admin-section-title">
            {tr("Draft SKUs", "مسودات الأصناف")}
          </h3>
          <div className="admin-product-editor">
            {barVisible && (selectedSku || creating.sku) && (
              <div
                className="admin-sticky-bar md:col-span-2"
                role="group"
                aria-label={tr("Product save bar", "شريط حفظ الصنف")}
              >
                <span className="admin-sticky-bar-state">
                  {skuDirty
                    ? tr(
                        "Unsaved changes in this form",
                        "تغييرات غير محفوظة في هذا النموذج",
                      )
                    : tr(
                        "Every change in this form is saved",
                        "كل التغييرات محفوظة في هذا النموذج",
                      )}
                </span>
                <span className="admin-sticky-bar-note admin-sticky-bar-note-full">
                  {!freshProof
                    ? tr(
                        "Verification expired, so this draft cannot be saved. Verify again to save it.",
                        "انتهت صلاحية التحقق، فلا يمكن حفظ المسودة. تحقق مرة أخرى لحفظها.",
                      )
                    : tr(
                        "Saves the product fields only. The axes, documents and images sections save with their own buttons.",
                        "يحفظ بيانات الصنف فقط. المحاور والمستندات والصور تُحفظ بأزرارها الخاصة.",
                      )}
                </span>
                <span className="admin-sticky-bar-note admin-sticky-bar-note-short">
                  {tr(
                    "Saves the product fields only.",
                    "يحفظ بيانات الصنف فقط.",
                  )}
                </span>
                <button
                  type="submit"
                  form={skuFormId}
                  disabled={skuSaveDisabled}
                  // The same words as the pair at the end of the form, and a name that says which one this is.
                  aria-label={tr(
                    "Save SKU from the bar",
                    "حفظ الصنف من الشريط",
                  )}
                  // The pair's own class, so the same action looks the same in both places.
                  className="admin-button"
                >
                  {tr("Save SKU", "حفظ الصنف")}
                </button>
                {(selectedSku || creating.sku) && (
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={busy}
                    onClick={cancelSkuDraft}
                    aria-label={tr("Cancel from the bar", "إلغاء من الشريط")}
                  >
                    {tr("Cancel", "إلغاء")}
                  </button>
                )}
              </div>
            )}
            {((selectedSku?.row.publication_status === "draft" &&
              canEditSku &&
              canReadSkuDetail) ||
              (!selectedSku && canCreateSku && creating.sku)) && (
              <form
                id={skuFormId}
                ref={skuForm}
                key={
                  selectedSku
                    ? `${selectedSku.row.id}:${selectedSku.row.version}`
                    : (source?.id ?? "new-sku")
                }
                className="mt-3 grid gap-2 md:grid-cols-2"
                onSubmit={(e) => void save(e, "sku")}
                onInput={checkSkuDirty}
                onChange={checkSkuDirty}
              >
                <h4 className="md:col-span-2">
                  {selectedSku
                    ? tr("Edit draft SKU", "تعديل مسودة الصنف")
                    : tr("New draft SKU", "مسودة صنف جديدة")}
                </h4>
                {source && (
                  <p className="admin-notice md:col-span-2">
                    {tr(
                      "Saving accepts this submission as a draft. Choose a category and verify tracking first.",
                      "الحفظ يقبل الطلب كمسودة. اختر الفئة وراجع التتبع أولاً.",
                    )}{" "}
                    <bdi>{source.supplier}</bdi>
                  </p>
                )}
                {textField(
                  "sku_code",
                  tr("SKU code", "رمز الصنف"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "sku_code",
                    selectedSku?.row.sku_code ?? source?.sku_code,
                  ),
                  true,
                )}
                <label>
                  {tr("Search categories", "البحث في الفئات")}
                  <input
                    aria-label={tr(
                      "Search category options",
                      "البحث في خيارات الفئات",
                    )}
                    value={categoryOptionSearch}
                    onChange={(e) => setCategoryOptionSearch(e.target.value)}
                  />
                  <select
                    aria-label={tr("SKU category", "فئة الصنف")}
                    required
                    name="category_id"
                    value={skuCategorySelection}
                    onChange={(event) =>
                      setSkuCategorySelectionCurrent(event.target.value)
                    }
                    className="mt-1 block w-full rounded border p-2"
                  >
                    {!selectedSku && (
                      <option value="" disabled>
                        {tr("Choose a category", "اختر فئة")}
                      </option>
                    )}
                    {selectedSku?.row.category_id &&
                      !skuCategoryOptions.some(
                        (row) => row.id === selectedSku.row.category_id,
                      ) && (
                        <option value={selectedSku.row.category_id}>
                          {loadedSelectedSkuCategory
                            ? ar
                              ? loadedSelectedSkuCategory.name_ar
                              : loadedSelectedSkuCategory.name_en
                            : selectedSkuCategoryQuery.isError
                              ? tr(
                                  "Selected category unavailable",
                                  "فئة الصنف المحددة غير متاحة",
                                )
                              : tr(
                                  "Loading selected category…",
                                  "جارٍ تحميل فئة الصنف…",
                                )}
                        </option>
                      )}
                    {skuCategoryOptions.map((row) => (
                      <option key={row.id} value={row.id}>
                        {ar ? row.name_ar : row.name_en}
                      </option>
                    ))}
                  </select>
                </label>
                {textField(
                  "name_ar",
                  tr("Arabic name", "الاسم بالعربية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "name_ar",
                    selectedSku?.row.name_ar ?? source?.name_ar,
                  ),
                  true,
                )}
                {textField(
                  "name_en",
                  tr("English name", "الاسم بالإنجليزية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "name_en",
                    selectedSku?.row.name_en ?? source?.name_en,
                  ),
                  true,
                )}
                {textField(
                  "description_ar",
                  tr("Arabic description", "الوصف بالعربية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "description_ar",
                    selectedSku?.row.description_ar,
                  ),
                )}
                {textField(
                  "description_en",
                  tr("English description", "الوصف بالإنجليزية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "description_en",
                    selectedSku?.row.description_en,
                  ),
                )}
                <h5 className="md:col-span-2">
                  {tr("Brand and packaging", "العلامة التجارية والعبوة")}
                </h5>
                {textField(
                  "brand",
                  tr("Brand", "العلامة التجارية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "brand",
                    selectedSku?.row.brand ?? source?.brand,
                  ),
                )}
                {textField(
                  "shade",
                  tr("Shade", "الدرجة"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "shade",
                    selectedSku?.row.shade,
                  ),
                )}
                {textField(
                  "product_group_id",
                  tr("Product group id", "معرّف مجموعة المنتج"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "product_group_id",
                    selectedSku?.row.product_group_id,
                  ),
                )}
                {textField(
                  "pack_variant",
                  tr("Pack variant", "نوع العبوة"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "pack_variant",
                    selectedSku?.row.pack_variant ?? source?.pack_variant,
                  ),
                  true,
                )}
                {textField(
                  "pack_units",
                  tr("Pack units", "عدد الوحدات"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "pack_units",
                    selectedSku?.row.pack_units?.toString(),
                  ),
                )}
                <h5 className="md:col-span-2">
                  {tr("Tracking and shelf life", "التتبع والصلاحية")}
                </h5>
                <label>
                  {tr("Tracking", "التتبع")}
                  <select
                    name="tracking_mode"
                    defaultValue={String(
                      editValue(
                        "sku",
                        selectedSku?.row.id,
                        "tracking_mode",
                        selectedSku?.row.tracking_mode ?? "batch",
                      ),
                    )}
                  >
                    <option value="batch">{tr("Batch", "دفعات")}</option>
                    <option value="untracked">
                      {tr("Untracked", "غير متتبع")}
                    </option>
                  </select>
                </label>
                <label className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    name="expiry_required"
                    defaultChecked={Boolean(
                      editValue(
                        "sku",
                        selectedSku?.row.id,
                        "expiry_required",
                        selectedSku?.row.expiry_required ?? true,
                      ),
                    )}
                  />
                  {tr("Expiry required", "يتطلب تاريخ انتهاء")}
                </label>
                {textField(
                  "min_remaining_days",
                  tr("Minimum remaining days", "الحد الأدنى للأيام المتبقية"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "min_remaining_days",
                    selectedSku?.row.min_remaining_days?.toString(),
                  ),
                )}
                {textField(
                  "low_stock_threshold",
                  tr("Low stock threshold", "حد انخفاض المخزون"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "low_stock_threshold",
                    selectedSku?.row.low_stock_threshold?.toString(),
                  ),
                )}
                {textField(
                  "near_expiry_days",
                  tr("Near expiry days", "أيام قرب الانتهاء"),
                  editValue(
                    "sku",
                    selectedSku?.row.id,
                    "near_expiry_days",
                    selectedSku?.row.near_expiry_days?.toString(),
                  ),
                )}
                <p className="md:col-span-2">
                  {tr(
                    "Draft only; no publication or stock controls.",
                    "مسودة فقط؛ لا توجد أدوات نشر أو مخزون.",
                  )}
                </p>
                {selectedSku !== undefined && (
                  <SkuAxesPanel
                    key={`axes-${selectedSku.row.id}-${selectedSku.etag}`}
                    sku={selectedSku.row}
                    etag={selectedSku.etag}
                    freshProof={freshProof}
                    onSaved={async () => {
                      await queryClient.invalidateQueries({
                        queryKey: ["catalog", scope],
                      });
                    }}
                  />
                )}
                {!freshProof && (
                  <p className="md:col-span-2" role="status">
                    {tr(
                      "Verification expired, so this draft cannot be saved. Verify again to save it.",
                      "انتهت صلاحية التحقق، فلا يمكن حفظ المسودة. تحقق مرة أخرى لحفظها.",
                    )}
                  </p>
                )}
                <div className="flex gap-2" ref={attachInlineSave}>
                  {conflicted === "sku" && (
                    <button
                      className="admin-button-secondary"
                      type="button"
                      disabled={busy}
                      onClick={() => void reloadConflict()}
                    >
                      {tr("Reload latest version", "تحميل أحدث نسخة")}
                    </button>
                  )}
                  <button disabled={skuSaveDisabled} className="admin-button">
                    {tr("Save SKU", "حفظ الصنف")}
                  </button>
                  {(selectedSku || creating.sku) && (
                    <button
                      className="admin-button-secondary"
                      type="button"
                      disabled={busy}
                      onClick={cancelSkuDraft}
                    >
                      {tr("Cancel", "إلغاء")}
                    </button>
                  )}
                  {!selectedSku &&
                    intents.has(`${scope.split(":", 1)[0]}:sku`) && (
                      <button
                        className="admin-button-secondary"
                        type="button"
                        disabled={busy || !skuForm.current}
                        onClick={() => void retryCreate("sku")}
                      >
                        {tr(
                          "Retry exact create",
                          "إعادة محاولة طلب الإنشاء المحفوظ",
                        )}
                      </button>
                    )}
                </div>
              </form>
            )}
            {selectedSku && canReadSkuDetail && (
              <CatalogEvidencePanel
                key={`${scope}:${selectedSku.row.id}:${permissionScope}`}
                sku={selectedSku.row}
                etag={selectedSku.etag}
                access={access}
                scope={scope}
                freshProof={freshProof}
                onAuthorizationFailure={(error) => blockAndRevalidate(error)}
                onProofStale={() =>
                  onAuthorizationFailure?.() ?? Promise.resolve(false)
                }
                onUpdated={async () => {
                  const currentId = selectedSkuRef.current?.row.id;
                  const stamp = currentAuthStamp.current;
                  const contextEpoch = authorizationEpoch.current;
                  if (
                    !currentId ||
                    !access.read_operations.includes("F02-API-012") ||
                    blockedStampRef.current === stamp
                  )
                    return;
                  const generation = (skuRefresh.current?.generation ?? 0) + 1;
                  skuRefresh.current?.controller.abort();
                  const controller = new AbortController();
                  skuRefresh.current = { controller, generation };
                  const isCurrent = () =>
                    !controller.signal.aborted &&
                    currentAuthStamp.current === stamp &&
                    authorizationEpoch.current === contextEpoch &&
                    blockedStampRef.current !== stamp &&
                    selectedSkuRef.current?.row.id === currentId &&
                    skuRefresh.current?.generation === generation;
                  try {
                    const result = await catalogApi.sku(
                      currentId,
                      controller.signal,
                    );
                    if (!isCurrent()) return;
                    if (!result.etag)
                      throw new ApiError("contract", "GET", 200);
                    if (result.body.data.publication_status !== "draft") {
                      setRebasedDraft(undefined);
                      setSelectedSku({
                        row: result.body.data,
                        etag: result.etag,
                      });
                    } else {
                      // Read the form only after GET resolves so edits made while it was in flight survive.
                      const latest = selectedSkuRef.current;
                      const form = skuForm.current;
                      const currentValues =
                        latest && form
                          ? normalizedFormBody(
                              "sku",
                              form,
                              latest.row,
                              skuCategorySelectionRef.current,
                            )
                          : {};
                      const dirty = latest
                        ? Object.fromEntries(
                            Object.entries(currentValues).filter(
                              ([key, value]) =>
                                value !==
                                (
                                  latest.row as unknown as Record<
                                    string,
                                    unknown
                                  >
                                )[key],
                            ),
                          )
                        : {};
                      const rebased = mergeServerAndDirty(
                        "sku",
                        result.body.data,
                        dirty,
                      );
                      setRebasedDraft(
                        Object.keys(dirty).length
                          ? { kind: "sku", id: currentId, values: rebased }
                          : undefined,
                      );
                      const selectedCategoryId = String(
                        rebased.category_id ?? result.body.data.category_id,
                      );
                      setSkuCategorySelectionCurrent(selectedCategoryId);
                      setSelectedSku({
                        row: result.body.data,
                        etag: result.etag,
                      });
                    }
                    await queryClient.invalidateQueries({
                      queryKey: ["catalog", scope],
                    });
                    if (!isCurrent()) return;
                  } catch (error) {
                    if (isCurrent()) throw error;
                  }
                }}
              />
            )}
            {selectedSku && canReadSkuDetail && (
              <SkuPublicationPanel
                key={`publish-${scope}:${selectedSku.row.id}`}
                sku={selectedSku.row}
                etag={selectedSku.etag}
                access={access}
                freshProof={freshProof}
                onAuthorizationFailure={(error) => blockAndRevalidate(error)}
                onPublished={async (next, tag) => {
                  // The step's own answer is the new state of the product, so the panel does not need a second read
                  // to show it; the list is invalidated so the row's badge and counts follow.
                  setRebasedDraft(undefined);
                  setSelectedSku({ row: next, etag: tag });
                  await queryClient.invalidateQueries({
                    queryKey: ["catalog", scope],
                  });
                }}
              />
            )}
            {selectedSku && canReadSkuDetail && (
              <SkuGroupSiblingsPanel
                key={`group-${scope}:${selectedSku.row.id}`}
                sku={selectedSku.row}
                scope={scope}
              />
            )}
          </div>
          {!source && (
            <>
              <div className="flex flex-wrap gap-2">
                <input
                  placeholder={tr(
                    "Find a product by name or code",
                    "ابحث بالاسم أو الكود",
                  )}
                  aria-label={tr("Search SKUs", "البحث عن الأصناف")}
                  value={skuSearch}
                  onChange={(e) => {
                    setSkuSearch(e.target.value);
                    setSkuPage(1);
                  }}
                />
                <select
                  aria-label={tr(
                    "Filter SKUs by category",
                    "تصفية الأصناف حسب الفئة",
                  )}
                  value={skuCategoryId}
                  onChange={(e) => {
                    setSkuCategoryId(e.target.value);
                    setSkuPage(1);
                  }}
                >
                  <option value="">{tr("All categories", "كل الفئات")}</option>
                  {skuCategoryOptions.map((row) => (
                    <option key={row.id} value={row.id}>
                      {ar ? row.name_ar : row.name_en}
                    </option>
                  ))}
                </select>
                <select
                  aria-label={tr(
                    "Filter by publication status",
                    "تصفية حالة النشر",
                  )}
                  value={skuPublicationStatus}
                  onChange={(e) => {
                    setSkuPublicationStatus(e.target.value);
                    setSkuPage(1);
                  }}
                >
                  <option value="">{tr("All statuses", "كل الحالات")}</option>
                  <option value="draft">{tr("Draft", "مسودة")}</option>
                  <option value="review">
                    {tr("In review", "قيد المراجعة")}
                  </option>
                  <option value="published">{tr("Published", "منشور")}</option>
                  <option value="disabled">{tr("Disabled", "معطل")}</option>
                </select>
                <select
                  aria-label={tr("Sort SKUs", "ترتيب الأصناف")}
                  value={skuSort}
                  onChange={(e) => setSkuSort(e.target.value)}
                >
                  <option value="id">ID</option>
                  <option value="sku_code">
                    {tr("SKU code", "رمز الصنف")}
                  </option>
                  <option value="name_ar">العربية</option>
                </select>
                <select
                  aria-label={tr("Sort direction", "اتجاه الترتيب")}
                  value={sortDirection}
                  onChange={(e) =>
                    setSortDirection(e.target.value as "asc" | "desc")
                  }
                >
                  <option value="asc">{tr("Ascending", "تصاعدي")}</option>
                  <option value="desc">{tr("Descending", "تنازلي")}</option>
                </select>
                <select
                  aria-label={tr("Page size", "حجم الصفحة")}
                  value={pageSize}
                  onChange={(e) => {
                    setPageSize(Number(e.target.value));
                    setCategoryPage(1);
                    setSkuPage(1);
                  }}
                >
                  <option value={20}>20</option>
                  <option value={50}>50</option>
                  <option value={100}>100</option>
                </select>
              </div>
              {countsQuery.data ? (
                <p className="admin-summary">
                  <span>
                    {tr("Drafts", "مسودات")}:{" "}
                    <strong>{countsQuery.data.draft}</strong>
                  </span>
                  <span>
                    {tr("In review", "قيد المراجعة")}:{" "}
                    <strong>{countsQuery.data.review}</strong>
                  </span>
                  <span>
                    {tr("Published", "منشور")}:{" "}
                    <strong>{countsQuery.data.published}</strong>
                  </span>
                </p>
              ) : null}
              {skusQuery.isLoading ? (
                <p>{tr("Loading…", "جارٍ التحميل…")}</p>
              ) : skusQuery.isError ? (
                <p role="alert">
                  {errorText(skusQuery.error)}{" "}
                  <button
                    className="admin-button-secondary"
                    onClick={() => void skusQuery.refetch()}
                  >
                    {tr("Retry", "إعادة المحاولة")}
                  </button>
                </p>
              ) : skus.length === 0 ? (
                <p>{tr("No SKUs found.", "لا توجد أصناف.")}</p>
              ) : (
                <ScrollTable direction={ar ? "rtl" : "ltr"}>
                  <table className="admin-table admin-table-wide">
                    <thead>
                      <tr>
                        <th scope="col" className="admin-table-sticky-start">
                          {tr("SKU code", "رمز الصنف")}
                        </th>
                        <th scope="col" className="admin-table-name">
                          {tr("Name", "الاسم")}
                        </th>
                        <th scope="col">{tr("Status", "الحالة")}</th>
                        <th scope="col">{tr("Price", "السعر")}</th>
                        <th scope="col">{tr("Available", "متاح")}</th>
                        <th scope="col">{tr("Actions", "إجراءات")}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {skus.map((row) => (
                        // The row itself opens the product: on a phone the action column is a scroll away, and an action
                        // reachable only by discovering a horizontal scroll is not reachable. The button stays for the
                        // keyboard and for the widths where the column is in view.
                        <tr
                          key={row.id}
                          className={
                            canReadSkuDetail
                              ? "admin-table-row admin-table-row-open"
                              : "admin-table-row"
                          }
                          onClick={(event) => {
                            if ((event.target as HTMLElement).closest("button"))
                              return;
                            if (canReadSkuDetail)
                              void readDetail("sku", row.id);
                          }}
                        >
                          <td className="admin-table-sticky-start whitespace-nowrap">
                            <span dir="ltr">{row.sku_code}</span>
                          </td>
                          <td className="admin-table-name">
                            {ar ? row.name_ar : row.name_en}
                            {row.expiry_required &&
                              row.min_remaining_days === null && (
                                <span className="block text-xs text-amber-700">
                                  {tr(
                                    "Not sellable: minimum shelf life is missing",
                                    "غير متاح للبيع: الحد الأدنى للصلاحية غير محدد",
                                  )}
                                </span>
                              )}
                          </td>
                          <td>
                            <span
                              className={`admin-badge admin-badge-${row.publication_status}`}
                            >
                              {statusText(row.publication_status)}
                            </span>
                          </td>
                          <td className="tabular-nums whitespace-nowrap">
                            {row.current_price === null
                              ? tr("No price", "بلا سعر")
                              : `${row.current_price} ${row.currency}`}
                          </td>
                          <td className="tabular-nums">
                            {availableFor(row.id) ?? "—"}
                          </td>
                          <td>
                            {canReadSkuDetail && (
                              <button
                                type="button"
                                className="admin-table-action"
                                onClick={() => void readDetail("sku", row.id)}
                              >
                                {canEditSku &&
                                row.publication_status === "draft" &&
                                freshProof
                                  ? tr("Edit", "تعديل")
                                  : tr("View", "عرض")}
                              </button>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </ScrollTable>
              )}
              {selectedSku?.row.expiry_required &&
                selectedSku.row.min_remaining_days === null && (
                  <p role="status">
                    {tr(
                      "Set the minimum shelf life before stock can be released for sale.",
                      "حدد الحد الأدنى للصلاحية قبل إتاحة المخزون للبيع.",
                    )}
                  </p>
                )}
              {selectedSku &&
                (!canEditSku ||
                  selectedSku.row.publication_status !== "draft") && (
                  <dl className="rounded border p-3">
                    <dt>{tr("SKU details", "تفاصيل الصنف")}</dt>
                    <dd>
                      {selectedSku.row.sku_code} ·{" "}
                      {ar ? selectedSku.row.name_ar : selectedSku.row.name_en} ·{" "}
                      {statusText(selectedSku.row.publication_status)}
                    </dd>
                    <button
                      className="admin-button-secondary"
                      type="button"
                      onClick={() => {
                        setSelectedSku(undefined);
                        setSkuCategorySelectionCurrent("");
                        setRebasedDraft(undefined);
                      }}
                    >
                      {tr("Close details", "إغلاق التفاصيل")}
                    </button>
                  </dl>
                )}
              {selectedSku &&
                access.write_operations.includes("F02-API-031") && (
                  <CatalogPricePanel
                    key={`price-${selectedSku.row.id}`}
                    sku={selectedSku.row}
                    etag={selectedSku.etag}
                    freshProof={freshProof}
                    onSaved={async (
                      price,
                      compare_at_price,
                      cost_basis,
                      version,
                      etag,
                    ) => {
                      setSelectedSku((current) =>
                        current?.row.id === selectedSku.row.id &&
                        current.etag === selectedSku.etag
                          ? {
                              row: {
                                ...current.row,
                                current_price: price,
                                compare_at_price,
                                cost_basis,
                                version,
                              },
                              etag,
                            }
                          : current,
                      );
                      await queryClient.invalidateQueries({
                        queryKey: ["catalog", scope],
                      });
                    }}
                  />
                )}
              {skusQuery.data &&
                pageControl(
                  skuPage,
                  skusQuery.data.body.pagination.last_page,
                  setSkuPage,
                )}
            </>
          )}
        </div>
      )}
      {canReadCategories && !source && (
        <div className="admin-card space-y-2">
          <h3 className="admin-section-title">{tr("Categories", "الفئات")}</h3>
          <div className="flex flex-wrap gap-2">
            <input
              placeholder={tr("Find a category", "ابحث عن فئة")}
              aria-label={tr("Search categories", "البحث في الفئات")}
              value={categorySearch}
              onChange={(e) => {
                setCategorySearch(e.target.value);
                setCategoryPage(1);
              }}
            />
            <select
              aria-label={tr("Category parent filter", "تصفية الفئة الأم")}
              value={categoryParentId}
              onChange={(e) => {
                setCategoryParentId(e.target.value);
                setCategoryPage(1);
              }}
            >
              <option value="">{tr("All parents", "كل الآباء")}</option>
              {parentOptions.map((row) => (
                <option key={row.id} value={row.id}>
                  {ar ? row.name_ar : row.name_en}
                </option>
              ))}
            </select>
            <select
              aria-label={tr("Category active filter", "تصفية النشاط الداخلي")}
              value={categoryActive}
              onChange={(e) => {
                setCategoryActive(e.target.value);
                setCategoryPage(1);
              }}
            >
              <option value="">{tr("All states", "كل الحالات")}</option>
              <option value="true">
                {tr("Active internally", "نشطة داخليًا")}
              </option>
              <option value="false">{tr("Inactive", "غير نشطة")}</option>
            </select>
            <select
              aria-label={tr("Sort categories", "ترتيب الفئات")}
              value={categorySort}
              onChange={(e) => setCategorySort(e.target.value)}
            >
              <option value="id">ID</option>
              <option value="name_en">English</option>
              <option value="name_ar">العربية</option>
            </select>
            <select
              aria-label={tr("Sort direction", "اتجاه الترتيب")}
              value={sortDirection}
              onChange={(e) =>
                setSortDirection(e.target.value as "asc" | "desc")
              }
            >
              <option value="asc">{tr("Ascending", "تصاعدي")}</option>
              <option value="desc">{tr("Descending", "تنازلي")}</option>
            </select>
            <select
              aria-label={tr("Page size", "حجم الصفحة")}
              value={pageSize}
              onChange={(e) => {
                setPageSize(Number(e.target.value));
                setCategoryPage(1);
                setSkuPage(1);
              }}
            >
              <option value={20}>20</option>
              <option value={50}>50</option>
              <option value={100}>100</option>
            </select>
          </div>
          {categoriesQuery.isLoading ? (
            <p>{tr("Loading…", "جارٍ التحميل…")}</p>
          ) : categoriesQuery.isError ? (
            <p role="alert">
              {errorText(categoriesQuery.error)}{" "}
              <button
                className="admin-button-secondary"
                onClick={() => void categoriesQuery.refetch()}
              >
                {tr("Retry", "إعادة المحاولة")}
              </button>
            </p>
          ) : categories.length === 0 ? (
            <p>{tr("No categories found.", "لا توجد فئات.")}</p>
          ) : (
            <ScrollTable direction={ar ? "rtl" : "ltr"}>
              <table className="admin-table">
                <thead>
                  <tr>
                    <th scope="col" className="admin-table-sticky-start">
                      {tr("Category name", "اسم الفئة")}
                    </th>
                    <th scope="col">{tr("State", "الحالة")}</th>
                    <th scope="col">{tr("Actions", "إجراءات")}</th>
                  </tr>
                </thead>
                <tbody>
                  {categories.map((row) => (
                    <tr key={row.id}>
                      <td className="admin-table-sticky-start admin-table-name">
                        {ar ? row.name_ar : row.name_en}
                      </td>
                      <td>
                        <span
                          className={`admin-badge ${
                            row.active
                              ? "admin-badge-published"
                              : "admin-badge-disabled"
                          }`}
                        >
                          {row.active
                            ? tr("Internal active", "نشطة داخليًا")
                            : tr("Inactive", "غير نشطة")}
                        </span>
                      </td>
                      <td>
                        {canReadCategoryDetail && (
                          <button
                            type="button"
                            className="admin-table-action"
                            onClick={() => void readDetail("category", row.id)}
                          >
                            {canEditCategory && freshProof
                              ? tr("Edit", "تعديل")
                              : tr("View", "عرض")}
                          </button>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </ScrollTable>
          )}
          {selectedCategory && !canEditCategory && (
            <dl className="rounded border p-3">
              <dt>{tr("Category details", "تفاصيل الفئة")}</dt>
              <dd>
                {ar
                  ? selectedCategory.row.name_ar
                  : selectedCategory.row.name_en}{" "}
                ·{" "}
                {selectedCategory.row.regulatory_class ??
                  tr("No regulatory class", "لا يوجد تصنيف تنظيمي")}
              </dd>
              <button
                className="admin-button-secondary"
                type="button"
                onClick={() => {
                  setSelectedCategory(undefined);
                  setParentSelection("");
                  setRebasedDraft(undefined);
                }}
              >
                {tr("Close details", "إغلاق التفاصيل")}
              </button>
            </dl>
          )}
          {categoriesQuery.data &&
            pageControl(
              categoryPage,
              categoriesQuery.data.body.pagination.last_page,
              setCategoryPage,
            )}
          {!selectedCategory && canCreateCategory && !creating.category && (
            <button
              type="button"
              className="admin-table-action mt-3"
              onClick={() =>
                setCreating((current) => ({ ...current, category: true }))
              }
            >
              {tr("New category", "فئة جديدة")}
            </button>
          )}
          {(selectedCategory
            ? canEditCategory && canReadCategoryDetail
            : canCreateCategory && creating.category) && (
            <form
              ref={categoryForm}
              key={
                selectedCategory
                  ? `${selectedCategory.row.id}:${selectedCategory.row.version}`
                  : "new-category"
              }
              className="mt-3 grid gap-2 md:grid-cols-2"
              onSubmit={(e) => void save(e, "category")}
            >
              <h4 className="md:col-span-2">
                {selectedCategory
                  ? tr("Edit category", "تعديل الفئة")
                  : tr("New category", "فئة جديدة")}
              </h4>
              {textField(
                "name_ar",
                tr("Arabic name", "الاسم بالعربية"),
                editValue(
                  "category",
                  selectedCategory?.row.id,
                  "name_ar",
                  selectedCategory?.row.name_ar,
                ),
                true,
              )}
              {textField(
                "name_en",
                tr("English name", "الاسم بالإنجليزية"),
                editValue(
                  "category",
                  selectedCategory?.row.id,
                  "name_en",
                  selectedCategory?.row.name_en,
                ),
                true,
              )}
              {textField(
                "regulatory_class",
                tr("Regulatory class (optional)", "التصنيف التنظيمي (اختياري)"),
                editValue(
                  "category",
                  selectedCategory?.row.id,
                  "regulatory_class",
                  selectedCategory?.row.regulatory_class,
                ),
              )}
              <label>
                {tr("Search parent categories", "البحث عن فئة أم")}
                <input
                  aria-label={tr("Search parent categories", "البحث عن فئة أم")}
                  value={categoryOptionSearch}
                  onChange={(e) => setCategoryOptionSearch(e.target.value)}
                />
                <select
                  aria-label={tr("Parent category", "الفئة الأم")}
                  name="parent_id"
                  value={parentSelection}
                  onChange={(event) => setParentSelection(event.target.value)}
                  className="mt-1 block w-full rounded border p-2"
                >
                  <option value="">—</option>
                  {parentSelection &&
                    !parentOptions.some(
                      (item) => item.id === parentSelection,
                    ) && (
                      <option value={parentSelection}>
                        {selectedParentQuery.isError
                          ? tr(
                              "Selected parent unavailable",
                              "الفئة الأم المحددة غير متاحة",
                            )
                          : tr(
                              "Loading selected parent…",
                              "جارٍ تحميل الفئة الأم المحددة…",
                            )}
                      </option>
                    )}
                  {parentOptions
                    .filter(
                      (row) =>
                        row.id !== selectedCategory?.row.id &&
                        !descendants.has(row.id),
                    )
                    .map((row) => (
                      <option key={row.id} value={row.id}>
                        {ar ? row.name_ar : row.name_en}
                      </option>
                    ))}
                </select>
              </label>
              {selectedCategory && (
                <label className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    name="active"
                    defaultChecked={Boolean(
                      editValue(
                        "category",
                        selectedCategory.row.id,
                        "active",
                        selectedCategory.row.active,
                      ),
                    )}
                  />
                  {tr("Internal active", "نشطة داخليًا")}
                </label>
              )}
              <div className="flex gap-2">
                {conflicted === "category" && (
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={busy}
                    onClick={() => void reloadConflict()}
                  >
                    {tr("Reload latest version", "تحميل أحدث نسخة")}
                  </button>
                )}
                <button
                  disabled={
                    busy ||
                    !freshProof ||
                    (!!parentSelection &&
                      (selectedParentQuery.isLoading ||
                        selectedParentQuery.isError)) ||
                    (!selectedCategory && !!pendingIntent("category"))
                  }
                  className="admin-button"
                >
                  {tr("Save category", "حفظ الفئة")}
                </button>
                {(selectedCategory || creating.category) && (
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={busy}
                    onClick={() => {
                      setSelectedCategory(undefined);
                      setParentSelection("");
                      setRebasedDraft(undefined);
                      setCreating((current) => ({
                        ...current,
                        category: false,
                      }));
                    }}
                  >
                    {tr("Cancel", "إلغاء")}
                  </button>
                )}
                {!selectedCategory &&
                  intents.has(`${scope.split(":", 1)[0]}:category`) && (
                    <button
                      className="admin-button-secondary"
                      type="button"
                      disabled={busy || !categoryForm.current}
                      onClick={() => void retryCreate("category")}
                    >
                      {tr(
                        "Retry exact create",
                        "إعادة محاولة طلب الإنشاء المحفوظ",
                      )}
                    </button>
                  )}
              </div>
            </form>
          )}
        </div>
      )}
    </section>
  );
}
