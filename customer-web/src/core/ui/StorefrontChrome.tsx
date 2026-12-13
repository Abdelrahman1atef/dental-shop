import { useEffect, useState, type ReactNode } from "react";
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
  const [text, setText] = useState<ShellText | null>(null);
  const [categories, setCategories] = useState<ShellCategory[]>([]);

  useEffect(() => {
    const controller = new AbortController();
    const locale =
      document.documentElement.lang === "en" ? "en" : ("ar" as "ar" | "en");

    storefrontFrameApi
      .text(locale, controller.signal)
      .then((result) => setText(result.body.data.content))
      .catch(() => setText(null));
    storefrontFrameApi
      .categories(controller.signal)
      .then((result) => setCategories(result.body.data))
      .catch(() => setCategories([]));

    return () => controller.abort();
  }, []);

  return (
    <ShopShell
      topbar={text?.topbar}
      footerNote={text?.footer.note}
      categories={categories}
    >
      {children}
    </ShopShell>
  );
}
