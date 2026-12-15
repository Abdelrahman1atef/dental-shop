import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import type { ReactElement } from "react";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { BundlesPanel } from "@/features/bundles/BundlesPanel";
import { OperatingExpensesPanel } from "@/features/costs/OperatingExpensesPanel";
import { ShipmentCostsPanel } from "@/features/costs/ShipmentCostsPanel";
import { AuditEventsPanel } from "@/features/identity/AuditEventsPanel";
import { SecurityReviewPanel } from "@/features/identity/SecurityReviewPanel";
import { LandedCostsPanel } from "@/features/landedCosts/LandedCostsPanel";
import { OrdersPanel } from "@/features/orders/OrdersPanel";
import { DeliveryCoveragePanel } from "@/features/settings/DeliveryCoveragePanel";
import {
  StorefrontContentPanel,
  emptyContent,
  type ContentTransport,
} from "@/features/settings/StorefrontContentPanel";
import { TaxSettingPanel } from "@/features/settings/TaxSettingPanel";
import { ShipmentsPanel } from "@/features/shipments/ShipmentsPanel";
import { StockPanel } from "@/features/stock/StockPanel";

/**
 * Every list screen this change touched, held to one rule: a refused read is a refusal, not an empty list.
 *
 * The rule is in `refusalFor`, and the reason it is a list rather than a test per panel is that a test per panel is
 * dropped by the next person.
 *
 * **What this does not catch, exactly.** The shape is a screen that can show an empty-state sentence beside a read that
 * failed. `rg -l 'length === 0' src --glob '!*.test.tsx'` lists the files that carry such a branch: nineteen of them,
 * one of which is `core/api/client.ts` - the pagination contract check, not a screen. The screens it names that are not
 * covered here are: `app/IdentityPanel.tsx`, `catalog/DraftCatalog.tsx`,
 * `catalog/SkuAxesPanel.tsx`, `picking/PickingPanel.tsx`, `picking/PickingSeam.tsx`, `purchasing/DistributorPanel.tsx`,
 * `purchasing/DistributorQuotePanel.tsx`, `purchasing/PurchaseOrderPanel.tsx` and `receiving/ReceivingPanel.tsx`. They
 * are unchecked, not proven correct, and a list screen added tomorrow is unchecked until it gets a row here. A guard
 * that claims to catch a panel it has never seen is the defect this file exists to prevent, so it does not claim it.
 *
 * **The five screens behind a control (issue #239).** `refusedBranches.test.ts` scanned their refusal branches and
 * nothing rendered them, so a branch that set state no one displays would have shipped green. They are the second row
 * set below: two read behind their own button, which the row clicks before asserting, and `StorefrontContentPanel`
 * takes an injected transport rather than the shared client, so it is handed a transport that refuses instead of a
 * stubbed endpoint. None of the five has an empty-state sentence to contradict - what a refusal can produce there is
 * silence, or a screen that renders as if the read succeeded - so for those rows the second assertion is the loaded
 * region, which must be absent.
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

/**
 * A screen whose read is behind its own control, or behind an injected transport, rather than on mount.
 *
 * `control` is the screen's own load button, clicked so the read actually happens: a row that only mounts one of these
 * asserts against a screen that never asked the server anything, which is worse than no row because it counts as
 * coverage. `loaded` is the region that exists only after a successful read, and it must be gone after a refusal.
 */
type GatedCase = {
  name: string;
  /** null when the screen takes an injected transport and never reaches the network */
  endpoint: string | null;
  /** the control that starts the read; absent when the screen reads on mount */
  control?: string;
  element: () => ReactElement;
  loaded: () => HTMLElement | null;
  /** the same screen, served rather than refused: proof the `loaded` locator can find what it looks for */
  served: () => void;
};

const refusalError = () =>
  new ApiError("http", "GET", 403, undefined, undefined, "CSRF_FAILED");

/** The transport `StorefrontContentPanel` is given: every call refuses, so the panel never reaches the network. */
function refusingTransport(): ContentTransport {
  const refuse = async (): Promise<never> => {
    throw refusalError();
  };
  return {
    load: refuse,
    save: refuse,
    saveRefundPolicy: refuse,
    savePaymentOption: refuse,
    savePopular: refuse,
    findSku: async () => null,
  };
}

/** The same transport, answering: what the panel renders once its read succeeds. */
function servingTransport(): ContentTransport {
  return {
    ...refusingTransport(),
    load: async () => ({ data: emptyContent, etag: '"content-1"' }),
  };
}

/** Chosen per case and per test, because the panel takes its transport as a prop rather than reading the network. */
let storefrontTransport: ContentTransport = refusingTransport();

const page = {
  current_page: 1,
  per_page: 30,
  last_page: 1,
  total: 1,
  has_more: false,
};

const GATED: GatedCase[] = [
  {
    name: "identity audit",
    endpoint: "*/api/v1/admin/audit-events",
    control: "View identity audit",
    element: () => <AuditEventsPanel />,
    loaded: () => screen.queryByText(/^Showing \d+ of \d+ events$/),
    served: () => {
      server.use(
        http.get("*/api/v1/admin/audit-events", () =>
          HttpResponse.json({
            status: true,
            message: "ok",
            data: [
              {
                id: "1",
                actor_admin_id: null,
                event_type: "identity.login",
                subject_id: null,
                occurred_at: "2026-12-15T10:00:00Z",
                correlation_id: null,
                outcome: "success",
                reason_code: null,
              },
            ],
            pagination: page,
          }),
        ),
      );
    },
  },
  {
    name: "daily security review",
    endpoint: "*/api/v1/admin/security-reviews",
    control: "Load the reviews",
    element: () => <SecurityReviewPanel />,
    loaded: () => screen.queryByText(/^Showing \d+ of \d+ reviews$/),
    served: () => {
      server.use(
        http.get("*/api/v1/admin/security-reviews", () =>
          HttpResponse.json({
            status: true,
            message: "ok",
            data: [
              {
                id: "1",
                reviewer_id: "1",
                version: 1,
                review_date: "2026-12-15",
                status: "open",
                notes: null,
                suspicious_event_id: null,
                suspicious_event: null,
                escalation: null,
                escalated_at: null,
                completed_at: null,
                created_at: "2026-12-15T10:00:00Z",
              },
            ],
            pagination: page,
          }),
        ),
      );
    },
  },
  {
    name: "delivery coverage",
    endpoint: "*/api/v1/admin/delivery-coverage",
    element: () => <DeliveryCoveragePanel />,
    loaded: () => screen.queryByRole("heading", { name: "Delivery areas" }),
    served: () => {
      server.use(
        http.get("*/api/v1/admin/delivery-coverage", () =>
          HttpResponse.json({
            status: true,
            message: "ok",
            data: {
              countries: [
                {
                  id: "1",
                  code: "EG",
                  name_ar: "مصر",
                  name_en: "Egypt",
                  is_open: true,
                  sort_order: 1,
                  version: 1,
                  regions: [],
                },
              ],
            },
          }),
        ),
      );
    },
  },
  {
    name: "tax setting",
    endpoint: "*/api/v1/admin/settings/tax",
    element: () => <TaxSettingPanel />,
    loaded: () => screen.queryByRole("heading", { name: "Tax" }),
    served: () => {
      server.use(
        http.get("*/api/v1/admin/settings/tax", () =>
          HttpResponse.json({
            status: true,
            message: "ok",
            data: {
              label: "VAT",
              rate_percent: "14",
              note: null,
              recorded_manually: true,
              version: 1,
              updated_at: null,
            },
          }),
        ),
      );
    },
  },
  {
    name: "storefront content",
    endpoint: null,
    element: () => <StorefrontContentPanel transport={storefrontTransport} />,
    loaded: () => screen.queryByRole("region", { name: "Storefront content" }),
    served: () => {
      storefrontTransport = servingTransport();
    },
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

it("renders a refusal as a refusal on the five screens that read behind a control (issue #239)", async () => {
  await localization.changeLanguage("en");
  storefrontTransport = refusingTransport();

  for (const entry of GATED) {
    if (entry.endpoint !== null) {
      server.use(
        http.get(entry.endpoint, () =>
          HttpResponse.json(refusal, { status: 403 }),
        ),
      );
    }
    render(entry.element());
    if (entry.control !== undefined) {
      fireEvent.click(
        await screen.findByRole("button", { name: entry.control }),
      );
    }
    const alerts = await screen
      .findAllByRole("alert", undefined, { timeout: 4000 })
      .catch(() => []);
    expect(
      alerts.map((element) => element.textContent).join(" "),
      `${entry.name} must say the read was refused`,
    ).toContain("The server refused this read");
    expect(
      entry.loaded(),
      `${entry.name} must not render as if the read succeeded`,
    ).toBeNull();

    cleanup();
  }
});

it("finds each loaded region when the read is served, so the refusal rows are not vacuous", async () => {
  await localization.changeLanguage("en");

  for (const entry of GATED) {
    storefrontTransport = refusingTransport();
    entry.served();
    render(entry.element());
    if (entry.control !== undefined) {
      fireEvent.click(
        await screen.findByRole("button", { name: entry.control }),
      );
    }
    // Without this the refusal rows would pass for the wrong reason: a locator that matches nothing is null on a
    // refusal and null on a broken screen alike, so it has to be shown finding the region when the read succeeds.
    await waitFor(
      () =>
        expect(
          entry.loaded(),
          `${entry.name}: the loaded locator must find the region when the read succeeds`,
        ).not.toBeNull(),
      { timeout: 4000 },
    );

    cleanup();
  }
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
