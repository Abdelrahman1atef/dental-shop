import {
  cleanup,
  fireEvent,
  render,
  screen,
  within,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { storefrontFrameApi } from "@/core/api/storefront";
import { server } from "@/test/setup";
import { StorefrontChrome } from "./StorefrontChrome";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const page = (rows: unknown[]) => ({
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

const text = (over: Record<string, unknown> = {}) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: {
      refund_policy: "14 days, sealed packs",
      content: {
        topbar: {
          phone: "01070834448",
          hours: "10:00–19:00",
          notice: "Delivery everywhere in Egypt",
        },
        footer: { note: "Prices in Egyptian pounds", address: null },
      },
      ...over,
    },
  },
});

function renderShell() {
  return render(
    <MemoryRouter>
      <StorefrontChrome>
        <p>a screen</p>
      </StorefrontChrome>
    </MemoryRouter>,
  );
}

it("carries the owner's phone, hours and notice on every screen", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(text() as never);
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([]) as never,
  );

  renderShell();

  // The bar is the only place his phone number appears on every screen, so it is
  // read from the document rather than written into the frame.
  expect(await screen.findByText("01070834448")).toBeTruthy();
  expect(screen.getByText("Delivery everywhere in Egypt")).toBeTruthy();
  expect(screen.getByText("10:00–19:00")).toBeTruthy();
});

it("leaves the bar out rather than rendering it empty", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockRejectedValue(new Error("offline"));
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([]) as never,
  );

  renderShell();

  expect(await screen.findByText("a screen")).toBeTruthy();
  expect(document.querySelector(".sf-topbar")).toBeNull();
  expect(screen.getByRole("combobox")).toBeTruthy();
});

it("lists the specialities from the catalogue and links each to its filter", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(text() as never);
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([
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

  renderShell();

  const row = await screen.findByRole("navigation", { name: "Specialities" });
  expect(
    within(row).getByRole("link", { name: "Consumables" }).getAttribute("href"),
  ).toBe("/catalogue?category_id=4");
});

it("puts the shop's own routes in the footer, and no route that does not exist", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(text() as never);
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([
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

  renderShell();

  const catalogue = await screen.findByRole("navigation", {
    name: "Catalogue",
  });
  // Every href here is a route the app already answers: the grid, its own filter, and the
  // account's orders. A footer link into a page that does not exist is worse than no link.
  expect(
    within(catalogue)
      .getByRole("link", { name: "All products" })
      .getAttribute("href"),
  ).toBe("/catalogue");
  expect(
    within(catalogue)
      .getByRole("link", { name: "Consumables" })
      .getAttribute("href"),
  ).toBe("/catalogue?category_id=4");

  const help = screen.getByRole("navigation", { name: "Help" });
  expect(
    within(help).getByRole("link", { name: "My orders" }).getAttribute("href"),
  ).toBe("/orders");
  // Contact is the shop's number, which is the one fact the footer can act on: there is no
  // contact screen, so a link to one would be the invented route this test exists to catch.
  expect(
    within(help).getByRole("link", { name: "Call us" }).getAttribute("href"),
  ).toBe("tel:01070834448");
});

it("leaves the call link out when the shop has given no number", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(
    text({
      content: {
        topbar: { phone: "", hours: "", notice: "Delivery everywhere" },
        footer: { note: "Prices in Egyptian pounds", address: null },
      },
    }) as never,
  );
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([]) as never,
  );

  renderShell();

  const help = await screen.findByRole("navigation", { name: "Help" });
  expect(within(help).queryByRole("link", { name: "Call us" })).toBeNull();
  expect(within(help).getByRole("link", { name: "My orders" })).toBeTruthy();
});

/**
 * The frame's own read, over the real client rather than a mocked one.
 *
 * The three tests above replace `storefrontFrameApi.text` itself, so they stay green
 * whatever that function does with the request. This one answers the HTTP call and
 * lets the client's own path rules and schema run, which is the only way a path it
 * refuses can fail here: a query string smuggled into the path is refused before a
 * request is made, and the shop then renders with no bar at all.
 */
it("reads the bar over the wire, with the locale as a parameter", async () => {
  await localization.changeLanguage("en");
  let asked: URL | null = null;
  server.use(
    http.get("*/api/v1/checkout/storefront-text", ({ request }) => {
      asked = new URL(request.url);
      return HttpResponse.json({
        status: true,
        message: "",
        data: {
          refund_policy: "14 days, sealed packs",
          content: {
            topbar: {
              phone: "01070834448",
              hours: "Saturday to Thursday, 10am to 6pm",
              notice: "Cash on delivery is available",
            },
            footer: { note: "Dental supplies store.", address: null },
          },
        },
      });
    }),
    http.get("*/api/v1/catalog/categories", () => HttpResponse.json(page([]))),
  );

  renderShell();

  expect(await screen.findByText("01070834448")).toBeTruthy();
  expect(screen.getByText("Cash on delivery is available")).toBeTruthy();
  expect(screen.getByText("Dental supplies store.")).toBeTruthy();
  expect(asked).not.toBeNull();
  expect(asked!.pathname).toBe("/api/v1/checkout/storefront-text");
  expect(asked!.searchParams.get("locale")).toBe("en");
});

it("reads the owner's words again when the language changes in place", async () => {
  await localization.changeLanguage("en");
  const asked: string[] = [];
  const bar = (notice: string) => ({
    status: true,
    message: "",
    data: {
      refund_policy: "",
      content: {
        topbar: { phone: "", hours: "", notice },
        footer: { note: "", address: null },
      },
    },
  });
  server.use(
    http.get("*/api/v1/checkout/storefront-text", ({ request }) => {
      const locale = new URL(request.url).searchParams.get("locale") ?? "";
      asked.push(locale);
      return HttpResponse.json(
        bar(locale === "en" ? "Cash on delivery" : "الدفع عند الاستلام متاح"),
      );
    }),
    http.get("*/api/v1/catalog/categories", () => HttpResponse.json(page([]))),
  );

  renderShell();
  expect(await screen.findByText("Cash on delivery")).toBeTruthy();

  await localization.changeLanguage("ar");

  expect(await screen.findByText("الدفع عند الاستلام متاح")).toBeTruthy();
  expect(asked).toEqual(["en", "ar"]);
});

/**
 * The logo slot, both ways.
 *
 * The artwork is the owner's and it is still changing, so what has to hold is the slot, not the
 * file: the mark renders when the file is there, and the wordmark carries the brand when it is
 * not. A broken file answers onError, which is what a 404 on the image does.
 */
it("draws the brand's file when it is there and the wordmark when it is not", async () => {
  await localization.changeLanguage("en");
  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(text() as never);
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([]) as never,
  );

  renderShell();

  const logo = document.querySelector(".brand-logo-full");
  expect(logo).not.toBeNull();
  expect(logo?.getAttribute("src")).toBe("/brand/kelancare-lockup.svg");

  fireEvent.error(logo as Element);

  expect(document.querySelector(".brand-logo-full")).toBeNull();
  expect(document.querySelector(".brand-fallback")?.textContent).toBe(
    "KelanCare",
  );
});

/**
 * The address is its own field, and the case that matters today is the empty one: the shop
 * has not given an address, so the footer says nothing about it rather than showing a blank
 * line or a placeholder.
 */
it("shows the address in the footer when there is one, and nothing when there is not", async () => {
  await localization.changeLanguage("en");
  const bar = (address: string | null) => ({
    status: true,
    body: {
      status: true,
      message: "",
      data: {
        refund_policy: "",
        content: {
          topbar: { phone: "", hours: "", notice: "" },
          footer: { note: "Prices in Egyptian pounds", address },
        },
      },
    },
  });

  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(bar(null) as never);
  vi.spyOn(storefrontFrameApi, "categories").mockResolvedValue(
    page([]) as never,
  );
  const first = renderShell();

  expect(await screen.findByText("Prices in Egyptian pounds")).toBeTruthy();
  expect(document.querySelector(".sf-footer .addr")).toBeNull();
  first.unmount();

  vi.spyOn(storefrontFrameApi, "text").mockResolvedValue(
    bar("١٢ شارع الجمهورية، المنصورة") as never,
  );
  renderShell();

  const shown = await screen.findByText("١٢ شارع الجمهورية، المنصورة");
  expect(shown.className).toBe("addr");
});
