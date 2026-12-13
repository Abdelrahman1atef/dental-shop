import { cleanup, render, screen, within } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { storefrontFrameApi } from "@/core/api/storefront";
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
        footer: { note: "Prices in Egyptian pounds" },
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
  expect(document.querySelector(".shop-topbar")).toBeNull();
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
