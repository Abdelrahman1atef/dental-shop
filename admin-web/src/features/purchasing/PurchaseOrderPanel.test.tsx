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
import { PurchaseOrderPanel } from "./PurchaseOrderPanel";
import type { PurchaseOrder } from "./purchaseOrderApi";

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
const poListItem = Object.fromEntries(
  Object.entries(po).filter(([field]) => field !== "commitment_evidence_id"),
);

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
      return HttpResponse.json({ ...empty, data: [poListItem] });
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
  fireEvent.click(screen.getByRole("button", { name: "Add line" }));
  const skuInputs = screen.getAllByLabelText("Public SKU ID");
  const costInputs = screen.getAllByLabelText("Unit cost (EGP)");
  fireEvent.change(skuInputs[1], {
    target: { value: "01ARZ3NDEKTSV4RRFFQ69G5FAW" },
  });
  fireEvent.change(costInputs[1], { target: { value: "0.000001" } });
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
      {
        sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAW",
        ordered_qty: 1,
        unit_cost: "0.000001",
      },
    ],
  });
  expect(screen.queryByRole("button", { name: "Open" })).toBeNull();
});

it("keeps an uncertain create on its original idempotency key and hides returned detail without F07-011", async () => {
  await english();
  const keys: string[] = [];
  let calls = 0;
  server.use(
    http.post("*/api/v1/admin/purchase-orders", async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      calls++;
      if (calls === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Unavailable",
            code: "SERVICE_UNAVAILABLE",
            data: null,
          },
          { status: 503 },
        );
      return HttpResponse.json(
        { status: true, message: "", data: po },
        { status: 201, headers: { ETag: '"purchase-order-15-v1"' } },
      );
    }),
  );
  render(
    <PurchaseOrderPanel
      access={{ read_operations: [], write_operations: ["F07-API-012"] }}
      scope="maker:session"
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
  await screen.findByText(/result is uncertain/i);
  fireEvent.click(screen.getByRole("button", { name: "Create draft" }));
  await screen.findByText(/Draft purchase order created/);
  expect(keys).toHaveLength(2);
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/i);
  expect(keys[1]).toBe(keys[0]);
  expect(screen.queryByText("PO-SYNTHETIC-15 — draft")).toBeNull();
  expect(screen.queryByText("12.340000 EGP")).toBeNull();
});

it("retries an uncertain submit with the original ETag and idempotency key", async () => {
  await english();
  const keys: string[] = [];
  const matches: string[] = [];
  let calls = 0;
  server.use(
    http.get("*/api/v1/admin/purchase-orders/15", () =>
      HttpResponse.json(
        { status: true, message: "", data: po },
        { headers: { ETag: '"purchase-order-15-v1"' } },
      ),
    ),
    http.post(
      "*/api/v1/admin/purchase-orders/15/submit",
      async ({ request }) => {
        keys.push(request.headers.get("Idempotency-Key") ?? "");
        matches.push(request.headers.get("If-Match") ?? "");
        calls++;
        if (calls === 1)
          return HttpResponse.json(
            {
              status: false,
              message: "Unavailable",
              code: "SERVICE_UNAVAILABLE",
              data: null,
            },
            { status: 503 },
          );
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: { ...po, status: "submitted", version: 2 },
          },
          { headers: { ETag: '"purchase-order-15-v2"' } },
        );
      },
    ),
  );
  render(
    <PurchaseOrderPanel
      access={{
        read_operations: ["F07-API-011"],
        write_operations: ["F07-API-014"],
      }}
      scope="maker:session"
    />,
  );
  fireEvent.change(screen.getByLabelText("PO ID"), { target: { value: "15" } });
  fireEvent.click(screen.getByRole("button", { name: "Open" }));
  await screen.findByText("PO-SYNTHETIC-15 — draft");
  fireEvent.click(
    screen.getByRole("button", { name: "Submit for owner decision" }),
  );
  await screen.findByText(/result is uncertain/i);
  fireEvent.click(
    screen.getByRole("button", { name: "Submit for owner decision" }),
  );
  await screen.findByText("PO-SYNTHETIC-15 — submitted");
  expect(keys).toHaveLength(2);
  expect(keys[1]).toBe(keys[0]);
  expect(matches).toEqual(['"purchase-order-15-v1"', '"purchase-order-15-v1"']);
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

it("runs the multi-line edit, submit, reject/resubmit and approval journey", async () => {
  await english();
  let order: PurchaseOrder = {
    ...po,
    status: "draft",
    currency: "EGP",
    committed_at: null,
    commitment_evidence_id: null,
    items: [
      ...po.items,
      {
        ...po.items[0],
        id: "19",
        sku_id: "01ARZ3NDEKTSV4RRFFQ69G5FAW",
        ordered_qty: 3,
        unit_cost: "0.000001",
      },
    ],
  };
  const actions: Array<{
    path: string;
    etag: string;
    key: string;
    body: unknown;
  }> = [];
  let patchBody:
    | {
        distributor_id: string;
        items: Array<{
          sku_id: string;
          ordered_qty: number;
          unit_cost: string;
        }>;
      }
    | undefined;
  server.use(
    http.get("*/api/v1/admin/approvals", () => HttpResponse.json(empty)),
    http.get("*/api/v1/admin/purchase-orders/15", () =>
      HttpResponse.json(
        { status: true, message: "", data: order },
        { headers: { ETag: `"purchase-order-15-v${order.version}"` } },
      ),
    ),
    http.patch("*/api/v1/admin/purchase-orders/15", async ({ request }) => {
      patchBody = (await request.json()) as NonNullable<typeof patchBody>;
      order = {
        ...order,
        version: order.version + 1,
        distributor_id: patchBody.distributor_id,
        items: patchBody.items.map((item, i) => ({
          ...order.items[i],
          ...item,
        })),
      };
      return HttpResponse.json(
        { status: true, message: "", data: order },
        { headers: { ETag: `"purchase-order-15-v${order.version}"` } },
      );
    }),
    http.post(
      "*/api/v1/admin/purchase-orders/15/:action",
      async ({ request, params }) => {
        const action = String(params.action);
        const body = await request.json();
        actions.push({
          path: new URL(request.url).pathname,
          etag: request.headers.get("If-Match") ?? "",
          key: request.headers.get("Idempotency-Key") ?? "",
          body,
        });
        order = {
          ...order,
          version: order.version + 1,
          status:
            action === "submit"
              ? "submitted"
              : action === "reject"
                ? "draft"
                : action === "approve"
                  ? "approved"
                  : "committed",
          commitment_evidence_id:
            action === "commit" ? "70" : order.commitment_evidence_id,
          committed_at:
            action === "commit"
              ? "2026-12-10T09:30:00.123456Z"
              : order.committed_at,
        };
        return HttpResponse.json(
          { status: true, message: "", data: order },
          { headers: { ETag: `"purchase-order-15-v${order.version}"` } },
        );
      },
    ),
  );
  render(
    <PurchaseOrderPanel
      access={{
        read_operations: [
          "F07-API-011",
          "F14-API-036",
          "F14-API-016",
          "F14-API-017",
        ],
        write_operations: [
          "F07-API-013",
          "F07-API-014",
          "F07-API-015",
          "F07-API-016",
          "F07-API-017",
        ],
        procurement_evidence_types: {
          "F14-API-034": ["po_owner_decision", "po_commitment"],
          "F14-API-036": ["po_owner_decision", "po_commitment"],
        },
      }}
      scope="synthetic-owner:current-session"
    />,
  );
  fireEvent.change(screen.getByLabelText("PO ID"), { target: { value: "15" } });
  fireEvent.click(screen.getByRole("button", { name: "Open" }));
  await screen.findByText("PO-SYNTHETIC-15 — draft");
  fireEvent.click(screen.getByRole("button", { name: "Edit draft" }));
  fireEvent.change(screen.getAllByLabelText("Quantity")[1], {
    target: { value: "4" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save draft" }));
  await screen.findByText(/Draft changes saved/);
  if (!patchBody) throw new Error("The draft patch request was not observed.");
  expect(patchBody.items).toHaveLength(2);
  expect(patchBody.items[1].ordered_qty).toBe(4);

  fireEvent.click(
    screen.getByRole("button", { name: "Submit for owner decision" }),
  );
  await screen.findByText("PO-SYNTHETIC-15 — submitted");
  await waitFor(() =>
    expect(
      (
        screen.getByRole("button", {
          name: "Reject to draft",
        }) as HTMLButtonElement
      ).disabled,
    ).toBe(false),
  );
  fireEvent.change(screen.getByLabelText("Decision reason"), {
    target: { value: "Reviewed synthetic evidence" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Reject to draft" }));
  await screen.findByText("PO-SYNTHETIC-15 — draft");
  await waitFor(() =>
    expect(
      (
        screen.getByRole("button", {
          name: "Submit for owner decision",
        }) as HTMLButtonElement
      ).disabled,
    ).toBe(false),
  );
  expect(actions.at(-1)?.body).toEqual({
    reason: "Reviewed synthetic evidence",
  });

  fireEvent.click(
    screen.getByRole("button", { name: "Submit for owner decision" }),
  );
  await screen.findByText("PO-SYNTHETIC-15 — submitted");
  await waitFor(() =>
    expect(
      (screen.getByRole("button", { name: "Approve" }) as HTMLButtonElement)
        .disabled,
    ).toBe(false),
  );
  fireEvent.change(screen.getByLabelText("Decision reason"), {
    target: { value: "Approved after revision" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Approve" }));
  await screen.findByText("PO-SYNTHETIC-15 — approved");
  expect(actions.at(-1)?.body).toEqual({ reason: "Approved after revision" });

  expect(actions.map((action) => action.path.split("/").at(-1))).toEqual([
    "submit",
    "reject",
    "submit",
    "approve",
  ]);
  expect(actions.map((action) => action.etag)).toEqual([
    '"purchase-order-15-v2"',
    '"purchase-order-15-v3"',
    '"purchase-order-15-v4"',
    '"purchase-order-15-v5"',
  ]);
  expect(actions.every((action) => /^[0-9a-f-]{36}$/i.test(action.key))).toBe(
    true,
  );
  expect(actions).toHaveLength(4);
});
