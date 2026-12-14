import { afterAll, afterEach, beforeAll } from "vitest";
import { setupServer } from "msw/node";
import { localization } from "@/core/localization";

export const server = setupServer();
beforeAll(() => server.listen({ onUnhandledRequest: "error" }));
afterEach(() => server.resetHandlers());
afterAll(() => server.close());
// The localization instance is a module-level singleton: one instance for the whole worker, and many test files switch
// it to English. Put it back where the app starts after every case, so no case inherits the language of the case before
// it - the leak is within a file as much as between files.
afterEach(async () => {
  await localization.changeLanguage("ar");
});
