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
import { receivingApi } from "./receivingApi";
import { ReceivingPanel } from "./ReceivingPanel";

afterEach(() => {
  cleanup();
  sessionStorage.clear();
});

async function english() {
  await localization.changeLanguage("en");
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

it("retains the same idempotency key and body for uncertain command recovery", async () => {
  await english();
  const keys: string[] = [];
  const etags: Array<string | null> = [];
  const bodies: unknown[] = [];
  const uploads: Array<{ file: File; type: string; key: string }> = [];
  let attempt = 0;
  vi.spyOn(receivingApi, "stage").mockImplementation(
    async (file, type, key) => {
      uploads.push({ file, type, key });
      return {
        status: 201,
        body: {
          status: true,
          message: "",
          data: {
            id: "97",
            staging_handle: "A".repeat(43),
            state: "staged",
            document_type: type,
          },
        },
      } as Awaited<ReturnType<typeof receivingApi.stage>>;
    },
  );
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
    http.post(
      "*/api/v1/admin/procurement-evidence/staging",
      async ({ request }) => {
        await request.arrayBuffer();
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
      },
    ),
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
  await waitFor(() => expect(uploads).toHaveLength(1));
  await screen.findByText("Evidence staged for this session.");
  fireEvent.click(screen.getByLabelText("Receive this line"));
  fireEvent.change(screen.getByLabelText("Quantity"), {
    target: { value: "2" },
  });
  fireEvent.change(screen.getByLabelText("Manufacturer lot"), {
    target: { value: "MFG-LOT-7" },
  });
  fireEvent.change(screen.getByLabelText("Expiry date"), {
    target: { value: "2027-05-31" },
  });
  fireEvent.change(screen.getByLabelText("Manufactured date"), {
    target: { value: "2026-01-31" },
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
  expect(keys).toHaveLength(2);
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
    ],
  });
  expect(uploads).toHaveLength(1);
  expect(uploads[0].type).toBe("receipt_source_document");
  expect(uploads[0].key).not.toBe("");
  expect(
    sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
  ).toBeNull();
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
  expect(requests).toHaveLength(2);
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
