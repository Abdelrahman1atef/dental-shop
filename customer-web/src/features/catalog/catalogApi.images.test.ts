import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { server } from "@/test/setup";
import { catalogApi } from "./catalogApi";

/**
 * The schema, not the panel: these call the real client, so a schema that pins
 * `images` to an empty array fails here instead of being hidden by a mocked API.
 */
const row = (images: string[]) => ({
  id: "11",
  category_id: "3",
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  description_ar: null,
  description_en: null,
  brand: "SafeTouch",
  in_stock: true,
  is_purchasable: true,
  eligibility_status: "eligible",
  price_from: "175.00",
  price_to: "195.00",
  variant_count: 1,
  images,
});

function serves(images: string[]) {
  server.use(
    http.get("*/api/v1/catalog/products", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [row(images)],
        pagination: {
          current_page: 1,
          per_page: 12,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
  );
}

it("accepts an ordered list of image URLs, first one first", async () => {
  serves([
    "https://cdn.example.test/p/11-1.jpg",
    "https://cdn.example.test/p/11-2.jpg",
  ]);

  const { body } = await catalogApi.products();

  expect(body.data[0].images).toEqual([
    "https://cdn.example.test/p/11-1.jpg",
    "https://cdn.example.test/p/11-2.jpg",
  ]);
});

it("accepts a product with no image at all", async () => {
  serves([]);

  const { body } = await catalogApi.products();

  expect(body.data[0].images).toEqual([]);
});

it("keeps a rooted path and drops a value that is neither absolute nor rooted", async () => {
  serves([
    "/media/skus/11/1.jpg",
    "not a url at all",
    "https://cdn.example.test/p/11-2.jpg",
  ]);

  const { body } = await catalogApi.products();

  // One unusable entry costs that entry, not the catalogue: the page still renders
  // the two sources a browser can actually fetch.
  expect(body.data[0].images).toEqual([
    "/media/skus/11/1.jpg",
    "https://cdn.example.test/p/11-2.jpg",
  ]);
});
