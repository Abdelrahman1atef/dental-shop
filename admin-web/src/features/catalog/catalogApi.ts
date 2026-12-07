import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const publicSkuId = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
const category = z.strictObject({
  id,
  parent_id: id.nullable(),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  regulatory_class: z.string().max(80).nullable(),
  active: z.boolean(),
  version: z.int().min(1),
});
const media = z.strictObject({
  id: publicSkuId,
  alt_ar: z.string().nullable(),
  alt_en: z.string().nullable(),
  sort_order: z.int().nonnegative(),
  url: z.string().startsWith("/"),
});
const document = z.strictObject({
  id,
  sku_id: publicSkuId,
  document_id: id,
  approval_state: z.string(),
  reviewed_at: z.iso.datetime().nullable(),
});
const sku = z.strictObject({
  id: publicSkuId,
  sku_code: z.string().min(1).max(80),
  category_id: id,
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
  description_ar: z.string().max(4000).nullable(),
  description_en: z.string().max(4000).nullable(),
  brand: z.string().max(120).nullable(),
  shade: z.string().max(80).nullable(),
  pack_variant: z.string().min(1).max(180),
  pack_units: z.int().positive().nullable(),
  tracking_mode: z.enum(["batch", "untracked"]),
  expiry_required: z.boolean(),
  min_remaining_days: z.int().nonnegative().nullable(),
  low_stock_threshold: z.int().nonnegative().nullable(),
  near_expiry_days: z.int().nonnegative().nullable(),
  publication_status: z.enum(["draft", "review", "published", "disabled"]),
  current_price: z.string().nullable(),
  currency: z.literal("EGP"),
  version: z.int().min(1),
  images: z.array(media),
  documents: z.array(document),
});
export type Category = z.infer<typeof category>;
export type Sku = z.infer<typeof sku>;
export const prepareCategoryInput = (value: unknown) =>
  categoryInput.parse(value);
export const prepareSkuInput = (value: unknown) => skuInput.parse(value);
const categoryInput = z.strictObject({
  parent_id: id.nullable().optional(),
  name_ar: z.string().trim().min(1).max(180),
  name_en: z.string().trim().min(1).max(180),
  regulatory_class: z.string().max(80).nullable().optional(),
  active: z.boolean().optional(),
});
const skuInput = z.strictObject({
  sku_code: z.string().trim().min(1).max(80),
  category_id: id,
  name_ar: z.string().trim().min(1).max(255),
  name_en: z.string().trim().min(1).max(255),
  description_ar: z.string().max(4000).nullable().optional(),
  description_en: z.string().max(4000).nullable().optional(),
  brand: z.string().max(120).nullable().optional(),
  shade: z.string().max(80).nullable().optional(),
  pack_variant: z.string().trim().min(1).max(180),
  pack_units: z.number().int().min(1).max(4294967295).nullable().optional(),
  tracking_mode: z.enum(["batch", "untracked"]),
  expiry_required: z.boolean(),
  min_remaining_days: z
    .number()
    .int()
    .nonnegative()
    .max(4294967295)
    .nullable()
    .optional(),
  low_stock_threshold: z
    .number()
    .int()
    .nonnegative()
    .max(4294967295)
    .nullable()
    .optional(),
  near_expiry_days: z
    .number()
    .int()
    .nonnegative()
    .max(4294967295)
    .nullable()
    .optional(),
});

function normalizedQuery(query: Record<string, string | number | boolean>) {
  const result = { ...query };
  if (typeof result.search === "string") {
    const normalized = result.search.trim();
    if (normalized) result.search = normalized;
    else delete result.search;
  }
  return result;
}

export const catalogApi = {
  categories: (
    query: Record<string, string | number | boolean> = {},
    signal?: AbortSignal,
  ) =>
    api.list("/admin/categories", paginated(category), {
      query: normalizedQuery(query),
      signal,
    }),
  category: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/categories/${id.parse(idValue)}`, success(category), {
      signal,
    }),
  createCategory: (body: z.input<typeof categoryInput>, key: string) =>
    api.mutate("POST", "/admin/categories", success(category), {
      body: categoryInput.parse(body),
      idempotencyKey: key,
    }),
  updateCategory: (
    idValue: string,
    body: Partial<z.input<typeof categoryInput>>,
    etag: string,
  ) =>
    api.mutate(
      "PATCH",
      `/admin/categories/${id.parse(idValue)}`,
      success(category),
      { body: categoryInput.partial().parse(body), ifMatch: etag },
    ),
  skus: (
    query: Record<string, string | number | boolean> = {},
    signal?: AbortSignal,
  ) =>
    api.list("/admin/skus", paginated(sku), {
      query: normalizedQuery(query),
      signal,
    }),
  sku: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/skus/${publicSkuId.parse(idValue)}`, success(sku), {
      signal,
    }),
  createSku: (body: z.input<typeof skuInput>, key: string) =>
    api.mutate("POST", "/admin/skus", success(sku), {
      body: skuInput.parse(body),
      idempotencyKey: key,
    }),
  updateSku: (
    idValue: string,
    body: Partial<z.input<typeof skuInput>>,
    etag: string,
  ) =>
    api.mutate(
      "PATCH",
      `/admin/skus/${publicSkuId.parse(idValue)}`,
      success(sku),
      {
        body: skuInput.partial().parse(body),
        ifMatch: etag,
      },
    ),
};
