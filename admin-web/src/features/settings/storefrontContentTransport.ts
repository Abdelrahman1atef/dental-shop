import { settingsApi, type PaymentOption } from "./settingsApi";
import type {
  ContentRead,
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
  footer: { note: string | null };
};

export type ContentDocument = {
  content: StoredBlock;
  defaults: StoredBlock;
  public_cache_seconds: number;
  refund_policy: { body: string; version: number };
  payment_options: PaymentOption[];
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
  footer: { note: block.footer.note ?? "" },
  refundPolicy: "",
  paymentOptions: [],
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
};

export type { StoredContent };
