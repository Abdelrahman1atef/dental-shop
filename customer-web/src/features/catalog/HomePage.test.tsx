import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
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

const productRow = (over: Record<string, unknown> = {}) => ({
  id: "5",
  category_id: "3",
  name_ar: "كمامة طبية",
  name_en: "Medical mask",
  description_ar: null,
  description_en: null,
  brand: "Synthetic",
  in_stock: true,
  is_purchasable: true,
  eligibility_status: "sign_in_required",
  price_from: "90.00",
  price_to: null,
  variant_count: 1,
  pack_variants: ["علبة 50 / box of 50"],
  images: [],
  ...over,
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
  vi.spyOn(catalogApi, "products").mockResolvedValue(envelope([]) as never);
}

it("asks the endpoint for the code he typed, and adds the row it answers", async () => {
  await english();
  quietCatalogue();
  // F02-API-002's `code` matches sku_code exactly in SQL, so the first row is the
  // row he typed. Asking with `search` instead would also match names and brands.
  const skus = vi
    .spyOn(catalogApi, "skus")
    .mockResolvedValue(
      envelope([skuRow({ id: "11", sku_code: "GLV-NIT-M" })]) as never,
    );
  const onAddToCart = renderPage();

  const code = screen.getAllByLabelText(/كود الصنف|Item code/)[0];
  const quantity = screen.getAllByLabelText(/الكمية|Quantity/)[0];
  fireEvent.change(code, { target: { value: "glv-nit-m" } });
  fireEvent.change(quantity, { target: { value: "3" } });
  fireEvent.click(screen.getAllByRole("button", { name: /أضف|^Add$/ })[0]);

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

  const code = screen.getAllByLabelText(/كود الصنف|Item code/)[0];
  fireEvent.change(code, { target: { value: "GLV-NIT-XL" } });
  fireEvent.click(screen.getAllByRole("button", { name: /أضف|^Add$/ })[0]);

  expect((await screen.findByRole("alert")).textContent).toMatch(
    /No item has that code|لا يوجد صنف بهذا الكود/,
  );
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("links each speciality into the catalogue, filtered by that category", async () => {
  await english();
  vi.spyOn(catalogApi, "products").mockResolvedValue(envelope([]) as never);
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
    ]) as never,
  );
  renderPage();

  // The shell carries the same category in its row, so the list is asked for by
  // the link that points at the filtered URL.
  const links = await screen.findAllByRole("link", { name: /Consumables/ });
  expect(
    links.some(
      (link) => link.getAttribute("href") === "/catalogue?category_id=4",
    ),
  ).toBe(true);
});

it("shows the catalogue on the front page, with the pack line and the price", async () => {
  await english();
  vi.spyOn(catalogApi, "categories").mockResolvedValue(envelope([]) as never);
  vi.spyOn(catalogApi, "products").mockResolvedValue(
    envelope([
      {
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
        price_to: "195.00",
        variant_count: 1,
        pack_variants: ["علبة 100 / box of 100"],
        images: [],
      },
    ]) as never,
  );
  renderPage();

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  // The pack is what a buyer compares, so the front page carries it too.
  expect(screen.getByText("box of 100")).toBeTruthy();
  // The card says a range in words; a dash between two numbers in an RTL line puts
  // the currency in the middle of it.
  expect(
    screen.getByText(/من 175.00 إلى 195.00|175.00 – 195.00 EGP/),
  ).toBeTruthy();
});

const shopText = (over: Record<string, unknown> = {}) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: {
      refund_policy: "14 days, sealed packs",
      content: {
        hero: {
          title: "The owner's own words",
          subtitle: "Written in the admin",
          cta_label: "Go shopping",
        },
        trust: [],
        topbar: { phone: "010", hours: "9-5", notice: "" },
        footer: { note: "" },
      },
      ...over,
    },
  },
});

it("reads the band's words from the shop's document, not from the component", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "storefrontText").mockResolvedValue(shopText() as never);
  renderPage();

  expect(await screen.findByText("The owner's own words")).toBeTruthy();
  expect(screen.getByText("Written in the admin")).toBeTruthy();
  expect(screen.getByRole("link", { name: "Go shopping" })).toBeTruthy();
});

it("keeps the built-in copy when the document cannot be read", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "storefrontText").mockRejectedValue(
    new Error("offline"),
  );
  renderPage();

  // An empty hero is a state the shop cannot be in, so a failed read falls back
  // rather than rendering nothing.
  expect(
    await screen.findByText(/Everything the clinic uses|كل ما تحتاجه العيادة/),
  ).toBeTruthy();
});

it("adds the only variant from the card, so the card's button is an add and not a detour", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "products").mockResolvedValue(
    envelope([productRow({ id: "5", variant_count: 1 })]) as never,
  );
  // The grid row carries no sku id, so the click reads the detail and adds the one
  // variant it finds. A card that opened the product page instead would pass a test
  // that only checked the label.
  const detail = vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { ...productRow({ id: "5" }), variants: [skuRow({ id: "57" })] },
    },
  } as never);
  const onAddToCart = renderPage();

  fireEvent.click(
    await screen.findByRole("button", { name: /Add to cart|أضف إلى السلة/ }),
  );

  await waitFor(() => expect(onAddToCart).toHaveBeenCalledWith("57", 1));
  expect(detail).toHaveBeenCalledWith("5");
});

it("offers the choice instead of an add when the product has several variants", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "products").mockResolvedValue(
    envelope([productRow({ id: "5", variant_count: 3 })]) as never,
  );
  const detail = vi.spyOn(catalogApi, "product");
  const onAddToCart = renderPage();

  const choose = await screen.findByRole("link", {
    name: /Choose the options|اختر المقاس أو اللون/,
  });
  expect(choose.getAttribute("href")).toBe("/product/5");
  expect(
    screen.queryByRole("button", { name: /Add to cart|أضف إلى السلة/ }),
  ).toBeNull();
  expect(detail).not.toHaveBeenCalled();
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("offers no add under a sold-out badge, and says so in the cart's own words", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "products").mockResolvedValue(
    envelope([
      productRow({ id: "5", variant_count: 1, in_stock: false }),
    ]) as never,
  );
  const detail = vi.spyOn(catalogApi, "product");
  const onAddToCart = renderPage();

  const blocked = await screen.findByRole("button", {
    name: /Out of stock|غير متوفر/,
  });
  expect((blocked as HTMLButtonElement).disabled).toBe(true);
  expect(
    screen.queryByRole("button", { name: /Add to cart|أضف إلى السلة/ }),
  ).toBeNull();
  expect(detail).not.toHaveBeenCalled();
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("says a found code is sold out rather than that it could not be checked", async () => {
  await english();
  quietCatalogue();
  vi.spyOn(catalogApi, "skus").mockResolvedValue(
    envelope([skuRow({ id: "11", in_stock: false })]) as never,
  );
  const onAddToCart = renderPage();

  fireEvent.change(screen.getAllByLabelText(/كود الصنف|Item code/)[0], {
    target: { value: "GLV-NIT-M" },
  });
  fireEvent.click(screen.getAllByRole("button", { name: /أضف|^Add$/ })[0]);

  expect(await screen.findByText(/out of stock|غير متوفر/)).toBeTruthy();
  expect(screen.queryByText(/could not be checked|تعذر التحقق/)).toBeNull();
  expect(onAddToCart).not.toHaveBeenCalled();
});
