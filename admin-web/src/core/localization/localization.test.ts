import { afterEach, expect, it, vi } from "vitest";

/**
 * The console comes back in the language it was left in.
 *
 * It did not: `lng: "ar"` was the whole story, so choosing English and refreshing gave Arabic, and the page direction
 * with it. These two cases are the read and the write of the same fact.
 */
afterEach(() => {
  window.localStorage.clear();
  vi.resetModules();
});

it("starts in the language it was left in", async () => {
  window.localStorage.setItem("kelancare.language", "en");
  vi.resetModules();
  const { localization } = await import("./index");

  expect(localization.resolvedLanguage).toBe("en");
});

it("starts in Arabic when nothing has been chosen", async () => {
  vi.resetModules();
  const { localization } = await import("./index");

  expect(localization.resolvedLanguage).toBe("ar");
});

it("remembers the language it is switched to", async () => {
  vi.resetModules();
  const { localization } = await import("./index");

  await localization.changeLanguage("en");

  expect(window.localStorage.getItem("kelancare.language")).toBe("en");
});
