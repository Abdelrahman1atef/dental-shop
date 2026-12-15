import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { api, serverClock } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import type { SeamDispatchOrder } from "./DispatchSeam";
import { DispatchSeam } from "./DispatchSeam";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  // The offset is module state recorded from response headers; a test that sets it has to put it back.
  serverClock.offsetMs = 0;
});

async function english() {
  await localization.changeLanguage("en");
}

const fullAccess = {
  read_operations: ["F05-API-001", "F05-API-002"],
  write_operations: ["F05-API-009"],
  procurement_evidence_types: { "F14-API-034": ["dispatch_handover"] },
};

const order = (
  overrides: Partial<SeamDispatchOrder> = {},
): SeamDispatchOrder => ({
  id: "7",
  order_state: "packed",
  pick: { id: "5", status: "validated" },
  ...overrides,
});

const shipment = {
  id: "31",
  order_id: "7",
  carrier_code: "ARAMEX",
  carrier_reference: "AWB-77",
  handover_at: "2026-12-15T07:40:00Z",
  evidence_id: "97",
  dispatched_by: "8801",
  dispatched_at: "2026-12-15T07:41:00Z",
};

const staged = {
  status: true,
  message: "",
  data: {
    id: "97",
    staging_handle: "A".repeat(43),
    state: "staged",
    document_type: "dispatch_handover",
  },
};

function stageStub() {
  server.use(
    http.post("*/api/v1/admin/procurement-evidence/staging", () =>
      HttpResponse.json(staged, { status: 201 }),
    ),
  );
}

function pdf() {
  return new File(["%PDF-1.4"], "handover.pdf", { type: "application/pdf" });
}

/** The form only exists once the document is staged, so every test that needs the fields stages first. */
async function stageDocument() {
  fireEvent.change(screen.getByLabelText(/handover document/i), {
    target: { files: [pdf()] },
  });
  fireEvent.click(screen.getByRole("button", { name: /stage the document/i }));
  await waitFor(() =>
    expect(
      screen.getByRole("button", { name: /hand the order over/i }),
    ).toBeTruthy(),
  );
}

/** The wall clock the field shows for a moment, in this zone: what the screen is supposed to put in front of a person. */
function localMoment(moment: Date) {
  return new Date(moment.getTime() - moment.getTimezoneOffset() * 60_000)
    .toISOString()
    .slice(0, 16);
}

/** The instant the field's value names, in the shape the server reads it: UTC, seconds, Z. */
function utc(value: string) {
  return new Date(value).toISOString().replace(/\.\d{3}Z$/, "Z");
}

it("hands the order over with the staged document, against the order's own tag", async () => {
  await english();
  stageStub();
  const stagings: Array<{
    contentType: string | null;
    key: string | null;
  }> = [];
  server.use(
    http.post("*/api/v1/admin/procurement-evidence/staging", ({ request }) => {
      stagings.push({
        contentType: request.headers.get("Content-Type"),
        key: request.headers.get("Idempotency-Key"),
      });
      return HttpResponse.json(staged, { status: 201 });
    }),
  );
  const sent: Array<{
    ifMatch: string | null;
    key: string | null;
    body: unknown;
  }> = [];
  server.use(
    http.post("*/api/v1/admin/orders/7/dispatch", async ({ request }) => {
      sent.push({
        ifMatch: request.headers.get("If-Match"),
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
      });
      return HttpResponse.json(
        { status: true, message: "", data: shipment },
        { status: 200, headers: { ETag: '"order-7-v2"' } },
      );
    }),
  );
  const mutate = vi.spyOn(api, "mutate");
  const dispatched = vi.fn();

  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={dispatched}
    />,
  );

  // Before the document is staged there is no handover form, because a handover without one is a refusal.
  expect(
    screen.queryByRole("button", { name: /hand the order over/i }),
  ).toBeNull();
  expect(screen.getByText(/stage the handover document first/i)).toBeTruthy();

  await stageDocument();

  // The commit control is the primary affordance. It was a bare button next to a styled one, which is how a person
  // ends up pressing the preparatory action in a form that has two.
  expect(
    screen.getByRole("button", { name: /hand the order over/i }).className,
  ).toContain("admin-button");

  // The FormData the real call received carries the file part and the type, so dropping either from the staging
  // call fails here as well as on the wire.
  const stagingCall = mutate.mock.calls
    .filter(([, path]) => path === "/admin/procurement-evidence/staging")
    .at(-1);
  const form = (stagingCall?.[3] as { body?: unknown } | undefined)
    ?.body as FormData;
  expect(form).toBeInstanceOf(FormData);
  expect(form.get("document_type")).toBe("dispatch_handover");
  const uploaded = form.get("file");
  expect(uploaded).toBeInstanceOf(File);
  expect((uploaded as File).name).toBe("handover.pdf");
  expect(stagings[0]?.contentType).toContain("multipart/form-data");
  expect(stagings[0]?.key).toBeTruthy();

  fireEvent.change(screen.getByLabelText(/carrier code/i), {
    target: { value: "ARAMEX" },
  });
  fireEvent.change(screen.getByLabelText(/carrier reference/i), {
    target: { value: "AWB-77" },
  });
  const moment = (screen.getByLabelText(/handover moment/i) as HTMLInputElement)
    .value;
  // What the person read is a local wall clock; what goes on the wire is that instant in UTC.
  expect(moment).not.toMatch(/Z$/);
  fireEvent.click(screen.getByRole("button", { name: /hand the order over/i }));

  await waitFor(() => expect(dispatched).toHaveBeenCalledTimes(1));
  expect(sent).toHaveLength(1);
  expect(sent[0].ifMatch).toBe('"order-7-v1"');
  expect(sent[0].key).toBeTruthy();
  expect(sent[0].body).toEqual({
    carrier_code: "ARAMEX",
    carrier_reference: "AWB-77",
    handover_at: utc(moment),
    evidence_id: "97",
  });
});

it("a pick that is packed but not validated gets a sentence, not a handover form", async () => {
  await english();
  render(
    <DispatchSeam
      order={order({ pick: { id: "5", status: "packed" } })}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );

  expect(screen.getByText(/packed but not validated/i)).toBeTruthy();
  expect(screen.getByText(/waits for that record/i)).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();
  expect(
    screen.queryByRole("button", { name: /hand the order over/i }),
  ).toBeNull();
});

it("an order that is not packed says what it is waiting for", async () => {
  await english();
  render(
    <DispatchSeam
      order={order({
        order_state: "picking",
        pick: { id: "5", status: "validated" },
      })}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );

  expect(screen.getByText(/starts when the order is packed/i)).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();
});

it("an order that has already left the shop says so rather than offering a second handover", async () => {
  await english();
  render(
    <DispatchSeam
      order={order({ order_state: "handed_to_carrier" })}
      etag={'"order-7-v2"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );

  expect(screen.getByText(/already left the shop/i)).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();
});

it("a grant without the dispatch operation gets a sentence, not a form", async () => {
  await english();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={{ ...fullAccess, write_operations: ["F05-API-003"] }}
      onDispatched={vi.fn()}
    />,
  );

  expect(
    screen.getByText(/does not include handing an order over/i),
  ).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();
});

it("a grant that cannot stage the document says so instead of offering a form the server refuses", async () => {
  await english();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={{ ...fullAccess, procurement_evidence_types: {} }}
      onDispatched={vi.fn()}
    />,
  );

  expect(
    screen.getByText(/cannot stage the document the handover needs/i),
  ).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();
});

it("the handover moment defaults to the server's clock, not the browser's", async () => {
  await english();
  stageStub();
  // A laptop ten minutes fast, and a server that told the client so on its last response: this is the offset
  // `client.ts` records from the `Date` header.
  serverClock.offsetMs = -10 * 60_000;
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );
  await stageDocument();

  const value = (screen.getByLabelText(/handover moment/i) as HTMLInputElement)
    .value;
  expect(value).toBe(localMoment(serverClock.now()));
  // And not the browser's now, which is what a default written from `new Date()` would produce.
  expect(value).not.toBe(localMoment(new Date()));
});

it("a handover moment in the future is refused with the reason, and nothing is sent", async () => {
  await english();
  stageStub();
  const dispatched = vi.fn();
  const sent = vi.fn();
  server.use(
    http.post("*/api/v1/admin/orders/7/dispatch", () => {
      sent();
      return HttpResponse.json(
        { status: true, message: "", data: shipment },
        { status: 200 },
      );
    }),
  );
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={dispatched}
    />,
  );
  await stageDocument();
  fireEvent.change(screen.getByLabelText(/carrier code/i), {
    target: { value: "ARAMEX" },
  });
  fireEvent.change(screen.getByLabelText(/carrier reference/i), {
    target: { value: "AWB-77" },
  });
  fireEvent.change(screen.getByLabelText(/handover moment/i), {
    target: {
      value: localMoment(new Date(serverClock.now().getTime() + 3_600_000)),
    },
  });
  fireEvent.click(screen.getByRole("button", { name: /hand the order over/i }));

  await waitFor(() =>
    expect(screen.getByText(/cannot be recorded in the future/i)).toBeTruthy(),
  );
  expect(sent).not.toHaveBeenCalled();
  expect(dispatched).not.toHaveBeenCalled();
});

it("names the document it staged instead of leaving the control looking untouched", async () => {
  await english();
  stageStub();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );
  await stageDocument();

  // A staged document says which document it is; the file control is gone, so nothing reads as "nothing chosen".
  expect(
    screen.getByText(/Handover document staged: handover\.pdf/),
  ).toBeTruthy();
  expect(screen.queryByLabelText(/handover document/i)).toBeNull();

  // And it can be replaced, which returns the control rather than trapping the person with the wrong document.
  fireEvent.click(
    screen.getByRole("button", { name: /choose a different document/i }),
  );
  expect(screen.getByLabelText(/handover document/i)).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: /hand the order over/i }),
  ).toBeNull();
});

it("says the moment in words beside the field, not only as a browser-formatted control", async () => {
  await english();
  stageStub();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );
  await stageDocument();

  const field = screen.getByLabelText(/handover moment/i) as HTMLInputElement;
  const expected = new Intl.DateTimeFormat("en-GB", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(new Date(field.value));
  expect(screen.getByTestId("handover-readable").textContent).toContain(
    expected,
  );
  // The browser formats the control in its own locale; the lang attribute asks it to follow the console's.
  expect(field.getAttribute("lang")).toBe("en-GB");
});

it("names the zone the handover moment is read in", async () => {
  await english();
  stageStub();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={vi.fn()}
    />,
  );
  await stageDocument();

  // A time without a zone is a time the person has to guess at. The label carries the zone this browser reports.
  const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
  const label = screen.getByLabelText(/handover moment/i).closest("label");
  expect(label?.textContent).toContain(zone);
  expect(screen.getByLabelText(/handover moment/i)).toHaveProperty(
    "type",
    "datetime-local",
  );
});

it.each([
  [
    "INVALID_STATE_TRANSITION",
    /no longer packed, or its pick is no longer validated/i,
  ],
  ["HOLD_EXPIRED", /already released this order's stock/i],
  ["VERSION_CONFLICT", /changed since you opened it/i],
  ["VALIDATION_ERROR", /refused the handover as sent/i],
] as const)("the server's %s becomes a sentence", async (code, words) => {
  await english();
  stageStub();
  server.use(
    http.post("*/api/v1/admin/orders/7/dispatch", () =>
      HttpResponse.json(
        { status: false, message: "", code, data: null },
        { status: code === "VERSION_CONFLICT" ? 412 : 409 },
      ),
    ),
  );
  const dispatched = vi.fn();
  render(
    <DispatchSeam
      order={order()}
      etag={'"order-7-v1"'}
      access={fullAccess}
      onDispatched={dispatched}
    />,
  );
  await stageDocument();
  fireEvent.change(screen.getByLabelText(/carrier code/i), {
    target: { value: "ARAMEX" },
  });
  fireEvent.change(screen.getByLabelText(/carrier reference/i), {
    target: { value: "AWB-77" },
  });
  fireEvent.click(screen.getByRole("button", { name: /hand the order over/i }));

  await waitFor(() => expect(screen.getByText(words)).toBeTruthy());
  // The code is not what a person reads, and a refusal is not a handover.
  expect(screen.queryByText(code)).toBeNull();
  expect(dispatched).not.toHaveBeenCalled();
});
