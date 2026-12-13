import { z } from "zod";
import { api, paginated } from "./client";

/**
 * The one catalogue read the settings screens need: an item by the code on its box.
 *
 * It lives in core because a feature may not import another feature (ARCH-WEB-003),
 * and the schema is narrow on purpose: four fields are enough to add an item to a
 * list, and the catalogue feature owns the full projection. A second copy of that
 * projection here would be one more thing to keep in step.
 */
const skuByCodeRow = z.object({
  id: z.string(),
  sku_code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  publication_status: z.string(),
  current_price: z.string().nullable(),
});

export type CoreSku = z.infer<typeof skuByCodeRow>;

export const storefrontCatalogApi = {
  /**
   * F02-API-002 matches `code` exactly and case-insensitively, so the caller still
   * checks the code it got back rather than trusting the first row.
   */
  skuByCode: (code: string, signal?: AbortSignal) =>
    api.list("/catalog/skus", paginated(skuByCodeRow), {
      query: { code, per_page: 1, page: 1 },
      signal,
    }),
};
