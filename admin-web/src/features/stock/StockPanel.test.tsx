import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { StockPanel, edgeHintVisible } from "./StockPanel";

afterEach(() => {
  cleanup();
});

async function english() {
  await localization.changeLanguage("en");
}

const row = {
  sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
  sku_code: "SKU-GLOVE-M",
  lot_count: 2,
  released_qty: 2,
  quarantine_qty: 2,
  blocked_qty: 0,
  reserved_qty: 1,
  physical_qty: 4,
  available_qty: 1,
};

it("shows the total the server sends without reading the lots itself", async () => {
  await english();
  const requested: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/stock", ({ request }) => {
      requested.push(new URL(request.url).pathname);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [row],
        pagination: {
          current_page: 1,
          per_page: 50,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      });
    }),
    http.get("*/api/v1/admin/inventory/lots", () => {
      requested.push("lots");
      return HttpResponse.json({
        status: false,
        message: "",
        code: "X",
        data: null,
      });
    }),
  );

  render(<StockPanel access={{ read_operations: ["F06-API-025"] }} />);

  await waitFor(() => expect(screen.getByText("SKU-GLOVE-M")).toBeTruthy());
  const cells = screen
    .getByText("SKU-GLOVE-M")
    .closest("tr")
    ?.querySelectorAll("td");
  // Lots, available, reserved, quarantine, blocked, physical - the numbers the server stated, not a sum here.
  expect(Array.from(cells ?? []).map((cell) => cell.textContent)).toEqual([
    "SKU-GLOVE-M",
    "2",
    "1",
    "1",
    "2",
    "0",
    "4",
  ]);
  expect(screen.getByText(/Showing 1 of 1 products, page 1 of 1/)).toBeTruthy();
  // The lot list is the read the panel used to need, and it is never called for the total.
  expect(requested).toEqual(["/api/v1/admin/inventory/stock"]);
});

it("renders nothing for a role that does not hold the operation", async () => {
  await english();
  render(<StockPanel access={{ read_operations: ["F06-API-001"] }} />);
  expect(screen.queryByText("Stock by product")).toBeNull();
});

it("asks the identity panel to refresh when the read is refused", async () => {
  await english();
  const refresh = vi.fn().mockResolvedValue(undefined);
  server.use(
    http.get("*/api/v1/admin/inventory/stock", () =>
      HttpResponse.json(
        { status: false, message: "", code: "FORBIDDEN", data: null },
        { status: 403 },
      ),
    ),
  );

  render(
    <StockPanel
      access={{ read_operations: ["F06-API-025"] }}
      onAuthorizationFailure={refresh}
    />,
  );

  await waitFor(() => expect(refresh).toHaveBeenCalled());
});

it("reaches past the first page", async () => {
  await english();
  const pages: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/stock", ({ request }) => {
      const requested = new URL(request.url).searchParams.get("page") ?? "1";
      pages.push(requested);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            ...row,
            sku_id:
              requested === "1"
                ? "01ARZ3NDEKTSV4RRFFQ69G5FAV"
                : "01ARZ3NDEKTSV4RRFFQ69G5FBW",
            sku_code: `SKU-PAGE-${requested}`,
          },
        ],
        pagination: {
          current_page: Number(requested),
          per_page: 50,
          last_page: 2,
          total: 100,
          has_more: requested === "1",
        },
      });
    }),
  );

  render(<StockPanel access={{ read_operations: ["F06-API-025"] }} />);

  await waitFor(() => expect(screen.getByText("SKU-PAGE-1")).toBeTruthy());
  expect(
    (screen.getByRole("button", { name: "Previous page" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  fireEvent.click(screen.getByRole("button", { name: "Next page" }));
  await waitFor(() => expect(screen.getByText("SKU-PAGE-2")).toBeTruthy());
  expect(pages).toEqual(["1", "2"]);
});

it("shows the edge hint only while columns are still hidden", () => {
  const rtl = { scrollWidth: 452, clientWidth: 369 };
  expect(edgeHintVisible({ ...rtl, scrollLeft: 0 })).toBe(true);
  // A scroller's offset is negative in RTL, and the reader is part way in.
  expect(edgeHintVisible({ ...rtl, scrollLeft: -40 })).toBe(true);
  // At the end there is nothing left to reveal.
  expect(edgeHintVisible({ ...rtl, scrollLeft: -83 })).toBe(false);
  // Nothing hidden: the table fits, so the hint would be claiming content that is not there.
  expect(
    edgeHintVisible({ scrollWidth: 369, clientWidth: 369, scrollLeft: 0 }),
  ).toBe(false);
  expect(
    edgeHintVisible({ scrollWidth: 452, clientWidth: 369, scrollLeft: 0 }),
  ).toBe(true);
  expect(
    edgeHintVisible({ scrollWidth: 452, clientWidth: 369, scrollLeft: 83 }),
  ).toBe(false);
});
