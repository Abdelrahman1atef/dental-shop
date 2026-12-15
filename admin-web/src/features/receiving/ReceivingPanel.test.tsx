import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { api } from "@/core/api/client";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { ReceivingPanel } from "./ReceivingPanel";

afterEach(() => {
  cleanup();
  // The spies in this file were never restored, so a call recorded by one test could be read by the next.
  vi.restoreAllMocks();
  sessionStorage.clear();
});

async function english() {
  await localization.changeLanguage("en");
}

function lineFieldsets(): HTMLElement[] {
  const card = document.querySelector('[aria-labelledby="receiving-title"]');
  if (!card) return [];
  return Array.from(card.querySelectorAll("fieldset")).filter((fieldset) =>
    (fieldset.querySelector("legend")?.textContent ?? "").includes("remaining"),
  );
}

it("keeps the unresolved protective hold action unavailable", async () => {
  await english();
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: [],
        write_operations: ["F06-API-008"],
        procurement_evidence_types: { "F14-API-034": ["lot_hold_reason"] },
      }}
    />,
  );
  expect(screen.queryByRole("combobox", { name: "Evidence type" })).toBeNull();
  expect(screen.queryByRole("button", { name: /protect lot/i })).toBeNull();
});

it("retains the same idempotency key and multipart body for a multi-line receipt after an uncertain command", async () => {
  await english();
  const keys: string[] = [];
  const etags: Array<string | null> = [];
  const bodies: unknown[] = [];
  const stagings: Array<{
    contentType: string | null;
    key: string | null;
  }> = [];
  let attempt = 0;
  server.use(
    http.get("*/api/v1/admin/receiving/purchase-orders/42", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "42",
            status: "committed",
            version: 4,
            lines: [
              {
                id: "81",
                sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
                ordered_qty: 3,
                received_qty: 0,
                remaining_qty: 3,
              },
              {
                id: "82",
                sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FBW",
                ordered_qty: 5,
                received_qty: 0,
                remaining_qty: 5,
              },
            ],
          },
        },
        { headers: { ETag: '"v4-po-42"' } },
      ),
    ),
    http.post("*/api/v1/admin/procurement-evidence/staging", ({ request }) => {
      stagings.push({
        contentType: request.headers.get("Content-Type"),
        key: request.headers.get("Idempotency-Key"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "97",
            staging_handle: "A".repeat(43),
            state: "staged",
            document_type: "receipt_source_document",
          },
        },
        { status: 201 },
      );
    }),
    http.post("*/api/v1/admin/receipts", async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      etags.push(request.headers.get("If-Match"));
      bodies.push(await request.json());
      attempt += 1;
      return attempt === 1
        ? HttpResponse.json(
            { status: false, code: "REQUEST_IN_PROGRESS", data: null },
            { status: 503 },
          )
        : HttpResponse.json({
            status: true,
            message: "",
            data: {
              id: "101",
              receipt_number: "GRN-101",
              purchase_order_id: "42",
              source_document_id: "97",
              received_at: "2026-12-10T10:00:00Z",
              status: "qc_pending",
              version: 1,
              items: [],
            },
          });
    }),
  );
  const mutate = vi.spyOn(api, "mutate");
  const onAuthorizationFailure = vi.fn();
  render(
    <ReceivingPanel
      scope="staff:session"
      onAuthorizationFailure={onAuthorizationFailure}
      access={{
        read_operations: ["F06-API-023"],
        write_operations: ["F06-API-006"],
        procurement_evidence_types: {
          "F14-API-034": ["receipt_source_document"],
        },
      }}
    />,
  );
  fireEvent.change(screen.getByLabelText("Purchase order ID"), {
    target: { value: "42" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Load" }));
  await screen.findByText("42 · committed");
  const file = new File(["synthetic"], "source.pdf", {
    type: "application/pdf",
  });
  fireEvent.change(screen.getByLabelText("Evidence file"), {
    target: { files: [file] },
  });
  expect(
    (screen.getByRole("button", { name: "Stage file" }) as HTMLButtonElement)
      .disabled,
  ).toBe(false);
  fireEvent.submit(
    screen.getByRole("button", { name: "Stage file" }).closest("form")!,
  );
  await screen.findByText("Evidence staged for this session.");
  const lines = lineFieldsets();
  expect(lines).toHaveLength(2);
  const [firstLine, secondLine] = lines;
  fireEvent.click(within(firstLine).getByLabelText("Receive this line"));
  fireEvent.change(within(firstLine).getByLabelText("Quantity"), {
    target: { value: "2" },
  });
  fireEvent.change(within(firstLine).getByLabelText("Manufacturer lot"), {
    target: { value: "MFG-LOT-7" },
  });
  fireEvent.change(within(firstLine).getByLabelText("Expiry date"), {
    target: { value: "2027-05-31" },
  });
  fireEvent.change(within(firstLine).getByLabelText("Manufactured date"), {
    target: { value: "2026-01-31" },
  });
  fireEvent.click(within(secondLine).getByLabelText("Receive this line"));
  fireEvent.change(within(secondLine).getByLabelText("Quantity"), {
    target: { value: "5" },
  });
  fireEvent.change(within(secondLine).getByLabelText("Manufacturer lot"), {
    target: { value: "MFG-LOT-8" },
  });
  fireEvent.change(within(secondLine).getByLabelText("Expiry date"), {
    target: { value: "2027-06-30" },
  });
  fireEvent.change(within(secondLine).getByLabelText("Manufactured date"), {
    target: { value: "2026-02-28" },
  });
  fireEvent.change(screen.getByLabelText("Actual receipt date and time"), {
    target: { value: "2026-12-10T10:30" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Receive into quarantine" }),
  );
  await screen.findByText(/Response uncertain/);
  expect(
    (
      screen.getByRole("button", {
        name: "Receive into quarantine",
      }) as HTMLButtonElement
    ).disabled,
  ).toBe(true);
  expect(
    sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
  ).toContain('"kind":"receive"');
  fireEvent.click(screen.getByRole("button", { name: "Retry saved request" }));
  await waitFor(() => expect(screen.getByText("Saved.")).toBeTruthy());
  await waitFor(() => expect(keys).toHaveLength(2));
  expect(keys[0]).not.toBe("");
  expect(keys[1]).toBe(keys[0]);
  expect(etags).toEqual(['"v4-po-42"', '"v4-po-42"']);
  expect(bodies[1]).toEqual(bodies[0]);
  expect(bodies[0]).toMatchObject({
    purchase_order_id: "42",
    source_document_id: "97",
    received_at: "2026-12-10T08:30:00.000Z",
    items: [
      {
        po_line_id: "81",
        received_qty: 2,
        manufacturer_lot: "MFG-LOT-7",
        expiry_date: "2027-05-31",
        manufactured_date: "2026-01-31",
      },
      {
        po_line_id: "82",
        received_qty: 5,
        manufacturer_lot: "MFG-LOT-8",
        expiry_date: "2027-06-30",
        manufactured_date: "2026-02-28",
      },
    ],
  });
  // The FormData the real api call received carries the file part and the type,
  // so dropping either from receivingApi.stage fails here as well as on the wire.
  // The intent can replay the staging call, and the counter it pushes to is recorded at a different moment from the
  // spy's own call list, so neither list can be read at a fixed index. The body is taken from the last staging call
  // once the spy has seen every call the screen made.
  const stagingCalls = mutate.mock.calls.filter(
    ([, path]) => path === "/admin/procurement-evidence/staging",
  );
  await waitFor(() => expect(stagingCalls.length).toBeGreaterThan(0));
  const stagingCall = stagingCalls.at(-1);
  const stagingBody = (stagingCall?.[3] as { body?: unknown } | undefined)
    ?.body;
  expect(stagingBody).toBeInstanceOf(FormData);
  const stagingForm = stagingBody as FormData;
  expect(stagingForm.get("document_type")).toBe("receipt_source_document");
  const uploaded = stagingForm.get("file");
  expect(uploaded).toBeInstanceOf(File);
  expect((uploaded as File).name).toBe("source.pdf");
  expect((uploaded as File).type).toBe("application/pdf");
  // The pending request is cleared as the retry settles, so this is awaited rather than read once.
  await waitFor(() =>
    expect(
      sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
    ).toBeNull(),
  );
  // Counted only now: a staging call that lands after the retry settles is still counted, so a duplicate cannot hide
  // behind the last read.
  // The upload reaches the wire as a real multipart request: browser-set content type with a boundary, a non-empty
  // body and the intent's idempotency key.
  expect(stagings).toHaveLength(1);
  expect(stagings[0].contentType).toMatch(/^multipart\/form-data; boundary=/);
  expect(stagings[0].key).not.toBe("");
  expect(onAuthorizationFailure).not.toHaveBeenCalled();
});

it("drops a delayed receipt detail response after the detail grant changes", async () => {
  await english();
  let releaseDetail: (() => void) | undefined;
  let detailStarted = false;
  const gate = new Promise<void>((resolve) => {
    releaseDetail = resolve;
  });
  server.use(
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "101",
            receipt_number: "GRN-101",
            purchase_order_id: "42",
            source_document_id: "97",
            received_at: "2026-12-10T10:00:00Z",
            status: "qc_pending",
            version: 1,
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
      }),
    ),
    http.get("*/api/v1/admin/receipts/101", async () => {
      detailStarted = true;
      await gate;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "101",
            receipt_number: "GRN-101",
            purchase_order_id: "42",
            source_document_id: "97",
            received_at: "2026-12-10T10:00:00Z",
            status: "qc_pending",
            version: 1,
            items: [
              {
                id: "501",
                goods_receipt_id: "101",
                po_line_id: "81",
                lot_id: "601",
                received_qty: 2,
                accepted_qty: 0,
                rejected_qty: 0,
                qc_summary: {
                  accepted_qty: 0,
                  rejected_qty: 0,
                  blocked_pending_qty: 0,
                  uninspected_qty: 2,
                  unresolved_qty: 2,
                },
                qc_records: [],
              },
            ],
          },
        },
        { headers: { ETag: '"v1-receipt-101-v1"' } },
      );
    }),
  );
  const access = {
    read_operations: ["F06-API-004", "F06-API-005"],
    write_operations: [],
  };
  const view = render(<ReceivingPanel scope="staff:session" access={access} />);
  await screen.findByText("GRN-101 · qc_pending");
  fireEvent.click(screen.getByRole("button", { name: "GRN-101 · qc_pending" }));
  await waitFor(() => expect(detailStarted).toBe(true));
  view.rerender(
    <ReceivingPanel
      scope="staff:session"
      access={{ read_operations: ["F06-API-004"], write_operations: [] }}
    />,
  );
  releaseDetail?.();
  await waitFor(() => expect(screen.queryByText(/Source document/)).toBeNull());
  expect(screen.queryByText("501: QC pending")).toBeNull();
});

it("retries optional-proof QC block with the original reason, quantity, key and receipt ETag", async () => {
  await english();
  const requests: Array<{ key: string; etag: string | null; body: unknown }> =
    [];
  let attempt = 0;
  const receiptData = {
    id: "101",
    receipt_number: "GRN-101",
    purchase_order_id: "42",
    source_document_id: "97",
    received_at: "2026-12-10T10:00:00Z",
    status: "qc_pending",
    version: 1,
    items: [
      {
        id: "501",
        goods_receipt_id: "101",
        po_line_id: "81",
        lot_id: "601",
        received_qty: 5,
        accepted_qty: 0,
        rejected_qty: 0,
        qc_summary: {
          accepted_qty: 0,
          rejected_qty: 0,
          blocked_pending_qty: 0,
          uninspected_qty: 5,
          unresolved_qty: 5,
        },
        qc_records: [],
      },
    ],
  };
  server.use(
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [receiptData],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
    http.get("*/api/v1/admin/receipts/101", () =>
      HttpResponse.json(
        { status: true, message: "", data: receiptData },
        { headers: { ETag: '"v1-receipt-101-v1"' } },
      ),
    ),
    http.post("*/api/v1/admin/receipts/101/qc", async ({ request }) => {
      requests.push({
        key: request.headers.get("Idempotency-Key") ?? "",
        etag: request.headers.get("If-Match"),
        body: await request.json(),
      });
      attempt += 1;
      return attempt === 1
        ? HttpResponse.json(
            {
              status: false,
              message: "In progress",
              code: "REQUEST_IN_PROGRESS",
              data: null,
            },
            { status: 503 },
          )
        : HttpResponse.json(
            { status: true, message: "", data: { ...receiptData, version: 2 } },
            { headers: { ETag: '"v2-receipt-101-v1"' } },
          );
    }),
  );
  render(
    <ReceivingPanel
      scope="staff:qc"
      access={{
        read_operations: ["F06-API-004", "F06-API-005"],
        write_operations: ["F06-API-007"],
      }}
    />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "GRN-101 · qc_pending" }),
  );
  fireEvent.change(await screen.findByLabelText("Receipt line"), {
    target: { value: "501" },
  });
  fireEvent.change(screen.getByLabelText("QC quantity"), {
    target: { value: "2" },
  });
  fireEvent.change(screen.getByLabelText("Reason"), {
    target: { value: "Seal damaged" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Block pending QC quantity" }),
  );
  await screen.findByText(/Response uncertain/);
  expect(screen.queryByLabelText("Evidence file")).toBeNull();
  fireEvent.click(screen.getByRole("button", { name: "Retry saved request" }));
  await screen.findByText("Saved.");
  // Awaited like the other capture list in this file: the read waits for the retry's two attempts rather than
  // assuming they are both there the moment "Saved." renders.
  await waitFor(() => expect(requests).toHaveLength(2));
  expect(requests[0].key).not.toBe("");
  expect(requests[1].key).toBe(requests[0].key);
  expect(requests.map((request) => request.etag)).toEqual([
    '"v1-receipt-101-v1"',
    '"v1-receipt-101-v1"',
  ]);
  expect(requests[0].body).toEqual({
    items: [
      { line_id: "501", quantity: 2, result: "block", reason: "Seal damaged" },
    ],
  });
  expect(requests[1].body).toEqual(requests[0].body);
});

it("refreshes authorized receipt detail after 412 without repeating the QC intent", async () => {
  await english();
  const etags: Array<string | null> = [];
  let detailReads = 0;
  const receiptData = {
    id: "101",
    receipt_number: "GRN-101",
    purchase_order_id: "42",
    source_document_id: "97",
    received_at: "2026-12-10T10:00:00Z",
    status: "qc_pending",
    version: 1,
    items: [
      {
        id: "501",
        goods_receipt_id: "101",
        po_line_id: "81",
        lot_id: "601",
        received_qty: 5,
        accepted_qty: 0,
        rejected_qty: 0,
        qc_summary: {
          accepted_qty: 0,
          rejected_qty: 0,
          blocked_pending_qty: 0,
          uninspected_qty: 5,
          unresolved_qty: 5,
        },
        qc_records: [],
      },
    ],
  };
  server.use(
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [receiptData],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
    http.get("*/api/v1/admin/receipts/101", () => {
      detailReads += 1;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...receiptData, version: detailReads > 1 ? 2 : 1 },
        },
        {
          headers: {
            ETag:
              detailReads > 1 ? '"v2-receipt-101-v1"' : '"v1-receipt-101-v1"',
          },
        },
      );
    }),
    http.post("*/api/v1/admin/receipts/101/qc", ({ request }) => {
      etags.push(request.headers.get("If-Match"));
      return HttpResponse.json(
        {
          status: false,
          message: "Stale",
          code: "VERSION_CONFLICT",
          data: null,
        },
        { status: 412 },
      );
    }),
  );
  render(
    <ReceivingPanel
      scope="staff:qc-412"
      access={{
        read_operations: ["F06-API-004", "F06-API-005"],
        write_operations: ["F06-API-007"],
      }}
    />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "GRN-101 · qc_pending" }),
  );
  fireEvent.change(await screen.findByLabelText("Receipt line"), {
    target: { value: "501" },
  });
  fireEvent.change(screen.getByLabelText("QC quantity"), {
    target: { value: "1" },
  });
  fireEvent.change(screen.getByLabelText("Reason"), {
    target: { value: "Surface defect" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Reject quantity" }));
  await screen.findByText(/saved version is stale/i);
  expect(etags).toEqual(['"v1-receipt-101-v1"']);
  expect(detailReads).toBe(2);
  expect(
    screen.queryByRole("button", { name: "Retry saved request" }),
  ).toBeNull();
});

it("drops a staged evidence response that lands after the receipt evidence grant is withdrawn", async () => {
  await english();
  let releaseStaging: (() => void) | undefined;
  const stagingGate = new Promise<void>((resolve) => {
    releaseStaging = resolve;
  });
  let stagingCalls = 0;
  server.use(
    http.get("*/api/v1/admin/receiving/purchase-orders/42", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "42",
            status: "committed",
            version: 4,
            lines: [
              {
                id: "81",
                sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
                ordered_qty: 3,
                received_qty: 0,
                remaining_qty: 3,
              },
            ],
          },
        },
        { headers: { ETag: '"v4-po-42"' } },
      ),
    ),
    http.post("*/api/v1/admin/procurement-evidence/staging", async () => {
      stagingCalls += 1;
      await stagingGate;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "97",
            staging_handle: "A".repeat(43),
            state: "staged",
            document_type: "receipt_source_document",
          },
        },
        { status: 201 },
      );
    }),
  );
  const access = {
    read_operations: ["F06-API-023"],
    write_operations: ["F06-API-006"],
    procurement_evidence_types: { "F14-API-034": ["receipt_source_document"] },
  };
  const { rerender } = render(
    <ReceivingPanel scope="staff:session" access={access} />,
  );
  fireEvent.change(screen.getByLabelText("Purchase order ID"), {
    target: { value: "42" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Load" }));
  await screen.findByText("42 · committed");
  fireEvent.change(screen.getByLabelText("Evidence file"), {
    target: {
      files: [
        new File(["synthetic"], "source.pdf", { type: "application/pdf" }),
      ],
    },
  });
  fireEvent.submit(
    screen.getByRole("button", { name: "Stage file" }).closest("form")!,
  );
  await waitFor(() => expect(stagingCalls).toBe(1));
  rerender(
    <ReceivingPanel
      scope="staff:session"
      access={{ ...access, procurement_evidence_types: {} }}
    />,
  );
  releaseStaging?.();
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
  await waitFor(() =>
    expect(screen.queryByText("Evidence staged for this session.")).toBeNull(),
  );
  expect(screen.queryByLabelText("Evidence file")).toBeNull();
  // Withdrawing the evidence type also resets the loaded order, so nothing can be
  // received on the strength of the staged proof.
  expect(
    screen.queryByRole("button", { name: "Receive into quarantine" }),
  ).toBeNull();
  expect(screen.queryByText("42 · committed")).toBeNull();
});

it("drops a receipt response that lands after the session scope changes", async () => {
  await english();
  let releaseReceipt: (() => void) | undefined;
  const receiptGate = new Promise<void>((resolve) => {
    releaseReceipt = resolve;
  });
  let receiptCalls = 0;
  server.use(
    http.get("*/api/v1/admin/receiving/purchase-orders/42", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "42",
            status: "committed",
            version: 4,
            lines: [
              {
                id: "81",
                sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
                ordered_qty: 3,
                received_qty: 0,
                remaining_qty: 3,
              },
            ],
          },
        },
        { headers: { ETag: '"v4-po-42"' } },
      ),
    ),
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 0,
          has_more: false,
        },
      }),
    ),
    http.post("*/api/v1/admin/procurement-evidence/staging", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "97",
            staging_handle: "A".repeat(43),
            state: "staged",
            document_type: "receipt_source_document",
          },
        },
        { status: 201 },
      ),
    ),
    http.post("*/api/v1/admin/receipts", async ({ request }) => {
      await request.json();
      receiptCalls += 1;
      await receiptGate;
      return HttpResponse.json({
        status: true,
        message: "",
        data: {
          id: "101",
          receipt_number: "GRN-101",
          purchase_order_id: "42",
          source_document_id: "97",
          received_at: "2026-12-10T10:00:00Z",
          status: "qc_pending",
          version: 1,
          items: [],
        },
      });
    }),
  );
  const access = {
    read_operations: ["F06-API-023"],
    write_operations: ["F06-API-006"],
    procurement_evidence_types: { "F14-API-034": ["receipt_source_document"] },
  };
  const { rerender } = render(
    <ReceivingPanel scope="staff:session" access={access} />,
  );
  fireEvent.change(screen.getByLabelText("Purchase order ID"), {
    target: { value: "42" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Load" }));
  await screen.findByText("42 · committed");
  fireEvent.change(screen.getByLabelText("Evidence file"), {
    target: {
      files: [
        new File(["synthetic"], "source.pdf", { type: "application/pdf" }),
      ],
    },
  });
  fireEvent.submit(
    screen.getByRole("button", { name: "Stage file" }).closest("form")!,
  );
  await screen.findByText("Evidence staged for this session.");
  const [line] = lineFieldsets();
  fireEvent.click(within(line).getByLabelText("Receive this line"));
  fireEvent.change(within(line).getByLabelText("Quantity"), {
    target: { value: "1" },
  });
  fireEvent.change(within(line).getByLabelText("Manufacturer lot"), {
    target: { value: "MFG-LOT-9" },
  });
  fireEvent.change(within(line).getByLabelText("Expiry date"), {
    target: { value: "2027-07-31" },
  });
  fireEvent.change(within(line).getByLabelText("Manufactured date"), {
    target: { value: "2026-03-31" },
  });
  fireEvent.change(screen.getByLabelText("Actual receipt date and time"), {
    target: { value: "2026-12-10T10:30" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Receive into quarantine" }),
  );
  await waitFor(() => expect(receiptCalls).toBe(1));
  rerender(<ReceivingPanel scope="staff:session-2" access={access} />);
  releaseReceipt?.();
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
  await waitFor(() => expect(screen.queryByText("Saved.")).toBeNull());
  expect(screen.queryByText(/GRN-101/)).toBeNull();
  expect(
    sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
  ).toBeNull();
});

it("drops a QC response that lands after the principal changes", async () => {
  await english();
  let releaseQc: (() => void) | undefined;
  const qcGate = new Promise<void>((resolve) => {
    releaseQc = resolve;
  });
  let qcCalls = 0;
  const receiptData = {
    id: "101",
    receipt_number: "GRN-101",
    purchase_order_id: "42",
    source_document_id: "97",
    received_at: "2026-12-10T10:00:00Z",
    status: "qc_pending",
    version: 1,
    items: [
      {
        id: "501",
        goods_receipt_id: "101",
        po_line_id: "81",
        lot_id: "601",
        received_qty: 5,
        accepted_qty: 0,
        rejected_qty: 0,
        qc_summary: {
          accepted_qty: 0,
          rejected_qty: 0,
          blocked_pending_qty: 0,
          uninspected_qty: 5,
          unresolved_qty: 5,
        },
        qc_records: [],
      },
    ],
  };
  server.use(
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [receiptData],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
    http.get("*/api/v1/admin/receipts/101", () =>
      HttpResponse.json(
        { status: true, message: "", data: receiptData },
        { headers: { ETag: '"v1-receipt-101-v1"' } },
      ),
    ),
    http.post("*/api/v1/admin/receipts/101/qc", async ({ request }) => {
      await request.json();
      qcCalls += 1;
      await qcGate;
      return HttpResponse.json(
        { status: true, message: "", data: { ...receiptData, version: 2 } },
        { headers: { ETag: '"v2-receipt-101-v1"' } },
      );
    }),
  );
  const access = {
    read_operations: ["F06-API-004", "F06-API-005"],
    write_operations: ["F06-API-007"],
  };
  const { rerender } = render(
    <ReceivingPanel scope="staff:qc" access={access} />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "GRN-101 · qc_pending" }),
  );
  fireEvent.change(await screen.findByLabelText("Receipt line"), {
    target: { value: "501" },
  });
  fireEvent.change(screen.getByLabelText("QC quantity"), {
    target: { value: "2" },
  });
  fireEvent.change(screen.getByLabelText("Reason"), {
    target: { value: "Seal damaged" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Block pending QC quantity" }),
  );
  await waitFor(() => expect(qcCalls).toBe(1));
  rerender(<ReceivingPanel scope="owner-2:qc" access={access} />);
  releaseQc?.();
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
  await waitFor(() => expect(screen.queryByText("Saved.")).toBeNull());
  expect(screen.queryByText(/Response uncertain/)).toBeNull();
  expect(
    sessionStorage.getItem("dental.admin.receiving.pending.staff:qc"),
  ).toBeNull();
});

it.each([
  ["en", "Record inspection pass and release quantity"],
  ["ar", "تسجيل نجاح الفحص وإتاحة الكمية للبيع"],
])(
  "disables the owner release button before evidence in %s",
  async (lang, name) => {
    await localization.changeLanguage(lang);
    const row = {
      id: "101",
      receipt_number: "GRN-101",
      purchase_order_id: "42",
      source_document_id: "97",
      received_at: "2026-12-10T10:00:00Z",
      status: "qc_pending",
      version: 1,
      items: [],
    };
    server.use(
      http.get("*/api/v1/admin/receipts", () =>
        HttpResponse.json({
          status: true,
          message: "",
          data: [row],
          pagination: {
            current_page: 1,
            per_page: 30,
            last_page: 1,
            total: 1,
            has_more: false,
          },
        }),
      ),
      http.get("*/api/v1/admin/receipts/101", () =>
        HttpResponse.json(
          { status: true, message: "", data: row },
          { headers: { ETag: '"v1-receipt-101-v1"' } },
        ),
      ),
    );
    render(
      <ReceivingPanel
        scope="owner:qc"
        access={{
          read_operations: ["F06-API-004", "F06-API-005"],
          write_operations: ["F06-API-007"],
          can_release: true,
          procurement_evidence_types: {
            "F14-API-034": ["qc_inspection_record"],
          },
        }}
      />,
    );
    fireEvent.click(
      await screen.findByRole("button", { name: "GRN-101 · qc_pending" }),
    );
    expect(
      (await screen.findByRole("button", { name })).hasAttribute("disabled"),
    ).toBe(true);
  },
);

const ledgerLot = {
  id: "31",
  sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
  internal_code: "LOT-SYNTHETIC-31",
  manufacturer_lot: null,
  expiry_date: "2027-06-30",
  manufactured_date: null,
  blocked: false,
  block_reason: null,
  version: 1,
  stock: {
    id: "77",
    lot_id: "31",
    released_qty: 8,
    quarantine_qty: 0,
    blocked_qty: 1,
    reserved_qty: 0,
    version: 2,
    physical_qty: 9,
    available_qty: 8,
  },
};

function ledgerPage(rows: unknown[]) {
  return {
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
  };
}

it("shows the ledger to a session that holds its code, and asks for the lot he picked", async () => {
  await english();
  const asked: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(ledgerPage([ledgerLot])),
    ),
    http.get("*/api/v1/admin/stock-movements", ({ request }) => {
      asked.push(request.url);
      return HttpResponse.json(
        ledgerPage([
          {
            id: "902",
            lot_id: "31",
            sku_id: "41",
            movement_type: "block",
            released_delta: "-1",
            quarantine_delta: "0",
            blocked_delta: "1",
            source_type: "lot_hold_event",
            source_id: "5",
            occurred_at: "2026-12-03T10:00:00.000000Z",
            reason: "Damaged in the aisle.",
          },
          {
            id: "901",
            lot_id: "31",
            sku_id: "41",
            movement_type: "receipt",
            released_delta: "0",
            quarantine_delta: "9",
            blocked_delta: "0",
            source_type: "goods_receipt",
            source_id: "6",
            occurred_at: "2026-12-01T10:00:00.000000Z",
            reason: null,
          },
        ]),
      );
    }),
  );
  render(
    <ReceivingPanel
      scope="owner:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-002", "F06-API-003"],
        write_operations: [],
      }}
    />,
  );

  fireEvent.click(await screen.findByRole("button", { name: "Ledger" }));

  // The button asks for the lot it belongs to, not for the whole shop.
  await waitFor(() => expect(asked).toHaveLength(1));
  expect(asked[0]).toContain("lot_id=31");
  // The deltas are the server's signed strings, and a bucket that did not move is not printed.
  expect(await screen.findByText(/released -1, blocked \+1/)).toBeTruthy();
  expect(screen.getByText(/quarantine \+9/)).toBeTruthy();
  expect(screen.getByText(/Damaged in the aisle/)).toBeTruthy();
  expect(screen.getByText(/Showing 2 of 2 movements/)).toBeTruthy();
});

it("offers no ledger to a session without its code", async () => {
  await english();
  const asked: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(ledgerPage([ledgerLot])),
    ),
    http.get("*/api/v1/admin/stock-movements", ({ request }) => {
      asked.push(request.url);
      return HttpResponse.json(ledgerPage([]));
    }),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-002"],
        write_operations: [],
      }}
    />,
  );

  // The lots list is there, so this is not a blank panel; the ledger is simply not offered.
  expect(await screen.findByText(/LOT-SYNTHETIC-31/)).toBeTruthy();
  expect(screen.queryByRole("heading", { name: "Movement ledger" })).toBeNull();
  expect(screen.queryByRole("button", { name: "Ledger" })).toBeNull();
  expect(asked).toEqual([]);
});

const heldLot = {
  ...ledgerLot,
  blocked: true,
  block_reason: "Suspect batch.",
  active_holds: [
    {
      hold_event_id: "501",
      source_qc_record_id: "61",
      goods_receipt_id: "7",
      scope: "consignment",
      reason: "Suspect batch.",
      created_at: "2026-12-03T10:00:00.000000Z",
      lot_count: 2,
    },
  ],
};

const receiptWithTwoLots = {
  id: "7",
  receipt_number: "GRN-SYNTHETIC-7",
  purchase_order_id: "3",
  source_document_id: "9",
  received_at: "2026-12-01T10:00:00.000000Z",
  status: "qc_pending",
  version: 2,
  items: [
    {
      id: "71",
      goods_receipt_id: "7",
      po_line_id: "81",
      lot_id: "31",
      received_qty: 2,
      accepted_qty: 0,
      rejected_qty: 0,
    },
    {
      id: "72",
      goods_receipt_id: "7",
      po_line_id: "82",
      lot_id: "32",
      received_qty: 2,
      accepted_qty: 0,
      rejected_qty: 0,
    },
  ],
};

it("warns how many lots a consignment hold covers before it lifts anything", async () => {
  await english();
  const posted: Array<{ body: unknown; ifMatch: string | null }> = [];
  const receiptsRead: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(ledgerPage([heldLot])),
    ),
    http.get("*/api/v1/admin/inventory/lots/31", () =>
      HttpResponse.json(
        { status: true, message: "", data: heldLot },
        { headers: { ETag: '"v3-s4-lot-31-inventory-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/receipts/7", ({ request }) => {
      receiptsRead.push(request.url);
      return HttpResponse.json({
        status: true,
        message: "",
        data: receiptWithTwoLots,
      });
    }),
    http.post(
      "*/api/v1/admin/inventory/lots/31/unblock",
      async ({ request }) => {
        posted.push({
          body: await request.json(),
          ifMatch: request.headers.get("If-Match"),
        });
        return HttpResponse.json({
          status: true,
          message: "",
          data: {
            ...heldLot,
            blocked: false,
            block_reason: null,
            active_holds: [],
            hold_group: { scope: "consignment", lot_count: 2 },
          },
        });
      },
    ),
  );
  render(
    <ReceivingPanel
      scope="owner:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-002", "F06-API-005"],
        write_operations: ["F06-API-009"],
      }}
    />,
  );

  fireEvent.click(
    await screen.findByRole("button", { name: /LOT-SYNTHETIC-31/ }),
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Release the hold" }),
  );

  // The count comes before the press, and it says what the press will do to every lot in the group.
  expect(
    await screen.findByText(
      /This lifts a consignment hold covering 2 lots. All 2 move to quarantine/,
    ),
  ).toBeTruthy();
  expect(posted).toHaveLength(0);

  fireEvent.change(screen.getByLabelText("Why the hold is being lifted"), {
    target: { value: "The supplier cleared the finding." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Confirm the release" }));

  expect(
    await screen.findByText(/Hold lifted. 2 lot\(s\) are in quarantine/),
  ).toBeTruthy();
  expect(posted).toEqual([
    {
      body: { reason: "The supplier cleared the finding." },
      ifMatch: '"v3-s4-lot-31-inventory-v1"',
    },
  ]);
  // The number came from the hold, so the receipt was never opened for it.
  expect(receiptsRead).toEqual([]);
});

it("releases with the count from the hold for a role that cannot read the receipt", async () => {
  await english();
  const posted: string[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(ledgerPage([heldLot])),
    ),
    http.get("*/api/v1/admin/inventory/lots/31", () =>
      HttpResponse.json(
        { status: true, message: "", data: heldLot },
        { headers: { ETag: '"v3-s4-lot-31-inventory-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/receipts/7", () =>
      HttpResponse.json({ status: false }, { status: 403 }),
    ),
    http.post("*/api/v1/admin/inventory/lots/31/unblock", ({ request }) => {
      posted.push(request.url);
      return HttpResponse.json({
        status: true,
        message: "",
        data: {
          ...heldLot,
          blocked: false,
          block_reason: null,
          active_holds: [],
          hold_group: { scope: "consignment", lot_count: 2 },
        },
      });
    }),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        // The unblock is granted and the receipt read is not. The count is on the hold, so this role lifts a
        // group it could not have counted for itself.
        read_operations: ["F06-API-001", "F06-API-002"],
        write_operations: ["F06-API-009"],
      }}
    />,
  );

  fireEvent.click(
    await screen.findByRole("button", { name: /LOT-SYNTHETIC-31/ }),
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Release the hold" }),
  );

  expect(
    await screen.findByText(
      /This lifts a consignment hold covering 2 lots. All 2 move to quarantine/,
    ),
  ).toBeTruthy();
  fireEvent.change(screen.getByLabelText("Why the hold is being lifted"), {
    target: { value: "Cleared by the supplier." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Confirm the release" }));
  expect(
    await screen.findByText(/Hold lifted. 2 lot\(s\) are in quarantine/),
  ).toBeTruthy();
  expect(posted).toHaveLength(1);
});

it("offers no release to a session without the unblock code", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(ledgerPage([heldLot])),
    ),
    http.get("*/api/v1/admin/inventory/lots/31", () =>
      HttpResponse.json(
        { status: true, message: "", data: heldLot },
        { headers: { ETag: '"v3-s4-lot-31-inventory-v1"' } },
      ),
    ),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-002"],
        write_operations: [],
      }}
    />,
  );

  fireEvent.click(
    await screen.findByRole("button", { name: /LOT-SYNTHETIC-31/ }),
  );
  // The hold is visible; the way to lift it is not.
  expect(await screen.findByText(/consignment: Suspect batch/)).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Release the hold" })).toBeNull();
});

it("says what an empty list means rather than showing a blank box", async () => {
  await english();
  const empty = {
    status: true,
    message: "",
    data: [],
    pagination: {
      current_page: 1,
      per_page: 30,
      last_page: 1,
      total: 0,
      has_more: false,
    },
  };
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () => HttpResponse.json(empty)),
    http.get("*/api/v1/admin/receipts", () => HttpResponse.json(empty)),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-004"],
        write_operations: [],
      }}
    />,
  );
  expect(await screen.findByText(/Nothing has been received yet/)).toBeTruthy();
  expect(screen.getByText(/No receipt has been recorded yet/)).toBeTruthy();
  expect(screen.queryByText("Loading…")).toBeNull();
});

it("does not say a list is empty when the read that fills it failed", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () =>
      HttpResponse.json(
        { status: false, message: "boom", data: null },
        { status: 500 },
      ),
    ),
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 0,
          has_more: false,
        },
      }),
    ),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-004"],
        write_operations: [],
      }}
    />,
  );
  expect(await screen.findByRole("status")).toBeTruthy();
  // The failed list says so itself: without this line, deleting the failed branch and falling back to "Loading…"
  // passes, because that state also has no sentence and does have the notice.
  expect(screen.getByText(/This list could not be read/)).toBeTruthy();
  // The lots read never answered, so the screen must not say there are no lots; the receipts read did answer.
  expect(screen.queryByText(/Nothing has been received yet/)).toBeNull();
  expect(screen.getByText(/No receipt has been recorded yet/)).toBeTruthy();
});

it("says a list failed even when the other list answered", async () => {
  await english();
  const empty = {
    status: true,
    message: "",
    data: [],
    pagination: {
      current_page: 1,
      per_page: 30,
      last_page: 1,
      total: 0,
      has_more: false,
    },
  };
  server.use(
    http.get("*/api/v1/admin/inventory/lots", () => HttpResponse.json(empty)),
    http.get("*/api/v1/admin/receipts", () =>
      HttpResponse.json(
        { status: false, message: "boom", data: null },
        { status: 500 },
      ),
    ),
  );
  render(
    <ReceivingPanel
      scope="staff:session"
      access={{
        read_operations: ["F06-API-001", "F06-API-004"],
        write_operations: [],
      }}
    />,
  );
  expect(await screen.findByText(/This list could not be read/)).toBeTruthy();
  // The receipts read never answered, so its box says so; the lots read did answer, and it says there are none.
  expect(screen.queryByText(/No receipt has been recorded yet/)).toBeNull();
  expect(screen.getByText(/Nothing has been received yet/)).toBeTruthy();
});
