import { expect, it } from "vitest";
import { SECTIONS } from "./routes";
import type { AdminSession } from "@/features/identity/identityApi";

/** The fields the table reads, on the type that carries the whole projection. */
function session(over: Partial<AdminSession> = {}): AdminSession {
  return {
    stage: "active",
    mfa_required: true,
    mfa_verified: true,
    session_context: "a".repeat(64),
    expires_at: "2099-01-01T00:00:00Z",
    mfa_expires_at: "2098-12-31T00:00:00Z",
    fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
    owner_security_access: {
      staff_onboarding: false,
      staff_recovery: false,
      staff_security_management: false,
      security_review: false,
      role_list: false,
      staff_name_edit: false,
    },
    catalog_draft_access: { read_operations: [], write_operations: [] },
    purchasing_access: { read_operations: [], write_operations: [] },
    user: {
      id: "8801",
      username: "owner-8801",
      display_name: "Owner",
      status: "active",
      version: 1,
      role_codes: ["owner"],
    },
    ...over,
  } as AdminSession;
}

it("declares each screen once, at one address", () => {
  expect(new Set(SECTIONS.map((section) => section.id)).size).toBe(
    SECTIONS.length,
  );
  expect(new Set(SECTIONS.map((section) => section.path)).size).toBe(
    SECTIONS.length,
  );
  for (const section of SECTIONS) {
    // A path is what the browser shows, so it starts with one slash and ends without: the router matches exactly.
    expect(section.path.startsWith("/")).toBe(true);
    // "/" is the identity screen; every other path ends without a slash so the router matches it exactly.
    if (section.path !== "/") {
      expect(section.path).toBe(section.path.replace(/\/$/, ""));
    }
  }
  expect(SECTIONS.filter((section) => section.path === "/")).toHaveLength(1);
});

it("gives a signed-out visitor the identity screen and nothing else", () => {
  // Every other entry is a screen that renders behind a session; listing one for a visitor would be an item that
  // leads nowhere, which is the defect this table replaces.
  expect(
    SECTIONS.filter((section) => section.visible(null)).map((s) => s.id),
  ).toEqual(["identity-workspace"]);
});

it("opens the screens the session's own gates open", () => {
  // Active and verified with no grants beyond the catalog: the pick, pack and shipment screens are open, the catalog
  // needs its read grant, and every purchasing screen that carries an access block stays shut.
  const visible = SECTIONS.filter((section) =>
    section.visible(
      session({
        catalog_draft_access: { read_operations: [], write_operations: [] },
      }),
    ),
  ).map((section) => section.id);
  expect(visible).toEqual([
    "identity-workspace",
    "orders",
    "picking",
    "shipments",
    "distributors",
    "quotes",
    "purchase-orders",
    "storefront-text",
    "delivery-coverage",
    "tax",
  ]);

  const granted = SECTIONS.filter((section) =>
    section.visible(
      session({
        catalog_draft_access: {
          read_operations: ["F02-API-007"],
          write_operations: [],
        },
        purchasing_access: {
          read_operations: [],
          write_operations: [],
          receiving_access: {
            read_operations: ["F06-API-025"],
            write_operations: [],
          },
          count_access: {
            read_operations: ["F06-API-001"],
            write_operations: [],
          },
        },
        owner_security_access: {
          staff_onboarding: false,
          staff_recovery: false,
          staff_security_management: true,
          security_review: true,
          role_list: false,
          staff_name_edit: false,
        },
      } as Partial<AdminSession>),
    ),
  ).map((section) => section.id);
  expect(granted).toContain("catalog-drafts");
  expect(granted).toContain("stock-levels");
  expect(granted).toContain("receiving");
  expect(granted).toContain("counts");
  expect(granted).toContain("audit");
  expect(granted).toContain("security-review");
});

it("opens the two owner settings screens on their own flag, not on an active session", () => {
  // `IdentityPanel.tsx:1282-1284` renders both panels on the flag alone, and the active-session gate belongs to the
  // screen they sit in. A table that asked for an active session as well would hide a screen the panel renders, which
  // is the defect this pair had: `audit` was fixed and its sibling was left requiring a session.
  const visible = SECTIONS.filter((section) =>
    section.visible(
      session({
        stage: "mfa_required",
        owner_security_access: {
          staff_onboarding: false,
          staff_recovery: false,
          staff_security_management: true,
          security_review: true,
          role_list: false,
          staff_name_edit: false,
        },
      }),
    ),
  ).map((section) => section.id);
  expect(visible).toContain("audit");
  expect(visible).toContain("security-review");
});

it("keeps only the screens that need nothing but a session when the session is not active", () => {
  // The identity screen is the page; the two owner settings screens and the tax screen are rendered for any session,
  // which is what `IdentityPanel.tsx:822` does. Everything else needs an active session.
  expect(
    SECTIONS.filter((section) =>
      section.visible(session({ stage: "mfa_required" })),
    ).map((section) => section.id),
  ).toEqual([
    "identity-workspace",
    "storefront-text",
    "delivery-coverage",
    "tax",
  ]);
});
