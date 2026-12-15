import { useCallback, useEffect, useRef, useState } from "react";
import { failureSentence } from "@/core/api/failureSentence";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { commandRefusalFor, refusalFor } from "@/core/api/readRefusal";

import { bundlesApi, type Bundle, type BundleLine } from "./bundlesApi";

type Access = { read_operations: string[]; write_operations: string[] };

const newKey = () => crypto.randomUUID();

const emptyForm = { code: "", name_ar: "", name_en: "" };

export function BundlesPanel({
  access,
  onAuthorizationFailure,
}: {
  access: Access;
  onAuthorizationFailure?: () => Promise<unknown>;
}) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const t = useCallback(
    (en: string, arabic: string) => (ar ? arabic : en),
    [ar],
  );
  const canList = access.read_operations.includes("F10-API-008");
  const canCreate = access.write_operations.includes("F10-API-010");
  const canPatch = access.write_operations.includes("F10-API-011");

  const [rows, setRows] = useState<Bundle[]>([]);
  const [search, setSearch] = useState("");
  const searchRef = useRef("");
  const [form, setForm] = useState(emptyForm);
  const [lines, setLines] = useState<
    Array<{ sku_id: string; quantity: string }>
  >([{ sku_id: "", quantity: "1" }]);
  const [editing, setEditing] = useState<{ id: string; etag: string } | null>(
    null,
  );
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  // One key per attempt, so a retry replays rather than composing twice.
  const keyRef = useRef(newKey());

  const load = useCallback(async () => {
    if (!canList) return;
    setError(null);
    try {
      const query: Record<string, string | number> = {
        status: "draft",
        per_page: 30,
      };
      if (searchRef.current.trim() !== "")
        query.search = searchRef.current.trim();
      const page = await bundlesApi.list(query);
      setRows(page.body.data);
    } catch (failure) {
      const refusal = refusalFor(failure, t);
      if (refusal !== null) {
        setError(refusal);
        await onAuthorizationFailure?.();
        return;
      }
      setError(
        failureSentence(
          failure,
          t,
          "Could not load bundles.",
          "تعذر تحميل الحزم.",
        ),
      );
    }
  }, [canList, onAuthorizationFailure, t]);

  useEffect(() => {
    void load();
  }, [load]);

  if (!canList && !canCreate) return null;

  const submit = async () => {
    setBusy(true);
    setError(null);
    try {
      const body = {
        code: form.code.trim(),
        name_ar: form.name_ar.trim(),
        name_en: form.name_en.trim(),
        items: lines.map((line) => ({
          sku_id: line.sku_id.trim(),
          quantity: Number(line.quantity),
        })) as BundleLine[],
      };
      if (editing) {
        await bundlesApi.replaceComposition(
          editing.id,
          body,
          editing.etag,
          keyRef.current,
        );
      } else {
        await bundlesApi.create(body, keyRef.current);
      }
      keyRef.current = newKey();
      setEditing(null);
      setForm(emptyForm);
      setLines([{ sku_id: "", quantity: "1" }]);
      await load();
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 403) {
        const refusal = commandRefusalFor(failure, t);
        if (refusal !== null) {
          setError(refusal);
          await onAuthorizationFailure?.();
          return;
        }
      }
      setError(
        t(
          "The bundle was not saved. Check the code, the names and the composition.",
          "لم يتم حفظ الحزمة. راجع الكود والأسماء والمكونات.",
        ),
      );
    } finally {
      setBusy(false);
    }
  };

  const edit = async (row: Bundle) => {
    setError(null);
    try {
      const detail = await bundlesApi.detail(row.id);
      setEditing({
        id: row.id,
        etag: detail.etag ?? "",
      });
      setForm({
        code: detail.body.data.code,
        name_ar: detail.body.data.name_ar,
        name_en: detail.body.data.name_en,
      });
      setLines(
        detail.body.data.items.map((item) => ({
          sku_id: item.sku_id,
          quantity: String(item.quantity),
        })),
      );
    } catch (failure) {
      setError(
        failureSentence(
          failure,
          t,
          "Could not open that bundle.",
          "تعذر فتح هذه الحزمة.",
        ),
      );
    }
  };

  return (
    <section aria-label={t("Bundle drafts", "مسودات الحزم")}>
      <h2>{t("Bundle drafts", "مسودات الحزم")}</h2>
      {error ? <p role="alert">{error}</p> : null}
      {canList ? (
        <>
          <label>
            {t("Search bundles", "بحث الحزم")}
            <input
              value={search}
              onChange={(event) => {
                setSearch(event.target.value);
                searchRef.current = event.target.value;
              }}
            />
          </label>
          <button
            className="admin-button-secondary"
            type="button"
            onClick={() => void load()}
          >
            {t("Load", "تحميل")}
          </button>
          {error === null && rows.length === 0 ? (
            <p>{t("No bundle drafts yet.", "لا توجد مسودات حزم بعد.")}</p>
          ) : (
            <table>
              <thead>
                <tr>
                  <th>{t("Code", "الكود")}</th>
                  <th>{t("Name", "الاسم")}</th>
                  <th>{t("Items", "المكونات")}</th>
                  <th>{t("Status", "الحالة")}</th>
                  <th>{t("Version", "الإصدار")}</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((row) => (
                  <tr key={row.id}>
                    <td>{row.code}</td>
                    <td>{ar ? row.name_ar : row.name_en}</td>
                    <td>{row.items.length}</td>
                    <td>{row.status}</td>
                    <td>
                      {row.version}
                      {canPatch && canCreate ? (
                        <button
                          className="admin-button-secondary"
                          type="button"
                          onClick={() => void edit(row)}
                        >
                          {t("Edit composition", "تعديل المكونات")}
                        </button>
                      ) : null}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </>
      ) : null}
      {canCreate ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          <h3>
            {editing
              ? t("Replace the composition", "استبدال المكونات")
              : t("New bundle draft", "مسودة حزمة جديدة")}
          </h3>
          <label>
            {t("Code", "الكود")}
            <input
              value={form.code}
              onChange={(event) =>
                setForm({ ...form, code: event.target.value })
              }
              maxLength={60}
              required
            />
          </label>
          <label>
            {t("Arabic name", "الاسم بالعربية")}
            <input
              value={form.name_ar}
              onChange={(event) =>
                setForm({ ...form, name_ar: event.target.value })
              }
              maxLength={180}
              required
            />
          </label>
          <label>
            {t("English name", "الاسم بالإنجليزية")}
            <input
              value={form.name_en}
              onChange={(event) =>
                setForm({ ...form, name_en: event.target.value })
              }
              maxLength={180}
              required
            />
          </label>
          {lines.map((line, index) => (
            <div key={index}>
              <label>
                {t("SKU", "الصنف")}
                <input
                  value={line.sku_id}
                  onChange={(event) =>
                    setLines(
                      lines.map((item, position) =>
                        position === index
                          ? { ...item, sku_id: event.target.value }
                          : item,
                      ),
                    )
                  }
                  inputMode="numeric"
                  required
                />
              </label>
              <label>
                {t("Quantity", "الكمية")}
                <input
                  value={line.quantity}
                  onChange={(event) =>
                    setLines(
                      lines.map((item, position) =>
                        position === index
                          ? { ...item, quantity: event.target.value }
                          : item,
                      ),
                    )
                  }
                  inputMode="numeric"
                  required
                />
              </label>
            </div>
          ))}
          <button
            className="admin-button"
            type="button"
            onClick={() => setLines([...lines, { sku_id: "", quantity: "1" }])}
          >
            {t("Add a SKU", "إضافة صنف")}
          </button>
          <button
            className="admin-button-secondary"
            type="submit"
            disabled={busy}
          >
            {editing
              ? t("Replace", "استبدال")
              : t("Create draft", "إنشاء مسودة")}
          </button>
        </form>
      ) : null}
    </section>
  );
}
