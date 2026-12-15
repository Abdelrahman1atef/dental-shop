import { cleanup, render, screen, waitFor } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import type { ReactElement } from "react";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { BundlesPanel } from "@/features/bundles/BundlesPanel";
import { OperatingExpensesPanel } from "@/features/costs/OperatingExpensesPanel";
import { ShipmentCostsPanel } from "@/features/costs/ShipmentCostsPanel";
import { LandedCostsPanel } from "@/features/landedCosts/LandedCostsPanel";
import { OrdersPanel } from "@/features/orders/OrdersPanel";
import { ShipmentsPanel } from "@/features/shipments/ShipmentsPanel";
import { StockPanel } from "@/features/stock/StockPanel";

/**
 * Every list screen this change touched, held to one rule: a refused read is a refusal, not an empty list.
 *
 * The rule is in `refusalFor`, and the reason it is a list rather than a test per panel is that a test per panel is
 * dropped by the next person.
 *
 * **What this does not catch, exactly.** It covers the seven screens below and no others. Thirteen files under `src/`
 * carry an empty-state sentence beside a `length === 0` branch; the six not listed here are `app/IdentityPanel.tsx`,
 * `catalog/DraftCatalog.tsx`, `identity/SecurityReviewPanel.tsx`, `purchasing/DistributorPanel.tsx`,
 * `purchasing/DistributorQuotePanel.tsx` and `settings/StorefrontContentPanel.tsx`. Two of those - the security review
 * and the identity roles list - are already correct, because their data is only ever set on success. The other four are
 * unchecked, and a list screen added tomorrow is unchecked until it gets a row here. A guard that claims to catch a
 * panel it has never seen is the defect this file exists to prevent, so it does not claim it.
 *
 * Found by the admin journey: a real server answered 403 in 0.04ms and the shipments screen said "No shipment
 * matches." (issue #232). Two contradictory statements on one screen - an alert and "nothing here" - is the same lie in
 * a softer voice, which is why the empty sentence is asserted absent, not merely outnumbered.
 */
type Case = {
  name: string;
  endpoint: string;
  empty: string;
  element: () => ReactElement;
};

const refusal = {
  status: false,
  message: "The request could not be verified.",
  code: "CSRF_FAILED",
  data: null,
};

const CASES: Case[] = [
  {
    name: "shipments",
    endpoint: "*/api/v1/admin/shipments",
    empty: "No shipment matches.",
    element: () => (
      <ShipmentsPanel
        access={{
          read_operations: ["F05-API-010", "F05-API-011"],
          write_operations: [],
        }}
      />
    ),
  },
  {
    name: "shipment costs",
    endpoint: "*/api/v1/admin/shipment-costs",
    empty: "No cost matches.",
    element: () => (
      <ShipmentCostsPanel
        access={{ read_operations: ["F11-API-005"], write_operations: [] }}
      />
    ),
  },
  {
    name: "operating expenses",
    endpoint: "*/api/v1/admin/operating-expenses",
    empty: "No expense matches.",
    element: () => (
      <OperatingExpensesPanel
        access={{ read_operations: ["F11-API-007"], write_operations: [] }}
      />
    ),
  },
  {
    name: "orders",
    endpoint: "*/api/v1/admin/orders",
    empty: "No orders yet.",
    element: () => <OrdersPanel owner={false} />,
  },
  {
    name: "stock",
    endpoint: "*/api/v1/admin/inventory/stock",
    empty: "Nothing is in stock yet.",
    element: () => <StockPanel access={{ read_operations: ["F06-API-025"] }} />,
  },
  {
    name: "landed costs",
    endpoint: "*/api/v1/admin/landed-costs",
    empty: "No landed cost matches.",
    element: () => (
      <LandedCostsPanel
        access={{ read_operations: ["F07-API-018"], write_operations: [] }}
      />
    ),
  },
  {
    name: "bundles",
    endpoint: "*/api/v1/admin/bundles",
    empty: "No bundle drafts yet.",
    element: () => (
      <BundlesPanel
        access={{ read_operations: ["F10-API-008"], write_operations: [] }}
      />
    ),
  },
];

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

it("keeps the refusal on screen after the session refresh it asked for", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/shipments", () =>
      HttpResponse.json(refusal, { status: 403 }),
    ),
  );
  // The refresh is the panel's own reaction to a refusal, and the property that matters is a consequence rather than a
  // call order: whatever the refresh does, the alert is still on the page when it finishes. A test that inspected the
  // DOM from inside the stub would read the pre-update tree and could not fail for the right reason.
  let settle: () => void = () => undefined;
  const refreshed = vi.fn(
    () =>
      new Promise<void>((resolve) => {
        settle = resolve;
      }),
  );

  render(
    <ShipmentsPanel
      access={{
        read_operations: ["F05-API-010", "F05-API-011"],
        write_operations: [],
      }}
      onAuthorizationFailure={refreshed}
    />,
  );

  await screen.findByRole("alert");
  await waitFor(() => expect(refreshed).toHaveBeenCalled());
  settle();
  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain(
      "The server refused this read",
    ),
  );
  expect(screen.queryByText("No shipment matches.")).toBeNull();
});

it("renders a refusal as a refusal on every list screen, and never as an empty list", async () => {
  await localization.changeLanguage("en");

  for (const entry of CASES) {
    server.use(
      http.get(entry.endpoint, () =>
        HttpResponse.json(refusal, { status: 403 }),
      ),
    );
    render(entry.element());
    await screen
      .findByRole("alert", undefined, { timeout: 4000 })
      .catch(() => null);
    expect(
      screen
        .queryAllByRole("alert")
        .map((element) => element.textContent)
        .join(" "),
      `${entry.name} must say the read was refused`,
    ).toContain("The server refused this read");
    expect(
      screen.queryByText(entry.empty),
      `${entry.name} must not also say nothing is here`,
    ).toBeNull();

    cleanup();
  }
});
