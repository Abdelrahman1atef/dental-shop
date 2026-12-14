import { useQuery } from "@tanstack/react-query";
import { useTranslation } from "react-i18next";
import { ApiError } from "@/core/api/client";
import { catalogApi, type Sku } from "./catalogApi";

/**
 * The other SKUs in this product's group, which is what makes the group field mean something: a SKU can be put
 * in a group, and without this the field has no visible consequence.
 *
 * The read is F02-API-011 with the `product_group_id` filter the delta DR-F02-GROUP-FILTER-001 adds. It narrows
 * the rows that operation already lists under the caller's grant, so a sibling the caller may not see is simply
 * absent rather than refused.
 */
export function SkuGroupSiblingsPanel({
  sku,
  scope,
}: {
  sku: Sku;
  scope: string;
}) {
  const { i18n } = useTranslation();
  const tr = (en: string, arabic: string) =>
    i18n.resolvedLanguage === "en" ? en : arabic;
  const groupId = sku.product_group_id;
  const query = useQuery({
    queryKey: ["catalog", "group", scope, groupId ?? "none"],
    enabled: groupId !== null,
    queryFn: ({ signal }) =>
      catalogApi.skus(
        { product_group_id: groupId ?? "", per_page: 20 },
        signal,
      ),
  });

  if (groupId === null)
    return (
      <section
        aria-label={tr("Product group", "مجموعة المنتج")}
        className="admin-card mt-4"
      >
        <h3 className="admin-section-title">
          {tr("Product group", "مجموعة المنتج")}
        </h3>
        <p>
          {tr(
            "This product is not in a group.",
            "هذا الصنف ليس في مجموعة منتجات.",
          )}
        </p>
      </section>
    );

  const rows = query.data?.body.data ?? [];
  return (
    <section
      aria-label={tr("Product group", "مجموعة المنتج")}
      className="admin-card mt-4"
    >
      <h3 className="admin-section-title">
        {tr("Product group", "مجموعة المنتج")}
      </h3>
      {query.isPending && <p>{tr("Loading…", "جارٍ التحميل…")}</p>}
      {query.isError && (
        <p>
          {query.error instanceof ApiError && query.error.status === 403
            ? tr(
                "This account cannot list a product group.",
                "هذا الحساب لا يستطيع عرض مجموعة المنتجات.",
              )
            : tr("The group could not be read.", "تعذر قراءة المجموعة.")}
        </p>
      )}
      {query.isSuccess && rows.length > 0 && (
        <ul
          aria-label={tr("Group siblings", "أصناف المجموعة")}
          className="mt-3 space-y-2"
        >
          {rows.map((row) => (
            <li key={row.id} className="admin-image-row">
              <span className="admin-image-order">{row.sku_code}</span>
              <span className="admin-image-alt">
                {(i18n.resolvedLanguage === "en"
                  ? row.name_en
                  : row.name_ar
                )?.trim() || tr("No name", "بلا اسم")}
              </span>
              {row.id === sku.id && (
                <span className="admin-image-order">
                  {tr("This one", "هذا الصنف")}
                </span>
              )}
            </li>
          ))}
        </ul>
      )}
      {/* A group of one is the normal case right after a SKU is put in a group: the list would show that SKU
          alone, and saying there is nothing else yet is the thing the reader needs to know. */}
      {query.isSuccess && rows.length <= 1 && (
        <p>
          {tr(
            "No other product is in this group yet.",
            "لا يوجد صنف آخر في هذه المجموعة بعد.",
          )}
        </p>
      )}
    </section>
  );
}
