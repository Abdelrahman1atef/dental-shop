import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter, Route, Routes } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { ApiError } from "@/core/api/client";
import { localization } from "@/core/localization";
import { order } from "./fixtures";
import { OrderPage } from "./OrderPage";
import { ordersApi } from "./ordersApi";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

function renderPage(signedIn = true) {
  return render(
    <MemoryRouter initialEntries={["/orders/77"]}>
      <Routes>
        <Route
          path="/orders/:orderId"
          element={<OrderPage signedIn={signedIn} />}
        />
      </Routes>
    </MemoryRouter>,
  );
}

it("shows the lines, the total and where the order is going", async () => {
  await english();
  const show = vi.spyOn(ordersApi, "show").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: order() },
    etag: '"o-77-v2"',
  } as never);

  renderPage();

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  expect(screen.getByText("box of 100")).toBeTruthy();
  expect(screen.getByText("2")).toBeTruthy();
  expect(screen.getByTestId("order-total").textContent).toContain("370.00 EGP");
  expect(screen.getByText("Samir Fathy")).toBeTruthy();
  expect(screen.getByText("Dakahlia")).toBeTruthy();
  expect(show.mock.calls[0]?.[0]).toBe("77");
});

it("says the order is not here rather than pretending it is someone else's", async () => {
  await english();
  vi.spyOn(ordersApi, "show").mockRejectedValue(
    new ApiError("http", "GET", 404, undefined, undefined, "NOT_FOUND"),
  );

  renderPage();

  expect(
    await screen.findByText(/not one of yours, or it no longer exists/i),
  ).toBeTruthy();
  expect(screen.getByRole("link", { name: /all my orders/i })).toBeTruthy();
});

it("asks a signed-out visitor to sign in instead of reading an order", async () => {
  await english();
  const show = vi.spyOn(ordersApi, "show");

  renderPage(false);

  const link = screen.getByRole("link", {
    name: /sign in to see your orders/i,
  });
  expect(link.getAttribute("href")).toBe("/account?next=%2Forders");
  expect(show).not.toHaveBeenCalled();
});

it("says a failed read failed instead of loading for ever", async () => {
  await english();
  const show = vi
    .spyOn(ordersApi, "show")
    .mockRejectedValueOnce(new ApiError("http", "GET", 500))
    .mockResolvedValue({
      status: 200,
      body: { status: true, message: "", data: order() },
      etag: '"o-77-v2"',
    } as never);

  renderPage();

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/could not be loaded/i);
  expect(screen.queryByText(/loading/i)).toBeNull();

  fireEvent.click(screen.getByRole("button", { name: /try again/i }));

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  expect(show).toHaveBeenCalledTimes(2);
});

it("still shows an order that has no address row", async () => {
  await english();
  vi.spyOn(ordersApi, "show").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: order({ address: null }),
    },
    etag: '"o-77-v2"',
  } as never);

  renderPage();

  expect(await screen.findByText("Nitrile gloves")).toBeTruthy();
  expect(screen.getByText(/no address recorded on this order/i)).toBeTruthy();
});
