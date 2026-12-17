import { cleanup, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { http, HttpResponse } from "msw";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import App from "@/App";
import { AppProviders } from "@/app/providers/AppProviders";
import { catalogApi } from "./catalogApi";
import { CatalogPage } from "./CatalogPage";
import { AppRouter } from "@/app/router";
import { variantFor } from "./presentation";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const page = (data: unknown[]) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data,
    pagination: {
      current_page: 1,
      per_page: 100,
      last_page: 1,
      total: data.length,
      has_more: false,
    },
  },
});

it("gives the shop header a way into the account", async () => {
  await english();
  vi.spyOn(catalogApi, "categories").mockResolvedValue(page([]) as never);
  vi.spyOn(catalogApi, "products").mockResolvedValue(page([]) as never);

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );

  const account = await screen.findByRole("link", { name: "Account" });
  expect(account.getAttribute("href")).toBe("/account");
});

it("gives the account page a way back to the shop", async () => {
  await english();
  server.use(
    http.get("*/api/v1/me", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unauthorized",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      ),
    ),
  );

  render(
    <AppProviders>
      <MemoryRouter>
        <App />
      </MemoryRouter>
    </AppProviders>,
  );

  const back = await screen.findByRole("link", { name: "Back to the shop" });
  expect(back.getAttribute("href")).toBe("/");
});

it("follows the category pages instead of stopping at the first hundred", async () => {
  await english();
  const first = {
    id: "3",
    parent_id: null,
    name_ar: "مستلزمات",
    name_en: "Consumables",
    active: true,
    version: 1,
  };
  const later = {
    id: "9",
    parent_id: null,
    name_ar: "تعقيم",
    name_en: "Infection control",
    active: true,
    version: 1,
  };
  const categories = vi.spyOn(catalogApi, "categories").mockImplementation(((
    pageNumber = 1,
  ) =>
    Promise.resolve({
      status: 200,
      body: {
        status: true,
        message: "",
        data:
          pageNumber === 1
            ? [
                first,
                {
                  id: "10",
                  parent_id: null,
                  name_ar: "أدوات",
                  name_en: "Instruments",
                  active: true,
                  version: 1,
                },
                {
                  id: "11",
                  parent_id: null,
                  name_ar: "حشو",
                  name_en: "Restorative",
                  active: true,
                  version: 1,
                },
              ]
            : [later],
        pagination: {
          current_page: pageNumber,
          per_page: 100,
          last_page: 2,
          total: 101,
          has_more: pageNumber < 2,
        },
      },
    })) as never);
  vi.spyOn(catalogApi, "products").mockResolvedValue(page([]) as never);

  render(
    <MemoryRouter>
      <CatalogPage />
    </MemoryRouter>,
  );

  // A rail that only read page one would never show this one.
  expect(
    await screen.findByRole("button", { name: "Infection control" }),
  ).toBeTruthy();
  expect(categories.mock.calls.length).toBeGreaterThanOrEqual(2);
});

it("answers a route the shop does not have", async () => {
  await english();
  vi.spyOn(catalogApi, "categories").mockResolvedValue(page([]) as never);
  vi.spyOn(catalogApi, "products").mockResolvedValue(page([]) as never);
  window.history.pushState({}, "", "/nowhere");

  // The real router, so a missing catch-all is caught rather than assumed.
  render(<AppRouter />);

  expect(screen.getByText("This page is not here")).toBeTruthy();
  expect(
    screen.getByRole("link", { name: "Back to the shop" }).getAttribute("href"),
  ).toBe("/");
});

it("names a variant only when the selection is exactly its axes", () => {
  const red = {
    option_values: [
      { option_code: "size", value_en: "M" },
      { option_code: "colour", value_en: "Red" },
    ],
  };
  const blue = {
    option_values: [
      { option_code: "size", value_en: "M" },
      { option_code: "colour", value_en: "Blue" },
    ],
  };

  // A partial selection names nothing. A rule that widened to containment would
  // return `red` here and the page would show one colour's price before the
  // buyer had chosen a colour.
  expect(variantFor([red, blue], { size: "M" })).toBe(undefined);

  // A full selection names exactly one variant.
  const chosen = variantFor([red, blue], { size: "M", colour: "Red" });
  expect(chosen).toBe(red);
  expect(
    [red, blue].filter(
      (row) => variantFor([row], { size: "M", colour: "Red" }) !== undefined,
    ),
  ).toHaveLength(1);

  // A combination no variant carries still names nothing.
  expect(variantFor([red, blue], { size: "M", colour: "Pink" })).toBe(
    undefined,
  );

  // A narrower variant is named when the buyer has chosen exactly its axes.
  const narrow = {
    option_values: [{ option_code: "size", value_en: "S" }],
  };
  expect(variantFor([narrow, red], { size: "S" })).toBe(narrow);
});

it("gives explicit English catalogue URLs priority and publishes reciprocal links without filters", async () => {
  await localization.changeLanguage("ar");
  vi.spyOn(catalogApi, "categories").mockResolvedValue(page([]) as never);
  vi.spyOn(catalogApi, "products").mockResolvedValue(page([]) as never);
  window.history.pushState({}, "", "/en/catalogue?search=demo");
  try {
    render(<AppRouter />);
    await screen.findByRole("heading", { level: 1 });
    expect(document.documentElement.lang).toBe("en");
    expect(
      document.head
        .querySelector('link[rel="canonical"]')
        ?.getAttribute("href"),
    ).toBe(window.location.origin + "/en/catalogue");
    expect(
      document.head.querySelector('link[hreflang="ar"]')?.getAttribute("href"),
    ).toBe(window.location.origin + "/ar/catalogue");
  } finally {
    window.history.replaceState({}, "", "/");
  }
});
