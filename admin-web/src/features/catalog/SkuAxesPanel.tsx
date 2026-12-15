import { useState } from "react";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type OptionValue, type Sku } from "./catalogApi";

/**
 * A row as it is being edited: the sort order is text until it is a number.
 *
 * Keeping the typed text means a typo stays in the field and blocks the save,
 * instead of silently becoming 0 and reordering the axes behind the editor.
 */
type AxisRow = Omit<OptionValue, "sort_order"> & { sort_order: string };

const TEXT_FIELDS = [
  "option_code",
  "option_name_ar",
  "option_name_en",
  "value_ar",
  "value_en",
] as const;

const emptyRow = (index: number): AxisRow => ({
  option_code: "",
  option_name_ar: "",
  option_name_en: "",
  value_ar: "",
  value_en: "",
  sort_order: String(index),
});

const asRow = (value: OptionValue): AxisRow => ({
  ...value,
  sort_order: String(value.sort_order),
});

/**
 * Field by field in a fixed order, not by serialising: a row whose fields
 * arrive in a different order is the same row, and serialising would call it an
 * edit and offer a save that changes nothing.
 */
function sameAxes(rows: AxisRow[], stored: OptionValue[]): boolean {
  if (rows.length !== stored.length) return false;
  return rows.every((row, index) => {
    const other = stored[index];
    if (other === undefined) return false;
    return (
      row.sort_order === String(other.sort_order) &&
      TEXT_FIELDS.every((field) => row[field] === other[field])
    );
  });
}

/**
 * The axes a product is sold on (F02-API-014's `option_values`).
 *
 * The PATCH semantics are the row's own: an absent `option_values` keeps what is
 * stored, and an explicit empty array clears it. So this panel sends nothing
 * until something is changed, and clearing is a deliberate action of its own
 * rather than an empty form that happens to be saved.
 */
export function SkuAxesPanel({
  sku,
  etag,
  onSaved,
  freshProof = true,
}: {
  sku: Sku;
  etag: string;
  onSaved: () => void | Promise<void>;
  freshProof?: boolean;
}) {
  const { i18n } = useTranslation();
  // The shop's admin reads one language at a time; the pair is chosen here
  // rather than through the translation catalogue, like the rest of the screen.
  const t = (en: string, arabic: string) =>
    i18n.resolvedLanguage === "ar" ? arabic : en;
  const [rows, setRows] = useState<AxisRow[]>(() =>
    sku.option_values.map(asRow),
  );
  const [tag, setTag] = useState(etag);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");

  const complete = rows.every(
    (row) =>
      TEXT_FIELDS.every((field) => row[field].trim() !== "") &&
      /^\d+$/.test(row.sort_order),
  );
  const unique =
    new Set(rows.map((row) => row.option_code.trim())).size === rows.length;
  const changed = !sameAxes(rows, sku.option_values);

  const change = (index: number, field: keyof AxisRow, value: string) => {
    setRows((current) =>
      current.map((row, position) =>
        position === index ? { ...row, [field]: value } : row,
      ),
    );
  };

  // Only ever called for complete rows, so every order is a number here.
  const asValues = (edited: AxisRow[]): OptionValue[] =>
    edited.map((row) => ({ ...row, sort_order: Number(row.sort_order) }));

  const save = async (optionValues: OptionValue[]) => {
    if (busy) return;
    setBusy(true);
    setMessage("");
    try {
      const result = await catalogApi.updateSkuAxes(sku.id, optionValues, tag);
      setTag(result.etag ?? tag);
      setRows(result.body.data.option_values.map(asRow));
      await onSaved();
      setMessage(t("Axes saved.", "تم حفظ المحاور."));
    } catch (cause) {
      if (cause instanceof ApiError && cause.status === 412) {
        setMessage(
          t(
            "This product changed. Reload it before changing the axes.",
            "تغير هذا الصنف. أعد تحميله قبل تغيير المحاور.",
          ),
        );
      } else if (cause instanceof ApiError && cause.status === 409) {
        setMessage(
          t("Only draft products can be edited.", "يمكن تعديل المسودات فقط."),
        );
      } else {
        setMessage(t("The axes could not be saved.", "تعذر حفظ المحاور."));
      }
    } finally {
      setBusy(false);
    }
  };

  return (
    <section
      aria-label={t("Product axes", "محاور الصنف")}
      className="md:col-span-2 rounded border border-gray-300 p-3"
    >
      <h3 className="font-semibold">{t("Axes", "المحاور")}</h3>
      <p className="text-sm text-gray-700">
        {t(
          "An axis is a name and a value, like Shade / A2. A product with no axes is a single item.",
          "المحور اسم وقيمة، مثل الدرجة / A2. الصنف بلا محاور قطعة واحدة.",
        )}
      </p>

      {rows.length === 0 ? (
        <p>{t("This product has no axes.", "هذا الصنف بلا محاور.")}</p>
      ) : (
        <table className="mt-2 w-full text-start">
          <thead>
            <tr>
              <th scope="col">{t("Code", "الرمز")}</th>
              <th scope="col">{t("Axis (AR)", "المحور (ع)")}</th>
              <th scope="col">{t("Axis (EN)", "المحور (EN)")}</th>
              <th scope="col">{t("Value (AR)", "القيمة (ع)")}</th>
              <th scope="col">{t("Value (EN)", "القيمة (EN)")}</th>
              <th scope="col">{t("Order", "الترتيب")}</th>
              <th scope="col">{t("Remove", "حذف")}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((row, index) => (
              <tr key={`${row.option_code}-${index}`}>
                {([...TEXT_FIELDS, "sort_order"] as const).map((field) => (
                  <td key={field}>
                    <label
                      className="sr-only"
                      htmlFor={`axis-${index}-${field}`}
                    >
                      {`${field} ${index}`}
                    </label>
                    <input
                      id={`axis-${index}-${field}`}
                      name={`${field}-${index}`}
                      value={String(row[field])}
                      onChange={(event) =>
                        change(index, field, event.target.value)
                      }
                      className="w-full rounded border border-gray-400 px-1 py-1"
                    />
                  </td>
                ))}
                <td>
                  <button
                    className="admin-button-secondary"
                    type="button"
                    disabled={busy}
                    onClick={() =>
                      setRows((current) =>
                        current.filter((_, position) => position !== index),
                      )
                    }
                  >
                    {t("Remove", "حذف")}
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}

      <div className="mt-2 flex flex-wrap gap-2">
        <button
          className="admin-button"
          type="button"
          disabled={busy}
          onClick={() =>
            setRows((current) => [...current, emptyRow(current.length)])
          }
        >
          {t("Add an axis", "أضف محورًا")}
        </button>
        {!freshProof && (
          // The draft's own reason sits below this card, so the axes carry theirs next to the control.
          <p className="text-sm text-gray-700" role="status">
            {t(
              "Verification expired, so the axes cannot be saved. Verify again to save them.",
              "انتهت صلاحية التحقق، فلا يمكن حفظ المحاور. تحقق مرة أخرى لحفظها.",
            )}
          </p>
        )}
        <button
          type="button"
          disabled={busy || !freshProof || !changed || !complete || !unique}
          onClick={() => void save(asValues(rows))}
          className="admin-button"
        >
          {t("Save axes", "حفظ المحاور")}
        </button>
        {rows.length > 0 && (
          <button
            className="admin-button"
            type="button"
            disabled={busy || !freshProof}
            onClick={() => void save([])}
          >
            {t("Clear all axes", "حذف كل المحاور")}
          </button>
        )}
      </div>
      {rows.some((row) => !/^\d+$/.test(row.sort_order)) && (
        <p role="status" className="text-sm">
          {t(
            "The order has to be a whole number.",
            "الترتيب يجب أن يكون رقمًا صحيحًا.",
          )}
        </p>
      )}
      {rows.length > 0 && !unique && (
        <p role="status" className="text-sm">
          {t(
            "Two axes share a code. Each axis needs its own.",
            "محوران يحملان الرمز نفسه. لكل محور رمزه.",
          )}
        </p>
      )}
      {message !== "" && (
        <p role="status" className="mt-2">
          {message}
        </p>
      )}
    </section>
  );
}
