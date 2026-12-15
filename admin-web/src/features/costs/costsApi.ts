import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");

/** The moment as the server writes it: UTC, to the second. */
const moment = z.string().min(1);

/**
 * A figure the shop spent, as two decimals. The server refuses anything else,
 * and the schema repeats the rule so a drifted response is a contract failure
 * rather than a number rendered with the wrong precision.
 */
const money = z.string().regex(/^(?:0|[1-9][0-9]{0,11})\.[0-9]{2}$/);

/** An expense is money already spent, so it is never zero. */
const positiveMoney = z.string().regex(/^[1-9][0-9]{0,11}\.[0-9]{2}$/);

const day = z.string().regex(/^\d{4}-\d{2}-\d{2}$/);

/**
 * A shipment cost. `amount` may be null, and the null is a fact: "we do not
 * know what this delivery cost" is not a zero, and a screen that printed a
 * zero here would report a spend the shop never made. Nothing about the row is
 * editable: a correction is another row that names what it corrects.
 */
export const shipmentCost = z.object({
  id,
  shipment_id: id,
  cost_type: z.string().min(1).max(40),
  amount: money.nullable(),
  currency: z.literal("EGP"),
  evidence_id: id.nullable(),
  recorded_by: id,
  recorded_at: moment,
});

export const expenseClassification = z.enum([
  "fixed",
  "variable",
  "unclassified",
]);

/** An operating expense: classified, dated, and always carrying its receipt. */
export const operatingExpense = z.object({
  id,
  expense_type: z.string().min(1).max(40),
  classification: expenseClassification,
  order_id: id.nullable(),
  amount: positiveMoney,
  currency: z.literal("EGP"),
  incurred_on: day,
  evidence_id: id,
  recorded_by: id,
  recorded_at: moment,
});

export type ShipmentCost = z.infer<typeof shipmentCost>;
export type OperatingExpense = z.infer<typeof operatingExpense>;
export type ExpenseClassification = z.infer<typeof expenseClassification>;

const shipmentCostInput = z.strictObject({
  shipment_id: id,
  cost_type: z.string().trim().min(1).max(40),
  amount: money.nullable(),
  evidence_id: id.nullable(),
});

const expenseInput = z.strictObject({
  expense_type: z.string().trim().min(1).max(40),
  classification: expenseClassification,
  order_id: id.nullable(),
  amount: positiveMoney,
  incurred_on: day,
  evidence_id: id,
});

export const costsApi = {
  listShipmentCosts: (
    query: Record<string, string | number>,
    signal?: AbortSignal,
  ) =>
    api.list("/admin/shipment-costs", paginated(shipmentCost), {
      query,
      signal,
    }),
  recordShipmentCost: (body: z.input<typeof shipmentCostInput>, key: string) =>
    api.mutate("POST", "/admin/shipment-costs", success(shipmentCost), {
      body: shipmentCostInput.parse(body),
      idempotencyKey: key,
    }),
  listExpenses: (
    query: Record<string, string | number>,
    signal?: AbortSignal,
  ) =>
    api.list("/admin/operating-expenses", paginated(operatingExpense), {
      query,
      signal,
    }),
  recordExpense: (body: z.input<typeof expenseInput>, key: string) =>
    api.mutate("POST", "/admin/operating-expenses", success(operatingExpense), {
      body: expenseInput.parse(body),
      idempotencyKey: key,
    }),
};
