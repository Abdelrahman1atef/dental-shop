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
import { DistributorQuotePanel } from "./DistributorQuotePanel";

afterEach(() => cleanup());

const sku = "01JGF3QX9P1G8R1DVW9K0C2ABC";
const quote = (id: string) => ({
  id,
  distributor_id: "22",
  sku_id: sku,
  unit_cost: "123.450000",
  currency: "EGP",
  quote_date: "2026-12-08",
  valid_until: null,
  terms_document_id: null,
  quality_document_id: null,
  pack_basis: "supplier stated pack",
});

it("uses bounded canonical pages and renders unknown comparison without recommending a supplier", async () => {
  await localization.changeLanguage("en");
  const requests: string[] = [];
  server.use(
    http.get("*/api/v1/admin/distributor-quotes", ({ request }) => {
      requests.push(new URL(request.url).search);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [quote("9")],
        pagination: {
          current_page: 1,
          per_page: 20,
          total: 21,
          last_page: 2,
          has_more: true,
        },
      });
    }),
    http.get("*/api/v1/admin/distributor-quotes/compare", ({ request }) => {
      const url = new URL(request.url);
      expect(url.searchParams.get("sku_id")).toBe(sku);
      expect(url.searchParams.get("page")).toBe("1");
      expect(url.searchParams.get("per_page")).toBe("20");
      return HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            ...quote("9"),
            comparison_status: "unknown",
            comparison_reason: "criteria_unapproved",
          },
        ],
        pagination: {
          current_page: 1,
          per_page: 20,
          total: 1,
          last_page: 1,
          has_more: false,
        },
      });
    }),
  );
  render(
    <DistributorQuotePanel
      access={{
        read_operations: ["F07-API-006", "F07-API-009"],
        write_operations: [],
      }}
      scope="staff:session-a"
    />,
  );
  await screen.findByText("123.450000");
  expect(requests[0]).toContain("page=1");
  expect(requests[0]).toContain("per_page=20");
  fireEvent.click(screen.getByRole("button", { name: "Next" }));
  await waitFor(() =>
    expect(requests.some((query) => query.includes("page=2"))).toBe(true),
  );
  fireEvent.change(screen.getByLabelText("Public SKU ID"), {
    target: { value: sku },
  });
  fireEvent.click(screen.getByRole("button", { name: "Compare facts" }));
  expect(
    await screen.findByText("Unknown — criteria not approved"),
  ).toBeTruthy();
  expect(screen.queryByText(/recommended|winner/i)).toBeNull();
});

it("does not mount financial quotation data without an exact projected operation", async () => {
  await localization.changeLanguage("en");
  const request = vi.fn();
  server.use(http.get("*/api/v1/admin/distributor-quotes", request));
  render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor quotations" }),
  ).toBeNull();
  await waitFor(() => expect(request).not.toHaveBeenCalled());
});

it("keeps the exact-ID detail journey reachable to detail-only users", async () => {
  await localization.changeLanguage("en");
  const list = vi.fn();
  const detail = vi.fn(() =>
    HttpResponse.json({ status: true, message: "", data: quote("7") }),
  );
  server.use(
    http.get("*/api/v1/admin/distributor-quotes", list),
    http.get("*/api/v1/admin/distributor-quotes/7", detail),
  );
  render(
    <DistributorQuotePanel
      access={{ read_operations: ["F07-API-007"], write_operations: [] }}
      scope="staff:session-detail-only"
    />,
  );
  fireEvent.change(screen.getByLabelText("Quotation ID"), {
    target: { value: "7" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Read detail" }));
  expect(
    await screen.findByText(
      "123.450000 EGP · 2026-12-08 · supplier stated pack",
    ),
  ).toBeTruthy();
  expect(list).not.toHaveBeenCalled();
  expect(detail).toHaveBeenCalledTimes(1);
});
