import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { landedCostsApi } from "./landedCostsApi";
import { LandedCostsPanel } from "./LandedCostsPanel";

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
  id: "11",
  receipt_line_id: "4",
  cost_type: "freight",
  amount: "1500.00",
  currency: "EGP",
  allocation_basis: "Freight invoice total for this receipt",
  evidence_id: "9",
  original_allocation_id: null,
};

it("renders nothing without either landed-cost operation", async () => {
  await english();
  const list = vi.spyOn(landedCostsApi, "list");
  const { container } = render(
    <LandedCostsPanel
      scope="staff:session"
      access={{ read_operations: [], write_operations: [] }}
    />,
  );
  expect(container.innerHTML).toBe("");
  expect(list).not.toHaveBeenCalled();
});

it("lists the captured costs for a receipt line", async () => {
  await english();
  const list = vi
    .spyOn(landedCostsApi, "list")
    .mockResolvedValue(listPage([row]) as never);
  render(
    <LandedCostsPanel
      scope="staff:session"
      access={{ read_operations: ["F07-API-018"], write_operations: [] }}
    />,
  );
  await waitFor(() => expect(list).toHaveBeenCalled());
  expect(await screen.findByText("1500.00 EGP")).toBeTruthy();
  expect(
    screen.getByText("Freight invoice total for this receipt"),
  ).toBeTruthy();
  expect(screen.queryByText("Record a cost")).toBeNull();
});

it("shows the absent state instead of a zero when no cost exists", async () => {
  await english();
  vi.spyOn(landedCostsApi, "list").mockResolvedValue(listPage([]) as never);
  render(
    <LandedCostsPanel
      scope="staff:session"
      access={{ read_operations: ["F07-API-018"], write_operations: [] }}
    />,
  );
  expect(
    await screen.findByText("No cost recorded for this line."),
  ).toBeTruthy();
  expect(screen.queryByText("0.00 EGP")).toBeNull();
});

it("captures a cost with the exact body the operation expects", async () => {
  await english();
  vi.spyOn(landedCostsApi, "list").mockResolvedValue(listPage([]) as never);
  const capture = vi
    .spyOn(landedCostsApi, "capture")
    .mockResolvedValue(listPage([row]) as never);
  render(
    <LandedCostsPanel
      scope="staff:session"
      access={{
        read_operations: ["F07-API-018"],
        write_operations: ["F07-API-019"],
      }}
    />,
  );
  fireEvent.change(screen.getByLabelText("Receipt line"), {
    target: { value: "4" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "1500.00" },
  });
  fireEvent.change(screen.getByLabelText("Basis on the document"), {
    target: { value: "Freight invoice total for this receipt" },
  });
  fireEvent.change(screen.getByLabelText("Evidence document"), {
    target: { value: "9" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));
  await waitFor(() => expect(capture).toHaveBeenCalled());
  expect(capture.mock.calls[0][0]).toEqual({
    receipt_line_id: "4",
    cost_type: "freight",
    amount: "1500.00",
    currency: "EGP",
    allocation_basis: "Freight invoice total for this receipt",
    evidence_id: "9",
    original_allocation_id: null,
  });
});
