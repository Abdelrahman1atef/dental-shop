import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

/**
 * F04-API-001 and F04-API-002: the buyer's own orders.
 *
 * Both reads are scoped to the customer the session names, so the screen never
 * sends a customer id and never filters: an order that belongs to somebody else
 * answers the same 404 as one that does not exist.
 */
const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

const line = z.object({
  line_key: z.string().min(1),
  revision: z.int().min(1),
  sku_id: id,
  sku_code_snapshot: z.string(),
  name_ar_snapshot: z.string(),
  name_en_snapshot: z.string(),
  pack_snapshot: z.string(),
  quantity: z.int().min(1),
  unit_price: money,
  discount_amount: money,
  tax_amount: money.nullable(),
  line_total: money,
});

const address = z.object({
  recipient_name: z.string(),
  mobile: z.string(),
  street_details: z.string(),
  region_code: z.string(),
  region_label: z.string().nullable(),
  delivery_notes: z.string().nullable(),
  revision: z.int().min(1),
});

export const customerOrder = z.object({
  id,
  order_number: z.string().min(1).max(50),
  order_state: z.string().min(1),
  payment_method: z.enum(["cod", "online"]),
  confirmed_at: z.string().nullable(),
  self_cancel_until: z.string().nullable(),
  subtotal: money,
  discount_total: money,
  tax_total: money.nullable(),
  delivery_fee: money.nullable(),
  grand_total: money,
  currency: z.string().min(1).max(3),
  current_revision: z.int().min(1),
  version: z.int().min(1),
  created_at: z.string(),
  payment_state: z.string().min(1),
  delivery_state: z.string().min(1),
  refund_state: z.string().min(1),
  allowed_actions: z.array(z.string()),
  items: z.array(line),
  // Typed nullable by the server: an order row can exist before its address
  // row does, and the detail has to survive that rather than dereference it.
  address: address.nullable(),
});
export type CustomerOrder = z.infer<typeof customerOrder>;

export const ordersApi = {
  list: (page: number, signal?: AbortSignal) =>
    api.list("/orders", paginated(customerOrder), {
      signal,
      // Newest first, said out loud rather than left to the server's default.
      query: {
        sort_by: "created_at",
        sort_direction: "desc",
        page,
        per_page: 10,
      },
    }),
  show: (orderId: string, signal?: AbortSignal) =>
    api.get(`/orders/${id.parse(orderId)}`, success(customerOrder), { signal }),
};
