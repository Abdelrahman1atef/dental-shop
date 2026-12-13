import { z } from "zod";
import { api, customerCsrfProof, success } from "@/core/api/client";

/**
 * F03-API-007 to 009: the preview, the placement, and the transfer screenshot.
 *
 * The customer comes from the session, never from the body. The quote token is
 * the only thing that makes a placement lawful: it is what the buyer was shown,
 * and the server re-checks the cart and the prices under its lock before it
 * creates the order.
 */
const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

const issue = z.object({
  code: z.string().min(1).max(80),
  sku_id: id.nullable(),
  field: z.string().nullable(),
  message: z.string().max(500),
});
export type CheckoutIssue = z.infer<typeof issue>;

const previewLine = z.object({
  sku_id: id,
  quantity: z.int().min(1).max(999),
  unit_price: money.nullable(),
  line_total: money.nullable(),
  is_purchasable: z.boolean(),
  issues: z.array(issue),
});

const paymentOption = z.object({
  code: z.string().min(1).max(60),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  destination: z.string().nullable(),
  instructions: z.string().nullable(),
});

export const checkoutPreview = z.object({
  cart_version: z.int().min(1),
  quote_token: z.string().max(4096).nullable(),
  quote_expires_at: z.string().nullable(),
  items: z.array(previewLine),
  subtotal: money.nullable(),
  discount_total: money.nullable(),
  tax_total: money.nullable(),
  delivery_fee: money.nullable(),
  grand_total: money.nullable(),
  currency: z.literal("EGP"),
  can_place_order: z.boolean(),
  issues: z.array(issue),
  payment_options: z.array(paymentOption),
});
export type CheckoutPreview = z.infer<typeof checkoutPreview>;

export const checkoutAddress = z.object({
  recipient_name: z.string().min(1).max(180),
  mobile: z.string().min(1).max(20),
  street_details: z.string().min(1).max(500),
  region_code: z.string().min(1).max(80),
  delivery_notes: z.string().max(500).nullable(),
});
export type CheckoutAddress = z.infer<typeof checkoutAddress>;

const orderLine = z.object({
  line_key: z.string().min(1),
  sku_id: id,
  name_ar_snapshot: z.string(),
  name_en_snapshot: z.string(),
  pack_snapshot: z.string(),
  quantity: z.int().min(1),
  unit_price: money,
  line_total: money,
});

export const placedOrder = z.object({
  id,
  order_number: z.string().min(1).max(50),
  order_state: z.string().min(1),
  payment_method: z.enum(["cod", "online"]),
  confirmed_at: z.string().nullable(),
  self_cancel_until: z.string().nullable(),
  grand_total: money,
  currency: z.string().min(1).max(3),
  created_at: z.string(),
  payment_state: z.string().min(1),
  delivery_state: z.string().min(1),
  items: z.array(orderLine),
  address: z.object({
    recipient_name: z.string(),
    mobile: z.string(),
    street_details: z.string(),
    region_code: z.string(),
    region_label: z.string().nullable(),
    delivery_notes: z.string().nullable(),
    revision: z.int().min(1),
  }),
});
export type PlacedOrder = z.infer<typeof placedOrder>;

export const paymentProof = z.object({
  id,
  order_id: id,
  mime_type: z.string().min(1),
  byte_size: z.int().positive(),
  sha256: z.string().min(1),
  original_name: z.string().nullable(),
  uploaded_at: z.string(),
});
export type PaymentProof = z.infer<typeof paymentProof>;

export const checkoutApi = {
  preview: async (
    body: {
      cart_version: number;
      payment_method: "cod" | "online";
      address: CheckoutAddress;
    },
    signal?: AbortSignal,
  ) =>
    api.mutate("POST", "/checkout/preview", success(checkoutPreview), {
      body,
      signal,
      customerCsrf: await customerCsrfProof(),
    }),
  place: async (
    body: {
      cart_version: number;
      quote_token: string;
      payment_method: "cod" | "online";
      // The rail the buyer picked (instapay, vodafone_cash, cash_on_delivery).
      // `payment_method` says which pair it belongs to; this says which one, so
      // the order can record what the money is meant to arrive through.
      payment_option: string;
      address: CheckoutAddress;
    },
    key: string,
  ) =>
    api.mutate(
      "POST",
      "/orders",
      success(z.object({ order: placedOrder, payment: z.null() })),
      { body, idempotencyKey: key, customerCsrf: await customerCsrfProof() },
    ),
  uploadProof: async (orderId: string, file: File, key: string) => {
    const body = new FormData();
    // The filename goes on the part explicitly: a serializer that does not read
    // it off the file sends the part as "blob", and the shop loses the name the
    // buyer's screenshot had.
    body.append("file", file, file.name);
    return api.mutate(
      "POST",
      `/orders/${id.parse(orderId)}/payment-proof`,
      success(z.object({ proof: paymentProof })),
      { body, idempotencyKey: key, customerCsrf: await customerCsrfProof() },
    );
  },
};
