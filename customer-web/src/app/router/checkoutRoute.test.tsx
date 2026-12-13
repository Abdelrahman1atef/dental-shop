import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { AppProviders } from "@/app/providers/AppProviders";
import { localization } from "@/core/localization";
import { cartApi } from "@/features/cart/cartApi";
import { deliveryAreasApi } from "@/features/checkout/deliveryAreasApi";
import { server } from "@/test/setup";
import { AppRouter } from "./index";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  window.history.pushState({}, "", "/");
});

/**
 * The way forward out of the cart, followed for real.
 *
 * The cart offers Checkout as a link, and a link is only worth having if the
 * route behind it exists. This renders the actual router, clicks the action and
 * expects the checkout screen: if the route is ever removed or renamed, the
 * click lands on the not-found page and this fails.
 */
it("follows the cart's checkout action to the checkout screen", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/me", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unauthenticated",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      ),
    ),
  );
  vi.spyOn(cartApi, "read").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        id: "5",
        version: 3,
        items: [
          {
            sku_id: "41",
            quantity: 2,
            unit_price: "185.00",
            last_seen_unit_price: "185.00",
            line_total: "370.00",
            is_purchasable: true,
            requires_assent: false,
            issues: [],
          },
        ],
        subtotal: "370.00",
      },
    },
    etag: '"v3-cart"',
  } as never);
  vi.spyOn(cartApi, "sku").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        id: "41",
        name_ar: "جوانتي نيتريل",
        name_en: "Nitrile gloves",
        pack_variant: "box of 100",
      },
    },
    etag: '"sku-1-abc"',
  } as never);
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: [] },
  } as never);

  window.history.pushState({}, "", "/cart");
  render(
    <AppProviders>
      <AppRouter />
    </AppProviders>,
  );

  fireEvent.click(await screen.findByRole("link", { name: "Checkout" }));

  expect(
    await screen.findByRole("heading", { name: "Checkout", level: 1 }),
  ).toBeTruthy();
  expect(screen.queryByText("This page is not here")).toBeNull();
  expect(window.location.pathname).toBe("/checkout");
});
