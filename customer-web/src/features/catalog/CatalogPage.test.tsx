import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { catalogApi, type Product, type ProductQuery } from "./catalogApi";
import { CatalogPage } from "./CatalogPage";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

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
    images: [],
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
  // showed only `price_from` would drop the upper bound.
  expect(await screen.findByText("175.00 EGP – 195.00 EGP")).toBeTruthy();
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
      "https://cdn.example.test/p/14-1.jpg",
      "https://cdn.example.test/p/14-2.jpg",
      "https://cdn.example.test/p/14-3.jpg",
    ],
  });
  vi.spyOn(catalogApi, "products").mockImplementation(
    endpoint([pictured]) as never,
  );

  renderPage();

  await screen.findByText("Composite syringe");
  const images = [...document.querySelectorAll("img")];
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
  expect(document.querySelectorAll("img")).toHaveLength(0);
});
