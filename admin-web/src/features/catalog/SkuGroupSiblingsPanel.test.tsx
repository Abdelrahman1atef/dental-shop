import { cleanup, render, screen } from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import type { Sku } from "./catalogApi";
import { SkuGroupSiblingsPanel } from "./SkuGroupSiblingsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const ID = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
const SIBLING = "01ARZ3NDEKTSV4RRFFQ69G5FAW";

const sku = (overrides: Partial<Sku> = {}): Sku =>
  ({
    id: ID,
    sku_code: "GROUP-ME",
    category_id: "1",
    product_group_id: "12",
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch",
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft",
    current_price: null,
    currency: "EGP",
    version: 1,
    images: [],
    documents: [],
    ...overrides,
  }) as Sku;

const renderPanel = (row: Sku) => {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <SkuGroupSiblingsPanel sku={row} scope="group-test:session" />
    </QueryClientProvider>,
  );
};

it("lists the group's other SKUs through the filter, and marks the one on screen", async () => {
  await localization.changeLanguage("en");
  const seen: string[] = [];
  server.use(
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const url = new URL(request.url);
      seen.push(`${url.searchParams.get("product_group_id")}`);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [
          { ...sku(), id: ID, sku_code: "GROUP-ME" },
          { ...sku(), id: SIBLING, sku_code: "GROUP-SIBLING" },
        ],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 2,
          has_more: false,
        },
      });
    }),
  );
  renderPanel(sku());
  await screen.findByText("GROUP-SIBLING");
  // The filter is the whole point: the read asks for the group rather than filtering a page in the client.
  expect(seen).toEqual(["12"]);
  expect(screen.getByText("GROUP-ME")).not.toBeNull();
  expect(screen.getAllByText("This one")).toHaveLength(1);
});

it("says a group of one has nothing else in it, and keeps the SKU itself as the anchor", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [{ ...sku(), id: ID, sku_code: "GROUP-ME" }],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
  );
  renderPanel(sku());
  await screen.findByText("GROUP-ME");
  // A filter that returns only the SKU on screen cannot render an empty list, so the sentence has to come from
  // the group being this small.
  expect(
    screen.getByText("No other product is in this group yet."),
  ).not.toBeNull();
  expect(screen.getAllByText("This one")).toHaveLength(1);
});

it("says a product is in no group without asking for one", async () => {
  await localization.changeLanguage("en");
  let requests = 0;
  server.use(
    http.get("*/api/v1/admin/skus", () => {
      requests++;
      return HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 0,
          has_more: false,
        },
      });
    }),
  );
  renderPanel(sku({ product_group_id: null }));
  expect(screen.getByText("This product is not in a group.")).not.toBeNull();
  await new Promise((resolve) => setTimeout(resolve, 25));
  expect(requests).toBe(0);
});

it("says a group cannot be listed when the account lacks the read", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json(
        { status: false, message: "Denied", code: "FORBIDDEN", data: null },
        { status: 403 },
      ),
    ),
  );
  renderPanel(sku());
  await screen.findByText("This account cannot list a product group.");
});
