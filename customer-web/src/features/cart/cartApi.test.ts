import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { api } from "@/core/api/client";
import { server } from "@/test/setup";
import { cartApi } from "./cartApi";

afterEach(() => {
  vi.restoreAllMocks();
});

const V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

it("opens a cart with an idempotency key, because the API refuses one without", async () => {
  // CartController::key() aborts 400 on a missing or malformed Idempotency-Key, so an
  // open that sends none is a cart no buyer can ever add to. The purchase e2e found
  // this on its third run; no unit test did, because every cart test spies on the
  // cart feature and never on the request it sends.
  const mutate = vi.spyOn(api, "mutate").mockResolvedValue({} as never);

  await cartApi.open();

  expect(mutate).toHaveBeenCalledTimes(1);
  const options = mutate.mock.calls[0]?.[3] as { idempotencyKey?: string };
  expect(options.idempotencyKey).toMatch(V4);
});

it("keeps the brand, the code and the picture from the public SKU read", async () => {
  // The cart carries an id, so the line's facts come from F02-API-003. The schema used to take
  // four fields and drop the rest, which left every line with a name and a price and no way to
  // recognise the item. This answers the HTTP call itself, so the schema runs: a spy on api.get
  // would hand back the body unparsed and agree with any schema at all.
  server.use(
    http.get("*/api/v1/catalog/skus/41", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          id: "41",
          sku_code: "GLV-NIT-M",
          name_ar: "جوانتي نيتريل",
          name_en: "Nitrile gloves",
          brand: "SafeTouch",
          pack_variant: "علبة 100 / box of 100",
          current_price: "185.00",
          currency: "EGP",
          in_stock: true,
          is_purchasable: true,
          eligibility_status: "eligible",
          option_values: [],
          images: [
            {
              id: "7",
              url: "/api/v1/catalog/skus/41/images/7",
              alt_ar: null,
              alt_en: null,
              sort_order: 0,
            },
          ],
        },
      }),
    ),
  );

  const result = await cartApi.sku("41");

  expect(result.body.data.sku_code).toBe("GLV-NIT-M");
  expect(result.body.data.brand).toBe("SafeTouch");
  expect(result.body.data.images[0]?.url).toBe(
    "/api/v1/catalog/skus/41/images/7",
  );
});
