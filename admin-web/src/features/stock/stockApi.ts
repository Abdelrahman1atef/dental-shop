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
export const skuStock = z.object({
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

/**
 * Every SKU's available quantity, paged through once.
 *
 * The catalogue row shows how much of a product is on the shelf, and the number has to be the server's - the same
 * one the stock screen shows - so it is read from F06-API-025 rather than derived here. Bounded: past twenty pages
 * (two thousand SKUs) the map stops and the catalogue shows a dash for the rest rather than pretending to a total
 * it did not read.
 */
export async function availableBySku(
  signal?: AbortSignal,
): Promise<Map<string, number>> {
  const totals = new Map<string, number>();
  for (let page = 1; page <= 20; page += 1) {
    const result = await stockApi.list({ page, per_page: 100 }, signal);
    for (const row of result.body.data)
      totals.set(row.sku_id, row.available_qty);
    if (!result.body.pagination.has_more) break;
  }
  return totals;
}
