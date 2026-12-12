import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");
const quantity = z.number().int().nonnegative().max(4294967295);
const reason = z.string().trim().min(1).max(500);

export const countLine = z.object({
  id,
  lot_id: id,
  bucket: z.enum(["released", "quarantine", "blocked"]),
  system_qty: quantity,
  counted_qty: quantity,
  recount_qty: quantity.nullable(),
  balance_version: z.number().int().positive(),
});

export const count = z.object({
  id,
  reference: z.string(),
  counted_by: id,
  started_at: z.iso.datetime(),
  completed_at: z.iso.datetime().nullable(),
  status: z.enum(["open", "review", "closed"]),
  version: z.number().int().positive(),
  items: z.array(countLine),
});

export const adjustment = z.object({
  id,
  count_line_id: id,
  quantity_delta: z.string(),
  requested_by: id,
  checker_id: id.nullable(),
  approval_id: id.nullable(),
  status: z.enum(["pending", "approved", "rejected", "posted", "disputed"]),
  movement_id: id.nullable(),
  reason: z.string(),
  version: z.number().int().positive(),
});

export type Count = z.infer<typeof count>;
export type CountLine = z.infer<typeof countLine>;
export type Adjustment = z.infer<typeof adjustment>;
export type Resolution = "recount" | "accept_variance" | "dismiss";

const countInput = z.strictObject({
  items: z
    .array(
      z.strictObject({
        lot_id: id,
        bucket: z.enum(["released", "quarantine", "blocked"]),
        counted_qty: quantity,
      }),
    )
    .min(1),
});

export const lotOption = z.object({
  id,
  internal_code: z.string(),
  sku_id: z.string(),
  blocked: z.boolean(),
  stock: z
    .object({
      released_qty: z.number().int().nonnegative(),
      quarantine_qty: z.number().int().nonnegative(),
      blocked_qty: z.number().int().nonnegative(),
    })
    .passthrough(),
});

export type LotOption = z.infer<typeof lotOption>;

export const countsApi = {
  lots: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/inventory/lots", paginated(lotOption), { query, signal }),
  counts: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/stock-counts", paginated(count), { query, signal }),
  count: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/stock-counts/${id.parse(idValue)}`, success(count), {
      signal,
    }),
  adjustments: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/stock-adjustments", paginated(adjustment), {
      query,
      signal,
    }),
  adjustment: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/stock-adjustments/${id.parse(idValue)}`,
      success(adjustment),
      {
        signal,
      },
    ),
  create: (
    body: z.input<typeof countInput>,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate("POST", "/admin/stock-counts", success(count), {
      body: countInput.parse(body),
      idempotencyKey: key,
      receiptOnly,
    }),
  recount: (
    countId: string,
    body: {
      items: Array<{
        line_id: string;
        recount_qty: number;
        balance_version: number;
      }>;
      reason: string;
    },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-counts/${id.parse(countId)}/recount`,
      success(count),
      {
        body: z
          .strictObject({
            items: z
              .array(
                z.strictObject({
                  line_id: id,
                  recount_qty: quantity,
                  balance_version: z.number().int().positive(),
                }),
              )
              .min(1),
            reason,
          })
          .parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  submit: (
    countId: string,
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-counts/${id.parse(countId)}/submit`,
      success(count),
      { ifMatch, idempotencyKey: key, receiptOnly },
    ),
  close: (
    countId: string,
    body: { reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-counts/${id.parse(countId)}/close`,
      success(count),
      {
        body: z.strictObject({ reason }).parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  requestAdjustment: (
    countId: string,
    body: { count_line_id: string; reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-counts/${id.parse(countId)}/adjustments`,
      success(adjustment),
      {
        body: z.strictObject({ count_line_id: id, reason }).parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  approveAdjustment: (
    adjustmentId: string,
    body: { reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-adjustments/${id.parse(adjustmentId)}/approve`,
      success(adjustment),
      {
        body: z.strictObject({ reason }).parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  rejectAdjustment: (
    adjustmentId: string,
    body: { reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-adjustments/${id.parse(adjustmentId)}/reject`,
      success(adjustment),
      {
        body: z.strictObject({ reason }).parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  raiseDispute: (
    countId: string,
    lineId: string,
    body: { reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-counts/${id.parse(countId)}/lines/${id.parse(lineId)}/dispute`,
      success(count),
      {
        body: z.strictObject({ reason }).parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
  resolveDispute: (
    lineId: string,
    body: { resolution: Resolution; reason: string },
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/stock-count-lines/${id.parse(lineId)}/dispute/resolve`,
      success(count),
      {
        body: z
          .strictObject({
            resolution: z.enum(["recount", "accept_variance", "dismiss"]),
            reason,
          })
          .parse(body),
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
      },
    ),
};
