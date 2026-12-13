import { z } from "zod";
import { api, success } from "@/core/api/client";

/**
 * F14-API-041/042, the words the customer reads.
 *
 * One PATCH carries either one payment option or the refund policy, never both,
 * under the current ETag. The option codes are the ones the seed and the
 * migrations write; the admin surface edits their destination, their wording
 * switches and their order, never their code.
 */
export const paymentOption = z.object({
  code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  destination: z.string().nullable(),
  instructions: z.string().nullable(),
  requires_destination: z.boolean(),
  is_enabled: z.boolean(),
  sort_order: z.number().int(),
  version: z.number().int(),
});

export const storefrontText = z.object({
  payment_options: z.array(paymentOption),
  refund_policy: z.object({ body: z.string(), version: z.number().int() }),
});

export type PaymentOption = z.infer<typeof paymentOption>;
export type StorefrontText = z.infer<typeof storefrontText>;

export const refundPolicyPatch = z.strictObject({
  refund_policy: z.string().trim().max(8000),
});

export const paymentOptionPatch = z.strictObject({
  payment_option: z.strictObject({
    code: z.string().regex(/^[a-z_]{1,40}$/),
    destination: z.string().trim().max(180).nullable().optional(),
    instructions: z.string().trim().max(1000).nullable().optional(),
    is_enabled: z.boolean().optional(),
    sort_order: z.number().int().min(0).max(65535).optional(),
  }),
});

export const deliveryRegion = z.object({
  id: z.string(),
  code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  is_open: z.boolean(),
  sort_order: z.number().int(),
  version: z.number().int(),
});

export const deliveryCountry = z.object({
  id: z.string(),
  code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  is_open: z.boolean(),
  sort_order: z.number().int(),
  version: z.number().int(),
  regions: z.array(deliveryRegion),
});

export const deliveryCoverage = z.object({
  countries: z.array(deliveryCountry),
});

export type DeliveryCountry = z.infer<typeof deliveryCountry>;

/**
 * The PUT replaces the whole tree, so it carries the names and the order back
 * with the switches: the endpoint takes a full row, not a patch of one flag.
 */
export const deliveryCoveragePatch = z.strictObject({
  countries: z.array(
    z.strictObject({
      code: z.string().regex(/^[A-Z]{2}$/),
      name_ar: z.string().trim().min(1).max(120),
      name_en: z.string().trim().min(1).max(120),
      is_open: z.boolean(),
      sort_order: z.number().int().min(0).max(65535),
      regions: z.array(
        z.strictObject({
          code: z.string().regex(/^[A-Za-z0-9_-]{1,20}$/),
          name_ar: z.string().trim().min(1).max(120),
          name_en: z.string().trim().min(1).max(120),
          is_open: z.boolean(),
          sort_order: z.number().int().min(0).max(65535),
        }),
      ),
    }),
  ),
});

/**
 * F14-API-037/038, the tax line recorded by hand.
 *
 * Nothing computes with it: the owner writes a label, a rate and a note, and the
 * shop shows them. The computed-tax keys (`tax_amount`, `tax_rate_applied`, ...)
 * are refused by the API, so this schema has no place to put them.
 */
const taxSetting = z.object({
  label: z.string().min(1).max(80),
  rate_percent: z.string().max(8).nullable(),
  note: z.string().max(500).nullable(),
  recorded_manually: z.literal(true),
  version: z.int().min(1),
  updated_at: z.iso.datetime().nullable(),
});
const taxPatch = z.strictObject({
  label: z.string().trim().min(1).max(80),
  // A percentage, at most two decimals and at most 100, or nothing at all.
  rate_percent: z
    .string()
    .regex(/^(?:0|[1-9]\d{0,2})(?:\.\d{1,2})?$/)
    .nullable(),
  note: z.string().max(500).nullable(),
});
export type TaxSetting = z.infer<typeof taxSetting>;

export const settingsApi = {
  storefrontText: (signal?: AbortSignal) =>
    api.get("/admin/settings/storefront-text", success(storefrontText), {
      signal,
    }),
  updateRefundPolicy: (
    body: z.input<typeof refundPolicyPatch>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      "/admin/settings/storefront-text",
      success(storefrontText),
      { body: refundPolicyPatch.parse(body), idempotencyKey: key, ifMatch },
    ),
  updatePaymentOption: (
    body: z.input<typeof paymentOptionPatch>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      "/admin/settings/storefront-text",
      success(storefrontText),
      { body: paymentOptionPatch.parse(body), idempotencyKey: key, ifMatch },
    ),
  tax: (signal?: AbortSignal) =>
    api.get("/admin/settings/tax", success(taxSetting), { signal }),
  updateTax: (body: z.input<typeof taxPatch>, ifMatch: string, key: string) =>
    api.mutate("PATCH", "/admin/settings/tax", success(taxSetting), {
      body: taxPatch.parse(body),
      idempotencyKey: key,
      ifMatch,
    }),
  deliveryCoverage: (signal?: AbortSignal) =>
    api.get("/admin/delivery-coverage", success(deliveryCoverage), { signal }),
  updateDeliveryCoverage: (
    body: z.input<typeof deliveryCoveragePatch>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate("PUT", "/admin/delivery-coverage", success(deliveryCoverage), {
      body: deliveryCoveragePatch.parse(body),
      idempotencyKey: key,
      ifMatch,
    }),
};
