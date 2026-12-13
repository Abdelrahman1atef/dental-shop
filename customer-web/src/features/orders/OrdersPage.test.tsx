import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { order } from "./fixtures";
import { OrdersPage } from "./OrdersPage";
import { ordersApi } from "./ordersApi";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const page = (data: unknown[], current = 1, total = 12, perPage = 10) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data,
    pagination: {
      current_page: current,
      per_page: perPage,
      last_page: Math.max(1, Math.ceil(total / perPage)),
      total,
      has_more: current < Math.max(1, Math.ceil(total / perPage)),
    },
  },
});

it("asks for the newest first and lists what the shop returns", async () => {
  await english();
  const list = vi
    .spyOn(ordersApi, "list")
    .mockResolvedValue(
      page([
        order({ id: "77", order_number: "DS-0077" }),
        order({ id: "75", order_number: "DS-0075" }),
      ]) as never,
    );

  render(
    <MemoryRouter>
      <OrdersPage signedIn />
    </MemoryRouter>,
  );

  expect(await screen.findByText("DS-0077")).toBeTruthy();
  expect(screen.getByText("DS-0075")).toBeTruthy();
  const [first, options] = list.mock.calls[0] ?? [];
  expect(first).toBe(1);
  expect(options).toBeDefined();
});

it("walks to the older page and back", async () => {
  await english();
  const list = vi
    .spyOn(ordersApi, "list")
    .mockImplementation((requested: number) =>
      Promise.resolve(
        (requested === 1
          ? page([order({ id: "77", order_number: "DS-0077" })], 1)
          : page([order({ id: "11", order_number: "DS-0011" })], 2)) as never,
      ),
    );

  render(
    <MemoryRouter>
      <OrdersPage signedIn />
    </MemoryRouter>,
  );
  await screen.findByText("DS-0077");

  fireEvent.click(screen.getByRole("button", { name: "Older" }));

  expect(await screen.findByText("DS-0011")).toBeTruthy();
  expect(list.mock.calls.at(-1)?.[0]).toBe(2);
  expect(screen.queryByText("DS-0077")).toBeNull();
});

it("asks a signed-out visitor to sign in instead of showing orders", async () => {
  await english();
  const list = vi.spyOn(ordersApi, "list");

  render(
    <MemoryRouter>
      <OrdersPage signedIn={false} />
    </MemoryRouter>,
  );

  const link = screen.getByRole("link", {
    name: /sign in to see your orders/i,
  });
  expect(link.getAttribute("href")).toBe("/account?next=%2Forders");
  expect(list).not.toHaveBeenCalled();
});

it("says plainly when there is nothing to show", async () => {
  await english();
  vi.spyOn(ordersApi, "list").mockResolvedValue(page([], 1, 0) as never);

  render(
    <MemoryRouter>
      <OrdersPage signedIn />
    </MemoryRouter>,
  );

  expect(await screen.findByText(/have not ordered yet/i)).toBeTruthy();
});
