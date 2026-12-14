import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");
const skuId = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
const evidenceType = z.enum([
  "receipt_source_document",
  "qc_inspection_record",
  "lot_hold_reason",
  "receipt_pricing_cost",
]);
const qty = z.number().int().min(1).max(4294967295);
const stock = z.object({
  id,
  lot_id: id,
  released_qty: z.number().int().nonnegative(),
  quarantine_qty: z.number().int().nonnegative(),
  blocked_qty: z.number().int().nonnegative(),
  reserved_qty: z.number().int().nonnegative(),
  version: z.number().int().positive(),
  physical_qty: z.number().int().nonnegative(),
  available_qty: z.number().int(),
});
const lot = z
  .object({
    id,
    sku_id: skuId,
    internal_code: z.string(),
    manufacturer_lot: z.string().nullable(),
    expiry_date: z.iso.date().nullable(),
    manufactured_date: z.iso.date().nullable(),
    blocked: z.boolean(),
    block_reason: z.string().nullable(),
    version: z.number().int().positive(),
    stock,
    active_holds: z
      .array(
        z.object({
          hold_event_id: id,
          source_qc_record_id: id,
          goods_receipt_id: id,
          scope: z.enum(["lot", "consignment"]),
          reason: z.string().max(500),
          created_at: z.iso.datetime(),
          // How many lots this hold covers, from the rule the unblock lifts by: the read reports it, so the
          // panel never has to count a receipt it may not be allowed to open.
          lot_count: z.int().min(1),
        }),
      )
      .optional(),
  })
  .passthrough();
/**
 * One movement row, as S02's `Movement` states it.
 *
 * The deltas arrive as integer-strings, not numbers: they are signed BIGINTs and a JSON float cannot carry
 * the whole range, so the client keeps them as strings and only formats them for display.
 */
const movement = z.object({
  id,
  lot_id: id,
  sku_id: id,
  movement_type: z.string(),
  released_delta: z.string(),
  quarantine_delta: z.string(),
  blocked_delta: z.string(),
  source_type: z.string(),
  source_id: id,
  occurred_at: z.iso.datetime(),
  reason: z.string().nullable(),
});
export type Movement = z.infer<typeof movement>;

const qcSummary = z.object({
  accepted_qty: z.number().int().nonnegative(),
  rejected_qty: z.number().int().nonnegative(),
  blocked_pending_qty: z.number().int().nonnegative(),
  uninspected_qty: z.number().int().nonnegative(),
  unresolved_qty: z.number().int().nonnegative(),
});
const pricingCost = z.object({
  receipt_line_id: id,
  version: z.int().nonnegative(),
  unit_cost: z.string().nullable(),
  etag: z.string(),
});
export type PricingCost = z.infer<typeof pricingCost>;
const receiptLine = z.object({
  id,
  goods_receipt_id: id,
  po_line_id: id,
  lot_id: id.nullable(),
  pricing_cost: pricingCost.optional(),
  received_qty: qty,
  accepted_qty: z.number().int().nonnegative(),
  rejected_qty: z.number().int().nonnegative(),
  qc_summary: qcSummary.optional(),
  qc_records: z
    .array(
      z.object({
        id,
        quantity: qty,
        result: z.enum(["release", "reject", "block"]),
        inspected_at: z.iso.datetime(),
      }),
    )
    .optional(),
});
const receipt = z.object({
  id,
  receipt_number: z.string(),
  purchase_order_id: id,
  source_document_id: id,
  received_at: z.iso.datetime(),
  status: z.enum(["draft", "received", "qc_pending", "completed", "disputed"]),
  version: z.number().int().positive(),
  items: z.array(receiptLine),
});
const receivingPo = z.object({
  id,
  status: z.enum(["committed", "partially_received"]),
  version: z.number().int().positive(),
  lines: z.array(
    z.object({
      id,
      sku_id: skuId,
      ordered_qty: z.number().int().positive(),
      received_qty: z.number().int().nonnegative(),
      remaining_qty: z.number().int().nonnegative(),
    }),
  ),
});
const evidence = z.object({
  id,
  staging_handle: z
    .string()
    .regex(/^[A-Za-z0-9_-]{43}$/)
    .nullable(),
  state: z.enum(["staged", "consumed", "expired"]).optional(),
  document_type: evidenceType.optional(),
  mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]).optional(),
  byte_size: z.string().optional(),
  sha256: z.string().optional(),
  original_name: z.string().nullable().optional(),
  expires_at: z.iso.datetime().optional(),
});

export type Lot = z.infer<typeof lot>;
export type Receipt = z.infer<typeof receipt>;
export type ReceivingPO = z.infer<typeof receivingPo>;
export type EvidenceType = z.infer<typeof evidenceType>;
export type StageReceipt = z.infer<typeof evidence>;
export type ReceiptInput = {
  purchase_order_id: string;
  source_document_id: string;
  received_at: string;
  items: Array<{
    po_line_id: string;
    received_qty: number;
    manufacturer_lot?: string | null;
    expiry_date?: string | null;
    manufactured_date?: string | null;
  }>;
};
export type QCInput = {
  items: Array<{
    line_id: string;
    quantity: number;
    result: "release" | "reject" | "block";
    reason: string;
    evidence_id?: string;
  }>;
};

const parseReceiptInput = (body: ReceiptInput) =>
  z
    .strictObject({
      purchase_order_id: id,
      source_document_id: id,
      received_at: z.iso.datetime(),
      items: z
        .array(
          z.strictObject({
            po_line_id: id,
            received_qty: qty,
            manufacturer_lot: z.string().min(1).max(100).nullable().optional(),
            expiry_date: z.iso.date().nullable().optional(),
            manufactured_date: z.iso.date().nullable().optional(),
          }),
        )
        .min(1),
    })
    .parse(body);

export const receivingApi = {
  lots: (
    query: Record<string, string | number | boolean>,
    signal?: AbortSignal,
  ) => api.list("/admin/inventory/lots", paginated(lot), { query, signal }),
  lot: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/inventory/lots/${id.parse(idValue)}`,
      success(lot.passthrough()),
      { signal },
    ),
  movements: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/stock-movements", paginated(movement), { query, signal }),
  /**
   * Lift the protective hold on a lot.
   *
   * The response carries `hold_group`, which says what the request actually changed: a consignment hold covers
   * every lot of its receipt, so lifting one lot of it lifts them all.
   */
  unblock: (
    idValue: string,
    body: { reason: string; evidence_id?: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/inventory/lots/${id.parse(idValue)}/unblock`,
      success(lot.passthrough()),
      { ifMatch, idempotencyKey: key, body },
    ),
  receipts: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/receipts", paginated(receipt), { query, signal }),
  receipt: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/receipts/${id.parse(idValue)}`, success(receipt), {
      signal,
    }),
  purchaseOrder: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/receiving/purchase-orders/${id.parse(idValue)}`,
      success(receivingPo),
      { signal },
    ),
  stage: (file: File, type: EvidenceType, key: string) => {
    const form = new FormData();
    form.set("file", file);
    form.set("document_type", type);
    return api.mutate(
      "POST",
      "/admin/procurement-evidence/staging",
      success(evidence),
      { idempotencyKey: key, body: form },
    );
  },
  savePricingCost: (
    line: string,
    body: { unit_cost: string; evidence_id: string; reason: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      `/admin/receipt-lines/${id.parse(line)}/pricing-cost`,
      success(pricingCost),
      { body, ifMatch, idempotencyKey: key },
    ),
  receive: (body: ReceiptInput, ifMatch: string, key: string) =>
    api.mutate("POST", "/admin/receipts", success(receipt), {
      body: parseReceiptInput(body),
      ifMatch,
      idempotencyKey: key,
      receiptOnly: true,
    }),
  inspect: (receiptId: string, body: QCInput, ifMatch: string, key: string) =>
    api.mutate(
      "POST",
      `/admin/receipts/${id.parse(receiptId)}/qc`,
      success(receipt),
      {
        body: z
          .strictObject({
            items: z
              .array(
                z.strictObject({
                  line_id: id,
                  quantity: qty,
                  result: z.enum(["release", "reject", "block"]),
                  reason: z.string().trim().min(1).max(500),
                  evidence_id: id.optional(),
                }),
              )
              .min(1),
          })
          .parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly: true,
      },
    ),
  blockLot: (
    lotId: string,
    body: { source_qc_record_id: string; reason: string; evidence_id?: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/inventory/lots/${id.parse(lotId)}/block`,
      success(lot.passthrough()),
      {
        body: z
          .strictObject({
            source_qc_record_id: id,
            reason: z.string().min(1).max(500),
            evidence_id: id.optional(),
          })
          .parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly: true,
      },
    ),
};
