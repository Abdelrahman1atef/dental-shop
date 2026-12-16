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
import { catalogApi } from "./catalogApi";
import { HomePage } from "./HomePage";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const envelope = (rows: unknown[]) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: rows,
    pagination: {
      current_page: 1,
      per_page: 100,
      last_page: 1,
      total: rows.length,
      has_more: false,
    },
  },
});

const skuRow = (over: Record<string, unknown> = {}) => ({
  id: "11",
  sku_code: "GLV-NIT-M",
  category_id: "3",
  product_group_id: "5",
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  description_ar: null,
  description_en: null,
  brand: "SafeTouch",
  shade: null,
  pack_variant: "علبة 100 / box of 100",
  pack_units: 100,
  current_price: "185.00",
  currency: "EGP",
  in_stock: true,
  is_purchasable: true,
  eligibility_status: "sign_in_required",
  option_values: [],
  images: [],
  ...over,
});

const card = (over: Record<string, unknown> = {}) => ({
  sku_public_id: "01JSKU0000000000000000001",
  sku_code: "GLV-NIT-M",
  product_group_id: null,
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  brand: "SAFETOUCH",
  pack_variant: "box of 100",
  current_price: "185.00",
  currency: "EGP",
  image_url: null,
  ...over,
});

const text = (over: Record<string, unknown> = {}) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: {
      refund_policy: "",
      content: {
        hero: {
          title: "Everything the clinic uses",
          subtitle: "By the code and by the box.",
          cta_label: "Browse the catalogue",
        },
        trust: [
          { title: "Cash on delivery", subtitle: "Or a transfer" },
          { title: "Delivery in 2–4 days", subtitle: "Every governorate" },
          { title: "Exchange within 14 days", subtitle: "Sealed packs" },
          { title: "No minimum order", subtitle: "One box is enough" },
        ],
        topbar: { phone: "", hours: "", notice: "" },
        footer: { note: "", address: null },
      },
      popular: { mode: "auto", skus: [card()] },
      ...over,
    },
  },
});

function renderPage(onAddToCart = vi.fn(async () => undefined)) {
  render(
    <MemoryRouter>
      <HomePage onAddToCart={onAddToCart} />
    </MemoryRouter>,
  );
  return onAddToCart;
}

function quietCatalogue() {
  vi.spyOn(catalogApi, "categories").mockResolvedValue(envelope([]) as never);
  vi.spyOn(catalogApi, "facets").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: { categories: [] } },
  } as never);
  vi.spyOn(catalogApi, "storefrontText").mockResolvedValue(text() as never);
}

it("asks the endpoint for the code he typed, and adds it with the quantity on the stepper", async () => {
  await english();
  quietCatalogue();
  // F02-API-002's `code` matches sku_code exactly in SQL, so the first row is the row he typed.
  // Asking with `search` instead would also match names and brands.
  const skus = vi
    .spyOn(catalogApi, "skus")
    .mockResolvedValue(envelope([skuRow()]) as never);
  const onAddToCart = renderPage();

  const code = (await screen.findAllByLabelText("Item code"))[0];
  fireEvent.change(code, { target: { value: "glv-nit-m" } });
  // One box is on the stepper already; two taps make three, which is what he asked to add.
  fireEvent.click(screen.getByLabelText("More of row 1"));
  fireEvent.click(screen.getByLabelText("More of row 1"));
  fireEvent.click(await screen.findByRole("button", { name: "Add row 1" }));

  await waitFor(() => expect(onAddToCart).toHaveBeenCalledWith("11", 3));
  expect(skus).toHaveBeenCalledWith({ code: "glv-nit-m" });
});

it("says a code matched nothing rather than adding the nearest row", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "skus").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [],
      pagination: {
        current_page: 1,
        per_page: 20,
        last_page: 1,
        total: 0,
        has_more: false,
      },
    },
  } as never);
  const onAddToCart = renderPage();

  fireEvent.change((await screen.findAllByLabelText("Item code"))[0], {
    target: { value: "GLV-NIT-XL" },
  });
  fireEvent.click(await screen.findByRole("button", { name: "Add row 1" }));

  expect(await screen.findByText("No item has that code.")).toBeTruthy();
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("links each speciality into the catalogue and shows the catalogue's own count", async () => {
  await english();
  quietCatalogue();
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
        id: "9",
        parent_id: null,
        name_ar: "أجهزة",
        name_en: "Equipment",
        active: true,
        version: 1,
      },
    ]) as never,
  );
  vi.spyOn(catalogApi, "facets").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        categories: [
          { id: "4", sku_count: 22 },
          // A speciality with nothing published says zero rather than disappearing.
          { id: "9", sku_count: 0 },
        ],
      },
    },
  } as never);
  renderPage();

  const row = await screen.findByRole("link", { name: /Consumables/ });
  expect(row.getAttribute("href")).toBe("/catalogue?category_id=4");
  expect(within(row).getByText("22 items")).toBeTruthy();
  expect(
    within(screen.getByRole("link", { name: /Equipment/ })).getByText(
      "0 items",
    ),
  ).toBeTruthy();
});

it("reads the band's words from the shop's document, not from the component", async () => {
  await english();
  quietCatalogue();
  renderPage();

  expect(
    await screen.findByRole("heading", { name: "Everything the clinic uses" }),
  ).toBeTruthy();
  expect(screen.getByText("By the code and by the box.")).toBeTruthy();
  expect(
    screen.getByRole("link", { name: "Browse the catalogue" }),
  ).toBeTruthy();
});

it("keeps the built-in copy when the document cannot be read", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "storefrontText").mockRejectedValue(
    new Error("offline"),
  );
  renderPage();

  expect(
    await screen.findByRole("heading", {
      name: "Everything the clinic uses, by the code and by the box",
    }),
  ).toBeTruthy();
});

it("shows his promises in his own order, and the first three under the band", async () => {
  await english();
  quietCatalogue();
  renderPage();

  const strip = await screen.findByLabelText("What the shop promises");
  const titles = [...strip.querySelectorAll("b")].map(
    (element) => element.textContent,
  );
  // Four items, in the order he saved them, and the band repeats the first three rather than
  // promising something he did not write.
  expect(titles).toEqual([
    "Cash on delivery",
    "Delivery in 2–4 days",
    "Exchange within 14 days",
    "No minimum order",
  ]);
  const meta = document.querySelector(".hero-trust");
  expect(meta?.textContent).toContain("Cash on delivery");
  expect(meta?.textContent).toContain("Exchange within 14 days");
  expect(meta?.textContent).not.toContain("No minimum order");
});

it("renders the most-ordered row from the shop's own source, with no invented discount", async () => {
  await english();
  quietCatalogue();
  renderPage();

  const row = await screen.findByLabelText("Most ordered");
  expect(within(row).getByText("Nitrile gloves")).toBeTruthy();
  expect(within(row).getByText("box of 100")).toBeTruthy();
  expect(within(row).getByText("SAFETOUCH")).toBeTruthy();
  // The catalogue has no compare-at price, so nothing here may read as a discount.
  expect(within(row).queryByText(/discount|%|off/i)).toBeNull();
  expect(row.querySelector(".pcard .badge:not(.badge-neutral)")).toBeNull();
});

it("sends the band's primary button to the catalogue route, not to an id this page does not have", async () => {
  await english();
  quietCatalogue();
  renderPage();

  const link = await screen.findByRole("link", {
    name: "Browse the catalogue",
  });
  // `#catalogue` is the catalogue page's own layout id; on the home route nothing carries it,
  // so the front door of the shop did nothing when clicked.
  expect(link.getAttribute("href")).toBe("/catalogue");
});

it("names each quick-order add button by its row, so three rows are three different buttons", async () => {
  await english();
  quietCatalogue();
  renderPage();

  for (const row of [1, 2, 3]) {
    expect(
      await screen.findByRole("button", { name: `Add row ${row}` }),
    ).toBeTruthy();
  }
});

const fourCards = () =>
  text({
    popular: {
      mode: "auto",
      skus: [
        card({
          sku_public_id: "01JSKU0000000000000000001",
          name_en: "Nitrile gloves",
          name_ar: "جوانتي نيتريل",
        }),
        card({
          sku_public_id: "01JSKU0000000000000000002",
          name_en: "Face masks",
          name_ar: "كمامات",
        }),
        card({
          sku_public_id: "01JSKU0000000000000000003",
          name_en: "Dental burs",
          name_ar: "سنون حفر",
        }),
        card({
          sku_public_id: "01JSKU0000000000000000004",
          name_en: "Composite A2",
          name_ar: "كومبوزيت A2",
        }),
      ],
    },
  });

it("names each card's add button by its product, so four cards are four different buttons", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "storefrontText").mockResolvedValue(
    fourCards() as never,
  );
  renderPage();

  const row = await screen.findByLabelText("Most ordered");
  await within(row).findByText("Face masks");
  const names = within(row)
    .getAllByRole("button")
    .map((button) => button.getAttribute("aria-label"));

  expect(names).toEqual([
    "Add Nitrile gloves to cart",
    "Add Face masks to cart",
    "Add Dental burs to cart",
    "Add Composite A2 to cart",
  ]);
  expect(new Set(names).size).toBe(4);
});

it("keeps the name when the width swaps the glyph for the label: both visible parts are hidden from the tree", async () => {
  await english();
  quietCatalogue();
  renderPage();

  const row = await screen.findByLabelText("Most ordered");
  const add = within(row).getByRole("button", {
    name: "Add Nitrile gloves to cart",
  });
  // The visible glyph and the visible label are swapped by a media query. Both are hidden from
  // the accessibility tree, so the name comes from the one aria-label and cannot change with the
  // width: a label that lived only in a display:none span would leave the button nameless.
  expect(add.querySelector(".add-glyph")?.getAttribute("aria-hidden")).toBe(
    "true",
  );
  expect(add.querySelector(".add-label")?.getAttribute("aria-hidden")).toBe(
    "true",
  );
});

it("names the add button in Arabic with the product inside the sentence", async () => {
  await localization.changeLanguage("ar");
  quietCatalogue();
  renderPage();

  const row = await screen.findByLabelText("الأكثر طلبًا");
  expect(
    within(row).getByRole("button", { name: "أضف جوانتي نيتريل إلى السلة" }),
  ).toBeTruthy();
});
