import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { ApiError } from "@/core/api/client";
import { server } from "@/test/setup";
import { costsApi } from "./costsApi";

const cost = (overrides: Record<string, unknown> = {}) => ({
  id: "1",
  shipment_id: "11",
  cost_type: "courier_fee",
  amount: "45.00",
  currency: "EGP",
  evidence_id: "9",
  recorded_by: "7",
  recorded_at: "2026-12-14T10:00:00Z",
  ...overrides,
});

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

it("reads an unknown amount as a null, not as a zero", async () => {
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([cost({ amount: null, evidence_id: null })])),
    ),
  );

  const answer = await costsApi.listShipmentCosts({ per_page: 30 });

  // The distinction the reports depend on: null is "we do not know", and a
  // schema that coerced it to "0.00" would turn an unknown into a spend.
  expect(answer.body.data[0]?.amount).toBeNull();
  expect(answer.body.data[0]?.evidence_id).toBeNull();
});

it("refuses a cost row the contract does not describe", async () => {
  server.use(
    http.get("*/api/v1/admin/shipment-costs", () =>
      HttpResponse.json(page([cost({ currency: "USD" })])),
    ),
  );

  await expect(costsApi.listShipmentCosts({})).rejects.toBeInstanceOf(ApiError);
  await expect(costsApi.listShipmentCosts({})).rejects.toMatchObject({
    kind: "contract",
  });
});

it("sends the record with the key that makes a retry a replay", async () => {
  let key: string | null = null;
  server.use(
    http.post("*/api/v1/admin/shipment-costs", ({ request }) => {
      key = request.headers.get("idempotency-key");
      return HttpResponse.json(
        { status: true, message: "", data: cost() },
        { status: 201 },
      );
    }),
  );

  await costsApi.recordShipmentCost(
    {
      shipment_id: "11",
      cost_type: "courier_fee",
      amount: null,
      evidence_id: null,
    },
    "7c1d1f9e-2f1a-4a1b-9f4e-2f1a4a1b9f4e",
  );

  expect(key).toBe("7c1d1f9e-2f1a-4a1b-9f4e-2f1a4a1b9f4e");
});
