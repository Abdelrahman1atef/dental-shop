import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * The cart (F03-API-001 to 004), as `App\Cart\CartProjection` returns it.
 *
 * The cart works before there is an account: a visitor is known by the cart
 * cookie the server sets on the first write, a customer by their session. The
 * client only has to keep sending credentials, which it does.
 *
 * The projection carries no product name or pack: a line is a sku id and its
 * prices. The screen reads the public SKU for the name, and that endpoint is
 * public by contract.
 */

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const money = z.string().regex(/^-?[0-9]{1,12}(\.[0-9]{1,4})?$/);

export const cartIssues = [
  "SKU_NOT_FOUND",
  // SKU_NOT_SEEDED used to sit here. The server stopped emitting it when publishing became the
  // decision that makes a product buyable (DR-F02-PUBLISH-001), and an issue the server cannot send
  // is copy nobody can reach.
  "SKU_NOT_PUBLISHED",
  "SKU_UNPRICED",
  "PRICE_CHANGED",
] as const;

const line = z.strictObject({
  sku_id: id,
  quantity: z.int().min(1).max(999),
  unit_price: money.nullable(),
  last_seen_unit_price: money.nullable(),
  line_total: money.nullable(),
  is_purchasable: z.boolean(),
  requires_assent: z.boolean(),
  issues: z.array(z.enum(cartIssues)).max(2),
});

export const cart = z.strictObject({
  id,
  version: z.int().min(1),
  items: z.array(line).max(200),
  // Null while any line cannot be bought: a total over a line that is not for
  // sale would be a number the buyer cannot act on.
  subtotal: money.nullable(),
});

export type Cart = z.infer<typeof cart>;
export type CartLine = z.infer<typeof line>;
export type CartIssue = (typeof cartIssues)[number];

const newKey = () => crypto.randomUUID();

/**
 * The public SKU read returns the full published projection, not these four
 * fields. Parsing with `z.object` reads the four and ignores the rest; a strict
 * object would refuse the whole answer and leave every cart line showing its
 * sku id.
 */
const named = z.object({
  id,
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
  pack_variant: z.string().min(1).max(180),
  // What a cart line shows beside the name: the brand, the code he types into the quick order, and
  // the first picture. They are in the answer already; dropping them left the line as four fields.
  sku_code: z.string().min(1).max(80),
  brand: z.string().nullable(),
  images: z
    .array(z.object({ url: z.string() }))
    .max(20)
    .default([]),
});
export type NamedSku = z.infer<typeof named>;

export const cartApi = {
  sku: (idValue: string, signal?: AbortSignal) =>
    api.get(`/catalog/skus/${id.parse(idValue)}`, success(named), { signal }),
  read: (signal?: AbortSignal) =>
    api.get("/cart", success(cart.nullable()), { signal }),
  // F03-API-002 carries I, and CartController::key() aborts 400 when the header is
  // missing or is not a v4 uuid, so an open without one is a cart nobody can add to.
  open: () =>
    api.mutate("POST", "/cart", success(cart), {
      body: {},
      idempotencyKey: newKey(),
    }),
  setQuantity: (
    skuId: string,
    quantity: number,
    assent: boolean,
    etag: string,
  ) =>
    api.mutate("PUT", `/cart/items/${id.parse(skuId)}`, success(cart), {
      body: { quantity, assent },
      ifMatch: etag,
      idempotencyKey: newKey(),
    }),
  remove: (skuId: string, etag: string) =>
    api.mutate("DELETE", `/cart/items/${id.parse(skuId)}`, success(cart), {
      body: {},
      ifMatch: etag,
      idempotencyKey: newKey(),
    }),
};

/**
 * Put one more of a SKU in the cart.
 *
 * Quantity is absolute on the wire, so adding is a read and then a write of
 * what the line should hold. A cart that does not exist yet is opened first,
 * because the write needs a version to name in its If-Match.
 */
export async function addToCart(skuId: string, quantity = 1) {
  const current = await cartApi.read();
  const opened = current.body.data === null ? await cartApi.open() : undefined;
  const held = (opened?.body.data ?? current.body.data)?.items.find(
    (item) => item.sku_id === skuId,
  );
  const etag = opened?.etag ?? current.etag;

  return cartApi.setQuantity(
    skuId,
    Math.min(999, (held?.quantity ?? 0) + Math.max(1, Math.trunc(quantity))),
    false,
    etag ?? "",
  );
}
