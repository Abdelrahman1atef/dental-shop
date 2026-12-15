import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { ApiError } from "@/core/api/client";
import { server } from "@/test/setup";
import { shipmentsApi } from "./shipmentsApi";

const summary = (index: number) => ({
  id: String(index),
  order_id: String(index + 100),
  order_number: `ORD-${index}`,
  carrier_code: "aramex",
  carrier_reference: `AWB-${index}`,
  handover_at: "2026-12-10T09:00:00Z",
  dispatched_at: "2026-12-10T08:59:00Z",
});

const detail = {
  ...summary(1),
  dispatched_by: "Preview Owner",
  evidence: {
    id: "9",
    document_type: "dispatch_handover",
    original_name: "handover.png",
    mime_type: "image/png",
    byte_size: 8,
    staged_at: "2026-12-10T08:00:00Z",
    consumed_at: "2026-12-10T09:00:00Z",
    state: "consumed",
  },
};

const page = (data: unknown[]) => ({
  status: true,
  message: "",
  data,
  pagination: {
    current_page: 1,
    per_page: 30,
    last_page: 1,
    total: data.length,
    has_more: false,
  },
});

it("sends the filters the row actually has and reads the list back", async () => {
  let seen = "";
  server.use(
    http.get("*/api/v1/admin/shipments", ({ request }) => {
      seen = new URL(request.url).search;
      return HttpResponse.json(page([summary(1)]));
    }),
  );

  const answer = await shipmentsApi.list({
    per_page: 30,
    carrier_code: "aramex",
    from: "2026-12-01",
    to: "2026-12-31",
  });

  expect(seen).toContain("carrier_code=aramex");
  expect(seen).toContain("from=2026-12-01");
  expect(answer.body.data).toEqual([summary(1)]);
});

it("reads the handover document as one consumed fact", async () => {
  server.use(
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json({ status: true, message: "", data: detail }),
    ),
  );

  const answer = await shipmentsApi.detail("1");

  expect(answer.body.data.evidence.state).toBe("consumed");
  expect(answer.body.data.evidence.consumed_at).toBe("2026-12-10T09:00:00Z");
});

it("refuses a detail that still hands over a bare evidence id", async () => {
  // The split this slice exists to remove: a row with an id and no consumed
  // document behind it is not a shipment the screen may draw.
  server.use(
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          ...summary(1),
          dispatched_by: "Preview Owner",
          evidence_id: "9",
        },
      }),
    ),
  );

  await expect(shipmentsApi.detail("1")).rejects.toMatchObject({
    kind: "contract",
  });
});

it("refuses a detail whose document is not recorded as consumed", async () => {
  // The client's own half of the rule: a stage the handover never took is not
  // a shipment this screen may draw, whatever the server says about it.
  server.use(
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          ...detail,
          evidence: { ...detail.evidence, state: "staged" },
        },
      }),
    ),
  );

  await expect(shipmentsApi.detail("1")).rejects.toMatchObject({
    kind: "contract",
  });
});

it("surfaces the server's refusal of a shipment its handover did not consume", async () => {
  server.use(
    http.get("*/api/v1/admin/shipments/1", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request conflicts with current state.",
          code: "INVALID_STATE_TRANSITION",
          data: null,
        },
        { status: 409 },
      ),
    ),
  );

  await expect(shipmentsApi.detail("1")).rejects.toSatisfy(
    (failure: unknown) =>
      failure instanceof ApiError &&
      failure.status === 409 &&
      failure.code === "INVALID_STATE_TRANSITION",
  );
});
