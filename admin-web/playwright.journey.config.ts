import { defineConfig } from "@playwright/test";

/**
 * The CI journey run: MySQL, the API and the admin app are already up, so this config only says where they are.
 *
 * It runs one spec, the journey, and not the stub specs beside it: those prove the wiring without a backend and belong
 * to the admin job. This one is the only run where a real server answers.
 */
export default defineConfig({
  testDir: "./e2e",
  testMatch: "journey.spec.ts",
  retries: 0,
  workers: 1,
  reporter: [["list"], ["html", { open: "never" }]],
  use: {
    baseURL: "http://127.0.0.1:5174",
    trace: "retain-on-failure",
    video: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
