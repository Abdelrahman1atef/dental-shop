import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it } from "vitest";
import { AdminNav } from "./AdminNav";
import type { AdminSession } from "@/features/identity/identityApi";
import { localization } from "@/core/localization";

afterEach(cleanup);

/**
 * A session with the fields the sidebar reads. Cast because the real type carries the whole projection and this test
 * is only about which of those fields the nav asks for.
 */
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

async function english() {
  await localization.changeLanguage("en");
}

it("offers a signed-out visitor only the section the page actually has", async () => {
  await english();
  render(
    <MemoryRouter>
      <AdminNav session={null} />
    </MemoryRouter>,
  );

  // The panel's own section is the page, so it is there whatever the stage. The other five are not, and a link to a
  // section that is not on the page is a click that does nothing.
  expect(screen.getAllByRole("link").map((link) => link.textContent)).toEqual([
    "◈Identity & security",
  ]);
  expect(screen.getByRole("link").getAttribute("aria-current")).toBe("page");
});

it("shows each item only when its panel is on the page", async () => {
  await english();
  const { rerender } = render(
    <MemoryRouter>
      <AdminNav session={session()} />
    </MemoryRouter>,
  );
  // Active and verified: the orders panel and the two owner settings panels render, the catalog and stock do not.
  expect(screen.getAllByRole("link")).toHaveLength(10);
  expect(screen.queryByRole("link", { name: /products/i })).toBeNull();
  expect(screen.queryByRole("link", { name: /stock/i })).toBeNull();

  rerender(
    <MemoryRouter>
      <AdminNav
        session={session({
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
          },
        })}
      />
    </MemoryRouter>,
  );
  expect(screen.getAllByRole("link")).toHaveLength(13);
});

it("marks the screen the address is on, and only that one", async () => {
  await english();
  render(
    <MemoryRouter initialEntries={["/"]}>
      <AdminNav session={session()} />
    </MemoryRouter>,
  );
  const orders = screen.getByRole("link", { name: "Orders" });
  expect(orders.getAttribute("aria-current")).toBeNull();

  fireEvent.click(orders);

  // The router owns the current item; it was hardcoded on the first entry before, so it never followed the user.
  expect(orders.getAttribute("aria-current")).toBe("page");
  expect(
    screen
      .getByRole("link", { name: /identity/i })
      .getAttribute("aria-current"),
  ).toBeNull();
});

it("drops the items a session loses, and marks nothing it can no longer reach", async () => {
  await english();
  const { rerender } = render(
    <MemoryRouter initialEntries={["/"]}>
      <AdminNav session={session()} />
    </MemoryRouter>,
  );
  fireEvent.click(screen.getByRole("link", { name: "Orders" }));
  expect(
    screen.getByRole("link", { name: "Orders" }).getAttribute("aria-current"),
  ).toBe("page");

  rerender(
    <MemoryRouter initialEntries={["/"]}>
      <AdminNav
        session={session({ stage: "mfa_required", mfa_verified: false })}
      />
    </MemoryRouter>,
  );

  // The three screens that need nothing but a session stay; the order screen does not, and the address still asks for
  // it, so nothing is marked current.
  expect(screen.getAllByRole("link")).toHaveLength(4);
  expect(screen.queryByRole("link", { name: "Orders" })).toBeNull();
  expect(
    screen
      .getByRole("link", { name: /identity/i })
      .getAttribute("aria-current"),
  ).toBeNull();
});
