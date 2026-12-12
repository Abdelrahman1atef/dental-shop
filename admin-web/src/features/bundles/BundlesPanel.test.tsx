import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { bundlesApi } from "./bundlesApi";
import { BundlesPanel } from "./BundlesPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const listPage = (rows: Array<Record<string, unknown>>) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: rows,
    pagination: {
      current_page: 1,
      per_page: 30,
      last_page: 1,
      total: rows.length,
      has_more: false,
    },
  },
});

const row = {
  id: "5",
  code: "BND-1",
  name_ar: "حزمة",
  name_en: "Starter kit",
  status: "draft",
  version: 2,
  items: [
    { sku_id: "11", quantity: 2 },
    { sku_id: "12", quantity: 1 },
  ],
};

it("renders nothing without either bundle operation", async () => {
  await english();
  const list = vi.spyOn(bundlesApi, "list");
  const { container } = render(
    <BundlesPanel access={{ read_operations: [], write_operations: [] }} />,
  );
  expect(container.innerHTML).toBe("");
  expect(list).not.toHaveBeenCalled();
});

it("lists bundle drafts with their composition", async () => {
  await english();
  vi.spyOn(bundlesApi, "list").mockResolvedValue(listPage([row]) as never);
  render(
    <BundlesPanel
      access={{ read_operations: ["F10-API-008"], write_operations: [] }}
    />,
  );
  expect(await screen.findByText("BND-1")).toBeTruthy();
  expect(screen.getByText("Starter kit")).toBeTruthy();
  expect(screen.getAllByText("2").length).toBeGreaterThan(0);
  expect(screen.queryByText("Create draft")).toBeNull();
});

it("shows the empty state rather than inventing a bundle", async () => {
  await english();
  vi.spyOn(bundlesApi, "list").mockResolvedValue(listPage([]) as never);
  render(
    <BundlesPanel
      access={{ read_operations: ["F10-API-008"], write_operations: [] }}
    />,
  );
  expect(await screen.findByText("No bundle drafts yet.")).toBeTruthy();
});

it("creates a draft with the composition the operation expects", async () => {
  await english();
  vi.spyOn(bundlesApi, "list").mockResolvedValue(listPage([]) as never);
  const create = vi
    .spyOn(bundlesApi, "create")
    .mockResolvedValue(listPage([row]) as never);
  render(
    <BundlesPanel
      access={{
        read_operations: ["F10-API-008"],
        write_operations: ["F10-API-010"],
      }}
    />,
  );
  fireEvent.change(screen.getByLabelText("Code"), {
    target: { value: "BND-1" },
  });
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "حزمة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Starter kit" },
  });
  fireEvent.change(screen.getByLabelText("SKU"), { target: { value: "11" } });
  fireEvent.change(screen.getByLabelText("Quantity"), {
    target: { value: "2" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Create draft" }));
  await waitFor(() => expect(create).toHaveBeenCalled());
  expect(create.mock.calls[0][0]).toEqual({
    code: "BND-1",
    name_ar: "حزمة",
    name_en: "Starter kit",
    items: [{ sku_id: "11", quantity: 2 }],
  });
});

it("offers no price or discount control anywhere", async () => {
  await english();
  vi.spyOn(bundlesApi, "list").mockResolvedValue(listPage([row]) as never);
  render(
    <BundlesPanel
      access={{
        read_operations: ["F10-API-008"],
        write_operations: ["F10-API-010", "F10-API-011"],
      }}
    />,
  );
  await screen.findByText("BND-1");
  for (const forbidden of ["Price", "Discount", "Campaign", "Activate"]) {
    expect(screen.queryByLabelText(forbidden)).toBeNull();
    expect(screen.queryByRole("button", { name: forbidden })).toBeNull();
  }
});
