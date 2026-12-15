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
import { costsApi } from "./costsApi";
import { ShipmentCostsPanel } from "./ShipmentCostsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const readOnly = { read_operations: ["F11-API-005"], write_operations: [] };

const both = {
  read_operations: ["F11-API-005"],
  write_operations: ["F11-API-006"],
};

const row = (index = 1, amount: string | null = "45.00") => ({
  id: String(index),
  shipment_id: String(10 + index),
  cost_type: `type_${index}`,
  amount,
  currency: "EGP",
  evidence_id: amount === null ? null : "9",
  recorded_by: "7",
  recorded_at: "2026-12-14T10:00:00Z",
});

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

/** Every request the panel made, by method and path. */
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

it("renders nothing without the cost read operation", async () => {
  await english();
  const { container } = render(
    <ShipmentCostsPanel
      access={{ read_operations: [], write_operations: [] }}
    />,
  );
  expect(container.innerHTML).toBe("");
});

it("offers a read-only grant the list and no way to record", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([row(1)])),
    ),
  );

  render(<ShipmentCostsPanel access={readOnly} />);
  await screen.findByText("type_1");

  // Pinned, not sampled: two filters and nothing else that submits. A record
  // button added for a grant that cannot write fails here.
  expect(screen.queryAllByRole("button")).toHaveLength(0);
  expect(screen.getAllByRole("textbox")).toHaveLength(2);
  expect(screen.queryByRole("combobox")).toBeNull();
});

it("shows an unknown amount as unknown and never as zero", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([row(1, null), row(2, "45.00")])),
    ),
  );

  render(<ShipmentCostsPanel access={readOnly} />);
  await screen.findByText("type_1");

  // "We do not know what this delivery cost" is a fact of its own. A zero here
  // would be counted as a figure the shop actually spent.
  const unknown = screen.getByText("type_1").closest("tr");
  expect(unknown?.textContent).toContain("Unknown");
  expect(unknown?.textContent).not.toContain("0.00");
  const known = screen.getByText("type_2").closest("tr");
  expect(known?.textContent).toContain("45.00");
  expect(known?.textContent).toContain("EGP");
});

it("sends only the filters that were typed", async () => {
  await english();
  const calls: Array<Record<string, string | number>> = [];
  vi.spyOn(costsApi, "listShipmentCosts").mockImplementation((async (
    params: Record<string, string | number>,
  ) => {
    calls.push(params);
    return {
      status: 200,
      body: {
        status: true,
        message: "",
        data: [row(1)],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      },
    };
  }) as never);

  render(<ShipmentCostsPanel access={readOnly} />);
  await screen.findByText("type_1");
  expect(calls[0]).toEqual({ per_page: 30, page: 1 });

  fireEvent.change(screen.getByLabelText("Filter by shipment"), {
    target: { value: "11" },
  });
  await waitFor(() =>
    expect(calls.some((params) => params.shipment_id === "11")).toBe(true),
  );
  // The cost type was never typed, so it is never sent: an empty filter is not
  // an empty match.
  expect(calls.every((params) => params.cost_type === undefined)).toBe(true);
});

it("asks for the next page when told to", async () => {
  await english();
  const calls: Array<Record<string, string | number>> = [];
  vi.spyOn(costsApi, "listShipmentCosts").mockImplementation((async (
    params: Record<string, string | number>,
  ) => {
    calls.push(params);
    const second = params.page === 2;
    return {
      status: 200,
      body: {
        status: true,
        message: "",
        data: [row(second ? 31 : 1)],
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

  render(<ShipmentCostsPanel access={readOnly} />);
  await screen.findByText("type_1");

  fireEvent.click(
    await screen.findByRole("button", { name: "Load older costs" }),
  );
  expect(await screen.findByText("type_31")).toBeTruthy();
  expect(calls.some((params) => params.page === 2)).toBe(true);
});

it("records a cost with its receipt and reloads the list", async () => {
  await english();
  const bodies: unknown[] = [];
  const keys: Array<string | null> = [];
  let reads = 0;
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () => {
      reads += 1;
      return HttpResponse.json(page([row(1)]));
    }),
    http.post("*/api/v1/admin/shipment-costs", async ({ request }) => {
      bodies.push(await request.json());
      keys.push(request.headers.get("idempotency-key"));
      return HttpResponse.json(
        { status: true, message: "", data: row(2) },
        { status: 201 },
      );
    }),
  );

  render(<ShipmentCostsPanel access={both} />);
  await screen.findByText("type_1");
  const before = reads;

  fireEvent.change(screen.getByLabelText("Shipment"), {
    target: { value: "12" },
  });
  fireEvent.change(screen.getByLabelText("Cost type"), {
    target: { value: "courier_fee" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "45.00" },
  });
  fireEvent.change(screen.getByLabelText("Receipt (evidence id)"), {
    target: { value: "9" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() => expect(bodies).toHaveLength(1));
  // The body is the record, not the filter: nothing the admin typed into a
  // filter rides along into the write.
  expect(bodies[0]).toEqual({
    shipment_id: "12",
    cost_type: "courier_fee",
    amount: "45.00",
    evidence_id: "9",
  });
  // A retry of this same attempt replays instead of recording a second cost.
  expect(keys[0]).toMatch(
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i,
  );
  await waitFor(() => expect(reads).toBeGreaterThan(before));
});

it("will not send a known amount without its receipt", async () => {
  await english();
  const log = recordRequests();
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([row(1)])),
    ),
  );

  render(<ShipmentCostsPanel access={both} />);
  await screen.findByText("type_1");

  fireEvent.change(screen.getByLabelText("Shipment"), {
    target: { value: "12" },
  });
  fireEvent.change(screen.getByLabelText("Cost type"), {
    target: { value: "courier_fee" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "45.00" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain("receipt"),
  );
  log.stop();
  expect(log.seen.filter((request) => request.method === "POST")).toEqual([]);
});

it("says which fact the server refused, and records nothing itself", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([row(1)])),
    ),
    http.post("*/api/v1/admin/shipment-costs", () =>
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

  render(<ShipmentCostsPanel access={both} />);
  await screen.findByText("type_1");

  fireEvent.change(screen.getByLabelText("Shipment"), {
    target: { value: "12" },
  });
  fireEvent.change(screen.getByLabelText("Cost type"), {
    target: { value: "courier_fee" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain(
      "already recorded for this shipment",
    ),
  );
});

it("treats a forbidden list as a session that needs revalidating", async () => {
  await english();
  const onAuthorizationFailure = vi.fn(async () => undefined);
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Forbidden.",
          code: "FORBIDDEN",
          data: null,
        },
        { status: 403 },
      ),
    ),
  );

  render(
    <ShipmentCostsPanel
      access={readOnly}
      onAuthorizationFailure={onAuthorizationFailure}
    />,
  );

  await waitFor(() => expect(onAuthorizationFailure).toHaveBeenCalled());
  // The rule this replaced said a 403 is not a broken screen and the panel should say nothing. It is a refusal, and
  // saying nothing leaves "No cost matches." on the page - a false statement about the shop's own records that looks
  // like a working screen. A real server answered 403 in 0.04ms and the console said exactly that (issue #232).
  await screen.findByRole("alert");
  expect(screen.getByRole("alert").textContent).toContain(
    "The server refused this read",
  );
  expect(screen.queryByText("No cost matches.")).toBeNull();
});
