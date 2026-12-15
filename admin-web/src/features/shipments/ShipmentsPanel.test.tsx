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
import { shipmentsApi } from "./shipmentsApi";
import { ShipmentsPanel } from "./ShipmentsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const read = {
  read_operations: ["F05-API-010", "F05-API-011"],
  write_operations: [],
};

const summary = {
  id: "1",
  order_id: "101",
  order_number: "ORD-1",
  carrier_code: "aramex",
  carrier_reference: "AWB-1",
  handover_at: "2026-12-10T09:00:00Z",
  dispatched_at: "2026-12-10T08:59:00Z",
};

const page = (rows: unknown[]) => ({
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

const detail = {
  ...summary,
  dispatched_by: "7",
  evidence: {
    id: "9",
    document_type: "dispatch_handover" as const,
    original_name: "handover.png",
    mime_type: "image/png",
    byte_size: 8,
    staged_at: "2026-12-10T08:00:00Z",
    consumed_at: "2026-12-10T09:00:00Z",
    state: "consumed" as const,
  },
};

it("renders nothing without the shipment read operation", async () => {
  await english();
  const list = vi.spyOn(shipmentsApi, "list");
  const { container } = render(
    <ShipmentsPanel access={{ read_operations: [], write_operations: [] }} />,
  );
  expect(container.innerHTML).toBe("");
  expect(list).not.toHaveBeenCalled();
});

it("lists shipments and offers nothing that writes", async () => {
  await english();
  vi.spyOn(shipmentsApi, "list").mockResolvedValue(page([summary]) as never);
  render(<ShipmentsPanel access={read} />);

  expect(await screen.findByText("ORD-1")).toBeTruthy();
  // The slice is a read: no handover, no retry, no status edit, no form.
  expect(screen.queryByRole("form")).toBeNull();
  expect(
    screen.queryByRole("button", { name: /handover|dispatch|retry|edit/i }),
  ).toBeNull();
});

it("shows the handover document, its staging and its consumption as one fact", async () => {
  await english();
  vi.spyOn(shipmentsApi, "list").mockResolvedValue(page([summary]) as never);
  vi.spyOn(shipmentsApi, "detail").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
  } as never);
  render(<ShipmentsPanel access={read} />);

  fireEvent.click(await screen.findByText("ORD-1"));

  const article = await screen.findByRole("article", {
    name: "Shipment detail",
  });
  expect(article.textContent).toContain("handover.png");
  expect(article.textContent).toContain("2026-12-10T08:00:00Z");
  expect(article.textContent).toContain("2026-12-10T09:00:00Z");
});

it("says the record cannot be shown when the server refuses it", async () => {
  await english();
  vi.spyOn(shipmentsApi, "list").mockResolvedValue(page([summary]) as never);
  vi.spyOn(shipmentsApi, "detail").mockRejectedValue(
    new ApiError(
      "http",
      "GET",
      409,
      undefined,
      undefined,
      "INVALID_STATE_TRANSITION",
    ),
  );
  render(<ShipmentsPanel access={read} />);

  fireEvent.click(await screen.findByText("ORD-1"));

  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain(
      "was not consumed by its own handover",
    ),
  );
  expect(screen.queryByRole("article")).toBeNull();
});

it("passes only the filters that were typed", async () => {
  await english();
  const list = vi
    .spyOn(shipmentsApi, "list")
    .mockResolvedValue(page([summary]) as never);
  render(<ShipmentsPanel access={read} />);

  fireEvent.change(screen.getByLabelText("Carrier"), {
    target: { value: "bosta" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Load" }));

  await waitFor(() =>
    expect(list).toHaveBeenLastCalledWith({
      per_page: 30,
      carrier_code: "bosta",
    }),
  );
});
