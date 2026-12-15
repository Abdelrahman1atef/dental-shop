import { useState } from "react";
import { useTranslation } from "react-i18next";
import type { AdminSession } from "@/features/identity/identityApi";

/**
 * The console's sidebar: the list of destinations it offers, and nothing else.
 *
 * Every item is an anchor into a section of the one page the console renders today, so an item may only be shown when
 * that section is actually in the document. All six were offered unconditionally, which meant a signed-out visitor saw
 * five links whose target did not exist and whose click did nothing, and the sixth was dead for everyone because the
 * storefront panel's section had no id. Each predicate below is the same one the panel is rendered under.
 *
 * The highlighted item follows the click instead of sitting on the first item forever, which is what it did while
 * `aria-current` was hardcoded and the stylesheet painted only that attribute.
 *
 * When the console gets real routes this list moves into the route table and the items become links to them; the
 * predicates stay where the routes are, so a screen and its item are added in one place.
 */
type Section = {
  id: string;
  icon: string;
  /** [English, Arabic], in the order the rest of the console writes them. */
  label: [string, string];
  visible: (session: AdminSession | null) => boolean;
};

export const SECTIONS: Section[] = [
  {
    id: "identity-workspace",
    icon: "◈",
    label: ["Identity & security", "الهوية والأمان"],
    // The panel's own section is the page, so it is there for every stage.
    visible: () => true,
  },
  {
    id: "catalog-drafts",
    icon: "▤",
    label: ["Products", "المنتجات"],
    // The panel is rendered for an active, verified session and returns nothing at all unless it can read a category or
    // a SKU, so this is its own condition rather than a count of operations: `DraftCatalog.tsx:695` is the line.
    visible: (session) =>
      session?.stage === "active" &&
      session.mfa_verified &&
      (session.catalog_draft_access.read_operations.some(
        (operation) =>
          operation === "F02-API-007" || operation === "F02-API-011",
      ) ??
        false),
  },
  {
    id: "orders",
    icon: "▦",
    label: ["Orders", "الطلبات"],
    visible: (session) => session?.stage === "active" && session.mfa_verified,
  },
  {
    id: "stock-levels",
    icon: "▣",
    label: ["Stock", "المخزون"],
    visible: (session) =>
      session?.stage === "active" &&
      (session.purchasing_access.receiving_access?.read_operations.includes(
        "F06-API-025",
      ) ??
        false),
  },
  {
    id: "storefront-text",
    icon: "✎",
    label: ["Storefront text", "نصوص المتجر"],
    // `IdentityPanel.tsx:822` renders this panel for any session at all, not only an active one.
    visible: (session) => session !== null,
  },
  {
    id: "delivery-coverage",
    icon: "⌖",
    label: ["Delivery areas", "مناطق التوصيل"],
    visible: (session) => session !== null,
  },
];

export function AdminNav({ session }: { session: AdminSession | null }) {
  const { i18n } = useTranslation();
  const ar = i18n.resolvedLanguage !== "en";
  const items = SECTIONS.filter((section) => section.visible(session));
  const [chosen, setChosen] = useState(SECTIONS[0].id);
  // A section can leave the page (sign-out, a lost grant); the highlight falls back to the first item that is left
  // rather than pointing at something no longer on screen.
  const current = items.some((item) => item.id === chosen)
    ? chosen
    : items[0]?.id;

  return (
    <nav
      aria-label={ar ? "التنقل الرئيسي" : "Primary navigation"}
      className="admin-nav"
    >
      {items.map((item) => (
        <a
          key={item.id}
          className="admin-nav-item"
          href={`#${item.id}`}
          aria-current={item.id === current ? "page" : undefined}
          onClick={() => setChosen(item.id)}
        >
          <span aria-hidden="true">{item.icon}</span>
          {ar ? item.label[1] : item.label[0]}
        </a>
      ))}
    </nav>
  );
}
