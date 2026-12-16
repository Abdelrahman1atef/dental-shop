import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { MemoryRouter, Route, Routes } from "react-router";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { catalogApi, type Product, type ProductQuery } from "./catalogApi";
import { CatalogPage } from "./CatalogPage";
import { CARD_FOOTER_ACTION_SHAPES, cardFooterShape } from "./cardFooter";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

// The speciality counts are a second read of the catalogue's facets. Every test answers it with
// nothing unless it says otherwise, so no test depends on a network call it never made.
beforeEach(() => {
  vi.spyOn(catalogApi, "facets").mockResolvedValue({
    status: 200,
    body: { data: { categories: [] } },
  } as never);
});

async function english() {
  await localization.changeLanguage("en");
}

const image = (url: string, alt: string | null = null) => ({
  id: `media-${url}`,
  alt_ar: null,
  alt_en: alt,
  sort_order: 0,
  url,
});

function product(over: Partial<Product> & { id: string }): Product {
  return {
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
    price_to: "195.00",
    variant_count: 3,
    pack_variants: ["علبة 100 / box of 100"],
    images: [] as Product["images"],
    ...over,
  };
}

const gloves = product({ id: "11" });
const masks = product({
  id: "12",
  category_id: "4",
  name_en: "Surgical mask",
  name_ar: "كمامة طبية",
  brand: null,
  price_from: "90.00",
  price_to: "95.00",
  variant_count: 2,
});
const alginate = product({
  id: "13",
  name_en: "Alginate impression material",
  name_ar: "ألجينات طبع",
  price_from: null,
  price_to: null,
  variant_count: 1,
  in_stock: false,
});

const envelope = (rows: Product[], total = rows.length) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: rows,
    pagination: {
      current_page: 1,
      per_page: 12,
      last_page: Math.max(1, Math.ceil(total / 12)),
      total,
      has_more: false,
    },
  },
});

/** Answers like the endpoint: a filter that is not sent returns everything. */
function endpoint(rows: Product[]) {
  return (query: ProductQuery = {}) => {
    const filtered = rows.filter(
      (row) =>
        (query.category_id === undefined ||
          row.category_id === query.category_id) &&
        (query.in_stock === undefined ||
          (query.in_stock ? row.in_stock : !row.in_stock)),
    );
    return Promise.resolve(envelope(filtered) as never);
  };
}

const cardNames = () =>
  screen
    .queryAllByRole("heading", { level: 3 })
    .map((heading) => heading.textContent);

function renderPage() {
  vi.spyOn(catalogApi, "categories").mockResolvedValue(envelope([]) as never);
  return render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );
}

it("shows the price range the product row carries", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );

  renderPage();

  // The range is the API's answer over the purchasable variants; a card that
  // showed only `price_from` would drop the upper bound. The two numbers are separate elements
  // with a dash between them, because one interpolated string cannot break and a card footer is
  // narrow: the dash is where the line wraps, and each number stays whole.
  const foot = (await screen.findByText("175.00 EGP")).closest(".foot");
  const nows = Array.from(foot?.querySelectorAll(".price .now") ?? []);
  expect(nows.map((node) => node.textContent)).toEqual([
    "175.00 EGP",
    "195.00 EGP",
  ]);
  expect(foot?.querySelector(".price .dash")?.textContent).toBe("–");
});

it("shows a supplied comparison and sale badge only on the applicable card", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([
      {
        ...gloves,
        price_to: "175.00",
        variant_count: 1,
        compare_at_price: "210.00",
      },
      { ...masks, compare_at_price: null },
    ]) as never,
  );
  renderPage();
  expect(await screen.findByText("Sale")).toBeTruthy();
  expect(screen.getByLabelText("Before discount: 210.00 EGP").tagName).toBe(
    "S",
  );
  expect(screen.getAllByText("Sale")).toHaveLength(1);
});

it("asks for the category the rail was switched to", async () => {
  await english();
  const list = vi
    .spyOn(catalogApi, "products")
    .mockImplementation(endpoint([gloves, masks]) as never);
  vi.spyOn(catalogApi, "categories").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          id: "4",
          parent_id: null,
          name_ar: "مستلزمات",
          name_en: "Consumables",
          active: true,
          version: 1,
        },
        {
          id: "5",
          parent_id: null,
          name_ar: "تعقيم",
          name_en: "Infection control",
          active: true,
          version: 1,
        },
        {
          id: "6",
          parent_id: null,
          name_ar: "أدوات",
          name_en: "Instruments",
          active: true,
          version: 1,
        },
      ],
      pagination: {
        current_page: 1,
        per_page: 100,
        last_page: 1,
        total: 1,
        has_more: false,
      },
    },
  } as never);

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );
  await screen.findByText("Nitrile gloves");
  fireEvent.click(await screen.findByRole("button", { name: "Consumables" }));

  await waitFor(() => expect(list.mock.lastCall?.[0]?.category_id).toBe("4"));
  await waitFor(() => expect(cardNames()).toEqual(["Surgical mask"]));
});

it("sorts by the price the buyer picked", async () => {
  await english();
  const list = vi
    .spyOn(catalogApi, "products")
    .mockImplementation(endpoint([gloves, masks]) as never);

  renderPage();
  await screen.findByText("Nitrile gloves");

  fireEvent.change(screen.getByLabelText(/sort/i), {
    target: { value: "price_from" },
  });

  await waitFor(() =>
    expect(list.mock.lastCall?.[0]?.sort_by).toBe("price_from"),
  );
});

it("asks for in-stock only when the box is ticked, and drops it again", async () => {
  await english();
  const list = vi
    .spyOn(catalogApi, "products")
    .mockImplementation(endpoint([gloves, alginate]) as never);

  renderPage();
  await screen.findByText("Nitrile gloves");

  const box = screen.getByLabelText(/in stock only/i);
  fireEvent.click(box);
  await waitFor(() => expect(list.mock.lastCall?.[0]?.in_stock).toBe(true));
  await waitFor(() => expect(cardNames()).toEqual(["Nitrile gloves"]));

  fireEvent.click(box);
  await waitFor(() =>
    expect(list.mock.lastCall?.[0]?.in_stock).toBeUndefined(),
  );
  await waitFor(() =>
    expect(cardNames()).toEqual([
      "Nitrile gloves",
      "Alginate impression material",
    ]),
  );
});

it("sends no empty filter and no page size above the ceiling", async () => {
  await english();
  const list = vi
    .spyOn(catalogApi, "products")
    .mockImplementation(endpoint([gloves]) as never);

  renderPage();
  await screen.findByText("Nitrile gloves");

  const query = list.mock.lastCall?.[0] ?? {};
  expect(query.search).toBe("");
  expect(query.category_id).toBeUndefined();
  expect(query.in_stock).toBeUndefined();
  expect(query.per_page).toBe(12);
  expect(query.page).toBe(1);
});

it("sends the buyer where the derived state allows", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([
      gloves,
      product({
        id: "21",
        name_en: "Adult mask",
        eligibility_status: "eligible",
      }),
      alginate,
    ]) as never,
  );

  renderPage();
  await screen.findByText("Adult mask");

  const cards = screen.getAllByRole("listitem");
  const card = (name: string) =>
    cards.find((row) => within(row).queryByText(name) !== null)!;

  // Buyable and in stock: the product page is where a variant is chosen, for a
  // guest as much as for a customer.
  const choose = within(card("Nitrile gloves")).getByRole("link", {
    name: /choose options/i,
  });
  expect(choose.getAttribute("href")).toBe("/product/11");

  // Nothing in stock is not a link at all.
  const out = within(card("Alginate impression material")).getByRole("button", {
    name: /out of stock/i,
  });
  expect((out as HTMLButtonElement).disabled).toBe(true);
});

it("shows the primary image on the card and keeps the rest off it", async () => {
  await english();
  const pictured = product({
    id: "14",
    name_en: "Composite syringe",
    images: [
      image("https://cdn.example.test/p/14-1.jpg"),
      image("https://cdn.example.test/p/14-2.jpg"),
      image("https://cdn.example.test/p/14-3.jpg"),
    ],
  });
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([pictured]) as never,
  );

  renderPage();

  await screen.findByText("Composite syringe");
  const images = [...document.querySelectorAll("main img")];
  expect(images).toHaveLength(1);
  // The first one is the primary, and the card stops there: the rest belong to
  // the product page, where they are listed in order.
  expect(images[0].getAttribute("src")).toBe(
    "https://cdn.example.test/p/14-1.jpg",
  );
  expect(document.body.innerHTML).not.toContain("14-2.jpg");
});

it("shows no image at all on a card whose product carries none", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );

  renderPage();

  await screen.findByText("Nitrile gloves");
  // Nothing, not a placeholder tile: an empty array is a product with no picture.
  expect(document.querySelectorAll("main img")).toHaveLength(0);
});

it("leads with one action into the grid rather than a headline in space", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );

  renderPage();

  const action = await screen.findByRole("link", {
    name: "Browse the catalogue",
  });
  // It goes to the grid on this page, which exists, rather than to a route that does not.
  expect(action.getAttribute("href")).toBe("#catalogue");
  expect(document.querySelector("#catalogue")).not.toBeNull();
});

it("filters by the speciality the strip names", async () => {
  await english();
  const calls: ProductQuery[] = [];
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "4",
        parent_id: null,
        name_ar: "حشو",
        name_en: "Restorative",
        regulatory_class: null,
        active: true,
        version: 1,
      },
      {
        id: "5",
        parent_id: null,
        name_ar: "تعقيم",
        name_en: "Infection control",
        regulatory_class: null,
        active: true,
        version: 1,
      },
      {
        id: "6",
        parent_id: null,
        name_ar: "أدوات",
        name_en: "Instruments",
        regulatory_class: null,
        active: true,
        version: 1,
      },
    ] as never) as never,
  );
  vi.spyOn(catalogApi, "products").mockImplementation(((
    query: ProductQuery = {},
  ) => {
    calls.push(query);
    return Promise.resolve(envelope([gloves]) as never);
  }) as never);

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );

  fireEvent.click(await screen.findByRole("button", { name: "Restorative" }));

  // The strip is the speciality entry point, so it has to reach the endpoint as one.
  expect(calls.at(-1)?.category_id).toBe("4");
});

it("filters by a brand through the search the endpoint actually has", async () => {
  await english();
  const calls: ProductQuery[] = [];
  vi.spyOn(catalogApi, "products").mockImplementation(((
    query: ProductQuery = {},
  ) => {
    calls.push(query);
    return Promise.resolve(envelope([gloves, masks]) as never);
  }) as never);

  renderPage();

  fireEvent.click(await screen.findByRole("button", { name: "SafeTouch" }));

  // There is no brand parameter on the endpoint; a chip that did nothing would be
  // worse than no chip, so it goes through `search`.
  expect(calls.at(-1)?.search).toBe("SafeTouch");
});

it("keeps the options count off the card", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );

  renderPage();

  await screen.findByText("Nitrile gloves");
  // The count is a fact about our data model, not about the product; the card
  // leads with the brand and the price instead.
  expect(screen.queryByText(/3 options/)).toBeNull();
});

it("keeps the filters in the rail beside the grid, not across the top of it", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );

  renderPage();

  const rail = await screen.findByRole("complementary", { name: "Filters" });
  expect(within(rail).getByLabelText("Search")).toBeTruthy();
  expect(within(rail).getByLabelText("Sort")).toBeTruthy();
});

/**
 * The stylesheet is the other half of every class name in the markup. A class with
 * no rule is a page that renders and looks like nothing was designed: the paging
 * row shipped as `shop-pagination` against a `.shop-paging` rule and nobody saw it.
 * The fixture has more rows than a page holds so the paging row is on screen too.
 */
it("wears only class names the stylesheet has a rule for", async () => {
  await english();
  const many = Array.from({ length: 13 }, (_, index) =>
    product({
      id: String(100 + index),
      name_en: `Item ${index}`,
      images: [image("/media/a.png")],
    }),
  );
  vi.spyOn(catalogApi, "products").mockResolvedValue(
    envelope(many, 13) as never,
  );

  renderPage();
  await screen.findByText("Item 0");

  // The storefront's own classes live in shell.css and storefront.css now; read the layer.
  const css = ["tokens", "base", "components", "shell", "storefront", "index"]
    .map((name) =>
      readFileSync(
        resolve(process.cwd(), `src/core/theme/${name}.css`),
        "utf8",
      ),
    )
    .join("\n");
  const defined = new Set(
    [...css.matchAll(/\.([a-zA-Z][a-zA-Z0-9_-]*)/g)].map((match) => match[1]),
  );
  const used = new Set(
    [...document.querySelectorAll("[class]")].flatMap((element) => [
      ...element.classList,
    ]),
  );
  const unruled = [...used].filter(
    (name) => name.startsWith("shop-") && !defined.has(name),
  );

  expect([...used]).toContain("shop-paging");
  expect(unruled).toEqual([]);
});

it("keeps the speciality strip off the page when there is one speciality", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );
  // One speciality is nothing to choose between. Two is: the tiles are the only
  // category control on the page, so a shop with two has to keep them.
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "4",
        parent_id: null,
        name_ar: "مستلزمات",
        name_en: "Consumables",
        active: true,
        version: 1,
      },
    ] as never) as never,
  );

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );
  await screen.findByText("Nitrile gloves");

  expect(screen.queryByRole("region", { name: "Specialities" })).toBeNull();
});

it("keeps the speciality strip for a shop with two, so a category can still be picked", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "4",
        parent_id: null,
        name_ar: "مستلزمات",
        name_en: "Consumables",
        active: true,
        version: 1,
      },
      {
        id: "5",
        parent_id: null,
        name_ar: "تعقيم",
        name_en: "Infection control",
        active: true,
        version: 1,
      },
    ] as never) as never,
  );

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );

  const strip = await screen.findByRole("region", { name: "Specialities" });
  expect(
    within(strip).getByRole("button", { name: "Consumables" }),
  ).toBeTruthy();
});

it("gives the speciality strip tiles, not pills, once there are three", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves]) as never,
  );
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "4",
        parent_id: null,
        name_ar: "مستلزمات",
        name_en: "Consumables",
        active: true,
        version: 1,
      },
      {
        id: "5",
        parent_id: null,
        name_ar: "تعقيم",
        name_en: "Infection control",
        active: true,
        version: 1,
      },
      {
        id: "6",
        parent_id: null,
        name_ar: "أدوات",
        name_en: "Instruments",
        active: true,
        version: 1,
      },
    ] as never) as never,
  );

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );
  const strip = await screen.findByRole("region", { name: "Specialities" });

  expect(
    within(strip)
      .getAllByRole("button")
      .every((button) => button.className.includes("shop-strip-tile")),
  ).toBe(true);
  expect(within(strip).queryAllByRole("button", { name: /pill/i })).toEqual([]);
});

it("prints the pack a single SKU comes in, not the packs of a group", async () => {
  await english();
  const single = product({
    id: "21",
    name_en: "Composite syringe",
    variant_count: 1,
    pack_variants: ["علبة 100 / box of 100"],
  });
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([single]) as never,
  );

  renderPage();
  await screen.findByText("Composite syringe");

  const card = screen.getByText("Composite syringe").closest("li");
  expect(card?.querySelector(".pack")?.textContent).toBe("box of 100");
});

it("keeps the card footer to one price and one action of the two known shapes", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves, masks]) as never,
  );

  renderPage();
  await screen.findByText("Nitrile gloves");

  const foots = Array.from(document.querySelectorAll(".pcard .foot"));
  expect(foots.length).toBeGreaterThan(0);
  for (const foot of foots) {
    const shape = cardFooterShape(foot);
    // The rule both callers share: one price, one action, and the action is `.add` (a direct
    // add) or `.btn-sm` (a labelled navigation). A third shape fails here the day it appears.
    expect(shape.prices).toBe(1);
    expect(shape.actions).toHaveLength(1);
    expect(CARD_FOOTER_ACTION_SHAPES).toContain(shape.shapes[0]);
  }
});

it("prints every pack a group comes in rather than one variant's", async () => {
  await english();
  const group = product({
    id: "22",
    name_en: "Nitrile gloves",
    variant_count: 3,
    pack_variants: ["علبة 100 / box of 100", "علبة 200 / box of 200"],
  });
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([group]) as never,
  );

  renderPage();
  await screen.findByText("Nitrile gloves");

  const card = screen.getByText("Nitrile gloves").closest("li");
  // One variant's pack would speak for the whole group, which it does not.
  expect(card?.querySelector(".pack")?.textContent).toBe(
    "box of 100 · box of 200",
  );
});

it("takes its category from the URL, so a filtered view can be sent to someone", async () => {
  await english();
  const list = vi
    .spyOn(catalogApi, "products")
    .mockImplementation(endpoint([gloves, masks]) as never);
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "4",
        parent_id: null,
        name_ar: "مستلزمات",
        name_en: "Consumables",
        active: true,
        version: 1,
      },
      {
        id: "5",
        parent_id: null,
        name_ar: "تعقيم",
        name_en: "Infection control",
        active: true,
        version: 1,
      },
    ] as never) as never,
  );

  // The speciality links on the home page are exactly this URL. Before this, the
  // parameter was dropped and the page showed the whole catalogue.
  render(
    <MemoryRouter initialEntries={["/catalogue?category_id=4"]}>
      <Routes>
        <Route path="/catalogue" element={<CatalogPage />} />
      </Routes>
    </MemoryRouter>,
  );

  await waitFor(() => expect(list.mock.lastCall?.[0]?.category_id).toBe("4"));
});

it("says how many products each speciality holds, and says nothing when the count is missing", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([gloves, masks]) as never,
  );
  vi.spyOn(catalogApi, "categories").mockResolvedValue(
    envelope([
      {
        id: "3",
        parent_id: null,
        name_ar: "\u062c\u0648\u0627\u0646\u062a\u064a",
        name_en: "Gloves",
        active: true,
        version: 1,
      },
      {
        id: "4",
        parent_id: null,
        name_ar: "\u0643\u0645\u0627\u0645\u0627\u062a",
        name_en: "Masks",
        active: true,
        version: 1,
      },
    ] as never) as never,
  );
  // The facets read counts one of the two. A speciality the read did not reach shows its name
  // and no number: a zero there would be a fact the shop never asserted.
  vi.spyOn(catalogApi, "facets").mockResolvedValue({
    status: 200,
    body: { data: { categories: [{ id: "3", sku_count: 12 }] } },
  } as never);

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );
  await screen.findByText("Nitrile gloves");

  const strip = screen.getByRole("region", { name: "Specialities" });
  const tiles = [...strip.querySelectorAll(".shop-strip-tile")];
  const byName = (name: string) =>
    tiles.find((tile) => tile.textContent?.startsWith(name)) as HTMLElement;

  expect(byName("Gloves").textContent).toContain("12");
  expect(byName("Masks").textContent).toBe("Masks");
});
