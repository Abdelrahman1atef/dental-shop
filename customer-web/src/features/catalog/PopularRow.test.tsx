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
import { CARD_FOOTER_ACTION_SHAPES, cardFooterShape } from "./cardFooter";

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
  pack_variant: "علبة 100 / box of 100",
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

  fireEvent.click(
    await screen.findByRole("button", { name: "Add Nitrile gloves to cart" }),
  );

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

  fireEvent.click(
    await screen.findByRole("button", { name: "Add Nitrile gloves to cart" }),
  );

  // The row is the card's only route, so a card with a choice must not add one of them.
  await waitFor(() => expect(onAddToCart).not.toHaveBeenCalled());
  // Three sizes is a question, not a failure: the card must not flash "Unavailable" at a
  // product the shop sells while the product page opens.
  expect(
    screen.queryByRole("button", { name: "Unavailable: Nitrile gloves" }),
  ).toBeNull();
  expect(
    screen.getByRole("button", { name: "Add Nitrile gloves to cart" }),
  ).toBeTruthy();
});

it("says the pack in the page's language, never both at once", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(catalogApi, "product").mockResolvedValue(
    detail([variant()]) as never,
  );
  renderRow([card()]);

  // The catalogue stores "علبة 100 / box of 100" in one field. Printing it whole is what
  // let the two halves and their slashes reorder against each other in a right-to-left line.
  expect(await screen.findByText("box of 100")).toBeTruthy();
  expect(screen.queryByText(/علبة 100 \/ box of 100/)).toBeNull();
});

it("says the pack in Arabic when the page is Arabic", async () => {
  await localization.changeLanguage("ar");
  vi.spyOn(catalogApi, "product").mockResolvedValue(
    detail([variant()]) as never,
  );
  renderRow([card()]);

  expect(await screen.findByText("علبة 100")).toBeTruthy();
  expect(screen.queryByText(/\/ box of 100/)).toBeNull();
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

  fireEvent.click(
    await screen.findByRole("button", { name: "Add Nitrile gloves to cart" }),
  );

  expect(
    await screen.findByRole("button", { name: "Unavailable: Nitrile gloves" }),
  ).toBeTruthy();
  expect(onAddToCart).not.toHaveBeenCalled();
});

it("adds a SKU that is its own product, since there is no choice to make", async () => {
  await localization.changeLanguage("en");
  const product = vi.spyOn(catalogApi, "product");
  const onAddToCart = renderRow([card({ product_group_id: null })]);

  fireEvent.click(
    await screen.findByRole("button", { name: "Add Nitrile gloves to cart" }),
  );

  await waitFor(() =>
    expect(onAddToCart).toHaveBeenCalledWith("01JSKU0000000000000000001", 1),
  );
  // Nothing to resolve: a SKU with no group is the whole product.
  expect(product).not.toHaveBeenCalled();
});

it("keeps the card footer to one price and one action of the two known shapes", async () => {
  renderRow([card()]);

  const foots = Array.from(document.querySelectorAll(".pcard .foot"));
  expect(foots.length).toBe(1);
  for (const foot of foots) {
    const shape = cardFooterShape(foot);
    // Same rule the catalogue grid is held to: one price, one action, and the action is `.add`
    // (this caller adds directly) or `.btn-sm` (a labelled navigation).
    expect(shape.prices).toBe(1);
    expect(shape.actions).toHaveLength(1);
    expect(CARD_FOOTER_ACTION_SHAPES).toContain(shape.shapes[0]);
    expect(shape.shapes[0]).toBe("add");
  }
});
