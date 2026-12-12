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

const listPage = (status: "open" | "review" | "closed") => ({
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
        status,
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
});

const detailPage = (status: "open" | "review" | "closed") => ({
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
      status,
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
});

it("shows no count commands to a read-only grant", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("review") as never);
  vi.spyOn(countsApi, "adjustments").mockResolvedValue(
    listPage("review") as never,
  );
  vi.spyOn(countsApi, "count").mockResolvedValue(detailPage("review") as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-011", "F06-API-016"],
        write_operations: [],
      }}
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("SC-7 — review");
  // The detail is loaded and the line is listed, so the absence below is real.
  expect(screen.getByRole("button", { name: "11" })).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Create count" })).toBeNull();
  expect(
    screen.queryByRole("button", { name: "Dispute this line" }),
  ).toBeNull();
  expect(screen.queryByRole("button", { name: "Record recount" })).toBeNull();
});

it("shows the dispute control to a maker holding F06-API-021", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("review") as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detailPage("review") as never);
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
  expect(
    screen.getByRole("button", { name: "Dispute this line" }),
  ).toBeTruthy();
});

it("raises a dispute with the count etag and the selected line", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("review") as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detailPage("review") as never);
  const raise = vi
    .spyOn(countsApi, "raiseDispute")
    .mockResolvedValue(detailPage("review") as never);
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

it("submits an open count with the current etag", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("open") as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detailPage("open") as never);
  const submit = vi
    .spyOn(countsApi, "submit")
    .mockResolvedValue(detailPage("review") as never);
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
  await screen.findByText("SC-7 — open");
  fireEvent.click(screen.getByRole("button", { name: "Submit for review" }));
  await waitFor(() => expect(submit).toHaveBeenCalledTimes(1));
  const [countId, ifMatch] = submit.mock.calls[0];
  expect(countId).toBe("7");
  expect(ifMatch).toBe('"v3-stock-count-7-v1"');
});

it("creates a count from the lot list with a fresh idempotency key", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("review") as never);
  vi.spyOn(countsApi, "lots").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          id: "5",
          internal_code: "LOT-5",
          sku_id: "AAAAAAAAAAAAAAAAAAAAAAAAAA",
          blocked: false,
          stock: { released_qty: 10, quarantine_qty: 0, blocked_qty: 0 },
        },
      ],
      pagination: {
        current_page: 1,
        per_page: 50,
        last_page: 1,
        total: 1,
        has_more: false,
      },
    },
  } as never);
  const create = vi
    .spyOn(countsApi, "create")
    .mockResolvedValue(detailPage("open") as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-010"],
        write_operations: ["F06-API-012"],
      }}
    />,
  );
  // The lot list replaces the raw id field when the grant can read lots.
  const lot = await screen.findByLabelText("Lot");
  fireEvent.change(lot, { target: { value: "5" } });
  fireEvent.change(screen.getByLabelText("Counted quantity"), {
    target: { value: "8" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Create count" }));
  await waitFor(() => expect(create).toHaveBeenCalledTimes(1));
  const [body, key] = create.mock.calls[0];
  expect(body).toEqual({
    items: [{ lot_id: "5", bucket: "released", counted_qty: 8 }],
  });
  expect(key).toMatch(/^[0-9a-f-]{36}$/);
});

it("offers resolve only on a review count", async () => {
  await english();
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("closed") as never);
  vi.spyOn(countsApi, "count").mockResolvedValue(detailPage("closed") as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-011"],
        write_operations: ["F06-API-022"],
      }}
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("SC-7 — closed");
  expect(screen.queryByRole("button", { name: "Resolve dispute" })).toBeNull();
});

it("offers reject only to the operation that owns it", async () => {
  await english();
  const adjustments = {
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          id: "21",
          count_line_id: "11",
          quantity_delta: "-2",
          requested_by: "1",
          checker_id: null,
          approval_id: null,
          status: "pending",
          movement_id: null,
          reason: "Short count",
          version: 1,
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
  vi.spyOn(countsApi, "counts").mockResolvedValue(listPage("review") as never);
  vi.spyOn(countsApi, "adjustments").mockResolvedValue(adjustments as never);
  render(
    <CountsPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-010", "F06-API-016"],
        write_operations: ["F06-API-019"],
      }}
    />,
  );
  expect(await screen.findByRole("button", { name: "Approve" })).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Reject" })).toBeNull();
});
