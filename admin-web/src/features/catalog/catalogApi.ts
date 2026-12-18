import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const publicSkuId = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. Pinned in
// `adminReadInventory.json` before it was converted, so the shape is evidence rather than a memory (#288).
export const category = z.object({
  id,
  parent_id: id.nullable(),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  regulatory_class: z.string().max(80).nullable(),
  active: z.boolean(),
  version: z.int().min(1),
});
// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. Nested inside `sku`, so it
// moves with it (#288).
const media = z.object({
  id,
  alt_ar: z.string().nullable(),
  alt_en: z.string().nullable(),
  sort_order: z.int().nonnegative(),
  url: z.string().startsWith("/"),
});
const document = z.object({
  id,
  sku_id: publicSkuId,
  document_id: id,
  approval_state: z.enum(["pending", "approved", "rejected"]),
  reviewed_at: z.iso.datetime().nullable(),
});
export const evidence = z.object({
  id,
  mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]),
  byte_size: id,
  document_type: z.literal("catalog_product_evidence"),
  original_name: z.string().nullable(),
  created_at: z.iso.datetime(),
});
const optionValue = z.object({
  option_code: z.string().min(1).max(40),
  option_name_ar: z.string().min(1).max(80),
  option_name_en: z.string().min(1).max(80),
  value_ar: z.string().min(1).max(80),
  value_en: z.string().min(1).max(80),
  sort_order: z.int().nonnegative(),
});
export type OptionValue = z.infer<typeof optionValue>;

const money = z.string().regex(/^(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/);
const costBasis = z.object({
  method: z.enum(["sellable_batch_weighted", "cumulative_approved_receipts"]),
  unit_cost: z
    .string()
    .regex(/^(?:0|[1-9][0-9]{0,11})\.[0-9]{6}$/)
    .nullable(),
  below_cost: z.boolean(),
});

// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. Pinned by `sku_detail`
// before it was converted, and its four nested shapes moved with it (#288).
export const sku = z.object({
  id: publicSkuId,
  sku_code: z.string().min(1).max(80),
  category_id: id,
  // Projected by F02-API-011/012: the group a product belongs to and the axes
  // that used to be baked into the name. Strict, so the screen reads them.
  product_group_id: id.nullable(),
  option_values: z.array(optionValue),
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
  compare_at_price: money.nullable().optional(),
  cost_basis: costBasis.optional(),
  currency: z.literal("EGP"),
  version: z.int().min(1),
  images: z.array(media).max(20),
  documents: z.array(document).max(20),
});
export type Category = z.infer<typeof category>;
export type Sku = z.infer<typeof sku>;
export type Evidence = z.infer<typeof evidence>;
export type Media = z.infer<typeof media>;
export type ProductDocument = z.infer<typeof document>;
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
  supplier_submission_id: id.optional(),
  sku_code: z.string().trim().min(1).max(80),
  category_id: id,
  product_group_id: id.nullable().optional(),
  // Absent keeps the stored rows; an explicit empty array clears them.
  option_values: z.array(optionValue).optional(),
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

const catalogPriceInput = z.strictObject({
  price: money,
  compare_at_price: money.nullable(),
  reason: z.string().trim().min(1).max(200).optional(),
});
/**
 * Exported so the committed command inventory decodes with the object the console parses, rather than with a copy
 * written for the test - the same coupling #302 gave the read inventory. #305
 */
export const catalogPrice = z.strictObject({
  id: publicSkuId,
  sku_code: z.string().min(1).max(80),
  price: z.string(),
  previous_price: z.string().nullable(),
  compare_at_price: money.nullable(),
  cost_basis: costBasis,
  reason: z.string().nullable(),
  version: z.int().min(1),
});
export type CatalogPrice = z.infer<typeof catalogPrice>;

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
        body: skuInput
          .omit({ supplier_submission_id: true })
          .partial()
          .parse(body),
        ifMatch: etag,
      },
    ),
  updateSkuAxes: (idValue: string, optionValues: OptionValue[], etag: string) =>
    api.mutate(
      "PATCH",
      `/admin/skus/${publicSkuId.parse(idValue)}`,
      success(sku),
      { body: { option_values: optionValues }, ifMatch: etag },
    ),
  /**
   * F02-API-015: draft to review. The server takes no body here and refuses one, so the call sends none; it still
   * needs the version tag and an idempotency key, because the operation is both I and V in the contract.
   */
  submitReview: (idValue: string, etag: string, key: string) =>
    api.mutate(
      "POST",
      `/admin/skus/${publicSkuId.parse(idValue)}/submit-review`,
      success(sku),
      { ifMatch: etag, idempotencyKey: key },
    ),
  /**
   * F02-API-016: review to published. `reason` is the whole DecisionInput the contract asks for; `evidence_id` is
   * optional and is left out rather than sent as null, which the server reads as a body it does not accept.
   */
  publishSku: (
    idValue: string,
    body: { reason: string },
    etag: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/skus/${publicSkuId.parse(idValue)}/publish`,
      success(sku),
      { body, ifMatch: etag, idempotencyKey: key },
    ),
  updateCatalogPrice: (
    skuId: string,
    body: { price: string; compare_at_price: string | null; reason?: string },
    etag: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      `/admin/skus/${publicSkuId.parse(skuId)}/price`,
      success(catalogPrice),
      {
        body: catalogPriceInput.parse(body),
        ifMatch: etag,
        idempotencyKey: key,
      },
    ),
  uploadEvidence: (file: File, sourceLabel: string | null, key: string) => {
    const body = new FormData();
    body.append("file", file);
    body.append("document_type", "catalog_product_evidence");
    if (sourceLabel !== null) body.append("source_label", sourceLabel);
    return api.mutate("POST", "/admin/documents", success(evidence), {
      body,
      idempotencyKey: key,
    });
  },
  evidence: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/documents/${id.parse(idValue)}`, success(evidence), {
      signal,
    }),
  downloadEvidence: (idValue: string, signal?: AbortSignal) =>
    api.binary(`/admin/documents/${id.parse(idValue)}/download`, {
      signal,
      allowedMimeTypes: ["application/pdf", "image/jpeg", "image/png"],
    }),
  attachEvidence: (
    skuId: string,
    documentId: string,
    etag: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/skus/${publicSkuId.parse(skuId)}/documents`,
      success(document),
      {
        body: { document_id: id.parse(documentId) },
        ifMatch: etag,
        idempotencyKey: key,
      },
    ),
  uploadMedia: (
    skuId: string,
    file: File,
    metadata: {
      alt_ar: string | null;
      alt_en: string | null;
      sort_order: number;
    },
    etag: string,
    key: string,
  ) => {
    const body = new FormData();
    body.append("file", file);
    if (metadata.alt_ar !== null) body.append("alt_ar", metadata.alt_ar);
    if (metadata.alt_en !== null) body.append("alt_en", metadata.alt_en);
    body.append("sort_order", String(metadata.sort_order));
    return api.mutate(
      "POST",
      `/admin/skus/${publicSkuId.parse(skuId)}/media`,
      success(media),
      {
        body,
        ifMatch: etag,
        idempotencyKey: key,
      },
    );
  },
  unlinkMedia: (skuId: string, mediaId: string, etag: string, key: string) =>
    api.mutate(
      "DELETE",
      `/admin/skus/${publicSkuId.parse(skuId)}/media/${id.parse(mediaId)}`,
      success(z.null()),
      {
        body: {},
        ifMatch: etag,
        idempotencyKey: key,
      },
    ),
  previewMedia: (skuId: string, mediaId: string, signal?: AbortSignal) =>
    api.binary(
      `/admin/skus/${publicSkuId.parse(skuId)}/media/${id.parse(mediaId)}/preview`,
      {
        signal,
        allowedMimeTypes: ["image/jpeg", "image/png"],
      },
    ),
};
