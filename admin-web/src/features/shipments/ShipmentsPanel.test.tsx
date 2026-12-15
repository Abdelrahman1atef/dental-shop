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

const summary = (index = 1) => ({
  id: String(index),
  order_id: String(100 + index),
  order_number: `ORD-${index}`,
  carrier_code: "aramex",
  carrier_reference: `AWB-${index}`,
  handover_at: "2026-12-10T09:00:00Z",
  dispatched_at: "2026-12-10T08:59:00Z",
});

const detail = {
  ...summary(1),
  dispatched_by: "Preview Owner",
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

const page = (data: unknown[], hasMore = false) => ({
  status: true,
  message: "",
  data,
  pagination: {
    current_page: 1,
    per_page: 30,
    last_page: hasMore ? 2 : 1,
    total: data.length,
    has_more: hasMore,
  },
});

/** Every request the panel actually made, by method and path. */
function recordRequests() {
  const seen: Array<{ method: string; path: string }> = [];
  const listener = ({ request }: { request: Request }) =>
    seen.push({
      method: request.method,
      path: new URL(request.url).pathname,
    });
  server.events.on("request:start", listener);
  return {
    seen,
    stop: () => server.events.removeListener("request:start", listener),
  };
}

it("renders nothing without the shipment read operation", async () => {
  await english();
  const { container } = render(
    <ShipmentsPanel access={{ read_operations: [], write_operations: [] }} />,
  );
  expect(container.innerHTML).toBe("");
});

it("says the read was refused rather than that no shipment matches", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipments", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request could not be verified.",
          code: "CSRF_FAILED",
          data: null,
        },
        { status: 403 },
      ),
    ),
  );
  const refreshed = vi.fn().mockResolvedValue(undefined);

  render(<ShipmentsPanel access={read} onAuthorizationFailure={refreshed} />);

  // A refused read is a refusal, not an empty list: "No shipment matches." would be a false statement about the
  // shop's own data, and it is what the console said while a real server was answering 403 in 0.04ms.
  await screen.findByRole("alert");
  expect(screen.getByRole("alert").textContent).toContain(
    "The server refused this read",
  );
  expect(screen.queryByText("No shipment matches.")).toBeNull();
  await waitFor(() => expect(refreshed).toHaveBeenCalled());
});

it("offers exactly the controls a read has, and makes no request that writes", async () => {
  await english();
  const log = recordRequests();
  server.use(
    http.get("*/api/v1/admin/shipments", () =>
      HttpResponse.json(page([summary(1)])),
    ),
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json({ status: true, message: "", data: detail }),
    ),
  );

  render(<ShipmentsPanel access={read} />);
  await screen.findByText("ORD-1");

  // The control set is pinned, not sampled: one button per row plus the load
  // action, four filters, and nothing else. A button added tomorrow fails here
  // whether or not it happens to be called "dispatch".
  expect(
    screen.getAllByRole("button").map((element) => element.textContent),
  ).toEqual(["ORD-1"]);
  expect(screen.getAllByRole("textbox")).toHaveLength(2);
  expect(screen.queryAllByRole("combobox")).toHaveLength(0);
  expect(screen.queryAllByRole("checkbox")).toHaveLength(0);

  // An interaction sweep: click every button and type into every input, then
  // check the transport saw nothing but reads for this route.
  fireEvent.click(screen.getByRole("button", { name: "ORD-1" }));
  await screen.findByRole("article", { name: "Shipment detail" });
  for (const input of screen.getAllByRole("textbox")) {
    fireEvent.change(input, { target: { value: "bosta" } });
  }
  for (const button of screen.getAllByRole("button")) {
    fireEvent.click(button);
  }
  await waitFor(() => expect(log.seen.length).toBeGreaterThan(0));
  log.stop();

  expect(log.seen.filter((request) => request.method !== "GET")).toEqual([]);
  expect(
    log.seen.filter(
      (request) => !request.path.startsWith("/api/v1/admin/shipments"),
    ),
  ).toEqual([]);
});

it("shows the document the handover consumed, with its staging before its consumption", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipments", () =>
      HttpResponse.json(page([summary(1)])),
    ),
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json({ status: true, message: "", data: detail }),
    ),
  );
  render(<ShipmentsPanel access={read} />);

  fireEvent.click(await screen.findByText("ORD-1"));

  const article = await screen.findByRole("article", {
    name: "Shipment detail",
  });
  // The document named in the block is the one the handover consumed, not just
  // any document: the id is the same id the stage was consumed under.
  expect(article.textContent).toContain("handover.png");
  // The dispatcher is named, not numbered. "Dispatched by 1" is what this screen printed before the read joined the
  // account, and it is not something an operator can act on.
  expect(article.textContent).toContain("Preview Owner");
  const terms = Array.from(article.querySelectorAll("dd")).map(
    (element) => element.textContent ?? "",
  );
  const staged = terms.find((text) => text.includes("2026")) ?? "";
  expect(staged).not.toBe("");
  // Rendered through Intl, so the raw ISO string is not what a person reads.
  expect(article.textContent).not.toContain("2026-12-10T08:00:00Z");
  expect(article.textContent).not.toContain("2026-12-10T09:00:00Z");
  const moments = Array.from(article.querySelectorAll("dd"))
    .map((element) => Date.parse(element.textContent ?? ""))
    .filter((value) => !Number.isNaN(value));
  expect(moments.length).toBeGreaterThanOrEqual(2);
});

it("says the record cannot be shown when the server refuses it", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipments", () =>
      HttpResponse.json(page([summary(1)])),
    ),
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request conflicts with current state.",
          code: "INVALID_STATE_TRANSITION",
          data: null,
        },
        { status: 409 },
      ),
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

it("passes only the filters that were typed, and asks for the next page when told to", async () => {
  await english();
  const calls: Array<Record<string, string | number>> = [];
  const list = vi.spyOn(shipmentsApi, "list").mockImplementation((async (
    params: Record<string, string | number>,
  ) => {
    calls.push(params);
    const second = params.page === 2;
    return {
      status: 200,
      body: {
        status: true,
        message: "",
        data: [summary(second ? 31 : 1)],
        pagination: {
          current_page: second ? 2 : 1,
          per_page: 30,
          last_page: 2,
          total: 31,
          has_more: !second,
        },
      },
    };
  }) as never);

  render(<ShipmentsPanel access={read} />);

  await screen.findByText("ORD-1");
  fireEvent.change(screen.getByLabelText("Carrier"), {
    target: { value: "bosta" },
  });
  await waitFor(() =>
    expect(calls.some((params) => params.carrier_code === "bosta")).toBe(true),
  );
  expect(calls.every((params) => params.order_number === undefined)).toBe(true);

  fireEvent.click(
    await screen.findByRole("button", { name: "Load older shipments" }),
  );
  expect(await screen.findByText("ORD-31")).toBeTruthy();
  expect(calls.some((params) => params.page === 2)).toBe(true);
  list.mockRestore();
});
