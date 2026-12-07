import { useCallback, useEffect, useRef, useState } from "react";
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
  access,
  scope = "unknown",
  onAuthorizationFailure,
}: {
  access: Access;
  scope?: string;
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
  const [categoryOptionSearch, setCategoryOptionSearch] = useState("");
  const [parentSelection, setParentSelection] = useState("");
  const [skuCategorySelection, setSkuCategorySelection] = useState("");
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
  useEffect(
    () => setParentSelection(selectedCategory?.row.parent_id ?? ""),
    [selectedCategory],
  );
  useEffect(
    () => setSkuCategorySelection(selectedSku?.row.category_id ?? ""),
    [selectedSku],
  );
  const [conflicted, setConflicted] = useState<"category" | "sku" | undefined>(
    undefined,
  );
  const detailRequest = useRef<
    { generation: number; controller: AbortController } | undefined
  >(undefined);
  const authorizationEpoch = useRef(0);
  const [readBlockedStamp, setReadBlockedStamp] = useState<string>();
  const categoryForm = useRef<HTMLFormElement>(null);
  const skuForm = useRef<HTMLFormElement>(null);
  const canReadCategories = access.read_operations.includes("F02-API-007");
  const canReadCategoryDetail = access.read_operations.includes("F02-API-008");
  const canReadSkus = access.read_operations.includes("F02-API-011");
  const canReadSkuDetail = access.read_operations.includes("F02-API-012");
  const canCreateCategory = access.write_operations.includes("F02-API-009");
  const canEditCategory = access.write_operations.includes("F02-API-010");
  const canCreateSku = access.write_operations.includes("F02-API-013");
  const canEditSku = access.write_operations.includes("F02-API-014");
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
    queryFn: ({ signal }) => catalogApi.category(parentSelection, signal),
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
      catalogApi.category(selectedSku!.row.category_id, signal),
    retry: false,
  });
  useEffect(() => {
    if (priorAuthStamp.current !== authStamp) {
      authorizationEpoch.current++;
      detailRequest.current?.controller.abort();
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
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
    }
  }, [authStamp, canReadCategories, canReadSkus, queryClient, scope]);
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
      detailRequest.current?.controller.abort();
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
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
  const errorText = (error: unknown) =>
    error instanceof ApiError && error.code === "MFA_REQUIRED"
      ? tr("Verify MFA to read this data.", "تحقق من MFA لقراءة هذه البيانات.")
      : error instanceof ApiError && error.code === "DUPLICATE_REFERENCE"
        ? tr("That SKU code is already in use.", "رمز الصنف مستخدم بالفعل.")
        : error instanceof ApiError && error.status === 401
          ? tr(
              "Your session is no longer valid. Sign in again.",
              "انتهت صلاحية الجلسة. سجّل الدخول مجددًا.",
            )
          : error instanceof ApiError && error.status === 403
            ? tr(
                "This action is not permitted for your current access.",
                "هذا الإجراء غير مسموح به ضمن صلاحياتك الحالية.",
              )
            : tr(
                "The request failed. Check access or retry.",
                "فشل الطلب. تحقق من الصلاحية أو أعد المحاولة.",
              );
  const validationText = (error: ZodError) =>
    error.issues
      .map((issue) => {
        const field = issue.path.join(".") || tr("request", "الطلب");
        return `${field}: ${tr("Check this value.", "تحقق من هذه القيمة.")}`;
      })
      .join(" · ");
  const clearProtectedProjection = useCallback(() => {
    detailRequest.current?.controller.abort();
    void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
    queryClient.removeQueries({ queryKey: ["catalog", scope] });
    setSelectedCategory(undefined);
    setSelectedSku(undefined);
    setConflicted(undefined);
    categoryForm.current?.reset();
    skuForm.current?.reset();
    pendingOperation.current = null;
    busyRef.current = false;
    setBusy(false);
    setMessage("");
  }, [queryClient, scope]);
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
    if (denied instanceof ApiError && readBlockedStamp !== authStamp) {
      setReadBlockedStamp(authStamp);
      clearProtectedProjection();
      setMessage(
        denied.code === "MFA_REQUIRED"
          ? ar
            ? "تحقق من MFA لقراءة هذه البيانات."
            : "Verify MFA to read this data."
          : denied.status === 401
            ? ar
              ? "انتهت صلاحية الجلسة. سجّل الدخول مجددًا."
              : "Your session is no longer valid. Sign in again."
            : ar
              ? "هذا الإجراء غير مسموح به ضمن صلاحياتك الحالية."
              : "This action is not permitted for your current access.",
      );
      void onAuthorizationFailure?.();
    }
  }, [
    categoriesQuery.error,
    skusQuery.error,
    parentsQuery.error,
    selectedParentQuery.error,
    selectedSkuCategoryQuery.error,
    clearProtectedProjection,
    onAuthorizationFailure,
    readBlockedStamp,
    authStamp,
    ar,
  ]);
  if (!canReadCategories && !canReadSkus) return null;
  const reloadConflict = async () => {
    const categoryId = selectedCategory?.row.id;
    const skuId = selectedSku?.row.id;
    if (!categoryId && !skuId) return;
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
          clearProtectedProjection();
          void onAuthorizationFailure?.();
        }
      }
    }
  };
  const readDetail = async (kind: "category" | "sku", id: string) => {
    if (busyRef.current) return;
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
        setMessage(errorText(error));
        clearProtectedProjection();
        await onAuthorizationFailure?.();
      } else setMessage(errorText(error));
    }
  };
  const pageControl = (
    page: number,
    last: number,
    set: (page: number) => void,
  ) => (
    <div className="flex items-center gap-3">
      <button type="button" disabled={page <= 1} onClick={() => set(page - 1)}>
        {tr("Previous", "السابق")}
      </button>
      <span>
        {page} / {last}
      </span>
      <button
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
    value?: string | null,
    required = false,
  ) => (
    <label className="block">
      {label}
      <input
        className="mt-1 block w-full rounded border p-2"
        name={name}
        defaultValue={value ?? ""}
        required={required}
      />
    </label>
  );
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
      (error.status === 409 && error.code === "DUPLICATE_REFERENCE") ||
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
        void onAuthorizationFailure?.();
    } finally {
      if (pendingOperation.current === operation) {
        pendingOperation.current = null;
        busyRef.current = false;
        setBusy(false);
      }
    }
  };
  const save = async (
    event: React.FormEvent<HTMLFormElement>,
    kind: "category" | "sku",
  ) => {
    event.preventDefault();
    if (busyRef.current) return;
    const form = event.currentTarget;
    const data = new FormData(form);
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
      const optionalText = (
        name: string,
        current: string | null | undefined,
      ) => {
        const value = String(data.get(name) ?? "");
        if (value !== "") return value;
        return current === "" ? "" : null;
      };
      if (kind === "category") {
        const fullBody: Record<string, unknown> = {
          name_ar: String(data.get("name_ar")).trim(),
          name_en: String(data.get("name_en")).trim(),
          regulatory_class: optionalText(
            "regulatory_class",
            selectedCategory?.row.regulatory_class,
          ),
          parent_id: parentSelection || null,
        };
        if (row) fullBody.active = data.get("active") === "on";
        const body = row
          ? Object.fromEntries(
              Object.entries(fullBody).filter(
                ([key, value]) =>
                  value !==
                  (row.row as unknown as Record<string, unknown>)[key],
              ),
            )
          : fullBody;
        if (row) await catalogApi.updateCategory(row.row.id, body, row.etag);
        else await sendCreate("category", body);
      } else {
        const nullableNumber = (name: string) =>
          String(data.get(name) || "") ? Number(data.get(name)) : null;
        const body: Parameters<typeof catalogApi.createSku>[0] = {
          sku_code: String(data.get("sku_code")).trim(),
          category_id: skuCategorySelection,
          name_ar: String(data.get("name_ar")).trim(),
          name_en: String(data.get("name_en")).trim(),
          description_ar: optionalText(
            "description_ar",
            selectedSku?.row.description_ar,
          ),
          description_en: optionalText(
            "description_en",
            selectedSku?.row.description_en,
          ),
          brand: optionalText("brand", selectedSku?.row.brand),
          shade: optionalText("shade", selectedSku?.row.shade),
          pack_variant: String(data.get("pack_variant")).trim(),
          pack_units: nullableNumber("pack_units"),
          tracking_mode:
            data.get("tracking_mode") === "untracked" ? "untracked" : "batch",
          expiry_required: data.get("expiry_required") === "on",
          min_remaining_days: nullableNumber("min_remaining_days"),
          low_stock_threshold: nullableNumber("low_stock_threshold"),
          near_expiry_days: nullableNumber("near_expiry_days"),
        };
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
      setSelectedCategory(undefined);
      setSelectedSku(undefined);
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
      else if (error instanceof ApiError && error.fieldErrors)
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
      ) {
        clearProtectedProjection();
        void onAuthorizationFailure?.();
      }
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
      className="mt-8 space-y-6 border-t pt-6"
      aria-label={tr("Draft catalog", "مسودات الكتالوج")}
    >
      <h2 className="text-xl font-semibold">
        {tr("Draft catalog", "مسودات الكتالوج")}
      </h2>
      {message && <p role="status">{message}</p>}
      {canReadCategories && (
        <div className="space-y-2">
          <h3 className="font-semibold">{tr("Categories", "الفئات")}</h3>
          <div className="flex flex-wrap gap-2">
            <input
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
              <button onClick={() => void categoriesQuery.refetch()}>
                {tr("Retry", "إعادة المحاولة")}
              </button>
            </p>
          ) : categories.length === 0 ? (
            <p>{tr("No categories found.", "لا توجد فئات.")}</p>
          ) : (
            <ul>
              {categories.map((row) => (
                <li key={row.id}>
                  <span>{ar ? row.name_ar : row.name_en}</span> ·{" "}
                  {row.active
                    ? tr("Internal active", "نشطة داخليًا")
                    : tr("Inactive", "غير نشطة")}{" "}
                  {canReadCategoryDetail && (
                    <button
                      type="button"
                      className="underline"
                      onClick={() => void readDetail("category", row.id)}
                    >
                      {canEditCategory
                        ? tr("Edit", "تعديل")
                        : tr("View", "عرض")}
                    </button>
                  )}
                </li>
              ))}
            </ul>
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
                type="button"
                onClick={() => setSelectedCategory(undefined)}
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
          {(selectedCategory
            ? canEditCategory && canReadCategoryDetail
            : canCreateCategory) && (
            <form
              ref={categoryForm}
              key={selectedCategory?.row.id ?? "new-category"}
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
                selectedCategory?.row.name_ar,
                true,
              )}
              {textField(
                "name_en",
                tr("English name", "الاسم بالإنجليزية"),
                selectedCategory?.row.name_en,
                true,
              )}
              {textField(
                "regulatory_class",
                tr("Regulatory class (optional)", "التصنيف التنظيمي (اختياري)"),
                selectedCategory?.row.regulatory_class,
              )}
              <label>
                {tr("Search parent categories", "البحث عن فئة أم")}
                <input
                  aria-label={tr("Search parent categories", "البحث عن فئة أم")}
                  value={categoryOptionSearch}
                  onChange={(e) => setCategoryOptionSearch(e.target.value)}
                />
                <select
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
                    defaultChecked={selectedCategory.row.active}
                  />
                  {tr("Internal active", "نشطة داخليًا")}
                </label>
              )}
              <div className="flex gap-2">
                {conflicted === "category" && (
                  <button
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
                    (!!parentSelection &&
                      (selectedParentQuery.isLoading ||
                        selectedParentQuery.isError)) ||
                    (!selectedCategory && !!pendingIntent("category"))
                  }
                  className="rounded bg-blue-700 px-3 py-2 text-white"
                >
                  {tr("Save category", "حفظ الفئة")}
                </button>
                {selectedCategory && (
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() => setSelectedCategory(undefined)}
                  >
                    {tr("Cancel", "إلغاء")}
                  </button>
                )}
                {!selectedCategory &&
                  intents.has(`${scope.split(":", 1)[0]}:category`) && (
                    <button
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
      {canReadSkus && (
        <div className="space-y-2">
          <h3 className="font-semibold">
            {tr("Draft SKUs", "مسودات الأصناف")}
          </h3>
          <div className="flex flex-wrap gap-2">
            <input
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
              <option value="review">{tr("In review", "قيد المراجعة")}</option>
              <option value="published">{tr("Published", "منشور")}</option>
              <option value="disabled">{tr("Disabled", "معطل")}</option>
            </select>
            <select
              aria-label={tr("Sort SKUs", "ترتيب الأصناف")}
              value={skuSort}
              onChange={(e) => setSkuSort(e.target.value)}
            >
              <option value="id">ID</option>
              <option value="sku_code">{tr("SKU code", "رمز الصنف")}</option>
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
          {skusQuery.isLoading ? (
            <p>{tr("Loading…", "جارٍ التحميل…")}</p>
          ) : skusQuery.isError ? (
            <p role="alert">
              {errorText(skusQuery.error)}{" "}
              <button onClick={() => void skusQuery.refetch()}>
                {tr("Retry", "إعادة المحاولة")}
              </button>
            </p>
          ) : skus.length === 0 ? (
            <p>{tr("No SKUs found.", "لا توجد أصناف.")}</p>
          ) : (
            <ul>
              {skus.map((row) => (
                <li key={row.id}>
                  <span>
                    {row.sku_code} · {ar ? row.name_ar : row.name_en} ·{" "}
                    {statusText(row.publication_status)}
                  </span>{" "}
                  {canReadSkuDetail && (
                    <button
                      type="button"
                      className="underline"
                      onClick={() => void readDetail("sku", row.id)}
                    >
                      {canEditSku && row.publication_status === "draft"
                        ? tr("Edit", "تعديل")
                        : tr("View", "عرض")}
                    </button>
                  )}
                </li>
              ))}
            </ul>
          )}
          {selectedSku &&
            (!canEditSku || selectedSku.row.publication_status !== "draft") && (
              <dl className="rounded border p-3">
                <dt>{tr("SKU details", "تفاصيل الصنف")}</dt>
                <dd>
                  {selectedSku.row.sku_code} ·{" "}
                  {ar ? selectedSku.row.name_ar : selectedSku.row.name_en} ·{" "}
                  {statusText(selectedSku.row.publication_status)}
                </dd>
                <button type="button" onClick={() => setSelectedSku(undefined)}>
                  {tr("Close details", "إغلاق التفاصيل")}
                </button>
              </dl>
            )}
          {skusQuery.data &&
            pageControl(
              skuPage,
              skusQuery.data.body.pagination.last_page,
              setSkuPage,
            )}
          {((selectedSku?.row.publication_status === "draft" &&
            canEditSku &&
            canReadSkuDetail) ||
            (!selectedSku && canCreateSku)) && (
            <form
              ref={skuForm}
              key={selectedSku?.row.id ?? "new-sku"}
              className="mt-3 grid gap-2 md:grid-cols-2"
              onSubmit={(e) => void save(e, "sku")}
            >
              <h4 className="md:col-span-2">
                {selectedSku
                  ? tr("Edit draft SKU", "تعديل مسودة الصنف")
                  : tr("New draft SKU", "مسودة صنف جديدة")}
              </h4>
              {textField(
                "sku_code",
                tr("SKU code", "رمز الصنف"),
                selectedSku?.row.sku_code,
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
                    setSkuCategorySelection(event.target.value)
                  }
                  className="mt-1 block w-full rounded border p-2"
                >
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
                selectedSku?.row.name_ar,
                true,
              )}
              {textField(
                "name_en",
                tr("English name", "الاسم بالإنجليزية"),
                selectedSku?.row.name_en,
                true,
              )}
              {textField(
                "description_ar",
                tr("Arabic description", "الوصف بالعربية"),
                selectedSku?.row.description_ar,
              )}
              {textField(
                "description_en",
                tr("English description", "الوصف بالإنجليزية"),
                selectedSku?.row.description_en,
              )}
              {textField(
                "brand",
                tr("Brand", "العلامة التجارية"),
                selectedSku?.row.brand,
              )}
              {textField(
                "shade",
                tr("Shade", "الدرجة"),
                selectedSku?.row.shade,
              )}
              {textField(
                "pack_variant",
                tr("Pack variant", "نوع العبوة"),
                selectedSku?.row.pack_variant,
                true,
              )}
              {textField(
                "pack_units",
                tr("Pack units", "عدد الوحدات"),
                selectedSku?.row.pack_units?.toString(),
              )}
              <label>
                {tr("Tracking", "التتبع")}
                <select
                  name="tracking_mode"
                  defaultValue={selectedSku?.row.tracking_mode ?? "batch"}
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
                  defaultChecked={selectedSku?.row.expiry_required ?? true}
                />
                {tr("Expiry required", "يتطلب تاريخ انتهاء")}
              </label>
              {textField(
                "min_remaining_days",
                tr("Minimum remaining days", "الحد الأدنى للأيام المتبقية"),
                selectedSku?.row.min_remaining_days?.toString(),
              )}
              {textField(
                "low_stock_threshold",
                tr("Low stock threshold", "حد انخفاض المخزون"),
                selectedSku?.row.low_stock_threshold?.toString(),
              )}
              {textField(
                "near_expiry_days",
                tr("Near expiry days", "أيام قرب الانتهاء"),
                selectedSku?.row.near_expiry_days?.toString(),
              )}
              <p className="md:col-span-2">
                {tr("Price", "السعر")}:{" "}
                {selectedSku?.row.current_price ?? tr("Unset", "غير محدد")} EGP
                ·{" "}
                {tr(
                  "Draft only; no publication or stock controls.",
                  "مسودة فقط؛ لا توجد أدوات نشر أو مخزون.",
                )}
              </p>
              <div className="flex gap-2">
                {conflicted === "sku" && (
                  <button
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
                    parentsQuery.isLoading ||
                    (selectedSku !== undefined &&
                      selectedSkuCategoryQuery.isLoading) ||
                    (!selectedSku && !!pendingIntent("sku"))
                  }
                  className="rounded bg-blue-700 px-3 py-2 text-white"
                >
                  {tr("Save SKU", "حفظ الصنف")}
                </button>
                {selectedSku && (
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() => setSelectedSku(undefined)}
                  >
                    {tr("Cancel", "إلغاء")}
                  </button>
                )}
                {!selectedSku &&
                  intents.has(`${scope.split(":", 1)[0]}:sku`) && (
                    <button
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
        </div>
      )}
    </section>
  );
}
