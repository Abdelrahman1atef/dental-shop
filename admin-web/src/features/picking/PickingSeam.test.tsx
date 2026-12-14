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
import type { SeamHold, SeamOrder } from "./PickingSeam";
import { PickingSeam } from "./PickingSeam";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const fullAccess = {
  read_operations: ["F05-API-001", "F05-API-002"],
  write_operations: ["F05-API-003"],
};

const hold = (
  id: string,
  quantity: number,
  status: SeamHold["status"] = "held",
) => ({
  id,
  order_line_id: "11",
  sku_id: "41",
  lot_id: null,
  quantity,
  status,
  expires_at: "2026-12-14T10:15:00.000000Z",
});

function order(overrides: Partial<SeamOrder> = {}): SeamOrder {
  return {
    id: "7",
    order_number: "DS-0007",
    customer_id: "5",
    order_state: "confirmed",
    payment_method: "cod",
    confirmed_at: "2026-12-14T10:00:00.000000Z",
    self_cancel_until: null,
    subtotal: "185.00",
    discount_total: "0.00",
    tax_total: "0.00",
    delivery_fee: "0.00",
    grand_total: "185.00",
    currency: "EGP",
    current_revision: 1,
    version: 1,
    created_at: "2026-12-14T09:59:00.000000Z",
    payment_state: "unpaid",
    delivery_state: "not_dispatched",
    refund_state: "none",
    allowed_actions: [],
    items: [],
    address: null,
    reservations: [hold("91", 2), hold("92", 1)],
    ...overrides,
  } as SeamOrder;
}

it("starts a pick with every held reservation, against the order's own tag", async () => {
  await english();
  const seen: Array<{
    ifMatch: string | null;
    key: string | null;
    body: unknown;
  }> = [];
  server.use(
    http.post("*/api/v1/admin/picks", async ({ request }) => {
      seen.push({
        ifMatch: request.headers.get("If-Match"),
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "5",
            order_id: "7",
            status: "picking",
            revision: 1,
            created_at: "2026-12-14T10:05:00.000000Z",
            packed_at: null,
            validated_at: null,
          },
        },
        { status: 201, headers: { ETag: '"v1-pick-5-v1"' } },
      );
    }),
  );
  const started = vi.fn();

  render(
    <PickingSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={started}
    />,
  );

  fireEvent.click(
    screen.getByRole("button", { name: /start a pick with these 2 holds/i }),
  );

  await waitFor(() => expect(started).toHaveBeenCalledTimes(1));
  expect(seen).toHaveLength(1);
  // The tag is the order's, not the pick's: a pick created against a stale read could allocate a hold the buyer
  // has since cancelled, which is what the precondition exists to refuse.
  expect(seen[0]?.ifMatch).toBe('"order-7-v1"');
  expect(seen[0]?.key).toMatch(/^[0-9a-f-]{36}$/);
  expect(seen[0]?.body).toEqual({
    order_id: "7",
    items: [
      { reservation_id: "91", quantity: 2 },
      { reservation_id: "92", quantity: 1 },
    ],
  });
});

it("leaves a released hold out of the pick it starts", async () => {
  await english();
  let body: { items: { reservation_id: string }[] } | null = null;
  server.use(
    http.post("*/api/v1/admin/picks", async ({ request }) => {
      body = (await request.json()) as { items: { reservation_id: string }[] };
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "5",
            order_id: "7",
            status: "picking",
            revision: 1,
            created_at: "2026-12-14T10:05:00.000000Z",
            packed_at: null,
            validated_at: null,
          },
        },
        { status: 201 },
      );
    }),
  );

  render(
    <PickingSeam
      order={order({
        reservations: [hold("91", 2), hold("92", 1, "released")],
      })}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={() => undefined}
    />,
  );

  fireEvent.click(
    screen.getByRole("button", { name: /start a pick with these 1 holds/i }),
  );

  await waitFor(() => expect(body).not.toBeNull());
  // A released hold is stock the sweep already gave back; naming it would be refused with HOLD_EXPIRED, so the
  // screen does not offer it in the first place.
  expect(body!.items.map((item) => item.reservation_id)).toEqual(["91"]);
});

it("says why it offers no button when the grant cannot start a pick", async () => {
  await english();
  render(
    <PickingSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={{ read_operations: ["F05-API-001"], write_operations: [] }}
      onStarted={() => undefined}
    />,
  );

  expect(screen.queryByRole("button")).toBeNull();
  expect(
    screen.getByText(/Your grant does not include starting a pick/i),
  ).toBeTruthy();
});

it("says an order holds no stock rather than offering an empty pick", async () => {
  await english();
  render(
    <PickingSeam
      order={order({ reservations: [] })}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={() => undefined}
    />,
  );

  expect(screen.queryByRole("button")).toBeNull();
  expect(
    screen.getByText(/holds no stock, so there is nothing to pick/i),
  ).toBeTruthy();
});

it("shows the server's refusal in words when the pick is refused", async () => {
  await english();
  server.use(
    http.post("*/api/v1/admin/picks", () =>
      HttpResponse.json(
        {
          status: false,
          message: "This order already has a pick.",
          code: "INVALID_STATE_TRANSITION",
          data: null,
        },
        { status: 409 },
      ),
    ),
  );

  render(
    <PickingSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={() => undefined}
    />,
  );

  fireEvent.click(
    screen.getByRole("button", { name: /start a pick with these 2 holds/i }),
  );

  // The refusal is the server's own code, said as a sentence: a button that only greys out teaches nobody why.
  expect(
    await screen.findByText(
      /may already have one, or it may no longer be confirmed/i,
    ),
  ).toBeTruthy();
});

it("reports an authorization failure to the shell when the pick is refused", async () => {
  await english();
  server.use(
    http.post("*/api/v1/admin/picks", () =>
      HttpResponse.json(
        {
          status: false,
          message: "You may not start a pick.",
          code: "FORBIDDEN",
          data: null,
        },
        { status: 403 },
      ),
    ),
  );
  // A 403 means the session lost the grant while the screen was open, so the shell has to re-read it. Without this
  // the panel would sit there showing a refusal and never notice the session changed.
  const revalidate = vi.fn().mockResolvedValue(true);

  render(
    <PickingSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={() => undefined}
      onAuthorizationFailure={revalidate}
    />,
  );

  fireEvent.click(
    screen.getByRole("button", { name: /start a pick with these 2 holds/i }),
  );

  await waitFor(() => expect(revalidate).toHaveBeenCalledTimes(1));
});

it("says the order moved on when the tag is stale", async () => {
  await english();
  server.use(
    http.post("*/api/v1/admin/picks", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The order changed.",
          code: "VERSION_CONFLICT",
          data: null,
        },
        { status: 412 },
      ),
    ),
  );

  render(
    <PickingSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onStarted={() => undefined}
    />,
  );

  fireEvent.click(
    screen.getByRole("button", { name: /start a pick with these 2 holds/i }),
  );

  // The case that actually fires: this client always sends If-Match, so a stale read comes back 412, not 428.
  expect(
    await screen.findByText(/The order changed since you opened it/i),
  ).toBeTruthy();
});
