import { expect, it } from "vitest";
import { imageSource, product } from "./catalogApi";

const image = (url: string) => ({
  id: "7",
  alt_ar: null,
  alt_en: "Nitrile gloves",
  sort_order: 0,
  url,
});

const card = (urls: string[]) => ({
  id: "11",
  category_id: "3",
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  description_ar: null,
  description_en: null,
  brand: "SafeTouch",
  in_stock: true,
  is_purchasable: true,
  eligibility_status: "sign_in_required",
  price_from: "175.00",
  price_to: "185.00",
  variant_count: 1,
  pack_variants: ["علبة 100 / box of 100"],
  images: urls.map(image),
});

it("loads an absolute http(s) source and a path rooted at the site", () => {
  expect(imageSource("/api/v1/catalog/skus/11/images/7")).toBe(
    "/api/v1/catalog/skus/11/images/7",
  );
  expect(imageSource("https://cdn.example.test/sku.png")).toBe(
    "https://cdn.example.test/sku.png",
  );
});

it("refuses a scheme-relative source and a script source", () => {
  // A scheme-relative path takes the page's scheme and points at another host;
  // a javascript: URL is not an image at all. Neither may reach a page, and
  // neither may fail the parse either.
  expect(imageSource("//evil.example/x.png")).toBeNull();
  expect(imageSource("javascript:alert(1)")).toBeNull();
  expect(imageSource("media/abc.png")).toBeNull();
});

it("drops one unusable picture and keeps the rest of the page", () => {
  const parsed = product.parse(
    card([
      "/api/v1/catalog/skus/11/images/7",
      "//evil.example/x.png",
      "https://cdn.example.test/second.png",
    ]),
  );

  expect(parsed.images.map((row) => row.url)).toEqual([
    "/api/v1/catalog/skus/11/images/7",
    "https://cdn.example.test/second.png",
  ]);
  expect(parsed.name_en).toBe("Nitrile gloves");
});

it("still parses a page whose pictures are all unusable", () => {
  const parsed = product.parse(card(["javascript:alert(1)"]));

  expect(parsed.images).toEqual([]);
  expect(parsed.variant_count).toBe(1);
});
