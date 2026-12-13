import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { http, HttpResponse } from "msw";
import { server } from "@/test/setup";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { CartPage } from "./CartPage";
import { cartApi, type Cart, type NamedSku } from "./cartApi";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const line = (
  skuId: string,
  quantity: number,
  over: Partial<Cart["items"][0]> = {},
) => ({
  sku_id: skuId,
  quantity,
  unit_price: "185.00",
  last_seen_unit_price: "185.00",
  line_total: `${185 * quantity}.00`,
  is_purchasable: true,
  requires_assent: false,
  issues: [] as Cart["items"][0]["issues"],
  ...over,
});

const cart = (over: Partial<Cart> = {}): Cart => ({
  id: "5",
  version: 3,
  items: [line("41", 2)],
  subtotal: "370.00",
  ...over,
});

const sku = (id: string, name: string): NamedSku => ({
  id,
  name_ar: "جوانتي نيتريل",
  name_en: name,
  pack_variant: "box of 100",
  sku_code: "GLV-NIT-M",
  brand: "SafeTouch",
  images: [{ url: "/api/v1/catalog/skus/41/images/7" }],
});

const envelope = (data: Cart | null, etag = '"v3-cart"') => ({
  status: 200,
  body: { status: true, message: "", data },
  etag,
});

function renderPage() {
  vi.spyOn(cartApi, "sku").mockImplementation((id: string) =>
    Promise.resolve({
      status: 200,
      body: { status: true, message: "", data: sku(id, "Nitrile gloves") },
      etag: '"sku-1-abc"',
    } as never),
  );
  return render(
    <MemoryRouter>
      <CartPage />
    </MemoryRouter>,
  );
}

it("shows an empty cart with a way back to the catalogue", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(null) as never);

  renderPage();

  expect(await screen.findByText("Your cart is empty.")).toBeTruthy();
  expect(
    screen
      .getByRole("link", { name: "Browse the catalogue" })
      .getAttribute("href"),
  ).toBe("/catalogue");
});

it("names each line from the catalogue, because the cart carries only the id", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);

  renderPage();

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  expect(screen.getByText("box of 100")).toBeTruthy();
  // A line is an article now, not a table row: the table clipped its own header at 390.
  const row = screen.getByRole("article", { name: /nitrile gloves/i });
  expect(within(row).getByText("370.00 EGP")).toBeTruthy();
  expect(screen.getByTestId("cart-subtotal").textContent).toContain(
    "370.00 EGP",
  );
});

it("shows the brand, the pack and the code on a line, from the SKU read", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);

  renderPage();

  const row = await screen.findByRole("article", { name: /nitrile gloves/i });
  // All three come from the public SKU read, which the cart's own schema used to drop on the
  // floor: a line with a name and a price and nothing else is not enough to recognise the item.
  expect(within(row).getByText("SafeTouch")).toBeTruthy();
  expect(within(row).getByText("box of 100")).toBeTruthy();
  expect(within(row).getByText(/GLV-NIT-M/)).toBeTruthy();
  expect(row.querySelector(".shop-cart-thumb img")?.getAttribute("src")).toBe(
    "/api/v1/catalog/skus/41/images/7",
  );
});

it("keeps the separator outside the code's isolated run, glued to it", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);

  renderPage();

  const row = await screen.findByRole("article", { name: /nitrile gloves/i });
  const code = row.querySelector(".shop-cart-code");
  // A bdi isolates its content, so a dot inside it joins the Latin run and renders on the
  // code's outer end: the line reads "... GLV-NIT-M ·" and the dot introduces nothing.
  // textContent is the same either way, so only the structure catches it.
  expect(code?.textContent).toBe("GLV-NIT-M");
  const dot = code?.previousElementSibling as HTMLElement | null;
  expect(dot?.tagName).toBe("SPAN");
  // A normal space lets the dot strand at the end of a line, away from the code it introduces.
  expect(dot?.textContent).toBe(" ·\u00A0");
});

it("says who decides the delivery instead of printing a total it does not know", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);

  renderPage();

  const summary = (await screen.findByTestId("cart-subtotal")).closest(
    "section",
  ) as HTMLElement;
  expect(within(summary).getByText("Set by the governorate")).toBeTruthy();
  // The cart read carries no delivery fee, so there is no total row: a total here would be the
  // subtotal under another word.
  expect(within(summary).queryByText(/^Total$/)).toBeNull();
});

it("sets the quantity it shows, under the cart version it read", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);
  const put = vi
    .spyOn(cartApi, "setQuantity")
    .mockResolvedValue(
      envelope(
        cart({ version: 4, items: [line("41", 3)], subtotal: "555.00" }),
        '"v4-cart"',
      ) as never,
    );

  renderPage();
  await screen.findByText("Nitrile gloves");
  fireEvent.click(screen.getByRole("button", { name: /more of/i }));

  await waitFor(() => expect(put).toHaveBeenCalledTimes(1));
  const [skuId, quantity, assent, etag] = put.mock.calls[0] as [
    string,
    number,
    boolean,
    string,
  ];
  // Absolute, not incremental: a retried request must not add twice.
  expect(skuId).toBe("41");
  expect(quantity).toBe(3);
  expect(assent).toBe(false);
  expect(etag).toBe('"v3-cart"');
  expect(screen.getByTestId("cart-subtotal").textContent).toContain(
    "555.00 EGP",
  );
});

it("removes a line under the same version", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);
  const remove = vi
    .spyOn(cartApi, "remove")
    .mockResolvedValue(
      envelope(cart({ version: 4, items: [], subtotal: "0.00" })) as never,
    );

  renderPage();
  await screen.findByText("Nitrile gloves");
  fireEvent.click(screen.getByRole("button", { name: /remove/i }));

  await waitFor(() => expect(remove).toHaveBeenCalledTimes(1));
  expect(remove.mock.calls[0]).toEqual(["41", '"v3-cart"']);
  expect(await screen.findByText("Your cart is empty.")).toBeTruthy();
});

it("keeps a changed price visible and needs assent before it counts", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(
    envelope(
      cart({
        items: [
          line("41", 2, {
            unit_price: "195.00",
            last_seen_unit_price: "185.00",
            line_total: "390.00",
            is_purchasable: false,
            requires_assent: true,
            issues: ["PRICE_CHANGED"],
          }),
        ],
        subtotal: null,
      }),
    ) as never,
  );
  const put = vi
    .spyOn(cartApi, "setQuantity")
    .mockResolvedValue(envelope(cart({ version: 4 })) as never);

  renderPage();

  // Both prices are on screen: what it costs now and what the buyer saw.
  expect(
    await screen.findByText(/the price changed since you added it/i),
  ).toBeTruthy();
  expect(screen.getByText("195.00 EGP")).toBeTruthy();
  expect(screen.getByText("185.00 EGP")).toBeTruthy();
  // No total over a line that cannot be bought.
  expect(screen.getByTestId("cart-subtotal").textContent).toContain("—");

  fireEvent.click(
    screen.getByRole("button", { name: /accept the new price/i }),
  );
  await waitFor(() => expect(put).toHaveBeenCalledTimes(1));
  const [, quantity, assent] = put.mock.calls[0] as [
    string,
    number,
    boolean,
    string,
  ];
  expect(quantity).toBe(2);
  expect(assent).toBe(true);
});

it("offers checkout as a real way forward, not a dead action", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);

  renderPage();
  await screen.findByText("Nitrile gloves");

  // The route exists on this branch, so the action is a link and not a
  // disabled button. That it resolves is asserted in the router test, where
  // the click can actually be followed.
  const checkout = screen.getByRole("link", { name: "Checkout" });
  expect(checkout.getAttribute("href")).toBe("/checkout");
  expect(screen.queryByRole("button", { name: "Checkout" })).toBeNull();
});

it("tells the buyer to reload when the cart moved under them", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);
  vi.spyOn(cartApi, "setQuantity").mockRejectedValue(
    new ApiError("http", "PUT", 412, undefined, undefined, "VERSION_CONFLICT"),
  );

  renderPage();
  await screen.findByText("Nitrile gloves");
  fireEvent.click(screen.getByRole("button", { name: /more of/i }));

  expect(
    await screen.findByText(/the cart changed in another tab/i),
  ).toBeTruthy();
});

it("says why there is no total when a line cannot be bought", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(
    envelope(
      cart({
        items: [
          line("41", 2, {
            unit_price: null,
            last_seen_unit_price: null,
            line_total: null,
            is_purchasable: false,
            issues: ["SKU_UNPRICED"],
          }),
        ],
        subtotal: null,
      }),
    ) as never,
  );

  renderPage();

  await screen.findByText("Nitrile gloves");
  expect(screen.getByText(/cannot be bought as it stands/i)).toBeTruthy();
  expect(screen.getByTestId("cart-subtotal").textContent).toContain("—");
});

it("keeps the cart on screen and offers a retry when a write is refused", async () => {
  await english();
  vi.spyOn(cartApi, "read").mockResolvedValue(envelope(cart()) as never);
  const setQuantity = vi
    .spyOn(cartApi, "setQuantity")
    .mockRejectedValueOnce(new ApiError("http", "PUT", 500))
    .mockResolvedValue(envelope(cart({ version: 4 })) as never);
  vi.spyOn(console, "error").mockImplementation(() => undefined);

  renderPage();
  await screen.findByText("Nitrile gloves");

  fireEvent.click(screen.getByRole("button", { name: /more of/i }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/could not be updated/i);
  // Nothing says it worked, and the line is still there as it was.
  expect(screen.queryByText(/quantity updated/i)).toBeNull();
  expect(screen.getByText("Nitrile gloves")).toBeTruthy();
  expect(screen.getByText("2")).toBeTruthy();
  expect(
    screen.getByRole("button", { name: /more of nitrile gloves/i }),
  ).toBeTruthy();

  fireEvent.click(screen.getByRole("button", { name: /try again/i }));

  expect(await screen.findByText(/quantity updated/i)).toBeTruthy();
  expect(setQuantity).toHaveBeenCalledTimes(2);
  expect(setQuantity.mock.calls[0]?.[1]).toBe(setQuantity.mock.calls[1]?.[1]);
});

it("does not show a failed read as an empty cart", async () => {
  await english();
  vi.spyOn(cartApi, "read")
    .mockRejectedValueOnce(new ApiError("network", "GET"))
    .mockResolvedValue(envelope(cart()) as never);
  vi.spyOn(console, "error").mockImplementation(() => undefined);

  renderPage();

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/could not be loaded/i);
  expect(screen.queryByText(/your cart is empty/i)).toBeNull();
  expect(screen.queryByText(/loading/i)).toBeNull();

  fireEvent.click(screen.getByRole("button", { name: /try again/i }));

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  expect(screen.queryByRole("alert")).toBeNull();
});

it("names a line from a fuller SKU projection than the four fields it uses", async () => {
  await english();
  // The real transport and the real schema, not a mocked api call: the point is
  // that the parse of a fuller projection has to succeed.
  server.use(
    http.get("*/api/v1/cart", () =>
      HttpResponse.json(
        { status: true, message: "", data: cart() },
        { headers: { ETag: '"v3-cart"' } },
      ),
    ),
    http.get("*/api/v1/catalog/skus/41", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          id: "41",
          sku_code: "GLV-NIT-M",
          category_id: "1",
          name_ar: "جوانتي نيتريل",
          name_en: "Nitrile gloves",
          description_ar: null,
          description_en: null,
          brand: "SafeCare",
          shade: null,
          pack_variant: "box of 100",
          pack_units: 100,
          current_price: "185.00",
          currency: "EGP",
          in_stock: true,
          is_purchasable: true,
          eligibility_status: "eligible",
          option_values: [],
          images: [],
        },
      }),
    ),
  );

  render(
    <MemoryRouter>
      <CartPage />
    </MemoryRouter>,
  );

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  // The sku id is the fallback, and it must not be what the buyer reads.
  expect(screen.queryByText("41")).toBeNull();
});

it("offers a reload, not a doomed write, when the cart changed elsewhere", async () => {
  await english();
  const read = vi
    .spyOn(cartApi, "read")
    .mockResolvedValue(envelope(cart()) as never);
  const setQuantity = vi
    .spyOn(cartApi, "setQuantity")
    .mockRejectedValue(
      new ApiError(
        "http",
        "PUT",
        412,
        undefined,
        undefined,
        "VERSION_CONFLICT",
      ),
    );
  vi.spyOn(console, "error").mockImplementation(() => undefined);

  renderPage();
  await screen.findByText("Nitrile gloves");
  const readsBefore = read.mock.calls.length;

  fireEvent.click(screen.getByRole("button", { name: /more of/i }));
  expect(await screen.findByText(/reload before trying again/i)).toBeTruthy();

  fireEvent.click(screen.getByRole("button", { name: /try again/i }));

  // The message says reload, so the button reloads: the stale write is not
  // repeated with the tag that just failed.
  await waitFor(() => expect(read.mock.calls.length).toBe(readsBefore + 1));
  expect(setQuantity).toHaveBeenCalledTimes(1);
});
