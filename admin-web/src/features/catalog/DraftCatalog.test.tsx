import { cleanup, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { DraftCatalog } from "./DraftCatalog";

const pagination = {
  current_page: 1,
  per_page: 20,
  last_page: 1,
  total: 1,
  has_more: false,
};

it("loads authorized catalog projections through the real API transport", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [{ id: "1", parent_id: null, name_ar: "فئة", name_en: "Category", regulatory_class: null, active: false, version: 1 }],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );

  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(<QueryClientProvider client={client}><DraftCatalog access={{ read_operations: ["F02-API-007", "F02-API-011"], write_operations: [] }} /></QueryClientProvider>);

  expect(await screen.findByText("Category")).toBeTruthy();
  expect(screen.getByText("No SKUs found.")).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Save category" })).toBeNull();
});

it("fails closed when no catalog read operation is granted", () => {
  cleanup();
  const client = new QueryClient();
  render(<QueryClientProvider client={client}><DraftCatalog access={{ read_operations: [], write_operations: ["F02-API-009"] }} /></QueryClientProvider>);
  expect(screen.queryByRole("region", { name: "Draft catalog" })).toBeNull();
});
