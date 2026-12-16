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
  // The link and the QR are the two the owner changes without a deploy. The QR arrives as the
  // image itself rather than a URL, so the panel can show what the buyer will see; the id is what
  // the write carries, and an explicit null is how either is cleared.
  link: z.string().nullable(),
  qr_evidence_id: z.string().nullable(),
  qr: z.object({ mime_type: z.string(), base64: z.string() }).optional(),
});

/** What F14-API-034 answers for a staged payment QR: the id the settings write carries. */
export const stagedPaymentQr = z.object({
  // The evidence id, as a decimal string: the same identifier F14-API-042 takes back.
  id: z.string().regex(/^[1-9]\d{0,19}$/),
  staging_handle: z.string().nullable().optional(),
  state: z.string().optional(),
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
    link: z.string().trim().max(500).nullable().optional(),
    // A decimal id, which is what the evidence table uses: the server then checks it is a
    // payment QR this admin staged, so the client does not have to be the thing that decides.
    qr_evidence_id: z
      .string()
      .regex(/^[1-9]\d{0,19}$/)
      .nullable()
      .optional(),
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
export const taxSetting = z.object({
  // The read carries whatever is stored, and the migration seeds the row with an empty label on purpose: "a
  // placeholder rate would be a number nobody approved". Requiring a non-empty label here made the panel refuse
  // the server's own seeded state - the read answered 200, the parse threw, and the screen rendered an error
  // instead of a form, so the owner could not record the first tax setting at all. The write still requires one
  // (`taxPatch` below), and `canSave` refuses the empty case, so the empty state is safe to render.
  label: z.string().max(80),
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

/** One locale's content as F14-API-041 answers it: null where nothing is stored. */
export const storefrontContentBlock = z.object({
  hero: z.object({
    title: z.string().nullable(),
    subtitle: z.string().nullable(),
    cta_label: z.string().nullable(),
  }),
  trust: z
    .array(z.object({ title: z.string(), subtitle: z.string() }))
    .nullable(),
  topbar: z.object({
    phone: z.string().nullable(),
    hours: z.string().nullable(),
    notice: z.string().nullable(),
  }),
  footer: z.object({
    note: z.string().nullable(),
    address: z.string().nullable(),
  }),
});

/**
 * One entry of the "most ordered" row. `sku_public_id` is null only for a SKU that
 * has since been deleted: the entry keeps its place and the code it had, so the list
 * he curated never loses a row without saying so.
 */
export const popularSku = z.object({
  sku_public_id: z.string().min(1).nullable(),
  sku_code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  state: z.enum(["available", "sold_out", "unpublished", "missing"]),
});

export const popularSetting = z.object({
  mode: z.enum(["auto", "manual"]),
  skus: z.array(popularSku),
});

export const storefrontContentDocument = storefrontText.extend({
  content: storefrontContentBlock,
  defaults: storefrontContentBlock,
  public_cache_seconds: z.number().int(),
  popular: popularSetting,
});

/**
 * The popular variant of F14-API-042: shop-wide, no locale. Each entry is sent with
 * the code it had, so an entry whose SKU is gone survives a reorder.
 */
export const popularPatch = z.strictObject({
  popular: z.object({
    mode: z.enum(["auto", "manual"]).optional(),
    skus: z
      .array(
        z.object({
          sku_public_id: z.string().min(1).nullable(),
          sku_code: z.string().min(1).max(80),
        }),
      )
      .max(12)
      .optional(),
  }),
});

/**
 * The content variant of F14-API-042: one locale, the blocks being written.
 *
 * `trust` may be absent, and that is not the same as empty: absent keeps the rows the
 * server holds, an empty list is how the strip is cleared. A null is refused, because
 * the server's list has to be a list. Sending the list on a save that only touched the
 * hero would turn our defaults into his rows.
 */
export const contentPatch = z.strictObject({
  content: z.object({
    hero: storefrontContentBlock.shape.hero.optional(),
    // Not nullable: the server requires a list when the key is present.
    trust: z
      .array(z.object({ title: z.string(), subtitle: z.string() }))
      .optional(),
    topbar: storefrontContentBlock.shape.topbar.optional(),
    footer: storefrontContentBlock.shape.footer.optional(),
  }),
  locale: z.enum(["ar", "en"]),
});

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
  stagePaymentQr: (file: File, key: string) => {
    const body = new FormData();
    body.append("file", file);
    body.append("document_type", "payment_qr");
    return api.mutate(
      "POST",
      "/admin/procurement-evidence/staging",
      success(stagedPaymentQr),
      { body, idempotencyKey: key },
    );
  },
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
  updatePopular: (
    body: z.input<typeof popularPatch>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      "/admin/settings/storefront-text",
      success(storefrontContentDocument),
      { body: popularPatch.parse(body), idempotencyKey: key, ifMatch },
    ),
  storefrontContent: (locale: "ar" | "en", signal?: AbortSignal) =>
    // The locale is a parameter, not part of the path. The client refuses a path
    // carrying a query string, and refuses it before a request is made, so a
    // `?locale=` here is a read that can never reach the API: the panel then shows
    // an error alert where the document should be.
    api.get(
      "/admin/settings/storefront-text",
      success(storefrontContentDocument),
      {
        query: { locale },
        signal,
      },
    ),
  updateContent: (
    body: z.input<typeof contentPatch>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      "/admin/settings/storefront-text",
      success(storefrontContentDocument),
      { body: contentPatch.parse(body), idempotencyKey: key, ifMatch },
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
