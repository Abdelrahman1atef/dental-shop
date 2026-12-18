import { z } from "zod";
import { request } from "@/core/api/client";
const field = (max: number) => z.string().trim().min(1).max(max);
export const product = z.strictObject({
  sku_code: field(80),
  brand: field(120),
  name_ar: field(255),
  name_en: field(255),
  pack_variant: field(180),
});
export type Product = z.infer<typeof product>;
const item = z.object({
  ...product.shape,
  id: z.string().regex(/^[1-9]\d*$/),
  status: z.enum(["pending", "accepted", "declined"]),
});
const success = { status: z.literal(true), message: z.string() };
const list = z.object({
  ...success,
  data: z.array(item),
  pagination: z.object({
    current_page: z.int().positive(),
    last_page: z.int().positive(),
    per_page: z.int().positive(),
    total: z.int().nonnegative(),
    has_more: z.boolean(),
  }),
});
export type History = z.infer<typeof list>;
export const catalog = {
  history: (key: string, page: number, signal: AbortSignal) =>
    request(key, list, { page, signal }),
  submit: (key: string, body: Product, intent: string) =>
    request(key, z.strictObject({ ...success, data: item }), {
      body: product.parse(body),
      intent,
    }),
};
