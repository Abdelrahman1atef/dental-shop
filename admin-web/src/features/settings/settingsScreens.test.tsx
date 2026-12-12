import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { settingsApi } from "./settingsApi";
import { DeliveryCoveragePanel } from "./DeliveryCoveragePanel";
import { StorefrontTextPanel } from "./StorefrontTextPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const text = {
  payment_options: [
    {
      code: "instapay",
      name_ar: "إنستاباي",
      name_en: "InstaPay",
      destination: null,
      instructions: null,
      requires_destination: true,
      is_enabled: false,
      sort_order: 1,
      version: 1,
    },
    {
      code: "cash_on_delivery",
      name_ar: "الدفع عند الاستلام",
      name_en: "Cash on delivery",
      destination: null,
      instructions: null,
      requires_destination: false,
      is_enabled: true,
      sort_order: 3,
      version: 1,
    },
  ],
  refund_policy: { body: "", version: 1 },
};

const envelope = (data: unknown) => ({
  status: 200,
  body: { status: true, message: "", data },
  etag: '"sf-0000000000000000"',
});

it("saves the refund policy under the ETag the read returned", async () => {
  await english();
  const get = vi
    .spyOn(settingsApi, "storefrontText")
    .mockResolvedValue(envelope(text) as never);
  const patch = vi
    .spyOn(settingsApi, "updateRefundPolicy")
    .mockResolvedValue(envelope(text) as never);

  render(<StorefrontTextPanel />);
  const field = await screen.findByLabelText(/refund policy/i, {
    selector: "textarea",
  });
  fireEvent.change(field, { target: { value: "الاسترداد خلال 14 يومًا" } });
  fireEvent.click(screen.getByRole("button", { name: /save refund policy/i }));

  await waitFor(() => expect(patch).toHaveBeenCalledTimes(1));
  const [body, etag, key] = patch.mock.calls[0] as [unknown, string, string];
  expect(body).toEqual({ refund_policy: "الاسترداد خلال 14 يومًا" });
  expect(etag).toBe('"sf-0000000000000000"');
  expect(key).toMatch(/^[0-9a-f-]{36}$/);
  expect(get).toHaveBeenCalledTimes(1);
});

it("warns that an enabled option with no destination stays hidden", async () => {
  await english();
  vi.spyOn(settingsApi, "storefrontText").mockResolvedValue(
    envelope(text) as never,
  );

  render(<StorefrontTextPanel />);
  const boxes = await screen.findAllByRole("checkbox", {
    name: /shown to the customer/i,
  });
  fireEvent.click(boxes[0]); // enable InstaPay, which needs a destination

  expect(
    await screen.findByText(/stays hidden from the customer/i),
  ).toBeTruthy();
});

it("sends the whole delivery tree back when a region is switched", async () => {
  await english();
  const coverage = {
    countries: [
      {
        id: "1",
        code: "EG",
        name_ar: "مصر",
        name_en: "Egypt",
        is_open: true,
        sort_order: 1,
        version: 1,
        regions: [
          {
            id: "1",
            code: "DK",
            name_ar: "الدقهلية",
            name_en: "Dakahlia",
            is_open: true,
            sort_order: 1,
            version: 1,
          },
        ],
      },
    ],
  };
  vi.spyOn(settingsApi, "deliveryCoverage").mockResolvedValue(
    envelope(coverage) as never,
  );
  const put = vi
    .spyOn(settingsApi, "updateDeliveryCoverage")
    .mockResolvedValue(envelope(coverage) as never);

  render(<DeliveryCoveragePanel />);
  const region = await screen.findByRole("checkbox", { name: /Dakahlia/i });
  fireEvent.click(region);
  fireEvent.click(screen.getByRole("button", { name: /save delivery areas/i }));

  await waitFor(() => expect(put).toHaveBeenCalledTimes(1));
  const [body] = put.mock.calls[0] as [never];
  expect(body).toEqual({
    countries: [
      {
        code: "EG",
        name_ar: "مصر",
        name_en: "Egypt",
        is_open: true,
        sort_order: 1,
        regions: [
          {
            code: "DK",
            name_ar: "الدقهلية",
            name_en: "Dakahlia",
            is_open: false,
            sort_order: 1,
          },
        ],
      },
    ],
  });
});
