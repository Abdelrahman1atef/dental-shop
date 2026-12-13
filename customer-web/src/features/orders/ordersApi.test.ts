import { expect, it } from "vitest";
import { http, HttpResponse } from "msw";
import { server } from "@/test/setup";
import { order } from "./fixtures";
import { ordersApi } from "./ordersApi";

/**
 * The order the buyer reads is the order the shop sends, and "newest first" is
 * this client's request, not a hope about the server's default.
 */
it("asks the API for the newest orders first, ten at a time", async () => {
  let seen: URLSearchParams | null = null;
  server.use(
    http.get("*/api/v1/orders", ({ request }) => {
      seen = new URL(request.url).searchParams;
      return HttpResponse.json({
        status: true,
        message: "",
        data: [order()],
        pagination: {
          current_page: 1,
          per_page: 10,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      });
    }),
  );

  const result = await ordersApi.list(2);

  expect(result.body.data[0]?.order_number).toBe("DS-0077");
  expect(seen).not.toBeNull();
  const params = seen as unknown as URLSearchParams;
  expect(params.get("sort_by")).toBe("created_at");
  expect(params.get("sort_direction")).toBe("desc");
  expect(params.get("page")).toBe("2");
  expect(params.get("per_page")).toBe("10");
});
