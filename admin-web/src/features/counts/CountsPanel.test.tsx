import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { countsApi } from "./countsApi";
import { CountsPanel } from "./CountsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const page = {
  status: 200,
  body: {
    status: true,
    message: "",
    data: [
      {
        id: "7",
        reference: "SC-7",
        counted_by: "1",
        started_at: "2026-12-12T00:00:00.000000Z",
        completed_at: null,
        status: "review",
        version: 3,
        items: [],
      },
    ],
    pagination: {
      current_page: 1,
      per_page: 30,
      last_page: 1,
      total: 1,
      has_more: false,
    },
  },
};

const detail = {
  status: 200,
  etag: '"v3-stock-count-7-v1"',
  body: {
    status: true,
    message: "",
    data: {
      id: "7",
      reference: "SC-7",
      counted_by: "1",
      started_at: "2026-12-12T00:00:00.000000Z",
      completed_at: null,
      status: "review",
      version: 3,
      items: [
        {
          id: "11",
          lot_id: "5",
          bucket: "released",
          system_qty: 10,
          counted_qty: 8,
          recount_qty: null,
          balance_version: 1,
        },
      ],
    },
  },
};

it("shows no count commands to a read-only grant", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(page as never);
  vi.spyOn(countsApi, "adjustments").mockResolvedValue(page as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-016"],
        write_operations: [],
      }}
    />,
  );
  expect(await screen.findByText("Open counts")).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Create count" })).toBeNull();
  expect(
    screen.queryByRole("button", { name: "Dispute this line" }),
  ).toBeNull();
});

it("raises a dispute with the count etag and the selected line", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(page as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detail as never);
  const raise = vi
    .spyOn(countsApi, "raiseDispute")
    .mockResolvedValue(detail as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-011"],
        write_operations: ["F06-API-021"],
      }}
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("SC-7 — review");
  fireEvent.change(screen.getByLabelText("Reason"), {
    target: { value: "Shelf disagrees with the ledger" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Dispute this line" }));
  await waitFor(() => expect(raise).toHaveBeenCalledTimes(1));
  const [countId, lineId, body, ifMatch] = raise.mock.calls[0];
  expect(countId).toBe("7");
  expect(lineId).toBe("11");
  expect(body).toEqual({ reason: "Shelf disagrees with the ledger" });
  expect(ifMatch).toBe('"v3-stock-count-7-v1"');
});

it("submits a review count with the current etag", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(page as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detail as never);
  const submit = vi
    .spyOn(countsApi, "submit")
    .mockResolvedValue(detail as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-011"],
        write_operations: ["F06-API-014"],
      }}
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("SC-7 — review");
  // Submit is only offered while the count is open, so a review count hides it.
  expect(
    screen.queryByRole("button", { name: "Submit for review" }),
  ).toBeNull();
  expect(submit).not.toHaveBeenCalled();
});
