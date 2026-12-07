import { useEffect, useRef, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Category, type Sku } from "./catalogApi";

type Access = { read_operations: string[]; write_operations: string[] };
type Intent = { key: string; body: string };
const intents = new Map<string, Intent>();
const pageSize = 20;

export function DraftCatalog({ access, scope = "unknown" }: { access: Access; scope?: string }) {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const ar = i18n.resolvedLanguage !== "en";
  const tr = (en: string, arabic: string) => ar ? arabic : en;
  const [categoryPage, setCategoryPage] = useState(1);
  const [skuPage, setSkuPage] = useState(1);
  const [categorySearch, setCategorySearch] = useState("");
  const [skuSearch, setSkuSearch] = useState("");
  const [categorySort, setCategorySort] = useState("id");
  const [skuSort, setSkuSort] = useState("id");
  const [parentSearch, setParentSearch] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const permissionScope = [...access.read_operations].sort().join(",") + "|" + [...access.write_operations].sort().join(",");
  const priorPermissionScope = useRef(permissionScope);
  const [selectedCategory, setSelectedCategory] = useState<{ row: Category; etag: string }>();
  const [selectedSku, setSelectedSku] = useState<{ row: Sku; etag: string }>();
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
    queryKey: ["catalog", scope, access.read_operations, "categories", categoryPage, categorySearch, categorySort, i18n.resolvedLanguage],
    enabled: canReadCategories,
    queryFn: ({ signal }) => catalogApi.categories({ page: categoryPage, per_page: pageSize, search: categorySearch, sort_by: categorySort, sort_direction: "asc" }, signal),
    retry: false,
  });
  const skusQuery = useQuery({
    queryKey: ["catalog", scope, access.read_operations, "skus", skuPage, skuSearch, skuSort, i18n.resolvedLanguage],
    enabled: canReadSkus,
    queryFn: ({ signal }) => catalogApi.skus({ page: skuPage, per_page: pageSize, search: skuSearch, sort_by: skuSort, sort_direction: "asc" }, signal),
    retry: false,
  });
  const parentsQuery = useQuery({
    queryKey: ["catalog", scope, access.read_operations, "parent-options", parentSearch, i18n.resolvedLanguage],
    enabled: canReadCategories && (canCreateCategory || canEditCategory),
    queryFn: ({ signal }) => catalogApi.categories({ page: 1, per_page: 100, search: parentSearch, sort_by: "name_en", sort_direction: "asc" }, signal),
    retry: false,
  });
  useEffect(() => {
    if (priorPermissionScope.current !== permissionScope) {
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined); setSelectedSku(undefined);
      priorPermissionScope.current = permissionScope;
    }
    if (!canReadCategories && !canReadSkus) {
      void queryClient.cancelQueries({ queryKey: ["catalog", scope] });
      queryClient.removeQueries({ queryKey: ["catalog", scope] });
      setSelectedCategory(undefined); setSelectedSku(undefined);
    }
  }, [permissionScope, canReadCategories, canReadSkus, queryClient, scope]);
  useEffect(() => {
    const clear = () => { void queryClient.cancelQueries({ queryKey: ["catalog", scope] }); queryClient.removeQueries({ queryKey: ["catalog", scope] }); };
    window.addEventListener("pagehide", clear);
    return () => { window.removeEventListener("pagehide", clear); clear(); };
  }, [queryClient, scope]);
  const categories = categoriesQuery.data?.body.data ?? [];
  const skus = skusQuery.data?.body.data ?? [];
  const loadedParentOptions = parentsQuery.data?.body.data ?? [];
  const parentOptions = selectedCategory?.row.parent_id && !loadedParentOptions.some(row => row.id === selectedCategory.row.parent_id)
    ? [...loadedParentOptions, { id: selectedCategory.row.parent_id, parent_id: null, name_en: tr("Selected parent", "الفئة الأم المحددة"), name_ar: tr("Selected parent", "الفئة الأم المحددة"), regulatory_class: null, active: true, version: 1 }]
    : loadedParentOptions;
  if (!canReadCategories && !canReadSkus) return null;
  const errorText = (error: unknown) => error instanceof ApiError && error.code === "MFA_REQUIRED"
    ? tr("Verify MFA to read this data.", "تحقق من MFA لقراءة هذه البيانات.")
    : tr("The request failed. Check access or retry.", "فشل الطلب. تحقق من الصلاحية أو أعد المحاولة.");
  const readDetail = async (kind: "category" | "sku", id: string) => {
    setMessage("");
    try {
      if (kind === "category") {
        const result = await catalogApi.category(id);
        if (!result.etag) throw new Error("Missing ETag");
        setSelectedCategory({ row: result.body.data, etag: result.etag });
      } else {
        const result = await catalogApi.sku(id);
        if (!result.etag) throw new Error("Missing ETag");
        if (result.body.data.publication_status !== "draft") throw new Error("Not editable");
        setSelectedSku({ row: result.body.data, etag: result.etag });
      }
    } catch (error) { setMessage(errorText(error)); }
  };
  const pageControl = (page: number, last: number, set: (page: number) => void) => <div className="flex items-center gap-3"><button type="button" disabled={page <= 1} onClick={() => set(page - 1)}>{tr("Previous", "السابق")}</button><span>{page} / {last}</span><button type="button" disabled={page >= last} onClick={() => set(page + 1)}>{tr("Next", "التالي")}</button></div>;
  const textField = (name: string, label: string, value?: string | null, required = false) => <label className="block">{label}<input className="mt-1 block w-full rounded border p-2" name={name} defaultValue={value ?? ""} required={required} /></label>;
  const save = async (event: React.FormEvent<HTMLFormElement>, kind: "category" | "sku") => {
    event.preventDefault();
    if (busyRef.current) return;
    const form = event.currentTarget;
    const data = new FormData(form);
    busyRef.current = true; setBusy(true); setMessage("");
    const row = kind === "category" ? selectedCategory : selectedSku;
    let committed = false;
    try {
      if (kind === "category") {
        const body: Record<string, unknown> = { name_ar: String(data.get("name_ar")).trim(), name_en: String(data.get("name_en")).trim(), regulatory_class: String(data.get("regulatory_class") || "").trim() || null, parent_id: String(data.get("parent_id") || "") || null };
        if (row) body.active = data.get("active") === "on";
        if (row) await catalogApi.updateCategory(row.row.id, body, row.etag);
        else await sendCreate("category", body);
      } else {
        const nullableNumber = (name: string) => String(data.get(name) || "") ? Number(data.get(name)) : null;
        const body: Parameters<typeof catalogApi.createSku>[0] = { sku_code: String(data.get("sku_code")).trim(), category_id: String(data.get("category_id")), name_ar: String(data.get("name_ar")).trim(), name_en: String(data.get("name_en")).trim(), description_ar: String(data.get("description_ar") || "") || null, description_en: String(data.get("description_en") || "") || null, brand: String(data.get("brand") || "") || null, shade: String(data.get("shade") || "") || null, pack_variant: String(data.get("pack_variant")).trim(), pack_units: nullableNumber("pack_units"), tracking_mode: data.get("tracking_mode") === "untracked" ? "untracked" : "batch", expiry_required: data.get("expiry_required") === "on", min_remaining_days: nullableNumber("min_remaining_days"), low_stock_threshold: nullableNumber("low_stock_threshold"), near_expiry_days: nullableNumber("near_expiry_days") };
        if (row) await catalogApi.updateSku(row.row.id, body, row.etag);
        else await sendCreate("sku", body);
      }
      committed = true;
      setSelectedCategory(undefined); setSelectedSku(undefined);
      setMessage(tr("Saved. Refreshing the list…", "تم الحفظ. جارٍ تحديث القائمة…"));
      await queryClient.invalidateQueries({ queryKey: ["catalog", scope] });
      setMessage(tr("Saved.", "تم الحفظ."));
    } catch (error) {
      if (committed) setMessage(tr("Saved, but the list could not refresh. Use Retry on the list.", "تم الحفظ، لكن تعذر تحديث القائمة. استخدم إعادة المحاولة."));
      else if (error instanceof ApiError && error.code === "VERSION_CONFLICT") setMessage(tr("The record changed. Your edits remain; reload, then reapply them.", "تغير السجل. احتفظنا بتعديلاتك؛ أعد تحميل السجل ثم أعد تطبيقها."));
      else if (error instanceof ApiError && error.code === "INVALID_STATE_TRANSITION") setMessage(tr("Only draft SKUs can be edited.", "يمكن تعديل الأصناف المسودة فقط."));
      else if (error instanceof ApiError && error.fieldErrors) setMessage(Object.entries(error.fieldErrors).map(([field, errors]) => `${field}: ${errors.join(", ")}`).join(" · "));
      else setMessage(errorText(error));
    } finally { busyRef.current = false; setBusy(false); }
  };
  async function sendCreate(kind: "category" | "sku", body: object) {
    const principal = scope.split(":", 1)[0];
    const encoded = JSON.stringify(body);
    const id = `${principal}:${kind}`;
    let intent = intents.get(id);
    if (intent && intent.body !== encoded) throw new Error("An earlier create has an unknown outcome. Retry the exact request first.");
    if (!intent) { intent = { key: crypto.randomUUID(), body: encoded }; intents.set(id, intent); }
    if (kind === "category") await catalogApi.createCategory(JSON.parse(intent.body), intent.key);
    else await catalogApi.createSku(JSON.parse(intent.body), intent.key);
    intents.delete(id);
  }
  return <section className="mt-8 space-y-6 border-t pt-6" aria-label={tr("Draft catalog", "مسودات الكتالوج")}>
    <h2 className="text-xl font-semibold">{tr("Draft catalog", "مسودات الكتالوج")}</h2>
    {message && <p role="status">{message}</p>}
    {canReadCategories && <div className="space-y-2">
      <h3 className="font-semibold">{tr("Categories", "الفئات")}</h3>
      <div className="flex flex-wrap gap-2"><input aria-label={tr("Search categories", "البحث في الفئات")} value={categorySearch} onChange={e => { setCategorySearch(e.target.value); setCategoryPage(1); }} /><select aria-label={tr("Sort categories", "ترتيب الفئات")} value={categorySort} onChange={e => setCategorySort(e.target.value)}><option value="id">ID</option><option value="name_en">English</option><option value="name_ar">العربية</option></select></div>
      {categoriesQuery.isLoading ? <p>{tr("Loading…", "جارٍ التحميل…")}</p> : categoriesQuery.isError ? <p role="alert">{errorText(categoriesQuery.error)} <button onClick={() => void categoriesQuery.refetch()}>{tr("Retry", "إعادة المحاولة")}</button></p> : categories.length === 0 ? <p>{tr("No categories found.", "لا توجد فئات.")}</p> : <ul>{categories.map(row => <li key={row.id}><span>{ar ? row.name_ar : row.name_en}</span> · {row.active ? tr("Internal active", "نشطة داخليًا") : tr("Inactive", "غير نشطة")} {canEditCategory && canReadCategoryDetail && <button type="button" className="underline" onClick={() => void readDetail("category", row.id)}>{tr("Edit", "تعديل")}</button>}</li>)}</ul>}
      {categoriesQuery.data && pageControl(categoryPage, categoriesQuery.data.body.pagination.last_page, setCategoryPage)}
      {(selectedCategory ? canEditCategory && canReadCategoryDetail : canCreateCategory) && <form ref={categoryForm} key={selectedCategory?.row.id ?? "new-category"} className="mt-3 grid gap-2 md:grid-cols-2" onSubmit={e => void save(e, "category")}>
        <h4 className="md:col-span-2">{selectedCategory ? tr("Edit category", "تعديل الفئة") : tr("New category", "فئة جديدة")}</h4>
        {textField("name_ar", tr("Arabic name", "الاسم بالعربية"), selectedCategory?.row.name_ar, true)}{textField("name_en", tr("English name", "الاسم بالإنجليزية"), selectedCategory?.row.name_en, true)}{textField("regulatory_class", tr("Regulatory class (optional)", "التصنيف التنظيمي (اختياري)"), selectedCategory?.row.regulatory_class)}
        <label>{tr("Search parent categories", "البحث عن فئة أم")}<input value={parentSearch} onChange={e => setParentSearch(e.target.value)} /><select name="parent_id" defaultValue={selectedCategory?.row.parent_id ?? ""} className="mt-1 block w-full rounded border p-2"><option value="">—</option>{parentOptions.filter(row => row.id !== selectedCategory?.row.id).map(row => <option key={row.id} value={row.id}>{ar ? row.name_ar : row.name_en}</option>)}</select></label>
        {selectedCategory && <label className="flex items-center gap-2"><input type="checkbox" name="active" defaultChecked={selectedCategory.row.active} />{tr("Internal active", "نشطة داخليًا")}</label>}
        <div className="flex gap-2"><button disabled={busy} className="rounded bg-blue-700 px-3 py-2 text-white">{tr("Save category", "حفظ الفئة")}</button>{selectedCategory && <button type="button" onClick={() => setSelectedCategory(undefined)}>{tr("Cancel", "إلغاء")}</button>}{!selectedCategory && intents.has(`${scope.split(":",1)[0]}:category`) && <button type="button" disabled={busy || !categoryForm.current} onClick={() => categoryForm.current?.requestSubmit()}>{tr("Retry same create", "إعادة محاولة الإنشاء نفسه")}</button>}</div>
      </form>}
    </div>}
    {canReadSkus && <div className="space-y-2">
      <h3 className="font-semibold">{tr("Draft SKUs", "مسودات الأصناف")}</h3>
      <div className="flex flex-wrap gap-2"><input aria-label={tr("Search SKUs", "البحث عن الأصناف")} value={skuSearch} onChange={e => { setSkuSearch(e.target.value); setSkuPage(1); }} /><select aria-label={tr("Sort SKUs", "ترتيب الأصناف")} value={skuSort} onChange={e => setSkuSort(e.target.value)}><option value="id">ID</option><option value="sku_code">{tr("SKU code", "رمز الصنف")}</option><option value="name_ar">العربية</option></select></div>
      {skusQuery.isLoading ? <p>{tr("Loading…", "جارٍ التحميل…")}</p> : skusQuery.isError ? <p role="alert">{errorText(skusQuery.error)} <button onClick={() => void skusQuery.refetch()}>{tr("Retry", "إعادة المحاولة")}</button></p> : skus.length === 0 ? <p>{tr("No SKUs found.", "لا توجد أصناف.")}</p> : <ul>{skus.map(row => <li key={row.id}><span>{row.sku_code} · {ar ? row.name_ar : row.name_en} · {row.publication_status}</span> {canEditSku && canReadSkuDetail && row.publication_status === "draft" && <button type="button" className="underline" onClick={() => void readDetail("sku", row.id)}>{tr("Edit", "تعديل")}</button>}</li>)}</ul>}
      {skusQuery.data && pageControl(skuPage, skusQuery.data.body.pagination.last_page, setSkuPage)}
      {(selectedSku ? canEditSku && canReadSkuDetail : canCreateSku) && <form ref={skuForm} key={selectedSku?.row.id ?? "new-sku"} className="mt-3 grid gap-2 md:grid-cols-2" onSubmit={e => void save(e, "sku")}>
        <h4 className="md:col-span-2">{selectedSku ? tr("Edit draft SKU", "تعديل مسودة الصنف") : tr("New draft SKU", "مسودة صنف جديدة")}</h4>
        {textField("sku_code", tr("SKU code", "رمز الصنف"), selectedSku?.row.sku_code, true)}
        <label>{tr("Category", "الفئة")}<select required name="category_id" defaultValue={selectedSku?.row.category_id ?? ""} className="mt-1 block w-full rounded border p-2">{selectedSku?.row.category_id && !parentOptions.some(row => row.id === selectedSku.row.category_id) && <option value={selectedSku.row.category_id}>{tr("Selected category", "الفئة المحددة")}</option>}{parentOptions.map(row => <option key={row.id} value={row.id}>{ar ? row.name_ar : row.name_en}</option>)}</select></label>
        {textField("name_ar", tr("Arabic name", "الاسم بالعربية"), selectedSku?.row.name_ar, true)}{textField("name_en", tr("English name", "الاسم بالإنجليزية"), selectedSku?.row.name_en, true)}{textField("description_ar", tr("Arabic description", "الوصف بالعربية"), selectedSku?.row.description_ar)}{textField("description_en", tr("English description", "الوصف بالإنجليزية"), selectedSku?.row.description_en)}{textField("brand", tr("Brand", "العلامة التجارية"), selectedSku?.row.brand)}{textField("shade", tr("Shade", "الدرجة"), selectedSku?.row.shade)}{textField("pack_variant", tr("Pack variant", "نوع العبوة"), selectedSku?.row.pack_variant, true)}{textField("pack_units", tr("Pack units", "عدد الوحدات"), selectedSku?.row.pack_units?.toString())}
        <label>{tr("Tracking", "التتبع")}<select name="tracking_mode" defaultValue={selectedSku?.row.tracking_mode ?? "batch"}><option value="batch">{tr("Batch", "دفعات")}</option><option value="untracked">{tr("Untracked", "غير متتبع")}</option></select></label><label className="flex items-center gap-2"><input type="checkbox" name="expiry_required" defaultChecked={selectedSku?.row.expiry_required ?? true} />{tr("Expiry required", "يتطلب تاريخ انتهاء")}</label>
        {textField("min_remaining_days", tr("Minimum remaining days", "الحد الأدنى للأيام المتبقية"), selectedSku?.row.min_remaining_days?.toString())}{textField("low_stock_threshold", tr("Low stock threshold", "حد انخفاض المخزون"), selectedSku?.row.low_stock_threshold?.toString())}{textField("near_expiry_days", tr("Near expiry days", "أيام قرب الانتهاء"), selectedSku?.row.near_expiry_days?.toString())}
        <p className="md:col-span-2">{tr("Price", "السعر")}: {selectedSku?.row.current_price ?? tr("Unset", "غير محدد")} EGP · {tr("Draft only; no publication or stock controls.", "مسودة فقط؛ لا توجد أدوات نشر أو مخزون.")}</p>
        <div className="flex gap-2"><button disabled={busy || parentOptions.length === 0} className="rounded bg-blue-700 px-3 py-2 text-white">{tr("Save SKU", "حفظ الصنف")}</button>{selectedSku && <button type="button" onClick={() => setSelectedSku(undefined)}>{tr("Cancel", "إلغاء")}</button>}{!selectedSku && intents.has(`${scope.split(":",1)[0]}:sku`) && <button type="button" disabled={busy || !skuForm.current} onClick={() => skuForm.current?.requestSubmit()}>{tr("Retry same create", "إعادة محاولة الإنشاء نفسه")}</button>}</div>
      </form>}
    </div>}
  </section>;
}
