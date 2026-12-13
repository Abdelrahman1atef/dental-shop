import { z } from "zod";
import { api, paginated, success } from "./client";

/**
 * The shop's own words and its specialities, as the frame needs them.
 *
 * These live in core because the frame is core: a component that every screen sits in
 * may not import a feature, and the feature may not import the frame's data. The
 * schemas are the two fields the frame reads; the feature that owns the full
 * projection keeps its own, richer ones.
 */
const frame = z.object({
  content: z.object({
    topbar: z.object({
      phone: z.string(),
      hours: z.string(),
      notice: z.string(),
    }),
    footer: z.object({ note: z.string() }),
  }),
});

const categoryRow = z.object({
  id: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
});

/**
 * The four fields a code lookup needs to name an item: enough to add it to a list he
 * curates, and nothing else. Narrow on purpose, like the frame's own schemas: the
 * catalogue feature owns the full projection, and a core read that mirrored it would
 * be a second copy to keep in step.
 */
const skuByCodeRow = z.object({
  id: z.string(),
  sku_code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  publication_status: z.string(),
  current_price: z.string().nullable(),
});

export type ShellSku = z.infer<typeof skuByCodeRow>;

export type ShellText = z.infer<typeof frame>["content"];
export type ShellCategory = z.infer<typeof categoryRow>;

export const storefrontFrameApi = {
  text: (locale: "ar" | "en", signal?: AbortSignal) =>
    // The locale travels as a parameter, not in the path: the client refuses a path
    // that carries a query string, and the refusal is a rejected promise rather than
    // a request, so a `?locale=` here reads as "the shop has no words" instead of
    // failing loudly. This was that bug, and the bar was missing from every screen.
    api.get("/checkout/storefront-text", success(frame), {
      query: { locale },
      signal,
    }),
  /**
   * One SKU by the code printed on the box. F02-API-002 matches `code` exactly and
   * case-insensitively, so the caller still checks the code it got back: the endpoint
   * would otherwise answer a near miss with the wrong item.
   */
  skuByCode: (code: string, signal?: AbortSignal) =>
    api.list("/catalog/skus", paginated(skuByCodeRow), {
      query: { code, per_page: 1, page: 1 },
      signal,
    }),
  categories: (signal?: AbortSignal) =>
    api.list("/catalog/categories", paginated(categoryRow), {
      query: { per_page: 100, page: 1, sort_by: "name_en" },
      signal,
    }),
};
