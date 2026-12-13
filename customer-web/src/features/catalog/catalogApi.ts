import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

/**
 * The public catalogue (F02-API-001, 002, 003, 027 and 028), as
 * `App\Catalog\PublicCatalogProjection` returns it.
 *
 * Nothing here needs a session: the catalogue is public by contract, and a
 * visitor browses it before they have an account.
 */

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

/**
 * One image source: an absolute URL, or a path from the site root.
 *
 * Deliberately not `z.url()`: the public media shape is not decided yet, and a signed or
 * relative path is a likely answer. A value that is neither is dropped by the array below
 * rather than failing the parse, because one bad entry must not blank a whole catalogue.
 */
const imageSource = (value: string) =>
  value.startsWith("/") || /^https?:\/\/[^\s]+$/i.test(value);

const images = z
  .array(z.string().min(1).max(2048))
  .max(200)
  .transform((sources) => sources.filter(imageSource));

export const eligibility = z.enum([
  "eligible",
  "sign_in_required",
  "unknown",
  "ineligible",
]);
export type Eligibility = z.infer<typeof eligibility>;

const optionValue = z.strictObject({
  option_code: z.string().min(1).max(40),
  option_name_ar: z.string().min(1).max(80),
  option_name_en: z.string().min(1).max(80),
  value_ar: z.string().min(1).max(80),
  value_en: z.string().min(1).max(80),
  sort_order: z.int(),
});

export const sku = z.strictObject({
  id,
  sku_code: z.string().min(1).max(80),
  category_id: id,
  product_group_id: id.nullable(),
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
  description_ar: z.string().max(4000).nullable(),
  description_en: z.string().max(4000).nullable(),
  brand: z.string().max(120).nullable(),
  shade: z.string().max(80).nullable(),
  pack_variant: z.string().min(1).max(180),
  pack_units: z.int().nullable(),
  current_price: money.nullable(),
  currency: z.literal("EGP"),
  in_stock: z.boolean(),
  is_purchasable: z.boolean(),
  eligibility_status: eligibility,
  option_values: z.array(optionValue).max(20),
  // Ordered by sort_order, first is the primary; empty when the SKU carries no
  // image, and the storefront then shows no picture rather than a placeholder.
  //
  // The public projection sends an empty array today (PublicCatalogProjection),
  // deliberately: no public image URL until the delivery shape is decided. This
  // renders whatever arrives, so the pictures appear when the server fills it and
  // nothing here changes for that.
  images,
});

export const product = z.strictObject({
  id,
  category_id: id,
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
  description_ar: z.string().max(4000).nullable(),
  description_en: z.string().max(4000).nullable(),
  brand: z.string().max(120).nullable(),
  in_stock: z.boolean(),
  is_purchasable: z.boolean(),
  eligibility_status: eligibility,
  price_from: money.nullable(),
  price_to: money.nullable(),
  variant_count: z.int().positive(),
  images,
});

export const productDetail = product.extend({
  variants: z.array(sku).min(1).max(200),
});

export const category = z.strictObject({
  id,
  parent_id: id.nullable(),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  active: z.boolean(),
  version: z.int().min(1),
});

export type Sku = z.infer<typeof sku>;
export type Product = z.infer<typeof product>;
export type ProductDetail = z.infer<typeof productDetail>;
export type Category = z.infer<typeof category>;
export type OptionValue = z.infer<typeof optionValue>;

export type ProductQuery = {
  category_id?: string;
  search?: string;
  in_stock?: boolean;
  sort_by?: "id" | "name_ar" | "name_en" | "price_from";
  page?: number;
  per_page?: number;
};

/**
 * The endpoint refuses a query key it does not name (400) and a page size above
 * 100 (422), so an unset filter is left out rather than sent empty.
 */
function parameters(
  query: Record<string, string | number | boolean | undefined>,
) {
  const result: Record<string, string | number | boolean> = {};
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === "") continue;
    result[key] = value;
  }
  return result;
}

export const catalogApi = {
  categories: (page = 1, signal?: AbortSignal) =>
    api.list("/catalog/categories", paginated(category), {
      query: { per_page: 100, page, sort_by: "name_en" },
      signal,
    }),
  products: (query: ProductQuery = {}, signal?: AbortSignal) =>
    api.list("/catalog/products", paginated(product), {
      query: parameters(query),
      signal,
    }),
  product: (idValue: string, signal?: AbortSignal) =>
    api.get(`/catalog/products/${id.parse(idValue)}`, success(productDetail), {
      signal,
    }),
};
