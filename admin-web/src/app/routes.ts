import type { AdminSession } from "@/features/identity/identityApi";

/**
 * The console's screens, in one list, and the only place a screen is declared.
 *
 * The router builds a route from every entry and the sidebar is generated from the same entries, so a screen cannot
 * exist without a way to reach it and an item cannot point at a screen that is not there. That is the defect this list
 * replaces: six hand-written anchors beside twenty hand-written panels, five of which pointed at sections a
 * signed-out session never rendered.
 *
 * `path` is the address the browser shows. `id` is the id the screen's own section carries, kept because the anchors
 * that pointed at these sections still exist in links people may have saved. `visible` is the exact predicate the
 * screen is rendered under. The router serves every entry and the sidebar lists the entries whose predicate is true,
 * so the panel is what enforces the predicate: an address whose predicate is false opens the console with that screen
 * absent rather than a 404.
 *
 * Labels are the headings the screens already print, not new copy.
 */
export type ConsoleSection = {
  id: string;
  path: string;
  icon: string;
  label: [string, string];
  visible: (session: AdminSession | null) => boolean;
};

const active = (session: AdminSession | null) => session?.stage === "active";
const verified = (session: AdminSession | null) =>
  active(session) && session?.mfa_verified === true;
const granted = (
  access:
    | { read_operations: string[]; write_operations: string[] }
    | null
    | undefined,
) =>
  access != null &&
  (access.read_operations.length > 0 || access.write_operations.length > 0);

export const SECTIONS: ConsoleSection[] = [
  {
    id: "identity-workspace",
    path: "/",
    icon: "◈",
    label: ["Identity & security", "الهوية والأمان"],
    visible: () => true,
  },
  {
    id: "catalog-drafts",
    path: "/products",
    icon: "▤",
    label: ["Draft catalog", "مسودات الكتالوج"],
    // The panel is rendered for an active, verified session and returns nothing unless it can list a category or a
    // SKU, so this is its own condition rather than a count: `DraftCatalog.tsx:695` is the line.
    visible: (session) =>
      verified(session) &&
      (session?.catalog_draft_access.read_operations.some(
        (operation) =>
          operation === "F02-API-007" || operation === "F02-API-011",
      ) ??
        false),
  },
  {
    id: "orders",
    path: "/orders",
    icon: "▦",
    label: ["Orders", "الطلبات"],
    visible: verified,
  },
  {
    id: "picking",
    path: "/picking",
    icon: "◱",
    label: ["Picking", "التجهيز"],
    visible: verified,
  },
  {
    id: "shipments",
    path: "/shipments",
    icon: "⛟",
    label: ["Shipments", "الشحنات"],
    visible: verified,
  },
  {
    id: "cod-collections",
    path: "/cod-collections",
    icon: "◉",
    label: ["Cash on delivery", "التحصيل عند التسليم"],
    // The panel renders for an active, verified session and returns nothing unless it can list a collection, so this
    // is its own condition rather than a count: `CodCollectionsPanel.tsx` returns null without `F08-API-004`.
    visible: (session) =>
      verified(session) &&
      (session?.purchasing_access.read_operations.includes("F08-API-004") ??
        false),
  },
  {
    id: "shipment-costs",
    path: "/costs",
    icon: "◲",
    label: ["Shipment costs", "تكاليف الشحن"],
    visible: (session) =>
      verified(session) && session?.purchasing_access.reporting_access != null,
  },
  {
    id: "operating-expenses",
    path: "/expenses",
    icon: "◱",
    label: ["Operating expenses", "المصروفات التشغيلية"],
    visible: (session) =>
      verified(session) && session?.purchasing_access.reporting_access != null,
  },
  {
    id: "distributors",
    path: "/distributors",
    icon: "◫",
    label: ["Distributor records", "سجلات الموزعين"],
    visible: active,
  },
  {
    id: "quotes",
    path: "/quotes",
    icon: "◧",
    label: ["Distributor quotations", "عروض أسعار الموزعين"],
    visible: active,
  },
  {
    id: "purchase-orders",
    path: "/purchase-orders",
    icon: "▥",
    label: ["Purchase orders", "أوامر الشراء"],
    visible: active,
  },
  {
    id: "receiving",
    path: "/receiving",
    icon: "▧",
    label: ["Receiving, QC & lots", "الاستلام وفحص الجودة والدفعات"],
    visible: (session) =>
      active(session) && session?.purchasing_access.receiving_access != null,
  },
  {
    id: "stock-levels",
    path: "/stock",
    icon: "▣",
    label: ["Stock by product", "المخزون لكل صنف"],
    visible: (session) =>
      active(session) &&
      (session?.purchasing_access.receiving_access?.read_operations.includes(
        "F06-API-025",
      ) ??
        false),
  },
  {
    id: "counts",
    path: "/counts",
    icon: "▩",
    label: ["Stock counts", "الجرد"],
    visible: (session) =>
      active(session) && granted(session?.purchasing_access.count_access),
  },
  {
    id: "landed-costs",
    path: "/landed-costs",
    icon: "◪",
    label: ["Landed costs", "التكاليف على الشراء"],
    visible: (session) =>
      active(session) && granted(session?.purchasing_access.landed_cost_access),
  },
  {
    id: "bundles",
    path: "/bundles",
    icon: "◨",
    label: ["Bundle drafts", "مسودات الحزم"],
    visible: (session) =>
      active(session) && granted(session?.purchasing_access.bundle_access),
  },
  {
    id: "storefront-text",
    path: "/storefront-text",
    icon: "✎",
    label: ["Storefront content", "محتوى المتجر"],
    // Rendered for any session at all: `IdentityPanel.tsx:822`.
    visible: (session) => session !== null,
  },
  {
    id: "delivery-coverage",
    path: "/delivery-areas",
    icon: "⌖",
    label: ["Delivery areas", "مناطق التوصيل"],
    visible: (session) => session !== null,
  },
  {
    id: "tax",
    path: "/tax",
    icon: "％",
    label: ["Tax", "الضريبة"],
    // Rendered beside the two settings screens, for any session at all: `IdentityPanel.tsx:822`.
    visible: (session) => session !== null,
  },
  {
    id: "audit",
    path: "/audit",
    icon: "❑",
    label: ["Identity audit", "سجل تدقيق الهوية"],
    // The panel is rendered on the owner flag alone; the active-session gate belongs to the screen it sits in.
    visible: (session) =>
      session?.owner_security_access.staff_security_management ?? false,
  },
  {
    id: "security-review",
    path: "/security-review",
    icon: "❖",
    label: ["Daily security review", "المراجعة الأمنية اليومية"],
    // Same shape as `audit` above: the panel is rendered on the owner flag alone, and the active-session gate belongs
    // to the screen it sits in.
    visible: (session) =>
      session?.owner_security_access.security_review ?? false,
  },
];
