import { useEffect, useState, type ReactNode } from "react";
import { useTranslation } from "react-i18next";
import { ShopShell } from "./ShopShell";
import {
  storefrontFrameApi,
  type ShellCategory,
  type ShellText,
} from "@/core/api/storefront";

/**
 * The frame with the shop's own data in it.
 *
 * The frame itself is presentational because it lives in core, and core may not read
 * a feature. This is the one place that reads the owner's bar (F03-API-010) and the
 * categories, so every storefront screen shows the same chrome without each of them
 * fetching it.
 */
export function StorefrontChrome({ children }: { children: ReactNode }) {
  const { i18n } = useTranslation();
  const [text, setText] = useState<ShellText | null>(null);
  const [categories, setCategories] = useState<ShellCategory[]>([]);

  // The language is a dependency, not a value read once: switching it in place has to
  // fetch the owner's words again, or the bar and the footer stay in the old one.
  const locale = i18n.resolvedLanguage === "en" ? "en" : ("ar" as "ar" | "en");

  useEffect(() => {
    const controller = new AbortController();

    storefrontFrameApi
      .text(locale, controller.signal)
      .then((result) => setText(result.body.data.content))
      .catch(() => setText(null));
    storefrontFrameApi
      .categories(controller.signal)
      .then((result) => setCategories(result.body.data))
      .catch(() => setCategories([]));

    return () => controller.abort();
  }, [locale]);

  return (
    <ShopShell
      topbar={text?.topbar}
      footerNote={text?.footer.note}
      address={text?.footer.address ?? null}
      categories={categories}
    >
      {children}
    </ShopShell>
  );
}
