import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { MemoryRouter, Route, Routes } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { catalogApi, type ProductDetail, type Sku } from "./catalogApi";
import { ProductPage } from "./ProductPage";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

function variant(
  id: string,
  size: [string, string],
  colour: [string, string],
  over: Partial<Sku> = {},
): Sku {
  return {
    id,
    sku_code: `GLV-${size[0]}-${colour[0]}`,
    category_id: "3",
    product_group_id: "11",
    name_ar: "جوانتي",
    name_en: "Gloves",
    description_ar: null,
    description_en: null,
    brand: "SafeTouch",
    shade: null,
    pack_variant: "box of 100",
    pack_units: 100,
    current_price: "175.00",
    currency: "EGP",
    in_stock: true,
    is_purchasable: true,
    eligibility_status: "eligible",
    option_values: [
      {
        option_code: "size",
        option_name_ar: "المقاس",
        option_name_en: "Size",
        value_ar: size[1],
        value_en: size[0],
        sort_order: 1,
      },
      {
        option_code: "colour",
        option_name_ar: "اللون",
        option_name_en: "Colour",
        value_ar: colour[1],
        value_en: colour[0],
        sort_order: 1,
      },
    ],
    images: [],
    ...over,
  };
}

// S exists in blue and pink, M only in blue: choosing M has to make pink
// unreachable rather than merely useless.
const variants = [
  variant("31", ["S", "صغير"], ["Blue", "أزرق"]),
  variant("32", ["S", "صغير"], ["Pink", "وردي"], { current_price: "180.00" }),
  variant("33", ["M", "وسط"], ["Blue", "أزرق"], {
    current_price: "185.00",
    in_stock: false,
  }),
];

const image = (url: string, altEn: string | null = null) => ({
  id: `media-${url}`,
  alt_ar: null,
  alt_en: altEn,
  sort_order: 0,
  url,
});

const detail: ProductDetail = {
  id: "11",
  category_id: "3",
  name_ar: "جوانتي نيتريل",
  name_en: "Nitrile gloves",
  description_ar: null,
  description_en: "Powder-free nitrile gloves, box of 100.",
  brand: "SafeTouch",
  in_stock: true,
  is_purchasable: true,
  eligibility_status: "eligible",
  price_from: "175.00",
  price_to: "185.00",
  variant_count: 3,
  pack_variants: ["علبة 100 / box of 100"],
  images: [] as ProductDetail["images"],
  variants,
};

function renderPage(
  id = "11",
  onAddToCart = vi.fn(async (skuId: string, quantity: number) => {
    void skuId;
    void quantity;
    return undefined;
  }),
) {
  render(
    <MemoryRouter initialEntries={[`/product/${id}`]}>
      <Routes>
        <Route
          path="/product/:id"
          element={<ProductPage onAddToCart={onAddToCart} />}
        />
      </Routes>
    </MemoryRouter>,
  );
  return onAddToCart;
}

it("shows the range until a combination is chosen, then that variant's price", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();

  const price = await screen.findByTestId("product-price");
  expect(price.textContent).toBe("175.00 EGP – 185.00 EGP");

  fireEvent.click(screen.getByRole("button", { name: "S" }));
  fireEvent.click(screen.getByRole("button", { name: "Pink" }));

  // Pink under S is 180.00: a page that kept showing the range, or the first
  // variant's price, would say something else here.
  expect(screen.getByTestId("product-price").textContent).toBe("180.00 EGP");
});

/**
 * A product with one package and no axes at all: there is nothing for the buyer to choose, so they are already
 * looking at the only variant. Before this case, `variantFor` answered "no selection" for an empty selection and the
 * add button was disabled forever, which made every single-package product unbuyable.
 */
it("adds a product that has no axes at all", async () => {
  await english();
  const only = variant("41", ["S", "صغير"], ["Blue", "أزرق"], {
    option_values: [],
  });
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        price_to: "175.00",
        variant_count: 1,
        pack_variants: ["علبة 100 / box of 100"],
        variants: [only],
      },
    },
    etag: '"product-1-abc"',
  } as never);

  const onAddToCart = renderPage();
  await screen.findByTestId("product-price");

  const button = screen.getByRole("button", {
    name: "Add to cart",
  }) as HTMLButtonElement;
  expect(button.disabled).toBe(false);

  fireEvent.click(button);
  await waitFor(() => expect(onAddToCart).toHaveBeenCalledWith("41", 1));
});

it("keeps the range until every axis is chosen", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  // One axis of two is not a combination: the price, the code and the buy state
  // stay the product's until the buyer has chosen every axis.
  fireEvent.click(screen.getByRole("button", { name: "S" }));
  expect(screen.getByTestId("product-price").textContent).toBe(
    "175.00 EGP – 185.00 EGP",
  );
  expect(screen.getByText("Choose an option")).toBeTruthy();
});

it("keeps every value of an axis visible, and only takes away the selectable ones", async () => {
  await english();
  const withLarge = [
    variant("31", ["S", "صغير"], ["Blue", "أزرق"]),
    variant("33", ["M", "وسط"], ["Blue", "أزرق"], { current_price: "185.00" }),
    variant("35", ["L", "كبير"], ["Blue", "أزرق"], { current_price: "195.00" }),
    variant("34", ["M", "وسط"], ["Pink", "وردي"], { current_price: "190.00" }),
  ];
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        price_to: "195.00",
        variant_count: 4,
        variants: withLarge,
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  const size = (name: string) =>
    screen.getByRole("button", { name }) as HTMLButtonElement;
  for (const name of ["S", "M", "L"]) {
    expect(size(name).disabled).toBe(false);
  }

  // Only a size is chosen: L still exists in blue, so it stays selectable and
  // the axis keeps its three values.
  fireEvent.click(size("M"));
  expect(size("L").disabled).toBe(false);

  // Now the choice rules L out. It stays on screen, unselectable: an axis that
  // changed shape as the buyer clicked would be worse than a struck-out value.
  fireEvent.click(screen.getByRole("button", { name: "Pink" }));
  expect(size("L")).toBeTruthy();
  expect(size("L").disabled).toBe(true);
});

it("takes the value away that the rest of the choice leaves without a variant", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  const pink = screen.getByRole("button", { name: "Pink" });
  expect((pink as HTMLButtonElement).disabled).toBe(false);

  fireEvent.click(screen.getByRole("button", { name: "M" }));

  // No M/pink variant exists, so pink stops being choosable once M is chosen.
  expect(
    (screen.getByRole("button", { name: "Pink" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(
    (screen.getByRole("button", { name: "Blue" }) as HTMLButtonElement)
      .disabled,
  ).toBe(false);
});

it("reads the buy state from the chosen variant, not from the product", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  fireEvent.click(screen.getByRole("button", { name: "S" }));
  fireEvent.click(screen.getByRole("button", { name: "Blue" }));
  // The product row says in stock and eligible; this variant says the same.
  expect(
    (screen.getByRole("button", { name: "Add to cart" }) as HTMLButtonElement)
      .disabled,
  ).toBe(false);

  fireEvent.click(screen.getByRole("button", { name: "M" }));
  // The product is still in stock overall, but this combination is not.
  expect(
    (screen.getByRole("button", { name: "Out of stock" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(screen.queryByRole("button", { name: "Add to cart" })).toBeNull();
});

it("lets a guest add to the cart and says where sign-in happens", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        eligibility_status: "sign_in_required",
        variants: variants.map((row) => ({
          ...row,
          eligibility_status: "sign_in_required" as const,
        })),
      },
    },
    etag: '"product-1-abc"',
  } as never);

  const add = renderPage();
  await screen.findByTestId("product-price");

  fireEvent.click(screen.getByRole("button", { name: "S" }));
  fireEvent.click(screen.getByRole("button", { name: "Blue" }));

  // The guest cart is the point of the guest-first catalogue: eligibility is
  // the checkout's question, so the button is live with no account.
  const button = screen.getByRole("button", { name: "Add to cart" });
  expect((button as HTMLButtonElement).disabled).toBe(false);
  expect(screen.getByText(/you sign in when you check out/i)).toBeTruthy();

  fireEvent.click(button);
  await waitFor(() => expect(add).toHaveBeenCalledTimes(1));
  expect(add.mock.calls[0]?.[0]).toBe("31");
  expect(await screen.findByText(/added to the cart/i)).toBeTruthy();
  expect(
    screen.getByRole("link", { name: /open the cart/i }).getAttribute("href"),
  ).toBe("/cart");
});

it("will not add a combination that is not chosen or not in stock", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  const add = renderPage();
  await screen.findByTestId("product-price");

  // Nothing chosen yet: the button keeps the name the end-to-end purchase
  // reaches for and is refused until the combination is complete.
  expect(
    (screen.getByRole("button", { name: "Add to cart" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);

  // The chosen combination is out of stock.
  fireEvent.click(screen.getByRole("button", { name: "M" }));
  fireEvent.click(screen.getByRole("button", { name: "Blue" }));
  expect(
    (screen.getByRole("button", { name: "Out of stock" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(add).not.toHaveBeenCalled();
});

it("says a product it cannot find is not in the catalogue", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockRejectedValue(
    new ApiError("http", "GET", 404),
  );

  renderPage("999");

  expect(await screen.findByText(/not in the catalogue/i)).toBeTruthy();
});

it("shows one picture at a time and the rest as the gallery's thumbnails", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        images: [
          image("https://cdn.example.test/p/11-1.jpg"),
          image("https://cdn.example.test/p/11-2.jpg"),
          image("https://cdn.example.test/p/11-3.jpg"),
        ],
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();

  const frame = (await screen.findByAltText(
    "Nitrile gloves",
  )) as HTMLImageElement;
  expect(frame.getAttribute("src")).toBe("https://cdn.example.test/p/11-1.jpg");

  // Every picture is a thumbnail, in the order the API sent them, because the strip is the
  // gallery's control rather than a list of the leftovers.
  const thumbs = [
    ...document.querySelectorAll<HTMLButtonElement>(".shop-product-thumb"),
  ];
  expect(
    thumbs.map((node) => node.querySelector("img")?.getAttribute("src")),
  ).toEqual([
    "https://cdn.example.test/p/11-1.jpg",
    "https://cdn.example.test/p/11-2.jpg",
    "https://cdn.example.test/p/11-3.jpg",
  ]);
  expect(thumbs[0].getAttribute("aria-pressed")).toBe("true");

  fireEvent.click(thumbs[1]);

  expect(
    (screen.getByAltText("Nitrile gloves") as HTMLImageElement).getAttribute(
      "src",
    ),
  ).toBe("https://cdn.example.test/p/11-2.jpg");
  expect(thumbs[1].getAttribute("aria-pressed")).toBe("true");
  expect(thumbs[0].getAttribute("aria-pressed")).toBe("false");
});

it("says which choice the disabled add button is waiting for", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();

  // The product has sizes and none is chosen. A grey button with no reason is the dead end this
  // page used to be, so the page names the axis that is still open.
  const hint = await screen.findByTestId("missing-choice");
  expect(hint.textContent).toBe("Choose the Size");
  expect(
    (screen.getByRole("button", { name: /add to cart/i }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
});

it("adds the quantity the stepper holds", async () => {
  await english();
  // One axis, so choosing it is a whole combination and the button becomes live: the quantity is
  // the only thing left to decide.
  const oneAxis = {
    ...detail,
    variants: [
      variant("31", ["S", "صغير"], ["Blue", "أزرق"], {
        option_values: [
          variant("31", ["S", "صغير"], ["Blue", "أزرق"]).option_values[0],
        ],
      }),
      variant("32", ["M", "وسط"], ["Blue", "أزرق"], {
        option_values: [
          variant("32", ["M", "وسط"], ["Blue", "أزرق"]).option_values[0],
        ],
        current_price: "185.00",
        in_stock: true,
      }),
    ],
  };
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: oneAxis },
    etag: '"product-1-abc"',
  } as never);
  const onAddToCart = renderPage();

  fireEvent.click(await screen.findByRole("button", { name: "M" }));
  fireEvent.click(screen.getByRole("button", { name: "One more" }));
  fireEvent.click(screen.getByRole("button", { name: "One more" }));
  expect(screen.getByTestId("product-quantity").textContent).toBe("3");
  fireEvent.click(screen.getByRole("button", { name: /add to cart/i }));

  await waitFor(() => expect(onAddToCart).toHaveBeenCalled());
  expect(onAddToCart.mock.calls[0][1]).toBe(3);
});

it("offers the chosen variant's code as one tap, and says when it is copied", async () => {
  await english();
  const writeText = vi.fn(async () => undefined);
  Object.defineProperty(navigator, "clipboard", {
    value: { writeText },
    configurable: true,
  });
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);
  renderPage();

  fireEvent.click(await screen.findByRole("button", { name: "M" }));
  fireEvent.click(screen.getByRole("button", { name: "Blue" }));
  fireEvent.click(screen.getByRole("button", { name: "Copy" }));

  // The code is what the quick order on the home screen asks for, so it is offered rather than
  // left for him to select and retype off a phone screen.
  expect(await screen.findByRole("button", { name: "Copied" })).toBeTruthy();
  expect(writeText.mock.calls).toEqual([["GLV-M-Blue"]]);
});

it("shows no image block at all on a product that carries no image", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);

  renderPage();

  await screen.findByTestId("product-price");
  expect(document.querySelectorAll("main img")).toHaveLength(0);
  expect(document.querySelector(".shop-product-media")).toBeNull();
});

it("names the pack in the language the page is in, not both at once", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        variants: detail.variants.map((variant) => ({
          ...variant,
          pack_variant: "علبة 100 / box of 100",
        })),
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  // The stored string is bilingual; printed whole inside an RTL paragraph the bidi
  // algorithm reorders the Latin half and it reads as "علبة 100/100 box".
  expect(screen.getByText("box of 100")).toBeTruthy();
  expect(screen.queryByText(/علبة 100/)).toBeNull();
});

it("reads the half by its script, not by which one came first", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        variants: detail.variants.map((variant) => ({
          ...variant,
          // An admin may type the pair the other way round; the field is only a string.
          pack_variant: "box of 100 / علبة 100",
        })),
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  expect(screen.getByText("box of 100")).toBeTruthy();
  expect(screen.queryByText(/علبة 100/)).toBeNull();
});

it("says a pack it cannot read in one language rather than half of two", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        variants: detail.variants.map((variant) => ({
          ...variant,
          pack_variant: "box of 100",
        })),
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  // No separator, so no guessing which half is which.
  expect(screen.getByText("box of 100")).toBeTruthy();
});

/** The product screen wears its own class names, so it gets the same check. */
it("wears only class names the stylesheet has a rule for", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        images: [image("/media/a.png"), image("/media/b.png")],
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  const css = readFileSync(
    resolve(process.cwd(), "src/core/theme/index.css"),
    "utf8",
  );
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

  expect(unruled).toEqual([]);
});

it("puts the product across the page when it has no picture to show", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { ...detail, images: [] },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  // An empty media column is a grey hole where a picture should be, which reads as
  // broken rather than as a product that has no photograph yet.
  const grid = document.querySelector(".shop-product");
  expect(grid?.className).toContain("shop-product-no-media");
  expect(document.querySelector(".shop-product-media")).toBeNull();
});

it("leaves the product in two columns once it has a picture", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { ...detail, images: ["/media/a.png"] },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();
  await screen.findByTestId("product-price");

  const grid = document.querySelector(".shop-product");
  expect(grid?.className).not.toContain("shop-product-no-media");
  expect(document.querySelector(".shop-product-media")).not.toBeNull();
});

it("uses the alt line the API sent, and the product name when it sent none", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        ...detail,
        images: [
          image("/media/a.png", "A box of nitrile gloves"),
          image("/media/b.png"),
        ],
      },
    },
    etag: '"product-1-abc"',
  } as never);

  renderPage();

  // The API's own description when it has one, because it knows what is in the
  // picture better than the product's name does.
  const primary = (await screen.findByAltText(
    "A box of nitrile gloves",
  )) as HTMLImageElement;
  expect(primary.getAttribute("src")).toBe("/media/a.png");
  expect(screen.queryByAltText("Nitrile gloves")).toBeNull();
});

it("directs the buyer to check the cart after an uncertain write without replaying", async () => {
  await english();
  vi.spyOn(catalogApi, "product").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: detail },
    etag: '"product-1-abc"',
  } as never);
  const add = renderPage();
  add.mockRejectedValueOnce(new Error("offline"));
  await screen.findByTestId("product-price");
  fireEvent.click(screen.getByRole("button", { name: "S" }));
  fireEvent.click(screen.getByRole("button", { name: "Pink" }));
  fireEvent.click(screen.getByRole("button", { name: "Add to cart" }));
  expect((await screen.findByRole("alert")).textContent).toContain(
    "Check your cart",
  );
  expect(add).toHaveBeenCalledTimes(1);
});

it("does not send invalid public product identifiers to the adapter", async () => {
  await english();
  const read = vi.spyOn(catalogApi, "product");
  renderPage("18446744073709551616");
  expect((await screen.findByRole("alert")).textContent).toContain(
    "not in the catalogue",
  );
  expect(read).not.toHaveBeenCalled();
});
