import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * F03-API-010, the words the buyer reads before paying.
 *
 * The owner fills in each option's destination and instructions, and an option
 * that needs a destination and has none is absent. Nothing here is computed.
 */
const option = z.object({
  code: z.string().min(1).max(60),
  name_ar: z.string().min(1).max(180),
  name_en: z.string().min(1).max(180),
  destination: z.string().nullable(),
  instructions: z.string().nullable(),
});

export type PaymentOption = z.infer<typeof option>;

export const storefrontText = z.object({
  payment_options: z.array(option).max(20),
  refund_policy: z.string(),
});

export const storefrontTextApi = {
  read: (signal?: AbortSignal) =>
    api.get("/checkout/storefront-text", success(storefrontText), { signal }),
};
