import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { server } from "@/test/setup";
import { catalogApi, imageSource, product } from "./catalogApi";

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

/**
 * The band's words, over the real client.
 *
 * The home page's own test replaces `catalogApi.storefrontText`, so it agrees with
 * whatever that function does; this one answers the HTTP call and lets the client's
 * path rules run, which is where a `?locale=` smuggled into the path is refused.
 */
it("asks for the shop's words on the path the client allows, with the locale as a parameter", async () => {
  let asked: URL | null = null;
  server.use(
    http.get("*/api/v1/checkout/storefront-text", ({ request }) => {
      asked = new URL(request.url);
      return HttpResponse.json({
        status: true,
        message: "",
        data: {
          refund_policy: "14 days, sealed packs",
          content: {
            hero: {
              title: "Store title",
              subtitle: "Store subtitle",
              cta_label: "Shop now",
            },
            trust: [{ title: "Original", subtitle: "From suppliers" }],
            topbar: { phone: "", hours: "10 to 6", notice: "Cash on delivery" },
            footer: { note: "Dental supplies store.", address: null },
          },
          popular: { mode: "auto", skus: [] },
        },
      });
    }),
  );

  const result = await catalogApi.storefrontText("en");

  expect(result.body.data.content.hero.title).toBe("Store title");
  expect(asked).not.toBeNull();
  expect(asked!.pathname).toBe("/api/v1/checkout/storefront-text");
  expect(asked!.searchParams.get("locale")).toBe("en");
});
