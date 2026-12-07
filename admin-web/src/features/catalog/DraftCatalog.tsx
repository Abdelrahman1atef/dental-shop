import { useCallback, useEffect, useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Category, type Sku } from "./catalogApi";

type Access = { read_operations: string[]; write_operations: string[] };

export function DraftCatalog({ access }: { access: Access }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const tr = useCallback((en: string, arabic: string) => ar ? arabic : en, [ar]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [skus, setSkus] = useState<Sku[]>([]);
  const [selectedCategory, setSelectedCategory] = useState<{ row: Category; etag: string }>();
  const [selectedSku, setSelectedSku] = useState<{ row: Sku; etag: string }>();
  const [status, setStatus] = useState("");
  const [busy, setBusy] = useState(false);
  const canReadCategories = access.read_operations.includes("F02-API-007");
  const canReadSkus = access.read_operations.includes("F02-API-011");
  const canCreateCategory = access.write_operations.includes("F02-API-009");
  const canEditCategory = access.write_operations.includes("F02-API-010");
  const canCreateSku = access.write_operations.includes("F02-API-013");
  const canEditSku = access.write_operations.includes("F02-API-014");
  const canRead = canReadCategories || canReadSkus;

  async function refresh() {
    const [categoryRows, skuRows] = await Promise.all([
      canReadCategories ? catalogApi.categories() : Promise.resolve(undefined),
      canReadSkus ? catalogApi.skus() : Promise.resolve(undefined),
    ]);
    setCategories(categoryRows?.body.data ?? []);
    setSkus(skuRows?.body.data ?? []);
  }

  useEffect(() => {
    let current = true;
    if (canRead) void Promise.all([
      canReadCategories ? catalogApi.categories() : Promise.resolve(undefined),
      canReadSkus ? catalogApi.skus() : Promise.resolve(undefined),
    ]).then(([c, s]) => {
      if (current) { setCategories(c?.body.data ?? []); setSkus(s?.body.data ?? []); }
    }).catch(() => { if (current) setStatus(tr("Catalog could not be loaded.", "تعذر تحميل الكتالوج.")); });
    return () => { current = false; setCategories([]); setSkus([]); };
  }, [canRead, canReadCategories, canReadSkus, tr]);

  async function save(event: React.FormEvent<HTMLFormElement>, submit: (data: FormData) => Promise<void>) {
    event.preventDefault();
    setBusy(true); setStatus("");
    try { await submit(new FormData(event.currentTarget)); await refresh(); setSelectedCategory(undefined); setSelectedSku(undefined); setStatus(tr("Saved.", "تم الحفظ.")); }
    catch (error) {
      const code = error instanceof ApiError ? error.code : undefined;
      setStatus(code === "VERSION_CONFLICT" ? tr("The record changed. Reload and reapply your edits.", "تغير السجل. أعد تحميله ثم أعد تطبيق تعديلاتك.") : tr("Save failed. Review access and field values.", "تعذر الحفظ. راجع الصلاحيات وقيم الحقول."));
    } finally { setBusy(false); }
  }

  const textField = (name: string, label: string, value?: string | null, required = false) => <label className="block">{label}<input className="mt-1 block w-full rounded border p-2" name={name} defaultValue={value ?? ""} required={required} /></label>;
  if (!canRead) return null;
  return <section className="mt-8 space-y-6 border-t pt-6" aria-label={tr("Draft catalog", "مسودات الكتالوج")}>
    <h2 className="text-xl font-semibold">{tr("Draft catalog", "مسودات الكتالوج")}</h2>
    {status && <p role="status">{status}</p>}
    {canReadCategories && <div>
      <h3 className="font-semibold">{tr("Categories", "الفئات")}</h3>
      {categories.length === 0 ? <p>{tr("No categories yet.", "لا توجد فئات بعد.")}</p> : <ul>{categories.map((row) => <li key={row.id}><span>{ar ? row.name_ar : row.name_en}</span> · {row.active ? tr("Internal active", "نشطة داخليًا") : tr("Inactive", "غير نشطة")} {canEditCategory && <button type="button" className="underline" onClick={async () => { const detail = await catalogApi.category(row.id); setSelectedCategory({ row: detail.body.data, etag: detail.etag ?? "" }); }}>{tr("Edit", "تعديل")}</button>}</li>)}</ul>}
      {(selectedCategory ? canEditCategory : canCreateCategory) && <form key={selectedCategory?.row.id ?? "new-category"} className="mt-3 grid gap-2 md:grid-cols-2" onSubmit={(event) => void save(event, async (data) => {
        const body: Record<string, unknown> = { name_ar: String(data.get("name_ar")), name_en: String(data.get("name_en")), regulatory_class: String(data.get("regulatory_class") || "") || null, parent_id: String(data.get("parent_id") || "") || null };
        if (selectedCategory) body.active = data.get("active") === "on";
        if (selectedCategory) {
          await catalogApi.updateCategory(selectedCategory.row.id, body, selectedCategory.etag);
        } else await catalogApi.createCategory(body, crypto.randomUUID());
      })}>
        <h4 className="md:col-span-2">{selectedCategory ? tr("Edit category", "تعديل الفئة") : tr("New category", "فئة جديدة")}</h4>
        {textField("name_ar", tr("Arabic name", "الاسم بالعربية"), selectedCategory?.row.name_ar, true)}
        {textField("name_en", tr("English name", "الاسم بالإنجليزية"), selectedCategory?.row.name_en, true)}
        {textField("regulatory_class", tr("Regulatory class (optional)", "التصنيف التنظيمي (اختياري)"), selectedCategory?.row.regulatory_class)}
        <label>{tr("Parent category", "الفئة الأم")}<select name="parent_id" defaultValue={selectedCategory?.row.parent_id ?? ""} className="mt-1 block w-full rounded border p-2"><option value="">—</option>{categories.filter((row) => row.id !== selectedCategory?.row.id).map((row) => <option key={row.id} value={row.id}>{row.name_en}</option>)}</select></label>
        {selectedCategory && <label className="flex items-center gap-2"><input type="checkbox" name="active" defaultChecked={selectedCategory.row.active} />{tr("Internal active", "نشطة داخليًا")}</label>}
        <div className="flex gap-2"><button disabled={busy} className="rounded bg-blue-700 px-3 py-2 text-white">{tr("Save category", "حفظ الفئة")}</button>{selectedCategory && <button type="button" onClick={() => setSelectedCategory(undefined)}>{tr("Cancel", "إلغاء")}</button>}</div>
      </form>}
    </div>}
    {canReadSkus && <div>
      <h3 className="font-semibold">{tr("Draft SKUs", "مسودات الأصناف")}</h3>
      {skus.length === 0 ? <p>{tr("No SKUs yet.", "لا توجد أصناف بعد.")}</p> : <ul>{skus.map((row) => <li key={row.id}><span>{row.sku_code} · {ar ? row.name_ar : row.name_en} · {row.publication_status}</span> {canEditSku && <button type="button" className="underline" onClick={async () => { const detail = await catalogApi.sku(row.id); setSelectedSku({ row: detail.body.data, etag: detail.etag ?? "" }); }}>{tr("Edit", "تعديل")}</button>}</li>)}</ul>}
      {(selectedSku ? canEditSku : canCreateSku) && <form key={selectedSku?.row.id ?? "new-sku"} className="mt-3 grid gap-2 md:grid-cols-2" onSubmit={(event) => void save(event, async (data) => {
        const nullableNumber = (name: string) => String(data.get(name) || "") ? Number(data.get(name)) : null;
        const body = { sku_code: String(data.get("sku_code")), category_id: String(data.get("category_id")), name_ar: String(data.get("name_ar")), name_en: String(data.get("name_en")), description_ar: String(data.get("description_ar") || "") || null, description_en: String(data.get("description_en") || "") || null, brand: String(data.get("brand") || "") || null, shade: String(data.get("shade") || "") || null, pack_variant: String(data.get("pack_variant")), pack_units: nullableNumber("pack_units"), tracking_mode: String(data.get("tracking_mode")), expiry_required: data.get("expiry_required") === "on", min_remaining_days: nullableNumber("min_remaining_days"), low_stock_threshold: nullableNumber("low_stock_threshold"), near_expiry_days: nullableNumber("near_expiry_days") };
        if (selectedSku) await catalogApi.updateSku(selectedSku.row.id, body, selectedSku.etag);
        else await catalogApi.createSku(body, crypto.randomUUID());
      })}>
        <h4 className="md:col-span-2">{selectedSku ? tr("Edit draft SKU", "تعديل مسودة الصنف") : tr("New draft SKU", "مسودة صنف جديدة")}</h4>
        {textField("sku_code", tr("SKU code", "رمز الصنف"), selectedSku?.row.sku_code, true)}
        <label>{tr("Category", "الفئة")}<select required name="category_id" defaultValue={selectedSku?.row.category_id ?? ""} className="mt-1 block w-full rounded border p-2">{categories.map((row) => <option key={row.id} value={row.id}>{row.name_en}</option>)}</select></label>
        {textField("name_ar", tr("Arabic name", "الاسم بالعربية"), selectedSku?.row.name_ar, true)}{textField("name_en", tr("English name", "الاسم بالإنجليزية"), selectedSku?.row.name_en, true)}
        {textField("description_ar", tr("Arabic description", "الوصف بالعربية"), selectedSku?.row.description_ar)}{textField("description_en", tr("English description", "الوصف بالإنجليزية"), selectedSku?.row.description_en)}
        {textField("brand", tr("Brand", "العلامة التجارية"), selectedSku?.row.brand)}{textField("shade", tr("Shade", "الدرجة"), selectedSku?.row.shade)}{textField("pack_variant", tr("Pack variant", "نوع العبوة"), selectedSku?.row.pack_variant, true)}{textField("pack_units", tr("Pack units", "عدد الوحدات"), selectedSku?.row.pack_units?.toString())}
        <label>{tr("Tracking", "التتبع")}<select name="tracking_mode" defaultValue={selectedSku?.row.tracking_mode ?? "batch"} className="mt-1 block w-full rounded border p-2"><option value="batch">batch</option><option value="untracked">untracked</option></select></label>
        <label className="flex items-center gap-2"><input type="checkbox" name="expiry_required" defaultChecked={selectedSku?.row.expiry_required ?? true} />{tr("Expiry required", "يتطلب تاريخ انتهاء")}</label>
        {textField("min_remaining_days", tr("Minimum remaining days", "الحد الأدنى للأيام المتبقية"), selectedSku?.row.min_remaining_days?.toString())}{textField("low_stock_threshold", tr("Low stock threshold", "حد انخفاض المخزون"), selectedSku?.row.low_stock_threshold?.toString())}{textField("near_expiry_days", tr("Near expiry days", "أيام قرب الانتهاء"), selectedSku?.row.near_expiry_days?.toString())}
        <p className="md:col-span-2">{tr("Price", "السعر")}: {selectedSku?.row.current_price ?? tr("Unset", "غير محدد")} EGP · {tr("Draft only; no publication or stock controls.", "مسودة فقط؛ لا توجد أدوات نشر أو مخزون.")}</p>
        <div className="flex gap-2"><button disabled={busy || categories.length === 0} className="rounded bg-blue-700 px-3 py-2 text-white">{tr("Save SKU", "حفظ الصنف")}</button>{selectedSku && <button type="button" onClick={() => setSelectedSku(undefined)}>{tr("Cancel", "إلغاء")}</button>}</div>
      </form>}
    </div>}
  </section>;
}
