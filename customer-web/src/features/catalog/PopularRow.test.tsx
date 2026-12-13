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
import { catalogApi, type PopularCard } from "./catalogApi";
import { PopularRow } from "./PopularRow";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const card = (over: Partial<PopularCard> = {}): PopularCard => ({
  sku_public_id: "01JSKU0000000000000000001",
  sku_code: "GLV-NIT-M",
  product_group_id: "5",
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  brand: "SAFETOUCH",
  pack_variant: "box of 100",
  current_price: "185.00",
  currency: "EGP",
  image_url: null,
  ...over,
});

const variant = (over: Record<string, unknown> = {}) => ({
  id: "01JSKU0000000000000000001",
  sku_code: "GLV-NIT-M",
  publication_status: "published",
  current_price: "185.00",
  in_stock: true,
  option_values: [],
  images: [],
  ...over,
});

function renderRow(
  cards: PopularCard[],
  onAddToCart = vi.fn(async () => undefined),
) {
  render(
    <MemoryRouter>
      <PopularRow cards={cards} onAddToCart={onAddToCart} />
    </MemoryRouter>,
  );
  return onAddToCart;
}

function detail(variants: unknown[]) {
  return {
    status: 200,
    body: { status: true, message: "", data: { id: "5", variants } },
  } as never;
}

it("adds the one variant it can sell, rather than sending a guess", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(catalogApi, "product").mockResolvedValue(
    detail([variant()]) as never,
  );
  const onAddToCart = renderRow([card()]);

  fireEvent.click(await screen.findByRole("button", { name: "Add to cart" }));

  await waitFor(() =>
    expect(onAddToCart).toHaveBeenCalledWith("01JSKU0000000000000000001", 1),
  );
});

it("opens the product instead of choosing a size for the buyer", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(catalogApi, "product").mockResolvedValue(
    detail([
      variant({ id: "01JSKU0000000000000000001" }),
      variant({ id: "01JSKU0000000000000000002", sku_code: "GLV-NIT-L" }),
    ]) as never,
  );
  const onAddToCart = renderRow([card()]);

  fireEvent.click(await screen.findByRole("button", { name: "Add to cart" }));

  // The row is the card's only route, so a card with a choice must not add one of them.
  await waitFor(() => expect(onAddToCart).not.toHaveBeenCalled());
});

it("says nothing is available and sends no call when no variant can be sold", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(catalogApi, "product").mockResolvedValue(
    detail([
      variant({ publication_status: "draft" }),
      variant({ id: "01JSKU0000000000000000003", in_stock: false }),
    ]) as never,
  );
  const onAddToCart = renderRow([card()]);

  fireEvent.click(await screen.findByRole("button", { name: "Add to cart" }));

  expect(
    await screen.findByRole("button", { name: "Unavailable" }),
  ).toBeTruthy();
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("adds a SKU that is its own product, since there is no choice to make", async () => {
  await localization.changeLanguage("en");
  const product = vi.spyOn(catalogApi, "product");
  const onAddToCart = renderRow([card({ product_group_id: null })]);

  fireEvent.click(await screen.findByRole("button", { name: "Add to cart" }));

  await waitFor(() =>
    expect(onAddToCart).toHaveBeenCalledWith("01JSKU0000000000000000001", 1),
  );
  // Nothing to resolve: a SKU with no group is the whole product.
  expect(product).not.toHaveBeenCalled();
});
