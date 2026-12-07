import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z.string().regex(/^[1-9][0-9]{0,19}$/);
const category = z.object({
  id,
  parent_id: id.nullable(),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  regulatory_class: z.string().max(80).nullable(),
  active: z.boolean(),
  version: z.int().min(1),
});
const sku = z.object({
  id: z.string().length(26),
  sku_code: z.string().min(1).max(80),
  category_id: id,
  name_ar: z.string().min(1).max(255),
  name_en: z.string().min(1).max(255),
  description_ar: z.string().max(4000).nullable(),
  description_en: z.string().max(4000).nullable(),
  brand: z.string().max(120).nullable(),
  shade: z.string().max(80).nullable(),
  pack_variant: z.string().min(1).max(180),
  pack_units: z.int().positive().nullable(),
  tracking_mode: z.enum(["batch", "untracked"]),
  expiry_required: z.boolean(),
  min_remaining_days: z.int().nonnegative().nullable(),
  low_stock_threshold: z.int().nonnegative().nullable(),
  near_expiry_days: z.int().nonnegative().nullable(),
  publication_status: z.enum(["draft", "review", "published", "disabled"]),
  current_price: z.string().nullable(),
  currency: z.literal("EGP"),
  version: z.int().min(1),
  images: z.array(z.unknown()),
  documents: z.array(z.unknown()),
});
export type Category = z.infer<typeof category>;
export type Sku = z.infer<typeof sku>;

export const catalogApi = {
  categories: () => api.list("/admin/categories", paginated(category)),
  category: (idValue: string) => api.get(`/admin/categories/${id.parse(idValue)}`, success(category)),
  createCategory: (body: unknown, key: string) => api.mutate("POST", "/admin/categories", success(category), { body, idempotencyKey: key }),
  updateCategory: (idValue: string, body: unknown, etag: string) => api.mutate("PATCH", `/admin/categories/${id.parse(idValue)}`, success(category), { body, ifMatch: etag }),
  skus: () => api.list("/admin/skus", paginated(sku)),
  sku: (idValue: string) => api.get(`/admin/skus/${id.parse(idValue)}`, success(sku)),
  createSku: (body: unknown, key: string) => api.mutate("POST", "/admin/skus", success(sku), { body, idempotencyKey: key }),
  updateSku: (idValue: string, body: unknown, etag: string) => api.mutate("PATCH", `/admin/skus/${id.parse(idValue)}`, success(sku), { body, ifMatch: etag }),
};
