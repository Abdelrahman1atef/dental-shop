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
            document_type: "receipt_source_document",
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
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      bodies.push(await request.json());
      attempt += 1;
      return attempt === 1
        ? HttpResponse.error()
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
  fireEvent.submit(
    screen.getByRole("button", { name: "Stage file" }).closest("form")!,
  );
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
    sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
  ).toContain('"kind":"receive"');
  fireEvent.click(screen.getByRole("button", { name: "Retry saved request" }));
  await waitFor(() => expect(screen.getByText("Saved.")).toBeTruthy());
  expect(keys).toHaveLength(2);
  expect(keys[0]).not.toBe("");
  expect(keys[1]).toBe(keys[0]);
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
  expect(
    sessionStorage.getItem("dental.admin.receiving.pending.staff:session"),
  ).toBeNull();
  expect(onAuthorizationFailure).not.toHaveBeenCalled();
});
