import { storefrontCatalogApi } from "@/core/api/storefront";
import { settingsApi, type PaymentOption } from "./settingsApi";
import type {
  ContentRead,
  PopularSetting,
  PopularSku,
  ContentTransport,
  Locale,
  StorefrontContent,
  StoredContent,
} from "./StorefrontContentPanel";

/**
 * The panel's transport, against F14-API-041/042.
 *
 * The read answers stored values with nulls and the defaults beside them. The panel
 * edits strings, so a null becomes "" and the default becomes the input's
 * placeholder: a blank field means "the shop's own words", which is exactly what a
 * null clears back to.
 */
type StoredBlock = {
  hero: {
    title: string | null;
    subtitle: string | null;
    cta_label: string | null;
  };
  trust: { title: string; subtitle: string }[] | null;
  topbar: { phone: string | null; hours: string | null; notice: string | null };
  footer: { note: string | null; address: string | null };
};

export type ContentDocument = {
  content: StoredBlock;
  defaults: StoredBlock;
  public_cache_seconds: number;
  refund_policy: { body: string; version: number };
  payment_options: PaymentOption[];
  popular: { mode: "auto" | "manual"; skus: PopularSku[] };
};

export type ContentScreen = {
  content: StorefrontContent;
  defaults: StorefrontContent;
  public_cache_seconds: number;
  etag: string;
};

/**
 * The two blocks that are not part of the content document are carried beside it:
 * the refund policy and the payment options live on the same endpoint and are saved
 * with the same ETag, so the screen holds all of it in one read.
 */
const withText = (
  document: ContentDocument,
  block: StorefrontContent,
): StorefrontContent => ({
  ...block,
  refundPolicy: document.refund_policy.body,
  paymentOptions: document.payment_options,
  popular: document.popular,
});

const toEditable = (block: StoredBlock): StorefrontContent => ({
  hero: {
    title: block.hero.title ?? "",
    subtitle: block.hero.subtitle ?? "",
    cta_label: block.hero.cta_label ?? "",
  },
  // A null list means the strip is the shop's built-in one, so the panel starts
  // from those rows rather than an empty box he would have to rebuild.
  trust: (block.trust ?? []).map((item) => ({
    id: `${item.title}|${item.subtitle}`,
    title: item.title,
    subtitle: item.subtitle,
  })),
  topbar: {
    phone: block.topbar.phone ?? "",
    hours: block.topbar.hours ?? "",
    notice: block.topbar.notice ?? "",
  },
  footer: {
    note: block.footer.note ?? "",
    address: block.footer.address ?? "",
  },
  refundPolicy: "",
  paymentOptions: [],
  popular: { mode: "auto", skus: [] },
});

export function readScreen(
  document: ContentDocument,
  etag: string,
): ContentScreen {
  return {
    content: toEditable(document.content),
    defaults: toEditable(document.defaults),
    public_cache_seconds: document.public_cache_seconds,
    etag,
  };
}

export const storefrontContentTransport: ContentTransport = {
  load: async (locale: Locale): Promise<ContentRead> => {
    const result = await settingsApi.storefrontContent(locale);
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");

    // The strip starts from the built-in rows when nothing is stored, so the panel
    // shows what the shop shows instead of an empty list that would erase them.
    const data =
      document.content.trust === null ? screen.defaults : screen.content;

    return { data: withText(document, data), etag: screen.etag };
  },
  save: async (body, etag) => {
    const result = await settingsApi.updateContent(
      body,
      etag,
      crypto.randomUUID(),
    );
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");

    const data =
      document.content.trust === null ? screen.defaults : screen.content;

    return { data: withText(document, data), etag: screen.etag };
  },
  saveRefundPolicy: async (refundPolicy, etag) => {
    const result = await settingsApi.updateRefundPolicy(
      { refund_policy: refundPolicy },
      etag,
      crypto.randomUUID(),
    );
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");
    const data =
      document.content.trust === null ? screen.defaults : screen.content;

    return { data: withText(document, data), etag: screen.etag };
  },
  savePaymentOption: async (option, etag) => {
    const result = await settingsApi.updatePaymentOption(
      {
        payment_option: {
          code: option.code,
          destination: option.destination,
          instructions: option.instructions,
          is_enabled: option.is_enabled,
          sort_order: option.sort_order,
          // Both are sent on every save, so an explicit null is what clears one: an absent key
          // means "keep what is stored", which is the opposite of what the button did.
          link: option.link,
          qr_evidence_id: option.qr_evidence_id,
        },
      },
      etag,
      crypto.randomUUID(),
    );
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");
    const data =
      document.content.trust === null ? screen.defaults : screen.content;

    return { data: withText(document, data), etag: screen.etag };
  },
  savePopular: async (popular: PopularSetting, etag) => {
    const result = await settingsApi.updatePopular(
      {
        popular: {
          mode: popular.mode,
          skus: popular.skus.map((sku) => ({
            sku_public_id: sku.sku_public_id,
            sku_code: sku.sku_code,
          })),
        },
      },
      etag,
      crypto.randomUUID(),
    );
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");
    const data =
      document.content.trust === null ? screen.defaults : screen.content;

    return { data: withText(document, data), etag: screen.etag };
  },
  /**
   * He picks items by the code printed on the box, so the lookup is the catalogue's
   * own code search narrowed to an exact match: a search that returns "POP-1" for
   * "POP-12" would otherwise add the wrong item to a row he curated.
   */
  findSku: async (code) => {
    // A core read rather than the catalogue feature's: a settings screen may not
    // import another feature (ARCH-WEB-003), and the lookup needs four fields, not the
    // whole projection.
    const result = await storefrontCatalogApi.skuByCode(code.trim());
    const match = result.body.data.find(
      (sku) => sku.sku_code.trim().toUpperCase() === code.trim().toUpperCase(),
    );
    if (match === undefined) return null;

    return {
      sku_public_id: match.id,
      sku_code: match.sku_code,
      name_ar: match.name_ar,
      name_en: match.name_en,
      // The save answers with the shop's own state; this only has to be sane until then.
      state:
        match.publication_status === "published" && match.current_price !== null
          ? "available"
          : "unpublished",
    };
  },
};

export type { StoredContent };
