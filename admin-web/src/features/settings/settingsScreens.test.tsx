import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { settingsApi } from "./settingsApi";
import { DeliveryCoveragePanel } from "./DeliveryCoveragePanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const envelope = (data: unknown) => ({
  status: 200,
  body: { status: true, message: "", data },
  etag: '"sf-0000000000000000"',
});

it("asks the shell to refresh the session when the codes are missing", async () => {
  await english();
  vi.spyOn(settingsApi, "deliveryCoverage").mockRejectedValue(
    new ApiError("http", "GET", 403),
  );
  const refresh = vi.fn(async () => undefined);

  const { container } = render(
    <DeliveryCoveragePanel onAuthorizationFailure={refresh} />,
  );

  await waitFor(() => expect(refresh).toHaveBeenCalledTimes(1));
  expect(container.textContent).not.toContain("Delivery areas");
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
  const [body] = put.mock.calls[0] as [unknown, string, string];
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
