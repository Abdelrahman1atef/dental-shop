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
export const isCatalogId = (value: string) => id.safeParse(value).success;
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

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

/**
 * The two forms the browser can load: an absolute http(s) URL, or a path rooted at the site.
 *
 * Anything else is dropped from the list rather than failing the parse of the whole page, because one
 * unusable picture should cost one picture. A scheme-relative path, a bare storage key and a
 * `javascript:` URL all fail this test, and each would otherwise reach the page as a broken image.
 */
export function imageSource(value: string): string | null {
  if (/^https?:\/\/[^\s]+$/i.test(value)) return value;
  if (/^\/[^/\s]/.test(value)) return value;
  return null;
}

/** The images a page can actually show, in the order the server sent them. */
const loadable = <T extends { url: string }>(rows: T[]): T[] =>
  rows.filter((row) => imageSource(row.url) !== null);

/**
 * A public image: the identifier, the two alt lines and the site-rooted path the projection emits.
 *
 * The path is what the browser fetches; the alt lines are what a screen reader says. There is no
 * primary flag, so the first entry of a list is the one a card shows.
 */
export const media = z.strictObject({
  id,
  alt_ar: z.string().max(255).nullable(),
  alt_en: z.string().max(255).nullable(),
  sort_order: z.int().min(0),
  // Any string here: the form is decided by imageSource, which drops a picture it cannot load instead of
  // failing the parse of the whole page.
  url: z.string().min(1).max(2048),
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
  compare_at_price: money.nullable().optional(),
  currency: z.literal("EGP"),
  in_stock: z.boolean(),
  is_purchasable: z.boolean(),
  eligibility_status: eligibility,
  option_values: z.array(optionValue).max(20),
  images: z.array(media).max(20).transform(loadable),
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
  compare_at_price: money.nullable().optional(),
  variant_count: z.int().positive(),
  // The pack lines of the published variants, in variant order: a buyer compares box-of-100 against
  // box-of-50 before price, so the card leads with these.
  pack_variants: z.array(z.string().min(1).max(180)).max(200),
  images: z.array(media).max(20).transform(loadable),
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
  /** F02-API-002's exact, case-insensitive match on sku_code. */
  code?: string;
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

/**
 * F03-API-010, the shop's words for one language, resolved server-side: a stored value
 * wins and an empty one falls back to the built-in default, so what arrives is always
 * something a page can render.
 */
/**
 * The most-ordered row, as the public read resolves it.
 *
 * `mode` says which source produced the order, and the cards are only what the shop can sell: a
 * SKU that is unpublished, unpriced or out of stock is not in this list even when it is in his.
 * There is no compare-at price here because the catalogue has none.
 */
const popularCard = z.strictObject({
  sku_public_id: z.string(),
  sku_code: z.string(),
  product_group_id: id.nullable(),
  name_ar: z.string(),
  name_en: z.string(),
  brand: z.string().nullable(),
  pack_variant: z.string(),
  current_price: z.string(),
  currency: z.string(),
  image_url: z.string().nullable(),
});
export type PopularCard = z.infer<typeof popularCard>;

export const storefrontText = z.object({
  refund_policy: z.string(),
  /** The row the home renders: its source and the cards the shop can actually sell. */
  popular: z.object({
    mode: z.enum(["auto", "manual"]),
    skus: z.array(popularCard),
  }),
  content: z.object({
    hero: z.object({
      title: z.string(),
      subtitle: z.string(),
      cta_label: z.string(),
    }),
    trust: z.array(z.object({ title: z.string(), subtitle: z.string() })),
    topbar: z.object({
      phone: z.string(),
      hours: z.string(),
      notice: z.string(),
    }),
    footer: z.object({ note: z.string(), address: z.string().nullable() }),
  }),
});

export type StorefrontText = z.infer<typeof storefrontText>;

/**
 * The counts the specialities list shows, from the catalogue's own facet read.
 *
 * A count is a fact about the shop, so it comes from the endpoint that counts rather than from the
 * page length or a guess: a speciality with nothing published says zero instead of vanishing.
 */
const facets = z.object({
  // A category's row is the catalogue's own projection, with its parent, both names, its state and
  // its version beside the count. The page reads the id and the count, so this takes those two and
  // lets the rest fall away: a schema that refused the extra fields would empty every count on the
  // page and raise nothing, because a failed facets read is the page's quiet path.
  categories: z.array(z.object({ id, sku_count: z.int().nonnegative() })),
});

export const catalogApi = {
  storefrontText: (locale: "ar" | "en", signal?: AbortSignal) =>
    // The locale is a parameter, not part of the path: the client refuses a path
    // that carries a query string, and refuses it before a request is made, so a
    // `?locale=` here is a call that can never reach the API.
    api.get("/checkout/storefront-text", success(storefrontText), {
      query: { locale },
      signal,
    }),
  facets: (signal?: AbortSignal) =>
    api.get("/catalog/facets", success(facets), { signal }),
  categories: (page = 1, signal?: AbortSignal) =>
    api.list("/catalog/categories", paginated(category), {
      query: { per_page: 100, page, sort_by: "name_en" },
      signal,
    }),
  /**
   * The SKUs, the only list that carries `sku_code`. The quick-order panel needs it:
   * a buyer types a code from the box, and a product row does not say which code
   * belongs to which variant.
   */
  skus: (query: ProductQuery = {}, signal?: AbortSignal) =>
    api.list("/catalog/skus", paginated(sku), {
      query: parameters(query),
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
