import { z } from "zod";
import { api, paginated } from "@/core/api/client";

const skuId = z.string().regex(/^[0-9A-HJKMNP-TV-Z]{26}$/);
const quantity = z.number().int().nonnegative();

/**
 * One SKU's stock across all its lots, as F06-API-025 states it.
 *
 * Every quantity is the server's sum of the same per-lot numbers the lot read reports, so the panel shows a total
 * instead of adding up lots itself. `lot_count` is how many lots that total came from.
 */
const skuStock = z.object({
  sku_id: skuId,
  sku_code: z.string(),
  lot_count: z.int().min(1),
  released_qty: quantity,
  quarantine_qty: quantity,
  blocked_qty: quantity,
  reserved_qty: quantity,
  physical_qty: quantity,
  available_qty: z.number().int(),
});
export type SkuStock = z.infer<typeof skuStock>;

export const stockApi = {
  list: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/inventory/stock", paginated(skuStock), { query, signal }),
};
