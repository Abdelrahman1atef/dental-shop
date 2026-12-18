import {
  render,
  screen,
  fireEvent,
  cleanup,
  waitFor,
} from "@testing-library/react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { catalogApi } from "./catalogApi";
import { supplierApi } from "./supplierApi";
import { DraftCatalog } from "./DraftCatalog";
const row = {
  id: "9",
  supplier: "Lab",
  status: "pending",
  name_ar: "مرآة",
  name_en: "Mirror",
  brand: "Synthetic",
  sku_code: "DM-5",
  pack_variant: "Single",
};
const page = (data: unknown[]) =>
  ({
    body: {
      data,
      pagination: {
        current_page: 1,
        last_page: 1,
        total: data.length,
        per_page: 20,
        has_more: false,
      },
    },
  }) as never;
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});
async function setup(write = true) {
  await localization.changeLanguage("en");
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    page([{ id: "1", name_en: "Instruments", name_ar: "أدوات" }]),
  );
  vi.spyOn(catalogApi, "skus").mockResolvedValue(page([]));
  vi.spyOn(supplierApi, "inbox").mockResolvedValue(page([row]));
  render(
    <QueryClientProvider client={new QueryClient()}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011"],
          write_operations: write ? ["F02-API-013"] : [],
        }}
        scope="reviewer:test"
      />
    </QueryClientProvider>,
  );
}
it("opens a prefilled review without creating a product and clears it when hidden", async () => {
  await setup();
  const create = vi.spyOn(catalogApi, "createSku");
  fireEvent.click(screen.getByText("Suppliers"));
  fireEvent.click(await screen.findByText("Review product"));
  expect(screen.getByDisplayValue("DM-5")).toBeTruthy();
  expect(screen.getByDisplayValue("Mirror")).toBeTruthy();
  expect(
    (screen.getByLabelText("SKU category") as HTMLSelectElement).value,
  ).toBe("");
  expect(create).not.toHaveBeenCalled();
  fireEvent(window, new Event("pagehide"));
  await waitFor(() => expect(screen.queryByDisplayValue("DM-5")).toBeNull());
});
it("hides intake for readers", async () => {
  await setup(false);
  expect(screen.queryByText("Suppliers")).toBeNull();
  expect(supplierApi.inbox).not.toHaveBeenCalled();
});
it("shows an issued key once and clears it on navigation", async () => {
  await setup();
  vi.spyOn(supplierApi, "accounts").mockResolvedValue(page([]));
  vi.spyOn(supplierApi, "issue").mockResolvedValue({} as never);
  fireEvent.click(screen.getByText("Suppliers"));
  fireEvent.click(await screen.findByText("Supplier accounts"));
  fireEvent.change(screen.getByLabelText("Supplier name"), {
    target: { value: "Example" },
  });
  fireEvent.click(screen.getByText("Create account"));
  await screen.findByText("Hide key");
  expect(document.querySelector("code")?.textContent).toMatch(/^[a-f0-9]{64}$/);
  fireEvent.click(screen.getByText("Product submissions"));
  expect(document.querySelector("code")).toBeNull();
});
