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

/** A browser that refuses storage: every method throws, which is what a blocked origin does. */
function blockedStorage() {
  const original = Object.getOwnPropertyDescriptor(window, "localStorage");
  Object.defineProperty(window, "localStorage", {
    configurable: true,
    get: () => ({
      getItem: () => {
        throw new Error("storage is blocked");
      },
      setItem: () => {
        throw new Error("storage is blocked");
      },
      clear: () => undefined,
    }),
  });
  return () => Object.defineProperty(window, "localStorage", original!);
}

it("boots Arabic when the browser refuses to read storage", async () => {
  const restore = blockedStorage();
  vi.resetModules();
  try {
    const { localization } = await import("./index");
    expect(localization.resolvedLanguage).toBe("ar");
  } finally {
    restore();
  }
});

it("boots Arabic for a stored language the console does not have", async () => {
  window.localStorage.setItem("kelancare.language", "fr");
  vi.resetModules();
  const { localization } = await import("./index");

  expect(localization.resolvedLanguage).toBe("ar");
});

it("still switches when the browser refuses to write storage", async () => {
  const restore = blockedStorage();
  vi.resetModules();
  try {
    const { localization } = await import("./index");
    await localization.changeLanguage("en");
    expect(localization.resolvedLanguage).toBe("en");
  } finally {
    restore();
  }
});

it("remembers the language it is switched to", async () => {
  vi.resetModules();
  const { localization } = await import("./index");

  await localization.changeLanguage("en");

  expect(window.localStorage.getItem("kelancare.language")).toBe("en");
});
