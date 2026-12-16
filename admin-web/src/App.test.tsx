import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { http, HttpResponse } from "msw";
import App from "./App";
import { AppProviders } from "@/app/providers/AppProviders";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { MemoryRouter } from "react-router";
import { SECTIONS } from "@/app/routes";

const IDENTITY = SECTIONS[0];

afterEach(cleanup);

/** No session: the identity panel answers with its sign-in form. */
function signedOut() {
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unauthenticated",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      ),
    ),
  );
}

it("starts in Arabic and switches to English with LTR layout", async () => {
  // The app starts in Arabic, so the test asks for that state instead of inheriting whatever language the file before
  // this one left the singleton in.
  await localization.changeLanguage("ar");
  signedOut();
  render(
    <AppProviders>
      <MemoryRouter>
        <App section={IDENTITY} />
      </MemoryRouter>
    </AppProviders>,
  );
  expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(
    "كيلان كير",
  );
  expect(document.documentElement.dir).toBe("rtl");
  fireEvent.change(document.getElementById("admin-language") as Element, {
    target: { value: "en" },
  });
  await waitFor(() => expect(document.documentElement.dir).toBe("ltr"));
  expect(screen.getByRole("heading", { level: 1 }).textContent).toBe(
    "KelanCare",
  );
});

it("offers only sidebar destinations this session can actually reach", async () => {
  await localization.changeLanguage("en");
  signedOut();
  render(
    <AppProviders>
      <MemoryRouter>
        <App section={IDENTITY} />
      </MemoryRouter>
    </AppProviders>,
  );

  // Every item is a route. A signed-out session can reach only the identity screen, so the sidebar offers one item:
  // five dead links read as a broken console, and clicking one did nothing at all.
  const nav = screen.getByRole("navigation", { name: /primary navigation/i });
  expect(
    within(nav)
      .getAllByRole("link")
      .map((link) => link.getAttribute("href")),
  ).toEqual(["/"]);
  expect(document.getElementById("identity-workspace")).not.toBeNull();
});

/** A signed-in, verified session with the catalog reads its panel needs and no purchasing grants. */
const signedIn = {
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
  catalog_draft_access: {
    read_operations: ["F02-API-007", "F02-API-011"],
    write_operations: [],
  },
  purchasing_access: { read_operations: [], write_operations: [] },
  user: {
    id: "8801",
    username: "owner-8801",
    display_name: "Owner",
    status: "active",
    version: 1,
    role_codes: ["owner"],
  },
};

const storedBlock = {
  hero: { title: null, subtitle: null, cta_label: null },
  trust: null,
  topbar: { phone: null, hours: null, notice: null },
  footer: { note: null, address: null },
};

/**
 * The console as a signed-in session sees it, with the two screens that render nothing until their read answers
 * given an empty document each and one handler answering every other screen.
 */
async function signedInConsole(session: unknown) {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: session }),
    ),
    http.get("*/api/v1/admin/settings/storefront-text*", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          content: storedBlock,
          defaults: storedBlock,
          public_cache_seconds: 60,
          refund_policy: { body: "", version: 1 },
          payment_options: [],
          popular: { mode: "auto", skus: [] },
        },
      }),
    ),
    http.get("*/api/v1/admin/delivery-coverage", () =>
      HttpResponse.json({ status: true, message: "", data: { countries: [] } }),
    ),
    // Every other screen fetches its own data. This test is about which sections are on the page, so nothing here
    // asserts what a panel holds.
    http.all("*/api/v1/*", () =>
      HttpResponse.json({ status: true, message: "", data: null }),
    ),
  );
  render(
    <AppProviders>
      <MemoryRouter>
        <App section={IDENTITY} />
      </MemoryRouter>
    </AppProviders>,
  );
  await screen.findByRole("region", { name: /admin identity/i });
  const nav = await screen.findByRole("navigation", {
    name: /primary navigation/i,
  });
  // The panel nav inside the identity screen is a second, one-item list that routing replaces; this asks the sidebar.
  await waitFor(() =>
    expect(within(nav).getAllByRole("link").length).toBeGreaterThan(0),
  );
  return nav;
}

/**
 * Every item the sidebar offers must be an address the router serves. The signed-out case alone cannot catch the old
 * defect, because there the sections were simply absent; this asks the table itself, which is what the router builds
 * from.
 */
function expectEveryItemIsARoute(nav: HTMLElement) {
  const links = within(nav).getAllByRole("link");
  for (const link of links) {
    const href = link.getAttribute("href") ?? "";
    expect(
      SECTIONS.some((section) => section.path === href),
      href,
    ).toBe(true);
  }
  return links;
}

it("keeps the sidebar and the page in agreement for a signed-in session", async () => {
  const nav = await signedInConsole(signedIn);

  // The screens this session's grants open: identity, products, orders, picking, shipments, distributors, quotes,
  // purchase orders, storefront text, delivery areas and tax.
  expect(expectEveryItemIsARoute(nav)).toHaveLength(11);
});

it("does not offer the products screen to a session that cannot list a category or a SKU", async () => {
  const nav = await signedInConsole({
    ...signedIn,
    catalog_draft_access: {
      // A catalog read that is neither of the two the panel needs, which is the case a count of operations gets
      // wrong: the count is not zero, and `DraftCatalog.tsx:695` still returns nothing.
      read_operations: ["F02-API-012"],
      write_operations: ["F02-API-013"],
    },
  });

  // An item here would be a dead link.
  expect(
    within(nav)
      .getAllByRole("link")
      .map((link) => link.getAttribute("href")),
  ).not.toContain("/products");
  expect(expectEveryItemIsARoute(nav)).toHaveLength(10);
});

it("renders the screen the address asks for, and no other", async () => {
  await localization.changeLanguage("en");
  const orders = SECTIONS.find((section) => section.id === "orders")!;
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: signedIn }),
    ),
    http.all("*/api/v1/*", () =>
      HttpResponse.json({ status: true, message: "", data: null }),
    ),
  );
  render(
    <AppProviders>
      <MemoryRouter initialEntries={["/orders"]}>
        <App section={orders} />
      </MemoryRouter>
    </AppProviders>,
  );

  // The order screen is on the page and the identity screen is not: one screen per address, which is what routing is
  // for. Before this, every panel was stacked on one page.
  await waitFor(() => expect(document.getElementById("orders")).not.toBeNull());
  expect(document.getElementById("identity-workspace")).toBeNull();
  expect(document.getElementById("catalog-drafts")).toBeNull();
});

/** Every grant the table reads, so each section's predicate is true for this session. */
const allGrants = {
  ...signedIn,
  catalog_draft_access: {
    read_operations: ["F02-API-007", "F02-API-011"],
    write_operations: [],
  },
  purchasing_access: {
    read_operations: [
      "F05-API-010",
      "F05-API-011",
      "F08-API-004",
      "F08-API-005",
      "F06-API-001",
      "F06-API-023",
      "F07-API-001",
      "F07-API-002",
      "F07-API-009",
      "F07-API-010",
      "F10-API-008",
    ],
    write_operations: ["F07-API-003"],
    receiving_access: {
      read_operations: ["F06-API-025"],
      write_operations: ["F06-API-006"],
    },
    count_access: { read_operations: ["F06-API-010"], write_operations: [] },
    landed_cost_access: {
      read_operations: ["F07-API-018"],
      write_operations: [],
    },
    bundle_access: { read_operations: ["F10-API-008"], write_operations: [] },
    reporting_access: {
      read_operations: ["F11-API-005", "F11-API-007"],
      write_operations: [],
    },
  },
  owner_security_access: {
    staff_onboarding: true,
    staff_recovery: true,
    staff_security_management: true,
    security_review: true,
    role_list: true,
    staff_name_edit: true,
  },
};

/** How each screen announces itself, so the table can be held to what is on the page. */
const SCREEN: Record<string, () => HTMLElement | null> = {
  "identity-workspace": () => document.getElementById("identity-workspace"),
  "catalog-drafts": () => document.getElementById("catalog-drafts"),
  orders: () => document.getElementById("orders"),
  picking: () => screen.queryByRole("region", { name: "Picking" }),
  shipments: () => screen.queryByRole("region", { name: "Shipments" }),
  "cod-collections": () =>
    screen.queryByRole("region", { name: "Cash on delivery" }),
  distributors: () =>
    screen.queryByRole("region", { name: "Distributor records" }),
  quotes: () =>
    screen.queryByRole("region", { name: "Distributor quotations" }),
  "purchase-orders": () =>
    screen.queryByRole("region", { name: "Purchase orders" }),
  receiving: () =>
    screen.queryByRole("region", { name: "Receiving, QC & lots" }),
  "stock-levels": () => document.getElementById("stock-levels"),
  counts: () => screen.queryByRole("region", { name: "Stock counts" }),
  "landed-costs": () => screen.queryByRole("region", { name: "Landed costs" }),
  bundles: () => screen.queryByRole("region", { name: "Bundle drafts" }),
  "storefront-text": () => document.getElementById("storefront-text"),
  "delivery-coverage": () => document.getElementById("delivery-coverage"),
  tax: () => screen.queryByRole("region", { name: "Tax setting" }),
  audit: () => screen.queryByRole("region", { name: "Identity audit" }),
  "security-review": () =>
    screen.queryByRole("region", { name: "Daily security review" }),
  "shipment-costs": () =>
    screen.queryByRole("region", { name: "Shipment costs" }),
  "operating-expenses": () =>
    screen.queryByRole("region", { name: "Operating expenses" }),
};

/**
 * The table is held to the screens, in both directions.
 *
 * `expectEveryItemIsARoute` checks addresses against the same array the sidebar is built from, so it agrees with
 * itself; it cannot see a screen that is not there. This asks the page: every section whose predicate is true is on
 * its own address, and every section a signed-out visitor cannot have is not.
 */
it("renders each screen on its own address, and only for a session that may see it", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: allGrants }),
    ),
    http.get("*/api/v1/admin/settings/storefront-text*", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          content: storedBlock,
          defaults: storedBlock,
          public_cache_seconds: 60,
          refund_policy: { body: "", version: 1 },
          payment_options: [],
          popular: { mode: "auto", skus: [] },
        },
      }),
    ),
    http.get("*/api/v1/admin/delivery-coverage", () =>
      HttpResponse.json({ status: true, message: "", data: { countries: [] } }),
    ),
    http.get("*/api/v1/admin/settings/tax", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          label: "VAT",
          rate_percent: "14.00",
          note: null,
          recorded_manually: true,
          version: 1,
          updated_at: null,
        },
      }),
    ),
    http.all("*/api/v1/*", () =>
      HttpResponse.json({ status: true, message: "", data: null }),
    ),
  );

  for (const section of SECTIONS) {
    const find = SCREEN[section.id];
    expect(find, `no probe for ${section.id}`).toBeDefined();
    expect(section.visible(allGrants as never), `${section.id} predicate`).toBe(
      true,
    );

    const open = render(
      <AppProviders>
        <MemoryRouter initialEntries={[section.path]}>
          <App section={section} />
        </MemoryRouter>
      </AppProviders>,
    );
    await waitFor(() => expect(find(), section.id).not.toBeNull());
    open.unmount();
    cleanup();
  }

  // The other direction: a section a signed-out visitor cannot have is not on the page. The four that need only a
  // session are the exception, and they are asked for with no session at all.
  for (const section of SECTIONS.filter((entry) => !entry.visible(null))) {
    const find = SCREEN[section.id];
    signedOut();
    const closed = render(
      <AppProviders>
        <MemoryRouter initialEntries={[section.path]}>
          <App section={section} />
        </MemoryRouter>
      </AppProviders>,
    );
    await screen.findByRole("textbox", { name: "Username" });
    expect(
      find(),
      `${section.id} must not render without a session`,
    ).toBeNull();
    closed.unmount();
    cleanup();
  }

  // The signed-out pass above cannot see the defect this table was written for. Every one of those screens is hidden
  // by the session gate inside its own panel as well, so a table that hid a screen an active session could see would
  // still pass it. This asks the harder direction: one grant short of `allGrants`, at the screen that grant opens.
  // One grant short, and short by absence rather than by null: the client refuses a session whose reporting block is
  // null and treats it as signed out, which would make this pass for the wrong reason.
  const purchasing: Record<string, unknown> = {
    ...allGrants.purchasing_access,
  };
  delete purchasing.reporting_access;
  const withoutReporting = { ...allGrants, purchasing_access: purchasing };
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: withoutReporting }),
    ),
  );

  const costs = SECTIONS.find((section) => section.path === "/costs");
  expect(costs, "no /costs section").toBeDefined();
  expect(costs!.visible(withoutReporting as never), "costs predicate").toBe(
    false,
  );
  const shut = render(
    <AppProviders>
      <MemoryRouter initialEntries={["/costs"]}>
        <App section={costs!} />
      </MemoryRouter>
    </AppProviders>,
  );
  // The console itself has to be up before an absence means anything: the sidebar is what proves the session loaded.
  await screen.findByRole("navigation", { name: "Primary navigation" });
  expect(SCREEN["shipment-costs"](), "costs must not render").toBeNull();
  shut.unmount();
  cleanup();

  // The same session, at a screen its predicates do open: the absence above is the missing grant and not a page that
  // failed to load.
  const picking = SECTIONS.find((section) => section.id === "picking");
  expect(picking, "no picking section").toBeDefined();
  expect(picking!.visible(withoutReporting as never), "picking predicate").toBe(
    true,
  );
  const open = render(
    <AppProviders>
      <MemoryRouter initialEntries={[picking!.path]}>
        <App section={picking!} />
      </MemoryRouter>
    </AppProviders>,
  );
  await waitFor(() => expect(SCREEN["picking"]()).not.toBeNull());
  open.unmount();
  cleanup();
});

it("renders the workspace without the build-time flag, and only asks a visitor to sign in", async () => {
  signedOut();
  render(
    <AppProviders>
      <MemoryRouter>
        <App section={IDENTITY} />
      </MemoryRouter>
    </AppProviders>,
  );

  fireEvent.change(document.getElementById("admin-language") as Element, {
    target: { value: "en" },
  });

  // The workspace is on screen: the old gate is gone, so no "not enabled" line.
  expect(
    await screen.findByRole("region", { name: /admin identity/i }),
  ).toBeTruthy();
  expect(screen.queryByText(/not enabled in this environment/i)).toBeNull();
  expect(screen.getByRole("region", { name: /admin identity/i })).toBeTruthy();
  expect(screen.getByRole("option", { name: /sign in/i })).toBeTruthy();

  // Nothing behind the session is shown to someone who has not signed in. The
  // draft catalog names its region, so that one is asked for by name; the orders
  // panel does not, so it is asked for by the heading it renders. Both can fail.
  expect(screen.queryByRole("region", { name: /draft catalog/i })).toBeNull();
  expect(screen.queryByRole("heading", { name: /^orders$/i })).toBeNull();
});
