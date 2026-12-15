import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it } from "vitest";
import { http, HttpResponse } from "msw";
import App from "./App";
import { AppProviders } from "@/app/providers/AppProviders";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";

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
      <App />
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
  signedOut();
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );

  // Every item is an anchor into a section of the page. A signed-out session renders one of those sections, so the
  // sidebar must offer one item: five dead links read as a broken console, and clicking one did nothing at all.
  const links = screen.getAllByRole("link");
  expect(links.map((link) => link.getAttribute("href"))).toEqual([
    "#identity-workspace",
  ]);
  for (const link of links) {
    const target = link.getAttribute("href")?.slice(1) ?? "";
    expect(document.getElementById(target)).not.toBeNull();
  }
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

it("keeps the sidebar and the page in agreement for a signed-in session", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: signedIn }),
    ),
    // The storefront panel renders its section only once its read has answered, so this is the one payload the test
    // needs: an empty document, which is what a shop that has stored nothing yet reads as.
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
    // Same for the delivery screen: an empty coverage list is a shop that delivers nowhere yet, and the section is
    // rendered from the read rather than before it.
    http.get("*/api/v1/admin/delivery-coverage", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: { countries: [] },
      }),
    ),
    // Every other screen this session opens fetches its own data. This test is about which sections are on the page,
    // so one handler answers them all: nothing here asserts what a panel holds.
    http.all("*/api/v1/*", () =>
      HttpResponse.json({ status: true, message: "", data: null }),
    ),
  );
  render(
    <AppProviders>
      <App />
    </AppProviders>,
  );

  await screen.findByRole("region", { name: /admin identity/i });
  await waitFor(() =>
    expect(screen.getAllByRole("link").length).toBeGreaterThan(1),
  );

  // The signed-out case above cannot catch the defect this pins: a sidebar that keeps offering a section the page no
  // longer renders. Every item must still land somewhere.
  const links = screen.getAllByRole("link");
  expect(links.length).toBe(6);
  for (const link of links) {
    const target = link.getAttribute("href")?.slice(1) ?? "";
    expect(
      document.getElementById(target),
      link.textContent ?? "",
    ).not.toBeNull();
  }
});

it("renders the workspace without the build-time flag, and only asks a visitor to sign in", async () => {
  signedOut();
  render(
    <AppProviders>
      <App />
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
