import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { PurchaseOrderPanel } from "./PurchaseOrderPanel";

afterEach(() => cleanup());
const empty = {
  status: true,
  message: "",
  data: [],
  pagination: {
    current_page: 1,
    per_page: 20,
    total: 0,
    last_page: 1,
    has_more: false,
  },
};
const po = {
  id: "15",
  po_number: "PO-SYNTHETIC-15",
  distributor_id: "4",
  status: "draft",
  owner_approval_id: null,
  committed_at: null,
  currency: "EGP",
  version: 1,
  items: [
    {
      id: "18",
      sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
      ordered_qty: 2,
      unit_cost: "12.340000",
      received_qty: 0,
      distributor_quote_id: null,
      source_document_id: null,
    },
  ],
  commitment_evidence_id: null,
};

async function english() {
  await localization.changeLanguage("en");
}

it("hides PO journeys when no exact operation is projected", async () => {
  await english();
  render(
    <PurchaseOrderPanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:session"
    />,
  );
  expect(screen.queryByRole("heading", { name: "Purchase orders" })).toBeNull();
});

it("uses the exact bounded list contract and does not call detail for list-only access", async () => {
  await english();
  const detail = vi.fn();
  let query = "";
  server.use(
    http.get("*/api/v1/admin/purchase-orders", ({ request }) => {
      query = new URL(request.url).search;
      return HttpResponse.json({ ...empty, data: [po] });
    }),
    http.get("*/api/v1/admin/purchase-orders/15", () => {
      detail();
      return HttpResponse.json({ status: true, message: "", data: po });
    }),
  );
  render(
    <PurchaseOrderPanel
      access={{ read_operations: ["F07-API-010"], write_operations: [] }}
      scope="staff:session"
    />,
  );
  await screen.findByText("PO-SYNTHETIC-15 — draft");
  expect(query).toContain("page=1");
  expect(query).toContain("per_page=20");
  expect(detail).not.toHaveBeenCalled();
  expect(screen.queryByRole("button", { name: /PO-SYNTHETIC/ })).toBeNull();
});

it("allows a create-only user to create a pending draft without list or detail reads", async () => {
  await english();
  const writes: unknown[] = [];
  server.use(
    http.post("*/api/v1/admin/purchase-orders", async ({ request }) => {
      writes.push(await request.json());
      return HttpResponse.json(
        { status: true, message: "", data: po },
        {
          status: 201,
          headers: {
            ETag: '"purchase-order-15-v1"',
            Location: "/api/v1/admin/purchase-orders/15",
          },
        },
      );
    }),
  );
  render(
    <PurchaseOrderPanel
      access={{ read_operations: [], write_operations: ["F07-API-012"] }}
      scope="staff:session"
    />,
  );
  fireEvent.change(screen.getByLabelText("Distributor ID"), {
    target: { value: "4" },
  });
  fireEvent.change(screen.getByLabelText("Public SKU ID"), {
    target: { value: "01ARZ3NDEKTSV4RRFFQ69G5FAV" },
  });
  fireEvent.change(screen.getByLabelText("Unit cost (EGP)"), {
    target: { value: "12.340000" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Create draft" }));
  await screen.findByText(/Draft purchase order created/);
  expect(writes).toHaveLength(1);
  expect(writes[0]).toEqual({
    distributor_id: "4",
    items: [
      {
        sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
        ordered_qty: 1,
        unit_cost: "12.340000",
      },
    ],
  });
  expect(screen.queryByRole("button", { name: "Open" })).toBeNull();
});

it("supports exact-ID read-only detail only with F07-011", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/purchase-orders/15", () =>
      HttpResponse.json(
        { status: true, message: "", data: po },
        { headers: { ETag: '"purchase-order-15-v1"' } },
      ),
    ),
  );
  render(
    <PurchaseOrderPanel
      access={{ read_operations: ["F07-API-011"], write_operations: [] }}
      scope="staff:session"
    />,
  );
  fireEvent.change(screen.getByLabelText("PO ID"), { target: { value: "15" } });
  fireEvent.click(screen.getByRole("button", { name: "Open" }));
  await screen.findByText("PO-SYNTHETIC-15 — draft");
  expect(screen.getByText(/Draft is read-only/)).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Submit for owner decision" }),
  ).toBeNull();
});
