import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * F03-API-005, the places the shop delivers to.
 *
 * Only what the owner switched on is returned, so an empty answer means an
 * empty answer and not fake coverage.
 */
const region = z.object({
  code: z.string().min(1).max(80).optional(),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
});
const area = z.object({
  code: z.string().min(1).max(80),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  regions: z.array(region).max(500),
});

export type DeliveryArea = z.infer<typeof area>;
export type DeliveryRegion = z.infer<typeof region>;

export const deliveryAreasApi = {
  list: (signal?: AbortSignal) =>
    api.get("/checkout/delivery-areas", success(z.array(area).max(50)), {
      signal,
    }),
};
