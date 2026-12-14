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
import { PickingPanel } from "./PickingPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const access = {
  read_operations: ["F05-API-001", "F05-API-002"],
  write_operations: [
    "F05-API-003",
    "F05-API-004",
    "F05-API-005",
    "F05-API-006",
    "F05-API-007",
    "F05-API-008",
  ],
};

const pick = (overrides: Record<string, unknown> = {}) => ({
  id: "5",
  order_id: "7",
  status: "picking",
  revision: 1,
  created_at: "2026-12-14T10:05:00.000000Z",
  packed_at: null,
  validated_at: null,
  ...overrides,
});

const page = (rows: unknown[]) => ({
  status: true,
  message: "",
  data: rows,
  pagination: {
    current_page: 1,
    per_page: 20,
    last_page: 1,
    total: rows.length,
    has_more: false,
  },
});

it("tells a shop that has never picked what a pick is and when one appears", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(page([])),
    ),
  );

  render(<PickingPanel access={access} />);

  // The first thing the owner sees is the empty state, so it has to explain the screen rather than say "none".
  expect(await screen.findByText(/Nothing has been picked yet\./)).toBeTruthy();
  expect(
    screen.getByText(
      /that is what turns the order's holds into a list of units/i,
    ),
  ).toBeTruthy();
});

it("lists a pick with its state in words and the moment it started", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(
        page([pick(), pick({ id: "6", order_id: "8", status: "exception" })]),
      ),
    ),
  );

  render(<PickingPanel access={access} />);

  expect(await screen.findByText("#5")).toBeTruthy();
  // The words appear in the row and in the filter's option, so the assertion counts rows rather than texts.
  expect(screen.getAllByText("Being picked")).toHaveLength(2);
  // An exception is a pause with a reason, and the list says so rather than printing the enum.
  expect(screen.getAllByText("Paused, something is wrong")).toHaveLength(2);
  expect(screen.queryByText("picking")).toBeNull();
});

it("opens one pick with its lines, its lots and what went wrong", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(page([pick()])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            ...pick(),
            lines: [
              {
                pick_pack_line_id: "31",
                reservation_id: "91",
                lot_id: null,
                quantity: 2,
                status: "allocated",
                reversed_at: null,
                reversal_reason: null,
              },
            ],
            exceptions: [
              {
                id: "12",
                pick_pack_line_id: "31",
                reservation_id: "91",
                reason: "The box was open when it came off the shelf.",
                recorded_at: "2026-12-14T10:10:00.000000Z",
              },
            ],
          },
        },
        { headers: { ETag: '"v1-pick-5-v1"' } },
      ),
    ),
  );

  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));

  expect(await screen.findByText("Units")).toBeTruthy();
  // The reservation is named on the line and again on the exception it raised.
  expect(screen.getAllByText("#91")).toHaveLength(2);
  expect(screen.getByText("no lot")).toBeTruthy();
  expect(screen.getByText("allocated")).toBeTruthy();
  expect(
    screen.getByText("The box was open when it came off the shelf."),
  ).toBeTruthy();
});

it("says the grant is missing rather than showing a screen with no rows", async () => {
  await english();
  render(
    <PickingPanel access={{ read_operations: [], write_operations: [] }} />,
  );

  expect(
    screen.getByText(/Your grant does not include reading picks/i),
  ).toBeTruthy();
});

it("says the request failed instead of showing an empty list as if it were a fact", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(
        {
          status: false,
          message: "Server error",
          code: "INTERNAL",
          data: null,
        },
        { status: 500 },
      ),
    ),
  );

  render(<PickingPanel access={access} />);

  expect(await screen.findByRole("alert")).toBeTruthy();
  expect(screen.queryByText(/Nothing has been picked yet/)).toBeNull();
});

it("reports an authorization failure to the shell when the list is refused", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(
        { status: false, message: "Forbidden", code: "FORBIDDEN", data: null },
        { status: 403 },
      ),
    ),
  );
  const revalidate = vi.fn().mockResolvedValue(true);

  render(<PickingPanel access={access} onAuthorizationFailure={revalidate} />);

  await waitFor(() => expect(revalidate).toHaveBeenCalledTimes(1));
});

const detailRow = (overrides: Record<string, unknown> = {}) => ({
  ...pick(),
  lines: [
    {
      pick_pack_line_id: "31",
      reservation_id: "91",
      lot_id: null,
      quantity: 2,
      status: "allocated",
      reversed_at: null,
      reversal_reason: null,
    },
  ],
  exceptions: [],
  ...overrides,
});

async function openPick() {
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(page([pick()])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        { status: true, message: "", data: detailRow() },
        { headers: { ETag: '"v1-pick-5-v1"' } },
      ),
    ),
  );
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");
}

it("records a problem against the line it came from, and shows the state the server returned", async () => {
  await english();
  let body: unknown = null;
  let ifMatch: string | null = null;
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/exceptions", async ({ request }) => {
      body = await request.json();
      ifMatch = request.headers.get("If-Match");
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: detailRow({
            status: "exception",
            exceptions: [
              {
                id: "12",
                pick_pack_line_id: "31",
                reservation_id: "91",
                reason: "The box was open when it came off the shelf.",
                recorded_at: "2026-12-14T10:10:00.000000Z",
              },
            ],
          }),
        },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      );
    }),
  );

  fireEvent.click(screen.getByRole("button", { name: "Record a problem" }));
  fireEvent.change(screen.getByLabelText("What went wrong"), {
    target: { value: "The box was open when it came off the shelf." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Pause the pick" }));

  await waitFor(() => expect(body).not.toBeNull());
  // The reservation the line names, not the line id: that is what F05-API-004 takes.
  expect(body).toEqual({
    reservation_id: "91",
    reason: "The box was open when it came off the shelf.",
  });
  expect(ifMatch).toBe('"v1-pick-5-v1"');
  expect(
    await screen.findByText(/The box was open when it came off the shelf/),
  ).toBeTruthy();
});

it("says the pick is paused and what lifts the pause", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(page([pick({ status: "exception" })])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({
          status: "exception",
          exceptions: [
            {
              id: "12",
              pick_pack_line_id: "31",
              reservation_id: "91",
              reason: "Damaged box.",
              recorded_at: "2026-12-14T10:10:00.000000Z",
            },
          ],
        }),
      }),
    ),
  );

  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));

  // A pause with no way out named is a dead end, so the sentence says what returns it to picking.
  expect(
    await screen.findByText(
      /It goes back to being picked when the problem is given up/i,
    ),
  ).toBeTruthy();
});

it("gives a line up by its own id", async () => {
  await english();
  let body: unknown = null;
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/reversals", async ({ request }) => {
      body = await request.json();
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({
          lines: [
            {
              pick_pack_line_id: "31",
              reservation_id: "91",
              lot_id: null,
              quantity: 2,
              status: "reversed",
              reversed_at: "2026-12-14T10:20:00.000000Z",
              reversal_reason: "Box was crushed.",
            },
          ],
        }),
      });
    }),
  );

  fireEvent.click(screen.getByRole("button", { name: "Give this line up" }));
  fireEvent.change(screen.getByLabelText("Why give it up"), {
    target: { value: "Box was crushed." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Reverse the line" }));

  await waitFor(() => expect(body).not.toBeNull());
  // F05-API-005 names the pick_pack_line_id, not the reservation.
  expect(body).toEqual({ pick_pack_line_id: "31", reason: "Box was crushed." });
});

it("takes the allocation quantity from the person, not from the hold", async () => {
  await english();
  let body: { items: { reservation_id: string; quantity: number }[] } | null =
    null;
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/allocations", async ({ request }) => {
      body = (await request.json()) as {
        items: { reservation_id: string; quantity: number }[];
      };
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow(),
      });
    }),
  );

  fireEvent.change(screen.getByLabelText("Hold"), { target: { value: "91" } });
  // The hold on the line carries 2. The person asks for 1, and 1 is what must be sent.
  fireEvent.change(screen.getByLabelText("Quantity"), {
    target: { value: "1" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Allocate" }));

  await waitFor(() => expect(body).not.toBeNull());
  expect(body!.items).toEqual([{ reservation_id: "91", quantity: 1 }]);
});

it("says a hold that is not on this pick in words, because its id is typed by hand", async () => {
  await english();
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/allocations", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Not found.",
          code: "RESOURCE_NOT_FOUND",
          data: null,
        },
        { status: 404 },
      ),
    ),
  );

  fireEvent.change(screen.getByLabelText("Hold"), { target: { value: "99" } });
  fireEvent.change(screen.getByLabelText("Quantity"), {
    target: { value: "1" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Allocate" }));

  expect(
    await screen.findByText(
      /That line or hold is not on this pick, so there is nothing here to act on/i,
    ),
  ).toBeTruthy();
  expect(screen.queryByText("RESOURCE_NOT_FOUND")).toBeNull();
});

it("offers a problem on a fresh line for a reservation that was paused before", async () => {
  await english();
  // The ordinary way out of a pause: allocation reverses line 30 and inserts line 31 for the same reservation. The
  // exception on 30 stays as history, and the server accepts a problem on 31.
  await openPick();
  server.use(
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: detailRow({
            status: "exception",
            exceptions: [
              {
                id: "12",
                pick_pack_line_id: "30",
                reservation_id: "91",
                reason: "The box was open when it came off the shelf.",
                recorded_at: "2026-12-14T10:10:00.000000Z",
              },
            ],
          }),
        },
        { headers: { ETag: '"v3-pick-5-v1"' } },
      ),
    ),
  );

  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  expect(screen.getByRole("button", { name: "Record a problem" })).toBeTruthy();
});

it("does not offer a second problem on a line that already carries one", async () => {
  await english();
  await openPick();
  server.use(
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: detailRow({
            status: "exception",
            exceptions: [
              {
                id: "12",
                pick_pack_line_id: "31",
                reservation_id: "91",
                reason: "The box was open when it came off the shelf.",
                recorded_at: "2026-12-14T10:10:00.000000Z",
              },
            ],
          }),
        },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      ),
    ),
  );

  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  // The server refuses a second problem on the same reservation by operation key, so the control is not offered.
  expect(screen.queryByRole("button", { name: "Record a problem" })).toBeNull();
  expect(
    screen.getByRole("button", { name: "Give this line up" }),
  ).toBeTruthy();
});

it("sends nothing when the quantity is not a count the server would take", async () => {
  await english();
  const sent = vi.fn();
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/allocations", () => {
      sent();
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow(),
      });
    }),
  );

  fireEvent.change(screen.getByLabelText("Hold"), { target: { value: "91" } });
  const quantity = screen.getByLabelText("Quantity");
  // "" is caught by the disabled attribute. "0", "-1" and "abc" leave the button live and must be caught by the
  // handler's own guard, which is what this asserts.
  for (const value of ["", "0", "-1", "abc"]) {
    fireEvent.change(quantity, { target: { value } });
    fireEvent.click(screen.getByRole("button", { name: "Allocate" }));
  }

  await new Promise((resolve) => setTimeout(resolve, 50));
  expect(sent).not.toHaveBeenCalled();
});

it("packs with the pick's own tag and sends no body of its own", async () => {
  await english();
  let body: unknown = null;
  let ifMatch: string | null = null;
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/pack", async ({ request }) => {
      body = await request.json();
      ifMatch = request.headers.get("If-Match");
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({ status: "packed" }),
      });
    }),
  );

  fireEvent.click(screen.getByRole("button", { name: "Pack the pick" }));

  await waitFor(() => expect(body).not.toBeNull());
  // The contract refuses anything in the body, so the client sends nothing it could guess.
  expect(body).toEqual({});
  expect(ifMatch).toBe('"v1-pick-5-v1"');
});

it("validates with the reason the person gives, and the evidence id only when there is one", async () => {
  await english();
  const bodies: unknown[] = [];
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(page([pick()])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        { status: true, message: "", data: detailRow({ status: "packed" }) },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      ),
    ),
    http.post("*/api/v1/admin/picks/5/validate", async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({ status: "validated" }),
      });
    }),
  );
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  fireEvent.change(screen.getByLabelText("Why it is validated"), {
    target: { value: "Checked against the order" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Validate the pick" }));
  await waitFor(() => expect(bodies).toHaveLength(1));
  // No evidence id means the key is absent, not null: the contract names the key only when there is one.
  expect(bodies[0]).toEqual({ reason: "Checked against the order" });
});

it("sends the evidence id when the person gives one", async () => {
  await english();
  let body: unknown = null;
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(page([pick()])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        { status: true, message: "", data: detailRow({ status: "packed" }) },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      ),
    ),
    http.post("*/api/v1/admin/picks/5/validate", async ({ request }) => {
      body = await request.json();
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({ status: "validated" }),
      });
    }),
  );
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  fireEvent.change(screen.getByLabelText("Why it is validated"), {
    target: { value: "Checked against the order" },
  });
  fireEvent.change(screen.getByLabelText("Evidence id (optional)"), {
    target: { value: "77" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Validate the pick" }));

  await waitFor(() => expect(body).not.toBeNull());
  expect(body).toEqual({
    reason: "Checked against the order",
    evidence_id: "77",
  });
});

it("offers packing while it is being picked and validation only once it is packed", async () => {
  await english();
  await openPick();
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  expect(screen.getByRole("button", { name: "Pack the pick" })).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Validate the pick" }),
  ).toBeNull();
  expect(screen.queryByLabelText("Why it is validated")).toBeNull();
});

it("sends nothing when the validation has no reason or an id that is not one", async () => {
  await english();
  const sent = vi.fn();
  await openPick();
  server.use(
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        { status: true, message: "", data: detailRow({ status: "packed" }) },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      ),
    ),
    http.post("*/api/v1/admin/picks/5/validate", () => {
      sent();
      return HttpResponse.json({
        status: true,
        message: "",
        data: detailRow({ status: "validated" }),
      });
    }),
  );
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  // No reason: the button is inert.
  fireEvent.click(screen.getByRole("button", { name: "Validate the pick" }));
  // A reason with an id that is not one: the button is live, so the handler is what refuses it, and it says so.
  fireEvent.change(screen.getByLabelText("Why it is validated"), {
    target: { value: "Checked" },
  });
  fireEvent.change(screen.getByLabelText("Evidence id (optional)"), {
    target: { value: "abc" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Validate the pick" }));

  expect(
    await screen.findByText(/not an id the server would take/i),
  ).toBeTruthy();
  await new Promise((resolve) => setTimeout(resolve, 50));
  expect(sent).not.toHaveBeenCalled();
});

it("does not offer the line's two controls on a pick that is already packed", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(page([pick({ status: "packed" })])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        { status: true, message: "", data: detailRow({ status: "packed" }) },
        { headers: { ETag: '"v2-pick-5-v1"' } },
      ),
    ),
  );
  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));
  await screen.findByText("Units");

  // The server accepts both on a packed pick and neither leads anywhere: a problem strands the pick, and a give-up
  // leaves a packed pick that validation still accepts.
  expect(screen.queryByRole("button", { name: "Record a problem" })).toBeNull();
  expect(
    screen.queryByRole("button", { name: "Give this line up" }),
  ).toBeNull();
  // Validation is the step a packed pick is at, and it is the one offered.
  expect(
    screen.getByRole("button", { name: "Validate the pick" }),
  ).toBeTruthy();
  // Allocating is the same hole as a give-up: the server takes it on a packed pick, and validation would still pass.
  expect(screen.queryByLabelText("Hold")).toBeNull();
});

it("says a released hold in words when the allocation is refused", async () => {
  await english();
  await openPick();
  server.use(
    http.post("*/api/v1/admin/picks/5/allocations", () =>
      HttpResponse.json(
        {
          status: false,
          message: "That hold was released.",
          code: "HOLD_EXPIRED",
          data: null,
        },
        { status: 409 },
      ),
    ),
  );

  fireEvent.change(screen.getByLabelText("Hold"), { target: { value: "91" } });
  fireEvent.change(screen.getByLabelText("Quantity"), {
    target: { value: "2" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Allocate" }));

  expect(
    await screen.findByText(
      /already released that hold, so there is nothing left to pick/i,
    ),
  ).toBeTruthy();
  expect(screen.queryByText("HOLD_EXPIRED")).toBeNull();
});
