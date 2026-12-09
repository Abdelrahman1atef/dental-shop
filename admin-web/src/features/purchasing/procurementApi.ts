import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const identifier = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const skuIdentifier = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
const documentType = z.enum([
  "distributor_terms",
  "quote_terms",
  "quote_quality",
]);
const quote = z.object({
  id: identifier,
  distributor_id: identifier,
  sku_id: skuIdentifier,
  unit_cost: z.string().regex(/^(0|[1-9][0-9]{0,11})\.[0-9]{6}$/),
  currency: z.literal("EGP"),
  quote_date: z.iso.date(),
  valid_until: z.iso.date().nullable(),
  terms_document_id: identifier.nullable(),
  quality_document_id: identifier.nullable(),
  pack_basis: z.string().min(1).max(180),
});
const comparison = quote.extend({
  comparison_status: z.enum(["comparable", "non_comparable", "unknown"]),
  comparison_reason: z
    .enum(["criteria_unapproved", "terms_absent", "quality_absent"])
    .nullable(),
});
const initialStage = z.object({
  id: identifier,
  staging_handle: z.string().regex(/^[A-Za-z0-9_-]{43}$/),
  document_type: documentType,
  mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]),
  byte_size: z.string().regex(/^[1-9][0-9]*$/),
  sha256: z.string().regex(/^[0-9a-f]{64}$/),
  original_name: z.string().max(255).nullable(),
  expires_at: z.iso.datetime(),
});
const replayStage = z.object({
  id: identifier,
  staging_handle: z.null(),
  state: z.enum(["staged", "consumed", "expired"]),
});
const stageMetadata = z.object({
  document_type: documentType,
  state: z.enum(["staged", "consumed"]),
  mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]),
  byte_size: z.string().regex(/^[1-9][0-9]*$/),
  sha256: z.string().regex(/^[0-9a-f]{64}$/),
  expires_at: z.iso.datetime(),
});

export type Quote = z.infer<typeof quote>;
export type QuoteComparison = z.infer<typeof comparison>;
export type StageReceipt =
  z.infer<typeof initialStage> | z.infer<typeof replayStage>;
export type QuoteQuery = {
  page: number;
  per_page: number;
  sort_by: "id" | "quote_date" | "unit_cost";
  sort_direction: "asc" | "desc";
  sku_id?: string;
  distributor_id?: string;
  from?: string;
  to?: string;
};

export const procurementApi = {
  list: (query: QuoteQuery, signal?: AbortSignal) =>
    api.list("/admin/distributor-quotes", paginated(quote), { query, signal }),
  compare: (
    query: Omit<QuoteQuery, "distributor_id" | "from" | "to"> & {
      sku_id: string;
    },
    signal?: AbortSignal,
  ) =>
    api.list("/admin/distributor-quotes/compare", paginated(comparison), {
      query,
      signal,
    }),
  detail: (id: string, signal?: AbortSignal) =>
    api.get(
      `/admin/distributor-quotes/${identifier.parse(id)}`,
      success(quote),
      { signal },
    ),
  create: (body: unknown, key: string) =>
    api.mutate("POST", "/admin/distributor-quotes", success(quote), {
      idempotencyKey: key,
      body: z
        .strictObject({
          distributor_id: identifier,
          sku_id: skuIdentifier,
          unit_cost: z.string().regex(/^(0|[1-9][0-9]{0,11})\.[0-9]{6}$/),
          quote_date: z.iso.date(),
          valid_until: z.iso.date().nullable().optional(),
          terms_document_id: identifier.nullable().optional(),
          quality_document_id: identifier.nullable().optional(),
          pack_basis: z.string().min(1).max(180),
        })
        .parse(body),
    }),
  stage: (
    file: File,
    type: z.infer<typeof documentType>,
    key: string,
    signal?: AbortSignal,
  ) => {
    const form = new FormData();
    form.set("file", file);
    form.set("document_type", type);
    return api.mutate(
      "POST",
      "/admin/procurement-evidence/staging",
      success(z.union([initialStage, replayStage])),
      {
        idempotencyKey: key,
        body: form,
        signal,
      },
    );
  },
  metadata: (handle: string, signal?: AbortSignal) =>
    api.get(
      `/admin/procurement-evidence/staging/${handle}`,
      success(stageMetadata),
      { signal },
    ),
  download: (id: string, signal?: AbortSignal) =>
    api.binary(`/admin/procurement-evidence/${identifier.parse(id)}/content`, {
      signal,
      allowedMimeTypes: ["application/pdf", "image/jpeg", "image/png"],
    }),
};
