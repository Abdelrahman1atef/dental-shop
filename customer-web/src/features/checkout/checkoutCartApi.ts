import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * What checkout needs from the cart, read on its own terms.
 *
 * The cart feature owns the full projection; this one declares only the fields
 * this screen shows, so the two features stay independent.
 */
const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

const line = z.object({
  sku_id: id,
  quantity: z.int().min(1).max(999),
  line_total: money.nullable(),
  is_purchasable: z.boolean(),
});

export const checkoutCart = z.object({
  id,
  version: z.int().min(1),
  items: z.array(line).max(200),
  subtotal: money.nullable(),
});
export type CheckoutCart = z.infer<typeof checkoutCart>;

const named = z.object({
  id,
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
});
export type CheckoutSku = z.infer<typeof named>;

export const checkoutCartApi = {
  read: (signal?: AbortSignal) =>
    api.get("/cart", success(checkoutCart.nullable()), { signal }),
  sku: (skuId: string, signal?: AbortSignal) =>
    api.get(`/catalog/skus/${id.parse(skuId)}`, success(named), { signal }),
};
