import { settingsApi } from "./settingsApi";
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
};

export type ContentScreen = {
  content: StorefrontContent;
  defaults: StorefrontContent;
  public_cache_seconds: number;
  etag: string;
};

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
    if (document.content.trust === null) {
      return { data: screen.defaults, etag: screen.etag };
    }

    return { data: screen.content, etag: screen.etag };
  },
  save: async (body, etag) => {
    const result = await settingsApi.updateContent(
      body,
      etag,
      crypto.randomUUID(),
    );
    const document = result.body.data as ContentDocument;
    const screen = readScreen(document, result.etag ?? "");

    return {
      data: document.content.trust === null ? screen.defaults : screen.content,
      etag: screen.etag,
    };
  },
};

export type { StoredContent };
