import { defineConfig } from "@playwright/test";

/**
 * The CI run: the API and the storefront are already up, so this config only says
 * where they are. Locally the sibling config starts the dev server itself.
 */
export default defineConfig({
  testDir: "./e2e",
  testMatch: "purchase.spec.ts",
  retries: 0,
  workers: 1,
  reporter: [["list"], ["html", { open: "never" }]],
  use: {
    baseURL: "http://127.0.0.1:5175",
    trace: "retain-on-failure",
    video: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
