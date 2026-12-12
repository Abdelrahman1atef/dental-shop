import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");

const amount = z.string().regex(/^-?(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,6})?$/);

export const costType = z.enum([
  "freight",
  "customs",
  "handling",
  "insurance",
  "other",
]);

/**
 * The canonical LandedCost DTO, unchanged: no status and no timestamp. The
 * unknown-cost summary is the D-F07-04 projection, which is not built.
 */
export const landedCost = z.object({
  id,
  receipt_line_id: id,
  cost_type: costType,
  amount,
  currency: z.literal("EGP"),
  allocation_basis: z.string(),
  evidence_id: id,
  original_allocation_id: id.nullable(),
});

export type LandedCost = z.infer<typeof landedCost>;
export type CostType = z.infer<typeof costType>;

const captureInput = z.strictObject({
  receipt_line_id: id,
  cost_type: costType,
  amount,
  currency: z.literal("EGP"),
  allocation_basis: z.string().trim().min(1).max(120),
  evidence_id: id,
  original_allocation_id: id.nullable().optional(),
});

export const landedCostsApi = {
  list: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/landed-costs", paginated(landedCost), {
      query,
      signal,
    }),
  capture: (
    body: z.input<typeof captureInput>,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate("POST", "/admin/landed-costs", success(landedCost), {
      body: captureInput.parse(body),
      idempotencyKey: key,
      receiptOnly,
    }),
};
