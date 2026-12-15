import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { useEffect, useRef } from "react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import {
  ordersApi,
  type AdminOrder,
  type AdminOrderDetail,
  type OrderQuery,
} from "./ordersApi";
import { OrdersPanel } from "./OrdersPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

/**
 * The detail response: the list's order plus the holds and the pick F04-API-011 now carries.
 *
 * The pick is part of the detail's wire shape whether or not the order has one, so the fixture names it: an order with
 * no pick carries `null`, and a fixture that left the key out would be testing a shape the server never sends.
 */
function detail(
  row: AdminOrder,
  holds: AdminOrderDetail["reservations"] = [],
  pick: AdminOrderDetail["pick"] = null,
) {
  return { ...row, reservations: holds, pick };
}

async function english() {
  await localization.changeLanguage("en");
}

const line = (key: string, name: string, quantity: number) => ({
  line_key: key,
  revision: 1,
  sku_id: "41",
  sku_code_snapshot: "GLV-NIT-M",
  name_ar_snapshot: name,
  name_en_snapshot: name,
  pack_snapshot: "box of 100",
  quantity,
  unit_price: "185.00",
  discount_amount: "0.00",
  tax_amount: "0.00",
  line_total: "185.00",
});

const address = {
  recipient_name: "Samir Fathy",
  mobile: "01012345678",
  street_details: "12 El Gomhoria St",
  region_code: "DK",
  region_label: "Dakahlia",
  delivery_notes: null,
  revision: 1,
};

function order(overrides: Partial<AdminOrder> & { id: string }): AdminOrder {
  return {
    order_number: `DS-${overrides.id.padStart(4, "0")}`,
    customer_id: "5",
    order_state: "created",
    payment_method: "online",
    payment_option: null,
    confirmed_at: null,
    self_cancel_until: "2026-12-12T10:30:00.000000Z",
    subtotal: "185.00",
    discount_total: "0.00",
    tax_total: "0.00",
    delivery_fee: "35.00",
    grand_total: "220.00",
    currency: "EGP",
    current_revision: 1,
    version: 1,
    created_at: "2026-12-10T09:00:00.000000Z",
    payment_state: "pending",
    delivery_state: "not_dispatched",
    refund_state: "none",
    allowed_actions: [],
    items: [line("line-1", "Nitrile gloves", 1)],
    address,
    ...overrides,
  } as AdminOrder;
}

// Three orders whose created_at order, id order and state disagree, so a
// screen that drops the sort it shows, or the state filter, renders a different
// set of rows than the one asked for.
const newest = order({
  id: "11",
  order_state: "confirmed",
  payment_state: "paid",
  delivery_state: "handed_over",
  created_at: "2026-12-12T09:00:00.000000Z",
});
const middle = order({
  id: "9",
  order_state: "confirmed",
  payment_method: "cod",
  payment_state: "unpaid",
  created_at: "2026-12-11T09:00:00.000000Z",
});
const oldest = order({
  id: "7",
  order_state: "created",
  created_at: "2026-12-10T09:00:00.000000Z",
});
const all = [oldest, middle, newest];

const page = (rows: AdminOrder[], total = rows.length, current = 1) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: rows,
    pagination: {
      current_page: current,
      per_page: 20,
      last_page: Math.max(1, Math.ceil(total / 20)),
      total,
      has_more: current < Math.max(1, Math.ceil(total / 20)),
    },
  },
});

/** Answers the way the endpoint does, so the query has to be right to match. */
function endpoint(rows: AdminOrder[], total = rows.length) {
  return (query: OrderQuery = {}) => {
    const filtered = rows.filter(
      (row) =>
        (query.order_state === undefined ||
          row.order_state === query.order_state) &&
        (query.payment_state === undefined ||
          row.payment_state === query.payment_state) &&
        (query.delivery_state === undefined ||
          row.delivery_state === query.delivery_state) &&
        (query.search === undefined ||
          query.search === "" ||
          row.order_number.includes(query.search)),
    );
    const direction = query.sort_direction === "asc" ? 1 : -1;
    const sorted = [...filtered].sort((left, right) =>
      query.sort_by === "id"
        ? (Number(left.id) - Number(right.id)) * direction
        : left.created_at.localeCompare(right.created_at) * direction,
    );
    return Promise.resolve(page(sorted, total, query.page ?? 1) as never);
  };
}

const rowNumbers = () =>
  screen
    .getAllByRole("row")
    .slice(1)
    .map((row) => within(row).getAllByRole("cell")[0]?.textContent);

it("asks only for the orders the chosen state names", async () => {
  await english();
  const list = vi
    .spyOn(ordersApi, "list")
    .mockImplementation(endpoint(all) as never);

  render(<OrdersPanel owner />);
  await screen.findByText("DS-0011");

  fireEvent.change(screen.getByLabelText(/order state filter/i), {
    target: { value: "confirmed" },
  });

  await waitFor(() =>
    expect(list.mock.lastCall?.[0]?.order_state).toBe("confirmed"),
  );
  await waitFor(() => expect(rowNumbers()).toEqual(["DS-0011", "DS-0009"]));
});

it("lists them in the direction the screen says it is sorting", async () => {
  await english();
  const list = vi
    .spyOn(ordersApi, "list")
    .mockImplementation(endpoint(all) as never);

  render(<OrdersPanel owner />);
  await waitFor(() =>
    expect(rowNumbers()).toEqual(["DS-0011", "DS-0009", "DS-0007"]),
  );

  fireEvent.change(screen.getByLabelText(/sort orders direction/i), {
    target: { value: "asc" },
  });

  await waitFor(() =>
    expect(list.mock.lastCall?.[0]?.sort_direction).toBe("asc"),
  );
  await waitFor(() =>
    expect(rowNumbers()).toEqual(["DS-0007", "DS-0009", "DS-0011"]),
  );
});

it("keeps the page it moved to instead of jumping back to the first", async () => {
  await english();
  const second = order({
    id: "31",
    order_number: "DS-0031",
    created_at: "2026-12-01T09:00:00.000000Z",
  });
  const list = vi
    .spyOn(ordersApi, "list")
    .mockImplementation((query: OrderQuery = {}) => {
      const rows = (query.page ?? 1) === 2 ? [second] : all;
      return Promise.resolve(page(rows, 23, query.page ?? 1) as never);
    });

  render(<OrdersPanel owner />);
  await screen.findByText("DS-0011");

  fireEvent.click(screen.getByRole("button", { name: /^next$/i }));

  await waitFor(() => expect(list.mock.lastCall?.[0]?.page).toBe(2));
  await screen.findByText("DS-0031");
  expect(screen.queryByText("DS-0011")).toBeNull();
});

it("sends no empty filter the endpoint would refuse", async () => {
  await english();
  let url: URL | undefined;
  server.use(
    http.get("*/api/v1/admin/orders", ({ request }) => {
      url = new URL(request.url);
      return HttpResponse.json(page(all).body);
    }),
  );

  render(<OrdersPanel owner />);
  await screen.findByText("DS-0011");

  const keys = [...(url?.searchParams.keys() ?? [])].sort();
  expect(keys).toEqual(["page", "per_page", "sort_by", "sort_direction"]);
});

it("blames the filters for an empty list only when a filter is set", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/orders", () => HttpResponse.json(page([]).body)),
  );

  render(<OrdersPanel owner />);

  await screen.findByText("No orders yet.");
  expect(screen.queryByText("No orders match these filters.")).toBeNull();

  fireEvent.change(screen.getByLabelText(/order state filter/i), {
    target: { value: "confirmed" },
  });

  await screen.findByText("No orders match these filters.");
  expect(screen.queryByText("No orders yet.")).toBeNull();
});

it("shows the lines and the address of the order it opened", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: detail(
        order({
          id: "7",
          items: [line("line-1", "Nitrile gloves", 2)],
          address: { ...address, delivery_notes: "Call before arriving" },
        }),
      ),
    },
    etag: '"order-7-v1"',
  } as never);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );

  await screen.findByText(/Samir Fathy/);
  expect(screen.getByText("Nitrile gloves")).toBeTruthy();
  expect(screen.getByText("Call before arriving")).toBeTruthy();
  expect(screen.getByText("box of 100")).toBeTruthy();
});

it("offers the owner no way to cancel an order", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: oldest },
    etag: '"order-7-v1"',
  } as never);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );

  await screen.findByText(/Samir Fathy/);
  // The projection offers no cancel on this order, so the panel shows none: the
  // command would refuse a state the projection already called terminal.
  expect(screen.queryByRole("button", { name: /cancel/i })).toBeNull();
  expect(screen.queryByLabelText(/why this order is cancelled/i)).toBeNull();
});

it("keeps the owner's commands off a staff session", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  const orderCall = vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: middle },
    etag: '"order-9-v1"',
  } as never);

  render(<OrdersPanel owner={false} />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[1]!,
  );

  await screen.findByText(/Samir Fathy/);
  expect(orderCall).toHaveBeenCalledTimes(1);
  expect(screen.queryByRole("button", { name: /record the cash/i })).toBeNull();
  expect(
    screen.queryByRole("button", { name: /show the payment screenshot/i }),
  ).toBeNull();
});

it("records the cash once and shows the state the server returned", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: middle },
    etag: '"order-9-v1"',
  } as never);
  const collect = vi.spyOn(ordersApi, "markCollected").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { ...middle, payment_state: "paid", version: 2 },
    },
    etag: '"order-9-v2"',
  } as never);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[1]!,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: /record the cash/i }),
  );

  await waitFor(() => expect(collect).toHaveBeenCalledTimes(1));
  const [id, key] = collect.mock.calls[0] as [string, string];
  expect(id).toBe("9");
  expect(key).toMatch(/^[0-9a-f-]{36}$/);
  expect(await screen.findByText(/cash recorded/i)).toBeTruthy();
  // A COD order that is already paid is not offered the command again.
  expect(screen.queryByRole("button", { name: /record the cash/i })).toBeNull();
});

it("names the reason the server refused instead of a generic failure", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: middle },
    etag: '"order-9-v1"',
  } as never);
  vi.spyOn(ordersApi, "markCollected").mockRejectedValue(
    new ApiError(
      "http",
      "POST",
      409,
      undefined,
      undefined,
      "INVALID_STATE_TRANSITION",
    ),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[1]!,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: /record the cash/i }),
  );

  expect(
    await screen.findByText(/no longer in a state that accepts this action/i),
  ).toBeTruthy();
});

it("confirms a transfer order that is still waiting, and only that one", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: oldest },
    etag: '"order-7-v1"',
  } as never);
  const confirm = vi.spyOn(ordersApi, "confirm").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { ...oldest, order_state: "confirmed", version: 2 },
    },
    etag: '"order-7-v2"',
  } as never);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: /confirm the payment/i }),
  );

  await waitFor(() => expect(confirm).toHaveBeenCalledTimes(1));
  expect(confirm.mock.calls[0]?.[0]).toBe("7");
  expect(await screen.findByText(/order confirmed/i)).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: /confirm the payment/i }),
  ).toBeNull();
});

it("asks the shell to refresh the session when the read is forbidden", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockRejectedValue(
    new ApiError("http", "GET", 403),
  );
  const refresh = vi.fn(async () => undefined);

  render(<OrdersPanel owner onAuthorizationFailure={refresh} />);

  await waitFor(() => expect(refresh).toHaveBeenCalledTimes(1));
});

it("says an order has no screenshot rather than showing a failure", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: oldest },
    etag: '"order-7-v1"',
  } as never);
  vi.spyOn(ordersApi, "paymentProof").mockRejectedValue(
    new ApiError("http", "GET", 404),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: /show the payment screenshot/i }),
  );

  expect(
    await screen.findByText(/no payment screenshot was uploaded/i),
  ).toBeTruthy();
});

/** Answers the cancel the way the endpoint does: the AdminOrder after the change. */
function cancelAnswers(after: AdminOrder) {
  const seen: Array<{
    id: string;
    key: string;
    ifMatch: string;
    reason: string;
  }> = [];
  vi.spyOn(ordersApi, "cancel").mockImplementation(
    async (idValue, key, ifMatch, reason) => {
      seen.push({ id: idValue, key, ifMatch, reason });
      return {
        status: 200,
        body: { status: true, message: "", data: after },
        etag: `"order-${after.id}-v${after.version}"`,
      } as never;
    },
  );

  return seen;
}

it("cancels an unverified order for free, with the version it read and the reason it recorded", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  // The detail and the cancel go through the real client, so this test sees the
  // headers and the body that would reach the endpoint, not just the arguments
  // the panel handed to a mocked module.
  server.use(
    http.get("*/api/v1/admin/orders/7", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: detail(
            order({
              id: "7",
              payment_state: "unpaid",
              allowed_actions: ["cancel"],
            }),
          ),
        },
        { headers: { ETag: '"order-7-v1"' } },
      ),
    ),
  );
  const seen: Array<{
    ifMatch: string | null;
    key: string | null;
    body: unknown;
  }> = [];
  server.use(
    http.post("*/api/v1/admin/orders/7/cancel", async ({ request }) => {
      seen.push({
        ifMatch: request.headers.get("If-Match"),
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: order({
            id: "7",
            order_state: "cancelled",
            payment_state: "unpaid",
            version: 2,
            allowed_actions: [],
          }),
        },
        { headers: { ETag: '"order-7-v2"' } },
      );
    }),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);

  // Before he commits, the panel says which of the two cancels this is.
  expect(
    screen.getByText(/cancelling is free and no refund is recorded/i),
  ).toBeTruthy();
  expect(screen.queryByText(/records a refund you owe/i)).toBeNull();

  const button = screen.getByRole("button", {
    name: "Cancel this order",
  }) as HTMLButtonElement;
  expect(button.disabled).toBe(true);

  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "  customer changed their mind  " },
  });
  expect(button.disabled).toBe(false);
  fireEvent.click(button);

  expect(await screen.findByText("Order cancelled.")).toBeTruthy();
  expect(seen).toHaveLength(1);
  expect(seen[0].ifMatch).toBe('"order-7-v1"');
  expect(seen[0].body).toEqual({ reason: "customer changed their mind" });
  expect(seen[0].key).toMatch(
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i,
  );
});

it("says a verified payment leaves a refund owed, and names the order total as what is owed", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: detail(
        order({
          id: "11",
          payment_state: "paid",
          order_state: "confirmed",
          grand_total: "220.00",
          allowed_actions: ["cancel"],
        }),
      ),
    },
    etag: '"order-11-v1"',
  } as never);
  cancelAnswers(
    order({
      id: "11",
      payment_state: "paid",
      order_state: "cancelled",
      refund_state: "owed",
      grand_total: "220.00",
      version: 2,
      allowed_actions: [],
    }),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);

  expect(screen.getByText(/cancelling records a refund you owe/i)).toBeTruthy();
  expect(screen.queryByText(/cancelling is free/i)).toBeNull();
  expect(screen.getAllByText(/order total/i).length).toBeGreaterThan(0);

  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "paid twice" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Cancel this order" }));

  expect(await screen.findByText("Order cancelled.")).toBeTruthy();
  // The refund is a debt he settles by hand, so it stays on the order after it.
  const refund = screen.getByText(/Owed, settled by hand/).closest("dd")!;
  // The amount is the order total, named as the order total: the projection
  // carries no separate refund number and the panel invents none.
  expect(refund.textContent).toContain("order total");
  expect(refund.textContent).toContain("220.00 EGP");
});

it("keeps the cancel shut when the order was read without a version", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  const cancelSpy = vi.spyOn(ordersApi, "cancel");
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: detail(order({ id: "7", allowed_actions: ["cancel"] })),
    },
  } as never);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);

  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "duplicate" },
  });

  const button = screen.getByRole("button", {
    name: "Cancel this order",
  }) as HTMLButtonElement;
  expect(button.disabled).toBe(true);
  expect(screen.getByRole("alert").textContent).toMatch(
    /read without a version/i,
  );
  fireEvent.click(button);
  expect(cancelSpy).not.toHaveBeenCalled();
});

it("says nothing was cancelled when the order moved since it was read", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: detail(order({ id: "7", allowed_actions: ["cancel"] })),
    },
    etag: '"order-7-v1"',
  } as never);
  vi.spyOn(ordersApi, "cancel").mockRejectedValue(
    new ApiError("http", "POST", 412),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);

  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "duplicate" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Cancel this order" }));

  expect(await screen.findByText(/nothing was cancelled/i)).toBeTruthy();
  // The order still offers the cancel, because it was not cancelled.
  expect(
    screen.getByRole("button", { name: "Cancel this order" }),
  ).toBeTruthy();
});

/** Serves the detail of order 7 with a cancel on offer, and answers the cancel. */
function servesCancellable(cancelled: AdminOrder, etag = '"order-7-v1"') {
  server.use(
    http.get("*/api/v1/admin/orders/7", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: detail(
            order({
              id: "7",
              payment_state: "unpaid",
              allowed_actions: ["cancel"],
            }),
          ),
        },
        { headers: { ETag: etag } },
      ),
    ),
    http.post("*/api/v1/admin/orders/7/cancel", () =>
      HttpResponse.json(
        { status: true, message: "", data: cancelled },
        { headers: { ETag: `"order-7-v${cancelled.version}"` } },
      ),
    ),
  );
}

const cancelledSeven = order({
  id: "7",
  order_state: "cancelled",
  payment_state: "unpaid",
  version: 2,
  allowed_actions: [],
});

it("cancels the row in the list too, not only the order it has open", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  servesCancellable(cancelledSeven);

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);
  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "duplicate" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Cancel this order" }));
  await screen.findByText("Order cancelled.");

  fireEvent.click(screen.getByRole("button", { name: "Close" }));

  // The row is the same order, so a list still saying "Created" is the screen
  // disagreeing with the cancel it just recorded.
  const row = screen.getByText("DS-0007").closest("tr")!;
  expect(row.textContent).toContain("Cancelled");
});

it("offers no cancel to a staff session the endpoint would refuse", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  servesCancellable(cancelledSeven);

  render(<OrdersPanel owner={false} />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);

  expect(
    screen.queryByRole("button", { name: "Cancel this order" }),
  ).toBeNull();
  expect(screen.queryByLabelText(/why this order is cancelled/i)).toBeNull();
});

it("sends the same key when the same cancel is retried after a lost answer", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  server.use(
    http.get("*/api/v1/admin/orders/7", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: detail(
            order({
              id: "7",
              payment_state: "unpaid",
              allowed_actions: ["cancel"],
            }),
          ),
        },
        { headers: { ETag: '"order-7-v1"' } },
      ),
    ),
  );
  const keys: Array<string | null> = [];
  let attempt = 0;
  server.use(
    http.post("*/api/v1/admin/orders/7/cancel", ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key"));
      attempt += 1;
      if (attempt === 1) {
        return HttpResponse.json(
          { status: false, message: "Server error", data: null },
          { status: 500 },
        );
      }
      return HttpResponse.json(
        { status: true, message: "", data: cancelledSeven },
        { headers: { ETag: '"order-7-v2"' } },
      );
    }),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText(/Samir Fathy/);
  fireEvent.change(screen.getByLabelText(/why this order is cancelled/i), {
    target: { value: "duplicate" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Cancel this order" }));
  await screen.findByText(/could not cancel the order/i);

  fireEvent.click(screen.getByRole("button", { name: "Cancel this order" }));
  await screen.findByText("Order cancelled.");

  expect(keys).toHaveLength(2);
  // The same decision, so the same key: a new one turns a retry into a second
  // cancel the endpoint answers with 409.
  expect(keys[0]).toBe(keys[1]);
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/i);
});

it("hands the dispatch seam the order, its own tag, and a re-read after the handover", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  const orderCall = vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: detail(order({ id: "7", order_state: "packed" }), [], {
        id: "5",
        status: "validated",
      }),
    },
    etag: '"order-7-v1"',
  } as never);
  const seam = vi.fn(
    (args: {
      order: AdminOrderDetail;
      etag: string;
      onDispatched: () => Promise<void>;
    }) => <p>{`handover seam ${args.order.id}`}</p>,
  );

  render(<OrdersPanel owner dispatchSeam={seam} />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText("handover seam 7");

  // The seam is given what the server said: the order's tag is the precondition, and the pick's status is the gate
  // the server applies, so neither is reconstructed from the order's own state.
  const args = seam.mock.lastCall?.[0];
  expect(args).toBeDefined();
  expect(args?.etag).toBe('"order-7-v1"');
  expect(args?.order.pick).toEqual({ id: "5", status: "validated" });
  expect(orderCall).toHaveBeenCalledTimes(1);

  // A handover moves the order, so the seam's re-read is what shows the new state rather than a patch here.
  await args?.onDispatched();
  expect(orderCall).toHaveBeenCalledTimes(2);
});

it("refuses a detail that leaves out the pick rather than reading it as an order with none", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  server.use(
    http.get("*/api/v1/admin/orders/7", () => {
      const body = detail(order({ id: "7" })) as Record<string, unknown>;
      // The server's own projection carries the key and sends null when there is no pick. A response that omits it
      // is a different shape, and reading it as "no pick" would hide the fact that the read is stale.
      delete body.pick;
      return HttpResponse.json(
        { status: true, message: "", data: body },
        { headers: { ETag: '"order-7-v1"' } },
      );
    }),
  );

  render(<OrdersPanel owner />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );

  // The sentence is the contract one now: this response is a 200 whose body the panel cannot read, and "could not
  // open that order" invited a retry that could not help. #257 is the reason the assertion changed.
  await screen.findByText(/could not read what the server sent/);
});

it("remounts the dispatch seam when another order is opened, so a staged document does not travel with it", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockImplementation(((id: string) =>
    Promise.resolve({
      status: 200,
      body: {
        status: true,
        message: "",
        data: detail(order({ id, order_state: "packed" }), [], {
          id: "5",
          status: "validated",
        }),
      },
      etag: `"order-${id}-v1"`,
    })) as never);
  // Mounts, not renders: the render prop runs on every render, and what matters is whether the seam is thrown away
  // and rebuilt when the panel shows a different order.
  const mounts: string[] = [];
  function Probe({ order: seamOrder }: { order: AdminOrderDetail }) {
    const first = useRef(seamOrder.id);
    useEffect(() => {
      mounts.push(first.current);
    }, []);
    return <p>handover seam</p>;
  }
  const seam = ({ order: seamOrder }: { order: AdminOrderDetail }) => (
    <Probe order={seamOrder} />
  );

  render(<OrdersPanel owner dispatchSeam={seam} />);
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[2]!,
  );
  await screen.findByText("handover seam");
  fireEvent.click(
    (await screen.findAllByRole("button", { name: /open order/i }))[0]!,
  );
  await waitFor(() => expect(mounts).toHaveLength(2));

  // Two mounts for two orders: the seam holds a staged document in its own state, and `open()` does not clear the
  // detail while it fetches, so a seam that stayed mounted would hand the first order's document over with the second.
  expect(mounts[0]).not.toBe(mounts[1]);
});
