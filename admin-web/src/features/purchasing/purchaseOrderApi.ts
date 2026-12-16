import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");
const cost = z.string().regex(/^(0|[1-9][0-9]{0,11})\.[0-9]{6}$/);
const sku = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
// A read strips a key it does not declare, and a write refuses one: see "API response decoding" in STANDARDS.md.
// These four were strict and unpinned, the one combination that breaks a screen with no CI signal (#288); they are
// pinned in `adminReadInventory.json` first and tolerant second, in the same change.
export const line = z.object({
  id,
  sku_id: sku,
  ordered_qty: z.number().int().min(1).max(4294967295),
  unit_cost: cost,
  received_qty: z.number().int().min(0).max(4294967295),
  distributor_quote_id: id.nullable(),
  source_document_id: id.nullable(),
});
export const po = z.object({
  id,
  po_number: z.string().min(1).max(50),
  distributor_id: id,
  status: z.enum([
    "draft",
    "submitted",
    "approved",
    "committed",
    "partially_received",
    "received",
    "cancelled",
  ]),
  owner_approval_id: id.nullable(),
  committed_at: z.iso.datetime().nullable(),
  currency: z.literal("EGP"),
  version: z.number().int().positive(),
  items: z.array(line),
  commitment_evidence_id: id.nullable(),
});
export const poList = po.omit({ commitment_evidence_id: true });
export const approval = z.object({
  id,
  subject_type: z.literal("purchase_order"),
  subject_id: id,
  subject_version: z.number().int().positive(),
  decision: z.enum(["approved", "rejected"]),
  approver_id: id,
  reason: z.string().max(500).nullable(),
  decided_at: z.iso.datetime(),
});
export const approvalDetail = z.object({
  id,
  subject_type: z.literal("purchase_order"),
  subject_id: id,
  subject_version: z.number().int().positive(),
  decision: z.enum(["approved", "rejected"]),
  approver_id: id,
  reason: z.string().max(500).nullable(),
  decided_at: z.iso.datetime(),
  evidence_id: id.nullable(),
});
const evidenceTypes = [
  "po_line_source",
  "po_owner_decision",
  "po_commitment",
] as const;
export type PurchaseOrder = z.infer<typeof po>;
export type PurchaseOrderListItem = z.infer<typeof poList>;
export type PurchaseOrderApproval = z.infer<typeof approval>;

export const purchaseOrderApi = {
  list: (
    query: {
      page: number;
      per_page: number;
      sort_by: "id" | "created_at";
      sort_direction?: "asc" | "desc";
      distributor_id?: string;
      status?: PurchaseOrder["status"];
      search?: string;
    },
    signal?: AbortSignal,
  ) => api.list("/admin/purchase-orders", paginated(poList), { query, signal }),
  detail: (orderId: string, signal?: AbortSignal) =>
    api.get(`/admin/purchase-orders/${id.parse(orderId)}`, success(po), {
      signal,
    }),
  create: (body: unknown, key: string) =>
    api.mutate("POST", "/admin/purchase-orders", success(po), {
      idempotencyKey: key,
      body: z
        .strictObject({
          distributor_id: id,
          items: z
            .array(
              z.strictObject({
                sku_id: sku,
                ordered_qty: z.number().int().min(1).max(4294967295),
                unit_cost: cost,
                distributor_quote_id: id.nullable().optional(),
                source_document_id: id.nullable().optional(),
              }),
            )
            .min(1)
            .max(100),
        })
        .parse(body),
    }),
  patch: (orderId: string, etag: string, body: unknown) =>
    api.mutate(
      "PATCH",
      `/admin/purchase-orders/${id.parse(orderId)}`,
      success(po),
      {
        ifMatch: etag,
        body: z
          .strictObject({
            distributor_id: id.optional(),
            items: z
              .array(
                z.strictObject({
                  sku_id: sku,
                  ordered_qty: z.number().int().min(1).max(4294967295),
                  unit_cost: cost,
                  distributor_quote_id: id.nullable().optional(),
                  source_document_id: id.nullable().optional(),
                }),
              )
              .min(1)
              .max(100)
              .optional(),
          })
          .refine((v) => Object.keys(v).length > 0)
          .parse(body),
      },
    ),
  command: (
    orderId: string,
    action: "submit" | "approve" | "reject" | "commit",
    etag: string,
    key: string,
    body: unknown = {},
  ) => {
    const input =
      action === "submit"
        ? z.strictObject({}).parse(body)
        : action === "approve" || action === "reject"
          ? z
              .strictObject({
                reason: z.string().max(500),
                evidence_id: id.nullable().optional(),
              })
              .parse(body)
          : z
              .strictObject({
                evidence_id: id,
                committed_at: z.iso.datetime().regex(/Z$/),
              })
              .parse(body);
    return api.mutate(
      "POST",
      `/admin/purchase-orders/${id.parse(orderId)}/${action}`,
      success(po),
      { ifMatch: etag, idempotencyKey: key, body: input },
    );
  },
  stage: (
    file: File,
    documentType: (typeof evidenceTypes)[number],
    key: string,
    signal?: AbortSignal,
  ) => {
    const form = new FormData();
    form.set("file", file);
    form.set("document_type", documentType);
    const staged = z.strictObject({
      id,
      staging_handle: z.string().regex(/^[A-Za-z0-9_-]{43}$/),
      document_type: z.enum(evidenceTypes),
      mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]),
      byte_size: z.string(),
      sha256: z.string(),
      original_name: z.string().nullable(),
      expires_at: z.iso.datetime(),
    });
    const replay = z.strictObject({
      id,
      staging_handle: z.null(),
      state: z.enum(["staged", "consumed", "expired"]),
    });
    return api.mutate(
      "POST",
      "/admin/procurement-evidence/staging",
      success(z.union([staged, replay])),
      { idempotencyKey: key, body: form, signal },
    );
  },
  download: (evidenceId: string, signal?: AbortSignal) =>
    api.binary(`/admin/procurement-evidence/${id.parse(evidenceId)}/content`, {
      signal,
      allowedMimeTypes: ["application/pdf", "image/jpeg", "image/png"],
    }),
  approvals: (orderId: string, signal?: AbortSignal) =>
    api.list("/admin/approvals", paginated(approval), {
      query: {
        subject_type: "purchase_order",
        subject_id: id.parse(orderId),
        page: 1,
        per_page: 20,
      },
      signal,
    }),
  approvalDetail: (approvalId: string, signal?: AbortSignal) =>
    api.get(
      `/admin/approvals/${id.parse(approvalId)}`,
      success(approvalDetail),
      { signal },
    ),
};
