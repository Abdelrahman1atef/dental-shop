import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { ordersApi, type AdminOrder, type OrderQuery } from "./ordersApi";
import { OrdersPanel } from "./OrdersPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  vi.unstubAllGlobals();
});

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

it("shows the lines and the address of the order it opened", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockImplementation(endpoint(all) as never);
  vi.spyOn(ordersApi, "order").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: order({
        id: "7",
        items: [line("line-1", "Nitrile gloves", 2)],
        address: { ...address, delivery_notes: "Call before arriving" },
      }),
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
  expect(screen.queryByRole("button", { name: /cancel/i })).toBeNull();
  expect(screen.getByText(/cancelling is not offered here/i)).toBeTruthy();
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
