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
    // The address is its own field beside the note, and an empty one means the shop has
    // not given one: the frame leaves it out rather than showing a blank line.
    footer: z.object({ note: z.string(), address: z.string().nullable() }),
  }),
});

const categoryRow = z.object({
  id: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
});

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
  categories: (signal?: AbortSignal) =>
    api.list("/catalog/categories", paginated(categoryRow), {
      query: { per_page: 100, page: 1, sort_by: "name_en" },
      signal,
    }),
};
