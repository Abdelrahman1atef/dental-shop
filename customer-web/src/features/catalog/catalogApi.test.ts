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
          popular: {
            mode: "auto",
            skus: [
              {
                sku_public_id: "01J8ZZZZZZZZZZZZZZZZZZZZZZ",
                sku_code: "MIR-4-FINE",
                product_group_id: "41",
                name_ar: "مبارد",
                name_en: "Mirrors",
                brand: "Kela",
                pack_variant: "box of 12",
                current_price: "145.00",
                currency: "EGP",
                image_url: "/api/v1/catalog/skus/41/images/7",
              },
              {
                // A SKU with no photograph is still a card: the row draws its own box rather than
                // the parse refusing the product, which would drop a sellable item off the page.
                sku_public_id: "01J8YYYYYYYYYYYYYYYYYYYYYY",
                sku_code: "GLV-NIT-016",
                product_group_id: null,
                name_ar: "جوانتي",
                name_en: "Gloves",
                brand: null,
                pack_variant: "box of 100",
                current_price: "190.00",
                currency: "EGP",
                image_url: null,
              },
            ],
          },
        },
      });
    }),
  );

  const result = await catalogApi.storefrontText("en");

  expect(result.body.data.content.hero.title).toBe("Store title");
  // A card keeps the fields the row renders; the parse is what refuses one the read cannot fill.
  expect(result.body.data.popular.skus[0].sku_public_id).toBe(
    "01J8ZZZZZZZZZZZZZZZZZZZZZZ",
  );
  expect(result.body.data.popular.skus[0].current_price).toBe("145.00");
  expect(result.body.data.popular.skus[1].image_url).toBeNull();
  expect(result.body.data.popular.skus[1].brand).toBeNull();
  expect(asked).not.toBeNull();
  expect(asked!.pathname).toBe("/api/v1/checkout/storefront-text");
  expect(asked!.searchParams.get("locale")).toBe("en");
});

/**
 * The specialities' counts, over the real client.
 *
 * The page's own test hands `facets` a row with nothing but an id and a count, so it agrees with
 * whatever that function accepts; the catalogue's real row carries its parent, both names, its
 * state and its version beside the count. This one answers the HTTP call with that row and lets
 * the schema run, which is where a schema that refuses the extra fields silently empties the
 * counts and the page renders a list with no numbers.
 */
it("reads a speciality's count from the row the catalogue really sends", async () => {
  server.use(
    http.get("*/api/v1/catalog/facets", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          categories: [
            {
              id: "4",
              parent_id: null,
              name_ar: "مستهلكات",
              name_en: "Consumables",
              active: true,
              version: 3,
              product_count: 9,
              sku_count: 22,
            },
            {
              id: "9",
              parent_id: "4",
              name_ar: "أدوات",
              name_en: "Tools",
              active: true,
              version: 1,
              product_count: 0,
              sku_count: 0,
            },
          ],
          packs: [{ pack_variant: "box of 12", sku_count: 4 }],
        },
      }),
    ),
  );

  const result = await catalogApi.facets();

  expect(result.body.data.categories).toEqual([
    { id: "4", sku_count: 22 },
    { id: "9", sku_count: 0 },
  ]);
});
