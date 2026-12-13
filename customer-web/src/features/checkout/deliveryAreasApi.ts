import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * F03-API-005, the places the shop delivers to.
 *
 * The approved shape is `DeliveryArea={code,label_ar,label_en,available}`: one
 * row per open region, and its `code` is what the address carries and what
 * `CheckoutService::openRegion()` matches. Only what the owner switched on is
 * returned, so an empty answer means an empty answer and not fake coverage.
 */
const area = z.object({
  code: z.string().min(1).max(80),
  label_ar: z.string().min(1).max(180),
  label_en: z.string().min(1).max(180),
  available: z.boolean(),
});

export type DeliveryArea = z.infer<typeof area>;

export const deliveryAreasApi = {
  list: (signal?: AbortSignal) =>
    api.get("/checkout/delivery-areas", success(z.array(area).max(50)), {
      signal,
    }),
};
