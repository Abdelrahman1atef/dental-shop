import { afterAll, afterEach, beforeAll } from "vitest";
import { http, HttpResponse } from "msw";
import { setupServer } from "msw/node";
import { localization } from "@/core/localization";

/**
 * One pixel of PNG, for a preview no case is asking about.
 *
 * A catalog fixture with an image makes the panel fetch that image's preview on mount, and most cases are not about
 * the picture, so they register no handler for it. Under `onUnhandledRequest: "error"` MSW then prints an error on
 * every run of the file, and an error printed every time is an error a reader learns to scroll past - which is how
 * the next real one hides (#296). The registry was never empty when it happened: the count at the unhandled request
 * was 1, 2 or 6, so this is one URL with no handler rather than handlers going missing.
 *
 * It is an initial handler rather than a `server.use` in a case, because `resetHandlers()` in the `afterEach` below
 * restores exactly these. A case that is about the picture overrides it with `server.use`, and gets the default back
 * after it.
 */
const onePixelPng = Uint8Array.from(
  atob(
    "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
  ),
  (character) => character.charCodeAt(0),
);

const previewOfAnyMedia = http.get(
  "*/api/v1/admin/skus/:sku/media/:position/preview",
  () =>
    HttpResponse.arrayBuffer(onePixelPng.buffer as ArrayBuffer, {
      headers: { "Content-Type": "image/png" },
    }),
);

export const server = setupServer(previewOfAnyMedia);
beforeAll(() => server.listen({ onUnhandledRequest: "error" }));
afterEach(() => server.resetHandlers());
afterAll(() => server.close());
// The localization instance is a module-level singleton: one instance for the whole worker, and many test files switch
// it to English. Put it back where the app starts after every case, so no case inherits the language of the case before
// it - the leak is within a file as much as between files.
afterEach(async () => {
  await localization.changeLanguage("ar");
});
