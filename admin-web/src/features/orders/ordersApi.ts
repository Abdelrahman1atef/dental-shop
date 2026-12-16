import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

/**
 * F04-API-010, 011, 020, 021 and 022, as `App\Orders\AdminOrderProjection` and
 * `App\Checkout\CheckoutProjection` return them.
 *
 * The list and the detail answer with `AdminOrder`, which carries the customer
 * id. The two commands answer with the buyer's `Order`, which does not: the
 * command result is the order after the change, so the caller keeps the
 * customer id it already read rather than looking for one that was never sent.
 */

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);
const moment = z.iso.datetime();

export const orderStates = [
  "created",
  "awaiting_payment",
  "confirmed",
  "picking",
  "packed",
  "handed_to_carrier",
  "delivered",
  "cancelled",
  "return_to_sender",
  "return_in_progress",
  "closed",
  "exception",
] as const;
export const paymentStates = [
  "unpaid",
  "pending",
  "unknown",
  "paid",
  "failed",
  "review_required",
] as const;
export const deliveryStates = [
  "not_dispatched",
  "handed_over",
  "in_delivery",
  "delivered",
  "rts_pending",
  "rts_received",
  "exception",
] as const;

// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. Nested inside
// `adminOrder`, so it moves with it (#288).
const line = z.object({
  line_key: z.string().min(1),
  revision: z.int().min(1),
  sku_id: id,
  sku_code_snapshot: z.string().min(1).max(80),
  name_ar_snapshot: z.string().min(1).max(255),
  name_en_snapshot: z.string().min(1).max(255),
  pack_snapshot: z.string().min(1).max(180),
  quantity: z.int().positive(),
  unit_price: money,
  discount_amount: money,
  tax_amount: money.nullable(),
  line_total: money,
});

const address = z.object({
  recipient_name: z.string().min(1).max(180),
  mobile: z.string().min(1).max(30),
  street_details: z.string().min(1).max(500),
  region_code: z.string().min(1).max(80),
  region_label: z.string().max(180).nullable(),
  delivery_notes: z.string().max(1000).nullable(),
  revision: z.int().min(1),
});

const orderFields = {
  id,
  order_number: z.string().min(1).max(40),
  order_state: z.enum(orderStates),
  payment_method: z.enum(["cod", "online"]),
  // The rail the order was placed with, as `orders.payment_option_code` stores it: the code of a
  // row in `payment_options`, or null for an order placed before the rails existed. The server
  // sends it on every row; this schema did not declare it, so a strict parse refused the server's
  // own response, which is what the seeded inventory found (admin_orders body 0, key
  // "payment_option"). Declared rather than dropped: the projection sends it deliberately, and a
  // screen that never shows it is a different question from a contract that cannot read it.
  payment_option: z.string().max(40).nullable(),
  confirmed_at: moment.nullable(),
  self_cancel_until: moment.nullable(),
  subtotal: money,
  discount_total: money,
  tax_total: money.nullable(),
  delivery_fee: money.nullable(),
  grand_total: money,
  currency: z.literal("EGP"),
  current_revision: z.int().min(1),
  version: z.int().min(1),
  created_at: moment,
  payment_state: z.enum(paymentStates),
  delivery_state: z.enum(deliveryStates),
  // The refund debt the order carries, as recorded: `owed` once a verified
  // payment was cancelled. The amount it owes is the order's grand_total, which
  // is why the DTO carries the state and no second number.
  refund_state: z.enum(["none", "owed", "settled"]),
  // The one transition the projection offers, and only while the order is in a
  // state a cancel leaves: the same predicate the command enforces.
  allowed_actions: z.array(z.literal("cancel")).max(1),
  items: z.array(line).max(200),
};

/**
 * One hold the order is standing on, as F04-API-011 now returns it
 * (DR-F04-ORDER-RESERVATIONS-001). It is what F05-API-003 names per line, and
 * nothing else the console can read carries a reservation id.
 */
const reservation = z.object({
  id,
  order_line_id: id,
  sku_id: id,
  lot_id: id.nullable(),
  quantity: z.int().positive(),
  status: z.enum(["held", "committed", "consumed", "released", "exception"]),
  expires_at: moment.nullable(),
});

// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. #290 is why: this schema
// refused the `payment_option` the server had started sending, and the screen answered "Could not load the orders".
// Pinned by `admin_orders` before it was converted (#288).
export const adminOrder = z.object({
  ...orderFields,
  customer_id: id,
  address: address.nullable(),
});

/**
 * The detail carries the holds; the list does not, and the two are separate
 * schemas so a field the list never sends cannot be read as missing there.
 */
/**
 * The pick this order has, as F04-API-011 now returns it (DR-F04-ORDER-PICK-STATUS-001). Dispatch needs the pick's
 * status, not the order's: an order is `packed` before validation, and F05-API-009 refuses until the pick is
 * `validated`.
 */
const pick = z.object({
  id,
  status: z.enum(["picking", "exception", "packed", "validated"]),
});

export const adminOrderDetail = adminOrder.extend({
  reservations: z.array(reservation).max(200),
  pick: pick.nullable(),
});
const order = z.strictObject({ ...orderFields, address });

export type AdminOrder = z.infer<typeof adminOrder>;
export type AdminOrderDetail = z.infer<typeof adminOrderDetail>;
export type Reservation = z.infer<typeof reservation>;
export type OrderPick = z.infer<typeof pick>;
export type Order = z.infer<typeof order>;
export type OrderLine = z.infer<typeof line>;
export type OrderAddress = z.infer<typeof address>;
export type OrderState = (typeof orderStates)[number];
export type PaymentState = (typeof paymentStates)[number];
export type DeliveryState = (typeof deliveryStates)[number];

export type OrderQuery = {
  customer_id?: string;
  order_state?: OrderState;
  payment_state?: PaymentState;
  delivery_state?: DeliveryState;
  search?: string;
  from?: string;
  to?: string;
  sort_by?: "id" | "created_at";
  sort_direction?: "asc" | "desc";
  page?: number;
  per_page?: number;
};

/**
 * The endpoint refuses a query key it does not name (400), so an unset filter is
 * left out rather than sent empty.
 */
function parameters(query: OrderQuery) {
  const result: Record<string, string | number> = {};
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === "") continue;
    result[key] = value as string | number;
  }
  return result;
}

export const ordersApi = {
  list: (query: OrderQuery = {}, signal?: AbortSignal) =>
    api.list("/admin/orders", paginated(adminOrder), {
      query: parameters(query),
      signal,
    }),
  order: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/orders/${id.parse(idValue)}`, success(adminOrderDetail), {
      signal,
    }),
  confirm: (idValue: string, key: string) =>
    api.mutate(
      "POST",
      `/admin/orders/${id.parse(idValue)}/confirm`,
      success(order),
      { body: {}, idempotencyKey: key },
    ),
  /**
   * F04-API-012, against the version the panel read. The reason is recorded with
   * the order, so it is required here; the key is held against the decision, so a
   * retry after a timeout is the same cancel rather than a second one.
   */
  cancel: (idValue: string, key: string, ifMatch: string, reason: string) =>
    api.mutate(
      "POST",
      `/admin/orders/${id.parse(idValue)}/cancel`,
      success(adminOrder),
      { body: { reason }, idempotencyKey: key, ifMatch },
    ),
  markCollected: (idValue: string, key: string) =>
    api.mutate(
      "POST",
      `/admin/orders/${id.parse(idValue)}/mark-collected`,
      success(order),
      { body: {}, idempotencyKey: key },
    ),
  paymentProof: (idValue: string, signal?: AbortSignal) =>
    api.binary(`/admin/orders/${id.parse(idValue)}/payment-proof/content`, {
      signal,
      allowedMimeTypes: ["image/jpeg", "image/png", "image/webp"],
    }),
};
