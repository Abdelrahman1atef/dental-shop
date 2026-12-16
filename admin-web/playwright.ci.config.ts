import { defineConfig } from "@playwright/test";

/**
 * The admin capture against a running stack, the way the storefront's CI run works:
 * the workflow starts the API and this dev server, so there is no `webServer` here and
 * nothing is started twice.
 */
const url = "http://127.0.0.1:5174";

export default defineConfig({
  testDir: "./e2e",
  // The capture specs, and nothing else: a red from the journey or the picking specs would read as a red for
  // the capture. The meta gate pins the command line, not this file.
  testMatch:
    "**/{content-panel,settings-capture,picking-capture,receiving-capture,shell-variants-capture}.spec.ts",
  reporter: [["list"], ["html", { open: "never" }]],
  use: { baseURL: url, trace: "retain-on-failure" },
});
