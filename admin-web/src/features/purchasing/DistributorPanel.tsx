import { useLayoutEffect, useRef, useState } from "react";
import type { FormEvent } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { distributorApi, type Distributor } from "./distributorApi";

type Access = { read_operations: string[]; write_operations: string[] };
type Draft = { legal_name: string; contact_details: string | null };
type Selected = { value: Distributor; etag: string };
type CreateIntent = { key: string; body: Draft; scope: string };
type PatchReconciliation = "none" | "needed" | "failed" | "review";
type Filters = {
  search: string;
  status: "" | Distributor["status"];
  sort_by: "id" | "legal_name";
  sort_direction: "asc" | "desc";
};

const PAGE_SIZE = 20;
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
  const intentScope = useRef(scope);
  const [intentPending, setIntentPending] = useState(false);
  const [createReceipt, setCreateReceipt] = useState<string>();
  const [patchReconciliation, setPatchReconciliation] =
    useState<PatchReconciliation>("none");
  const generation = useRef(0);
  const current = useRef<AbortController | null>(null);
  const context = useRef(contextKey);
  const accessRef = useRef(access);
  context.current = contextKey;
  accessRef.current = access;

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
        t("Could not load distributor records.", "تعذر تحميل سجلات الموزعين."),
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
    generation.current += 1;
    current.current?.abort();
    current.current = null;
    setRows([]);
    setSelected(undefined);
    const restoreCreateIntent =
      sameScope && canCreate && preservedIntent?.scope === scope;
    setMode(restoreCreateIntent ? "create" : "view");
    setDraft(restoreCreateIntent ? preservedIntent.body : undefined);
    setFeedback("");
    setBusy(false);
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
  }, [contextKey]);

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
      setFeedback(t("Could not open this record.", "تعذر فتح هذا السجل."));
      return false;
    } finally {
      if (isCurrent(expected, expectedContext)) setBusy(false);
    }
    return isCurrent(expected, expectedContext);
  }

  function beginCreate() {
    if (!canCreate || intentPending) return;
    setSelected(undefined);
    setCreateReceipt(undefined);
    setDraft({ legal_name: "", contact_details: null });
    setMode("create");
    setPatchReconciliation("none");
    setFeedback("");
  }

  function beginEdit() {
    if (!canEdit || !selected?.etag) return;
    setDraft({
      legal_name: selected.value.legal_name,
      contact_details: selected.value.contact_details,
    });
    setMode("edit");
    setPatchReconciliation("none");
    setFeedback("");
  }

  function backToList() {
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
    values: Draft,
  ): Promise<boolean> {
    if (!accessRef.current.read_operations.includes("F07-API-002")) {
      setPatchReconciliation("failed");
      return false;
    }
    const id = selected?.value.id;
    if (!id) {
      setPatchReconciliation("failed");
      return false;
    }
    setSelected((currentSelected) =>
      currentSelected ? { ...currentSelected, etag: "" } : currentSelected,
    );
    setPatchReconciliation("needed");
    try {
      const refreshed = await distributorApi.detail(id);
      if (!isCurrent(expected, expectedContext)) return false;
      if (!refreshed.etag) {
        setPatchReconciliation("failed");
        return false;
      }
      setSelected({ value: refreshed.body.data, etag: refreshed.etag });
      setDraft(values);
      setMode("edit");
      setPatchReconciliation("review");
      return true;
    } catch (error) {
      if (!isCurrent(expected, expectedContext)) return false;
      if (error instanceof ApiError && [401, 403].includes(error.status ?? 0)) {
        await onAuthorizationFailure?.();
        if (!isCurrent(expected, expectedContext)) return false;
      }
      setDraft(values);
      setMode("edit");
      setPatchReconciliation("failed");
      return false;
    }
  }

  async function retryPatchReconciliation() {
    if (!selected || !draft || patchReconciliation !== "failed") return;
    const expectedContext = context.current;
    const expected = ++generation.current;
    setBusy(true);
    setFeedback("");
    const refreshed = await reconcilePatch(expected, expectedContext, draft);
    if (!isCurrent(expected, expectedContext)) return;
    setFeedback(
      refreshed
        ? t(
            "Current server values were refreshed. Review them and your draft before saving.",
            "تم تحديث القيم الحالية. راجعها مع المسودة قبل الحفظ.",
          )
        : t(
            "Could not verify the current record. Saving remains disabled; retry the status check.",
            "تعذر التحقق من السجل الحالي. سيظل الحفظ معطّلًا؛ أعد فحص الحالة.",
          ),
    );
    setBusy(false);
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !draft) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const body: Draft = {
      legal_name: String(values.get("legal_name") ?? ""),
      contact_details: String(values.get("contact_details") ?? "") || null,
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
        if (!result.etag) throw new Error("Missing ETag");
        createIntent.current = undefined;
        setIntentPending(false);
        setDraft(undefined);
        setMode("view");
        if (result.etag.endsWith('-receipt"')) {
          const id = result.body.data.id;
          setSelected(undefined);
          setCreateReceipt(id);
          setFeedback("");
          if (canDetail) {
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
        if (canList) await load(page, filters, expectedContext);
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
          if (!result.etag) throw new Error("Missing ETag");
          setSelected({ value: result.body.data, etag: result.etag });
          setDraft(undefined);
          setMode("view");
          setFeedback(
            t("Distributor facts updated.", "تم تحديث بيانات الموزع."),
          );
          if (canList) await load(page, filters, expectedContext);
        } catch (error) {
          if (!isCurrent(expected, expectedContext)) return;
          const uncertain =
            error instanceof ApiError &&
            (["network", "timeout", "cancelled"].includes(error.kind) ||
              error.status === 412 ||
              (error.status ?? 0) >= 500);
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
            const refreshed = await reconcilePatch(
              expected,
              expectedContext,
              body,
            );
            if (!isCurrent(expected, expectedContext)) return;
            setFeedback(
              refreshed
                ? t(
                    "Current server values were refreshed. Review them and your draft before saving.",
                    "تم تحديث القيم الحالية. راجعها مع المسودة قبل الحفظ.",
                  )
                : t(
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
        const pending =
          error instanceof ApiError &&
          (["network", "timeout", "cancelled"].includes(error.kind) ||
            (error.status ?? 0) >= 500 ||
            (error.status === 409 && error.code === "REQUEST_IN_PROGRESS"));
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
              disabled={intentPending}
            >
              {t("Cancel", "إلغاء")}
            </button>
          )}
          {mode === "edit" && selected && (
            <button
              type="button"
              className="admin-button-secondary"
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
          <button
            className="admin-button"
            disabled={
              busy || (mode === "edit" && patchReconciliation !== "none")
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
