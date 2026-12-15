import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import type { ReactElement } from "react";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { DeliveryCoveragePanel } from "@/features/settings/DeliveryCoveragePanel";
import {
  StorefrontContentPanel,
  type ContentTransport,
  type StorefrontContent,
} from "@/features/settings/StorefrontContentPanel";
import { TaxSettingPanel } from "@/features/settings/TaxSettingPanel";
import type { PaymentOption } from "@/features/settings/settingsApi";

/**
 * A refused save is a refusal, and the operator has to see it.
 *
 * `refusedBranches.test.ts` proves each `commandRefusalFor` branch speaks; nothing rendered one, so a branch that set
 * state no screen displays would have shipped green. The read side of this rule is `readRefusal.test.tsx`; this is the
 * write side, where the lie is worse. A refused read at least looks like something happened. A refused save that says
 * nothing looks like nothing happened, and the operator's next move is to press the button again.
 *
 * **The second press, answered from the components rather than assumed.** Every save path here is guarded three ways:
 * the guard in the handler refuses while `busy` is true (`StorefrontContentPanel`'s five all check it, `TaxSettingPanel`
 * through `canSave`), the control is disabled while `busy`, and the idempotency key is stable across a failed attempt,
 * so a press that does get through is a replay rather than a second write. What is left is the case this file is for:
 * the operator presses again *after* the refusal has come back, and has to have been told it was refused.
 *
 * **The positive control is not optional here.** A row that only asserted a refusal sentence would pass on a screen
 * whose save button never fires. Each case is therefore run twice - refused, then served - and the served run asserts
 * the success sentence is present and the refusal sentence is absent.
 */
const REFUSED = "The server refused this change, so nothing was saved.";

const option: PaymentOption = {
  code: "cash_on_delivery",
  name_ar: "الدفع عند الاستلام",
  name_en: "Cash on delivery",
  destination: null,
  instructions: null,
  is_enabled: true,
  sort_order: 1,
  requires_destination: false,
  version: 1,
  link: null,
  qr_evidence_id: null,
};

const content: StorefrontContent = {
  hero: {
    title: "Everything the clinic uses",
    subtitle: "Order by the code off the box",
    cta_label: "Browse",
  },
  trust: [
    { id: "a", title: "No minimum order", subtitle: "One box is enough" },
  ],
  topbar: { phone: "01070834448", hours: "10:00–19:00", notice: "" },
  footer: { note: "Prices in Egyptian pounds", address: "" },
  refundPolicy: "Sealed packs within 14 days.",
  paymentOptions: [option],
  popular: { mode: "auto", skus: [] },
};

const refusalError = (method: "PATCH" | "PUT") =>
  new ApiError("http", method, 403, undefined, undefined, "CSRF_FAILED");

/**
 * The storefront panel's transport, answering the read and either refusing or accepting every write. It takes its
 * reads through this rather than the shared client, so the fake is the only way in - no stubbed endpoint can reach it.
 */
function transport(refuse: boolean): ContentTransport {
  const write = async () => {
    if (refuse) throw refusalError("PATCH");
    return { data: content, etag: '"content-2"' };
  };
  return {
    load: async () => ({ data: content, etag: '"content-1"' }),
    save: write,
    saveRefundPolicy: write,
    savePaymentOption: write,
    savePopular: write,
    findSku: async () => null,
  };
}

let storefrontTransport: ContentTransport = transport(true);

type SaveCase = {
  name: string;
  element: () => ReactElement;
  /** the control the operator presses to save, by accessible name */
  control: string;
  /** the sentence the screen shows when the save succeeds */
  saved: string;
  /** what the read returns, so the screen has something to save */
  serveRead: () => void;
  /** the write, refused or accepted */
  serveWrite: (refuse: boolean) => void;
};

const servedTax = () => ({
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
});

const servedCoverage = () => ({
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
});

const CASES: SaveCase[] = [
  {
    name: "storefront content",
    element: () => <StorefrontContentPanel transport={storefrontTransport} />,
    control: "Save the content",
    saved: "Storefront content saved.",
    serveRead: () => undefined,
    serveWrite: (refuse) => {
      storefrontTransport = transport(refuse);
    },
  },
  {
    name: "refund policy",
    element: () => <StorefrontContentPanel transport={storefrontTransport} />,
    control: "Save refund policy",
    saved: "Refund policy saved.",
    serveRead: () => undefined,
    serveWrite: (refuse) => {
      storefrontTransport = transport(refuse);
    },
  },
  {
    name: "popular row",
    element: () => <StorefrontContentPanel transport={storefrontTransport} />,
    control: "The order I pick",
    saved: "Popular row saved.",
    serveRead: () => undefined,
    serveWrite: (refuse) => {
      storefrontTransport = transport(refuse);
    },
  },
  {
    name: "payment option",
    element: () => <StorefrontContentPanel transport={storefrontTransport} />,
    control: "Save option",
    saved: "Payment option saved.",
    serveRead: () => undefined,
    serveWrite: (refuse) => {
      storefrontTransport = transport(refuse);
    },
  },
  {
    name: "tax setting",
    element: () => <TaxSettingPanel />,
    control: "Save tax setting",
    saved: "Tax setting saved.",
    serveRead: () => {
      server.use(
        http.get("*/api/v1/admin/settings/tax", () =>
          HttpResponse.json(servedTax(), { headers: { ETag: '"tax-1"' } }),
        ),
      );
    },
    serveWrite: (refuse) => {
      server.use(
        http.patch("*/api/v1/admin/settings/tax", () =>
          refuse
            ? HttpResponse.json(
                { status: false, message: "refused", code: "CSRF_FAILED" },
                { status: 403 },
              )
            : HttpResponse.json(servedTax(), { headers: { ETag: '"tax-2"' } }),
        ),
      );
    },
  },
  {
    name: "delivery coverage",
    element: () => <DeliveryCoveragePanel />,
    control: "Save delivery areas",
    saved: "Delivery areas saved.",
    serveRead: () => {
      server.use(
        http.get("*/api/v1/admin/delivery-coverage", () =>
          HttpResponse.json(servedCoverage(), { headers: { ETag: '"cov-1"' } }),
        ),
      );
    },
    serveWrite: (refuse) => {
      server.use(
        http.put("*/api/v1/admin/delivery-coverage", () =>
          refuse
            ? HttpResponse.json(
                { status: false, message: "refused", code: "CSRF_FAILED" },
                { status: 403 },
              )
            : HttpResponse.json(servedCoverage()),
        ),
      );
    },
  },
];

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

/**
 * Renders the screen with its read served and its write set to refuse or accept. The storefront panel is mounted with
 * the transport it will use, so the transport has to be chosen before the render, not after it.
 */
async function press(entry: SaveCase, refuse: boolean) {
  storefrontTransport = transport(refuse);
  entry.serveRead();
  entry.serveWrite(refuse);
  render(entry.element());
  const control = await screen.findByRole(
    entry.control === "The order I pick" ? "radio" : "button",
    { name: entry.control },
  );
  return control;
}

it("renders a refused save as a refusal on every save path, and never as silence", async () => {
  await localization.changeLanguage("en");

  for (const entry of CASES) {
    const control = await press(entry, true);
    fireEvent.click(control);

    const alerts = await screen
      .findAllByRole("alert", undefined, { timeout: 4000 })
      .catch(() => []);
    expect(
      alerts.map((element) => element.textContent).join(" "),
      `${entry.name} must say the change was refused`,
    ).toContain(REFUSED);
    expect(
      screen.queryByText(entry.saved),
      `${entry.name} must not claim the change was saved`,
    ).toBeNull();

    cleanup();
  }
});

it("shows the saved sentence when the same save succeeds, so the refusal rows are not vacuous", async () => {
  await localization.changeLanguage("en");

  for (const entry of CASES) {
    const control = await press(entry, false);
    fireEvent.click(control);

    await screen.findByText(entry.saved, undefined, { timeout: 4000 });
    expect(
      screen
        .queryAllByRole("alert")
        .map((element) => element.textContent)
        .join(" "),
      `${entry.name} must not report a refusal when the change was saved`,
    ).not.toContain(REFUSED);

    cleanup();
  }
});
