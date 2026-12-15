import { cleanup, fireEvent, render, screen } from "@testing-library/react";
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
  render(<AdminNav session={null} />);

  // The panel's own section is the page, so it is there whatever the stage. The other five are not, and a link to a
  // section that is not on the page is a click that does nothing.
  expect(screen.getAllByRole("link").map((link) => link.textContent)).toEqual([
    "◈Identity & security",
  ]);
  expect(screen.getByRole("link").getAttribute("aria-current")).toBe("page");
});

it("shows each item only when its panel is on the page", async () => {
  await english();
  const { rerender } = render(<AdminNav session={session()} />);
  // Active and verified: the orders panel and the two owner settings panels render, the catalog and stock do not.
  expect(screen.getAllByRole("link")).toHaveLength(4);
  expect(screen.queryByRole("link", { name: /products/i })).toBeNull();
  expect(screen.queryByRole("link", { name: /stock/i })).toBeNull();

  rerender(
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
    />,
  );
  expect(screen.getAllByRole("link")).toHaveLength(6);
});

it("moves the highlight to the item that was clicked", async () => {
  await english();
  render(<AdminNav session={session()} />);
  const orders = screen.getByRole("link", { name: /orders/i });
  expect(orders.getAttribute("aria-current")).toBeNull();

  fireEvent.click(orders);

  // It was hardcoded on the first item, so the one visual state a nav has never followed the user.
  expect(orders.getAttribute("aria-current")).toBe("page");
  expect(
    screen
      .getByRole("link", { name: /identity/i })
      .getAttribute("aria-current"),
  ).toBeNull();
});

it("falls back to a section that is still there when the highlighted one leaves", async () => {
  await english();
  const { rerender } = render(<AdminNav session={session()} />);
  fireEvent.click(screen.getByRole("link", { name: /orders/i }));

  rerender(
    <AdminNav
      session={session({ stage: "mfa_required", mfa_verified: false })}
    />,
  );

  // The two owner settings panels are rendered for any session at all, so their items stay; the order screen is not,
  // and the highlight cannot stay on a section that left the page.
  expect(screen.getAllByRole("link")).toHaveLength(3);
  expect(
    screen
      .getByRole("link", { name: /identity/i })
      .getAttribute("aria-current"),
  ).toBe("page");
});
