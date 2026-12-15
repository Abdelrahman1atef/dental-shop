import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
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

/**
 * A browser that refuses storage: every method throws, which is what a blocked origin does.
 *
 * The tests below replace the `localStorage` getter rather than spying on a method of the `Storage` it returns.
 * `vi.spyOn(window.localStorage, "getItem")` looks like the same thing and is not: jsdom hands back a proxy whose own
 * methods answer regardless, so the spy never sees the call, the real storage answers, and a mutation written to prove
 * the guard works goes green instead of red. Replacing the property is the only way to take storage away.
 */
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

/** The console's document, found from wherever the runner was started rather than from `import.meta.url`, which is an
 * http URL under jsdom. */
function adminIndexHtml(): string {
  let directory = process.cwd();
  for (let step = 0; step < 4; step += 1) {
    const candidate = resolve(directory, "index.html");
    if (existsSync(candidate)) {
      return readFileSync(candidate, "utf8");
    }
    directory = resolve(directory, "..");
  }
  throw new Error(`no admin-web/index.html above ${process.cwd()}`);
}

/**
 * The bootstrap in `index.html` and this module are two copies of one fact, and nothing held them together: a static
 * file cannot import a constant, so the copy is the right call and the pin was missing. A key renamed here, or the
 * `=== "en"` test narrowed, would leave the first paint reading a key nobody writes, and the Arabic flash would come
 * back with every other test in this file still green.
 */
it("paints the language this module reads, for every value storage can hold", async () => {
  const { STORAGE_KEY, storedLanguage } = await import("./index");
  const html = adminIndexHtml();

  // Placement: the bootstrap is the first paint, so it has to run before the root element is parsed. Nothing else
  // in this file would notice if it moved to the end of the body.
  const script = html.match(/<script>([\s\S]*?)<\/script>/);
  expect(script, "index.html has no inline bootstrap").not.toBeNull();
  expect(html.indexOf("<script>")).toBeLessThan(html.indexOf('id="root"'));

  // The two copies, pinned as text: this is what is read before any module loads.
  expect(html).toContain(`"${STORAGE_KEY}"`);
  expect(html).toContain('=== "en"');

  for (const stored of [null, "en", "ar", "fr", "en-US"]) {
    window.localStorage.clear();
    if (stored !== null) {
      window.localStorage.setItem(STORAGE_KEY, stored);
    }
    document.documentElement.lang = "ar";
    document.documentElement.dir = "rtl";
    // The document's own bootstrap is the subject here: running a static file's inline script against this DOM is the
    // only way to hold it to the module rather than to a string. `no-new-func` is off for tests in this repo.
    new Function(script![1])();
    const language = storedLanguage();
    expect(
      [stored, document.documentElement.lang, document.documentElement.dir],
      `first paint for ${String(stored)}`,
    ).toEqual([stored, language, language === "en" ? "ltr" : "rtl"]);
  }
});

it("drops the region from the language it remembers", async () => {
  vi.resetModules();
  const { localization } = await import("./index");

  await localization.changeLanguage("en-US");

  // Stored as asked, `en-US` reads back as Arabic for good: the read accepts exactly `en`. The write keeps the base
  // language and drops the region, so the value in storage is one the read can act on.
  expect(window.localStorage.getItem("kelancare.language")).toBe("en");
  vi.resetModules();
  const { localization: reloaded } = await import("./index");
  expect(reloaded.resolvedLanguage).toBe("en");
});
